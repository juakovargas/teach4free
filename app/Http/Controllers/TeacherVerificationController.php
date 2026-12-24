<?php

namespace App\Http\Controllers;

use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\TeacherVerificationChecklistService;
use App\Services\TeacherVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeacherVerificationController extends Controller
{
    public function __construct(
        private readonly TeacherVerificationChecklistService $checklist,
        private readonly TeacherVerificationService $verifications,
    ) {}

    public function show(Request $request): Response
    {
        $profile = $this->profileFor($request);
        $profile->load([
            'verificationRequests' => fn ($query) => $query->latest()->limit(8),
            'verificationReviewer:id,name,email',
        ]);
        $latestRequest = $profile->verificationRequests->first();

        return Inertia::render('profile/teacher-verification', [
            'verification' => [
                'status' => $profile->verification_status ?? TeacherProfile::VERIFICATION_NOT_REQUESTED,
                'is_verified' => (bool) $profile->is_verified,
                'requested_at' => $profile->verification_requested_at?->toISOString(),
                'reviewed_at' => $profile->verification_reviewed_at?->toISOString(),
                'verified_at' => $profile->verified_at?->toISOString(),
                'rejected_reason' => $profile->verification_rejected_reason,
                'public_note' => $profile->verification_public_note,
                'admin_notes' => $profile->verification_admin_notes,
                'reviewer' => $profile->verificationReviewer ? [
                    'name' => $profile->verificationReviewer->name,
                ] : null,
                'can_request' => $this->canRequest($profile, $request->user()),
                'public_profile_url' => $profile->is_active ? route('teachers.show', $request->user()) : null,
                'latest_request' => $latestRequest ? $this->requestPayload($latestRequest) : null,
                'history' => $profile->verificationRequests
                    ->map(fn ($verificationRequest): array => $this->requestPayload($verificationRequest))
                    ->values(),
            ],
            'profileCompleteness' => $this->checklist->forProfile($profile),
            'statuses' => TeacherProfile::VERIFICATION_STATUSES,
        ]);
    }

    public function request(Request $request): RedirectResponse
    {
        $profile = $this->profileFor($request);

        if (! $this->canRequest($profile, $request->user())) {
            return back()->withErrors([
                'verification' => __('ui.teacher_verification.request_not_allowed'),
            ]);
        }

        if (! $this->checklist->hasRequiredProfileInformation($profile)) {
            return back()->withErrors([
                'verification' => __('ui.teacher_verification.complete_required_before_request'),
            ]);
        }

        $validated = $request->validate([
            'request_message' => ['nullable', 'string', 'max:1000'],
            'teaching_experience_summary' => ['nullable', 'string', 'max:1500'],
            'free_teaching_agreement' => ['accepted'],
            'no_payment_agreement' => ['accepted'],
            'accurate_information_agreement' => ['accepted'],
        ]);

        $this->verifications->request($profile, $request->user(), $validated, $request->ip());

        return back()->with('status', __('ui.teacher_verification.request_submitted'));
    }

    private function profileFor(Request $request): TeacherProfile
    {
        return TeacherProfile::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'preferred_teaching_mode' => TeacherProfile::MODE_ANY,
                'max_students_per_session' => 1,
                'default_session_duration_minutes' => 60,
                'meeting_tool' => TeacherProfile::TOOL_NOT_DECIDED,
                'is_active' => false,
                'is_accepting_requests' => false,
                'is_verified' => false,
                'verification_status' => TeacherProfile::VERIFICATION_NOT_REQUESTED,
                'show_badges' => true,
                'show_reviews' => true,
                'show_reputation_summary' => true,
                'show_completed_sessions_count' => true,
                'show_students_helped_count' => true,
                'show_teaching_hours' => true,
                'show_location' => true,
                'show_availability_summary' => true,
            ],
        );
    }

    private function canRequest(TeacherProfile $profile, User $user): bool
    {
        if (! $profile->is_active || $user->isRestricted()) {
            return false;
        }

        return ! in_array($profile->verification_status, [
            TeacherProfile::VERIFICATION_PENDING,
            TeacherProfile::VERIFICATION_APPROVED,
            TeacherProfile::VERIFICATION_REVOKED,
        ], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(object $verificationRequest): array
    {
        return [
            'id' => $verificationRequest->id,
            'status' => $verificationRequest->status,
            'request_message' => $verificationRequest->request_message,
            'teaching_experience_summary' => $verificationRequest->teaching_experience_summary,
            'free_teaching_agreement' => (bool) $verificationRequest->free_teaching_agreement,
            'no_payment_agreement' => (bool) $verificationRequest->no_payment_agreement,
            'accurate_information_agreement' => (bool) $verificationRequest->accurate_information_agreement,
            'rejection_reason' => $verificationRequest->rejection_reason,
            'public_note' => $verificationRequest->public_note,
            'created_at' => $verificationRequest->created_at?->toISOString(),
            'reviewed_at' => $verificationRequest->reviewed_at?->toISOString(),
        ];
    }
}
