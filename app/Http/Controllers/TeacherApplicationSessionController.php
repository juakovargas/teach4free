<?php

namespace App\Http\Controllers;

use App\Models\ClassSession;
use App\Models\TeachingOfferApplication;
use App\Notifications\ClassSessionNotification;
use App\Services\ClassSessionSchedulingService;
use App\Services\TeachingOfferApplicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeacherApplicationSessionController extends Controller
{
    /**
     * Add the learner to an existing session of the offer, or schedule a new one.
     */
    public function store(
        Request $request,
        TeachingOfferApplication $application,
        TeachingOfferApplicationService $applications,
        ClassSessionSchedulingService $scheduling,
    ): RedirectResponse {
        abort_unless($application->teacher_user_id === $request->user()->id, 403);

        $application->loadMissing(['offer.teacherProfile', 'student', 'teacher']);
        $offer = $application->offer;
        $usesExisting = $request->filled('class_session_id');

        $data = $request->validate([
            'class_session_id' => [
                'nullable',
                'integer',
                Rule::exists('class_sessions', 'id')
                    ->where('teaching_offer_id', $offer->id)
                    ->where('status', ClassSession::STATUS_SCHEDULED),
            ],
            'teacher_response' => ['nullable', 'string', 'max:2000'],
            ...($usesExisting ? [] : ClassSessionSchedulingService::rules()),
        ]);

        $startsAt = null;
        $withinAvailability = true;

        if ($usesExisting) {
            $existing = $offer->sessions()->where('starts_at', '>', now())->findOrFail($data['class_session_id']);
        } else {
            $startsAt = ClassSessionSchedulingService::futureLocalTime($data['starts_at'], $data['timezone']);
            $existing = $scheduling->scheduledAt($offer, $startsAt);
            $withinAvailability = $scheduling->isWithinAvailability($request->user(), $startsAt, (int) $data['duration_minutes']);
        }

        if ($existing) {
            $scheduling->ensureCanEnroll($existing, $application);
        }

        $created = DB::transaction(function () use ($application, $applications, $data, $existing, $offer, $scheduling, $startsAt): ?ClassSession {
            if ($application->status !== TeachingOfferApplication::STATUS_ACCEPTED) {
                $applications->accept($application, $data['teacher_response'] ?? null);
                $application->refresh();
            } elseif (($data['teacher_response'] ?? null) !== null) {
                $application->forceFill(['teacher_response' => $data['teacher_response']])->save();
            }

            $created = $existing ? null : $scheduling->create($offer, $startsAt, $data, $application);
            $scheduling->enroll($existing ?? $created, $application);

            return $created;
        });

        if (! $created) {
            return back()->with('status', __('ui.teacher_applications.session_joined'));
        }

        $request->user()->notify(new ClassSessionNotification(
            $created,
            ClassSessionNotification::EVENT_SESSION_SCHEDULED,
        ));

        return back()->with('status', $withinAvailability
            ? __('ui.teacher_applications.session_scheduled')
            : __('ui.teacher_applications.session_scheduled_outside_availability'));
    }
}
