<?php

namespace App\Services;

use App\Models\ClassSession;
use App\Models\ClassSessionAttendee;
use App\Models\TeacherAvailabilityException;
use App\Models\TeachingOffer;
use App\Models\TeachingOfferApplication;
use App\Models\User;
use App\Notifications\ClassSessionNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClassSessionSchedulingService
{
    public function __construct(private readonly ConversationService $conversations) {}

    /**
     * Rules for the date, place and size of a new session.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'between:15,240'],
            'timezone' => ['required', 'string', 'timezone'],
            'capacity' => ['required', 'integer', 'between:1,500'],
            'meeting_tool' => ['required', 'string', Rule::in(TeachingOffer::MEETING_TOOLS)],
            'meeting_url' => ['nullable', 'url', 'max:255'],
        ];
    }

    /**
     * Read a date typed in the given timezone and make sure it is still in the future.
     */
    public static function futureLocalTime(string $value, string $timezone, string $field = 'starts_at'): Carbon
    {
        $time = Carbon::parse($value, $timezone)->setTimezone($timezone);

        if (! $time->isFuture()) {
            throw ValidationException::withMessages([
                $field => __('ui.sessions.future_time_required'),
            ]);
        }

        return $time;
    }

    /**
     * Create a session and its conversation. Times are stored in UTC.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(TeachingOffer $offer, Carbon $startsAt, array $data, ?TeachingOfferApplication $application = null): ClassSession
    {
        $session = ClassSession::create([
            'teaching_offer_id' => $offer->id,
            'teacher_user_id' => $offer->user_id,
            'application_id' => $application?->id,
            'title' => $data['title'] ?? $offer->title,
            'description' => $data['description'] ?? null,
            'starts_at' => $startsAt->copy()->utc(),
            'ends_at' => $startsAt->copy()->utc()->addMinutes((int) $data['duration_minutes']),
            'timezone' => $data['timezone'],
            'capacity' => $data['capacity'],
            'meeting_tool' => $data['meeting_tool'],
            'meeting_url' => $data['meeting_url'] ?? null,
            'status' => ClassSession::STATUS_SCHEDULED,
        ]);

        $conversation = $this->conversations->ensureSessionConversation($session);
        $this->conversations->addSystemMessage($conversation, __('ui.messages.system.session_scheduled', [
            'session' => $session->title,
        ]));

        return $session;
    }

    public function scheduledAt(TeachingOffer $offer, Carbon $startsAt): ?ClassSession
    {
        return $offer->sessions()
            ->where('status', ClassSession::STATUS_SCHEDULED)
            ->where('starts_at', $startsAt->copy()->utc())
            ->first();
    }

    /**
     * @return ClassSessionAttendee|null The previous attendance of this learner, if they had cancelled it
     */
    public function ensureCanEnroll(ClassSession $session, TeachingOfferApplication $application): ?ClassSessionAttendee
    {
        $attendance = $session->attendees()->where('user_id', $application->student_user_id)->first();

        if ($attendance?->status === ClassSessionAttendee::STATUS_ENROLLED) {
            throw ValidationException::withMessages([
                'class_session_id' => __('ui.sessions.student_already_enrolled'),
            ]);
        }

        if ($session->attendees()->where('status', ClassSessionAttendee::STATUS_ENROLLED)->count() >= $session->capacity) {
            throw ValidationException::withMessages([
                'class_session_id' => __('ui.applications.session_full_error'),
            ]);
        }

        return $attendance;
    }

    /**
     * Add the learner of an accepted application to a session, respecting its capacity.
     */
    public function enroll(ClassSession $session, TeachingOfferApplication $application): void
    {
        DB::transaction(function () use ($session, $application): void {
            $locked = ClassSession::query()->lockForUpdate()->findOrFail($session->id);
            $attendance = $this->ensureCanEnroll($locked, $application);

            ($attendance ?? new ClassSessionAttendee([
                'class_session_id' => $locked->id,
                'user_id' => $application->student_user_id,
            ]))->fill([
                'application_id' => $application->id,
                'status' => ClassSessionAttendee::STATUS_ENROLLED,
                'joined_at' => now(),
                'cancelled_at' => null,
                'no_show_at' => null,
            ])->save();
        });

        $session->unsetRelation('attendees');
        $conversation = $this->conversations->ensureSessionConversation($session);
        $this->conversations->addSystemMessage($conversation, __('ui.messages.system.session_student_added', [
            'student' => $application->student->name,
            'session' => $session->title,
        ]));

        $application->student->notify(new ClassSessionNotification(
            $session,
            ClassSessionNotification::EVENT_SESSION_SCHEDULED,
        ));
    }

    /**
     * Compare a session, in its own local time, with the weekly blocks and exceptions of the teacher.
     */
    public function isWithinAvailability(User $teacher, CarbonInterface $startsAt, int $durationMinutes): bool
    {
        $endsAt = $startsAt->copy()->addMinutes($durationMinutes);
        $date = $startsAt->toDateString();
        $startsTime = $startsAt->format('H:i:s');
        $endsTime = $endsAt->format('H:i:s');

        $hasUnavailableException = $teacher->teacherAvailabilityExceptions()
            ->where('date', $date)
            ->where('type', TeacherAvailabilityException::TYPE_UNAVAILABLE)
            ->where(function ($query) use ($startsTime, $endsTime): void {
                $query
                    ->where('is_full_day', true)
                    ->orWhere(function ($query) use ($startsTime, $endsTime): void {
                        $query
                            ->where('starts_at', '<', $endsTime)
                            ->where('ends_at', '>', $startsTime);
                    });
            })
            ->exists();

        if ($hasUnavailableException) {
            return false;
        }

        $hasExtraAvailability = $teacher->teacherAvailabilityExceptions()
            ->where('date', $date)
            ->where('type', TeacherAvailabilityException::TYPE_EXTRA_AVAILABLE)
            ->where(function ($query) use ($startsTime, $endsTime): void {
                $query
                    ->where('is_full_day', true)
                    ->orWhere(function ($query) use ($startsTime, $endsTime): void {
                        $query
                            ->where('starts_at', '<=', $startsTime)
                            ->where('ends_at', '>=', $endsTime);
                    });
            })
            ->exists();

        if ($hasExtraAvailability) {
            return true;
        }

        return $teacher->teacherAvailabilities()
            ->where('is_active', true)
            ->where('day_of_week', $startsAt->dayOfWeekIso)
            ->where('starts_at', '<=', $startsTime)
            ->where('ends_at', '>=', $endsTime)
            ->exists();
    }
}
