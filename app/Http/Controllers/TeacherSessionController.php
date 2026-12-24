<?php

namespace App\Http\Controllers;

use App\Models\ClassSession;
use App\Models\ClassSessionAttendee;
use App\Models\TeachingOffer;
use App\Models\User;
use App\Notifications\ClassSessionNotification;
use App\Services\BadgeAwardingService;
use App\Services\ClassSessionSchedulingService;
use App\Services\ConversationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeacherSessionController extends Controller
{
    public function index(Request $request): Response
    {
        $sessions = ClassSession::query()
            ->where('teacher_user_id', $request->user()->id)
            ->with(['offer:id,title,slug', 'conversation:id,class_session_id', 'attendees.user:id,name,avatar_path,avatar_url'])
            ->withCount(['attendees as enrolled_attendees_count' => fn ($query) => $query->where('status', ClassSessionAttendee::STATUS_ENROLLED)])
            ->orderBy('starts_at')
            ->get();

        return Inertia::render('teacher/sessions/index', [
            'sessions' => $sessions,
            'schedulableOffers' => $this->schedulableOffers($request)
                ->with('teacherProfile:id,default_session_duration_minutes,max_students_per_session,meeting_tool,meeting_url')
                ->orderBy('title')
                ->get(['id', 'user_id', 'teacher_profile_id', 'title', 'slug', 'session_type', 'max_students', 'duration_minutes', 'meeting_tool', 'meeting_url', 'timezone']),
        ]);
    }

    /**
     * Schedule a group or open session before anyone has applied.
     */
    public function store(Request $request, ClassSessionSchedulingService $scheduling): RedirectResponse
    {
        $data = $request->validate([
            'teaching_offer_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            ...ClassSessionSchedulingService::rules(),
        ]);

        $offer = $this->schedulableOffers($request)->find($data['teaching_offer_id']);

        if (! $offer) {
            throw ValidationException::withMessages([
                'teaching_offer_id' => __('ui.sessions.offer_not_schedulable'),
            ]);
        }

        $startsAt = ClassSessionSchedulingService::futureLocalTime($data['starts_at'], $data['timezone']);

        if ($scheduling->scheduledAt($offer, $startsAt)) {
            throw ValidationException::withMessages([
                'starts_at' => __('ui.sessions.duplicate_time'),
            ]);
        }

        $scheduling->create($offer, $startsAt, $data);

        return back()->with('status', $scheduling->isWithinAvailability($request->user(), $startsAt, (int) $data['duration_minutes'])
            ? __('ui.sessions.created')
            : __('ui.sessions.created_outside_availability'));
    }

    /**
     * @return HasMany<TeachingOffer, User>
     */
    private function schedulableOffers(Request $request): HasMany
    {
        return $request->user()->teachingOffers()
            ->publiclyVisible()
            ->whereIn('session_type', [TeachingOffer::SESSION_SCHEDULED_GROUP, TeachingOffer::SESSION_OPEN_PUBLIC]);
    }

    public function complete(Request $request, ClassSession $session, ConversationService $conversations, BadgeAwardingService $badges): RedirectResponse
    {
        $this->authorizeSession($request, $session);
        $this->ensureScheduled($session, mustHaveStarted: true);

        $session->forceFill([
            'status' => ClassSession::STATUS_COMPLETED,
            'completed_at' => now(),
        ])->save();

        $attendances = $this->enrolledAttendances($session);

        $session->attendees()
            ->where('status', ClassSessionAttendee::STATUS_ENROLLED)
            ->update([
                'status' => ClassSessionAttendee::STATUS_ATTENDED,
                'updated_at' => now(),
            ]);

        $this->notifyAttendees($attendances, $session, ClassSessionNotification::EVENT_SESSION_COMPLETED);
        $conversation = $conversations->ensureSessionConversation($session);
        $conversations->addSystemMessage($conversation, __('ui.messages.system.session_completed', [
            'session' => $session->title,
        ]));
        $badges->awardForTeacher($request->user());

        return back()->with('status', __('ui.sessions.completed'));
    }

    public function cancel(Request $request, ClassSession $session, ConversationService $conversations): RedirectResponse
    {
        $this->authorizeSession($request, $session);
        $this->ensureScheduled($session);

        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:2000'],
        ]);

        $session->forceFill([
            'status' => ClassSession::STATUS_CANCELLED,
            'cancellation_reason' => $data['cancellation_reason'],
            'cancelled_at' => now(),
        ])->save();

        $attendances = $this->enrolledAttendances($session);

        $session->attendees()
            ->where('status', ClassSessionAttendee::STATUS_ENROLLED)
            ->update([
                'status' => ClassSessionAttendee::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'updated_at' => now(),
            ]);

        $this->notifyAttendees($attendances, $session, ClassSessionNotification::EVENT_SESSION_CANCELLED);
        $conversation = $conversations->ensureSessionConversation($session);
        $conversations->addSystemMessage($conversation, __('ui.messages.system.session_cancelled', [
            'session' => $session->title,
        ]));

        return back()->with('status', __('ui.sessions.cancelled'));
    }

    public function noShow(Request $request, ClassSession $session, ConversationService $conversations): RedirectResponse
    {
        $this->authorizeSession($request, $session);
        $this->ensureScheduled($session, mustHaveStarted: true);

        $session->forceFill([
            'status' => ClassSession::STATUS_NO_SHOW,
            'no_show_marked_at' => now(),
        ])->save();

        $attendances = $this->enrolledAttendances($session);

        $session->attendees()
            ->where('status', ClassSessionAttendee::STATUS_ENROLLED)
            ->update([
                'status' => ClassSessionAttendee::STATUS_NO_SHOW,
                'no_show_at' => now(),
                'updated_at' => now(),
            ]);

        $this->notifyAttendees($attendances, $session, ClassSessionNotification::EVENT_SESSION_NO_SHOW);
        $conversation = $conversations->ensureSessionConversation($session);
        $conversations->addSystemMessage($conversation, __('ui.messages.system.session_no_show', [
            'session' => $session->title,
        ]));

        return back()->with('status', __('ui.sessions.no_show_marked'));
    }

    private function authorizeSession(Request $request, ClassSession $session): void
    {
        abort_unless($session->teacher_user_id === $request->user()->id, 403);
    }

    private function ensureScheduled(ClassSession $session, bool $mustHaveStarted = false): void
    {
        if ($session->status !== ClassSession::STATUS_SCHEDULED) {
            throw ValidationException::withMessages([
                'session' => __('ui.sessions.already_closed'),
            ]);
        }

        if ($mustHaveStarted && $session->starts_at->isFuture()) {
            throw ValidationException::withMessages([
                'session' => __('ui.sessions.not_started_yet'),
            ]);
        }
    }

    /**
     * @return Collection<int, ClassSessionAttendee>
     */
    private function enrolledAttendances(ClassSession $session): Collection
    {
        return $session->attendees()
            ->where('status', ClassSessionAttendee::STATUS_ENROLLED)
            ->with('user')
            ->get();
    }

    /**
     * @param  Collection<int, ClassSessionAttendee>  $attendances
     */
    private function notifyAttendees(Collection $attendances, ClassSession $session, string $event): void
    {
        foreach ($attendances as $attendance) {
            $attendance->user?->notify(new ClassSessionNotification($session, $event));
        }
    }
}
