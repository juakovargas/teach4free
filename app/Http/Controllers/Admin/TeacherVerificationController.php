<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\TeacherProfile;
use App\Models\TeacherReview;
use App\Models\TeacherVerificationRequest;
use App\Models\TeachingOffer;
use App\Services\TeacherReputationService;
use App\Services\TeacherVerificationChecklistService;
use App\Services\TeacherVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeacherVerificationController extends Controller
{
    public function __construct(
        private readonly TeacherVerificationChecklistService $checklist,
        private readonly TeacherVerificationService $verifications,
        private readonly TeacherReputationService $reputations,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', Rule::in(array_merge(['all'], TeacherProfile::VERIFICATION_STATUSES))],
        ]);
        $latestRequestIds = TeacherVerificationRequest::query()
            ->selectRaw('MAX(id)')
            ->groupBy('teacher_profile_id');

        $requests = TeacherVerificationRequest::query()
            ->whereIn('id', $latestRequestIds)
            ->with(['user:id,name,email,city,country_code,avatar_path,avatar_url,banned_at,blocked_at', 'teacherProfile'])
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query
                ->whereHas('user', fn ($query) => $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
            ->when(($filters['status'] ?? TeacherProfile::VERIFICATION_PENDING) !== 'all', fn ($query) => $query->where('status', $filters['status'] ?? TeacherProfile::VERIFICATION_PENDING))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $requests->getCollection()->transform(fn (TeacherVerificationRequest $verificationRequest): array => $this->indexPayload($verificationRequest));

        return Inertia::render('admin/teacher-verifications/index', [
            'requests' => $requests,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? TeacherProfile::VERIFICATION_PENDING,
            ],
            'statuses' => TeacherProfile::VERIFICATION_STATUSES,
            'summary' => [
                'pending' => TeacherProfile::query()->where('verification_status', TeacherProfile::VERIFICATION_PENDING)->count(),
                'approved' => TeacherProfile::query()->where('verification_status', TeacherProfile::VERIFICATION_APPROVED)->count(),
                'rejected' => TeacherProfile::query()->where('verification_status', TeacherProfile::VERIFICATION_REJECTED)->count(),
                'revoked' => TeacherProfile::query()->where('verification_status', TeacherProfile::VERIFICATION_REVOKED)->count(),
            ],
        ]);
    }

    public function show(TeacherVerificationRequest $teacherVerification): Response
    {
        $teacherVerification->load([
            'user:id,name,email,city,country_code,bio,avatar_path,avatar_url,banned_at,blocked_at',
            'user.userLanguages.language:id,code,name,native_name',
            'teacherProfile.verificationReviewer:id,name,email',
            'reviewer:id,name,email',
        ]);

        $teacher = $teacherVerification->user;
        $profile = $teacherVerification->teacherProfile;
        $reputation = $this->reputations->forTeacher($teacher);

        return Inertia::render('admin/teacher-verifications/show', [
            'request' => $this->detailPayload($teacherVerification),
            'teacher' => [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'email' => $teacher->email,
                'avatar' => $teacher->avatar,
                'initials' => $teacher->initials,
                'city' => $teacher->city,
                'country_code' => $teacher->country_code,
                'bio' => $teacher->bio,
                'is_restricted' => $teacher->isRestricted(),
                'banned_at' => $teacher->banned_at?->toISOString(),
                'blocked_at' => $teacher->blocked_at?->toISOString(),
                'public_profile_url' => $profile->is_active ? route('teachers.show', $teacher) : null,
                'languages' => $teacher->userLanguages
                    ->where('teaches', true)
                    ->map(fn ($userLanguage): array => [
                        'code' => $userLanguage->language?->code,
                        'name' => $userLanguage->language?->name,
                        'native_name' => $userLanguage->language?->native_name,
                    ])
                    ->values(),
            ],
            'profile' => [
                'headline' => $profile->headline,
                'teaching_bio' => $profile->teaching_bio,
                'experience_summary' => $profile->experience_summary,
                'public_intro' => $profile->public_intro,
                'banner' => $profile->banner,
                'is_active' => (bool) $profile->is_active,
                'is_accepting_requests' => (bool) $profile->is_accepting_requests,
                'is_verified' => (bool) $profile->is_verified,
                'verification_status' => $profile->verification_status,
                'verification_public_note' => $profile->verification_public_note,
                'verified_at' => $profile->verified_at?->toISOString(),
            ],
            'profileCompleteness' => $this->checklist->forProfile($profile),
            'offers' => $teacher->teachingOffers()
                ->publiclyVisible()
                ->with(['category:id,name,slug', 'subject:id,name,slug'])
                ->latest('published_at')
                ->limit(10)
                ->get()
                ->map(fn (TeachingOffer $offer): array => [
                    'id' => $offer->id,
                    'title' => $offer->title,
                    'slug' => $offer->slug,
                    'category' => $offer->category?->name,
                    'subject' => $offer->subject?->name,
                    'published_at' => $offer->published_at?->toISOString(),
                    'url' => route('offers.show', $offer),
                ]),
            'safety' => [
                'open_incidents_count' => $this->incidentCount($teacher->id, [Incident::STATUS_OPEN, Incident::STATUS_IN_REVIEW]),
                'resolved_incidents_count' => $this->incidentCount($teacher->id, [Incident::STATUS_RESOLVED, Incident::STATUS_DISMISSED]),
                'incidents_url' => route('admin.incidents.index', ['reported_user_id' => $teacher->id]),
                'latest_incidents' => Incident::query()
                    ->where('reported_user_id', $teacher->id)
                    ->latest()
                    ->limit(6)
                    ->get(['id', 'subject', 'status', 'priority', 'created_at'])
                    ->map(fn (Incident $incident): array => [
                        'id' => $incident->id,
                        'subject' => $incident->subject,
                        'status' => $incident->status,
                        'priority' => $incident->priority,
                        'created_at' => $incident->created_at?->toISOString(),
                        'url' => route('admin.incidents.show', $incident),
                    ]),
            ],
            'reputation' => [
                'average_rating' => $reputation['average_rating'],
                'published_review_count' => $reputation['published_review_count'],
                'completed_sessions_count' => $reputation['completed_sessions_count'],
                'students_helped_count' => $reputation['students_helped_count'],
                'teaching_hours' => $reputation['teaching_hours'],
                'reliability_label' => $reputation['reliability_label'],
            ],
            'reviews' => [
                'reported_count' => TeacherReview::query()
                    ->where('teacher_user_id', $teacher->id)
                    ->where('reported_count', '>', 0)
                    ->count(),
            ],
            'history' => $profile->verificationRequests()
                ->with('reviewer:id,name,email')
                ->latest()
                ->get()
                ->map(fn (TeacherVerificationRequest $verificationRequest): array => $this->detailPayload($verificationRequest))
                ->values(),
            'statuses' => TeacherProfile::VERIFICATION_STATUSES,
        ]);
    }

    public function approve(Request $request, TeacherVerificationRequest $teacherVerification): RedirectResponse
    {
        $validated = $request->validate([
            'public_note' => ['nullable', 'string', 'max:1000'],
            'admin_notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $this->verifications->approve($teacherVerification, $request->user(), $validated, $request->ip());

        return back()->with('status', __('ui.admin_teacher_verifications.approved'));
    }

    public function reject(Request $request, TeacherVerificationRequest $teacherVerification): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
            'admin_notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $this->verifications->reject($teacherVerification, $request->user(), $validated, $request->ip());

        return back()->with('status', __('ui.admin_teacher_verifications.rejected'));
    }

    public function revoke(Request $request, TeacherVerificationRequest $teacherVerification): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:2000'],
            'public_note' => ['nullable', 'string', 'max:1000'],
            'admin_notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $revocation = $this->verifications->revoke($teacherVerification, $request->user(), $validated, $request->ip());

        return redirect()
            ->route('admin.teacher-verifications.show', $revocation)
            ->with('status', __('ui.admin_teacher_verifications.revoked'));
    }

    /**
     * @return array<string, mixed>
     */
    private function indexPayload(TeacherVerificationRequest $verificationRequest): array
    {
        $teacher = $verificationRequest->user;
        $profile = $verificationRequest->teacherProfile;
        $checklist = $this->checklist->forProfile($profile);
        $reputation = $this->reputations->forTeacher($teacher);

        return [
            'id' => $verificationRequest->id,
            'status' => $verificationRequest->status,
            'created_at' => $verificationRequest->created_at?->toISOString(),
            'reviewed_at' => $verificationRequest->reviewed_at?->toISOString(),
            'teacher' => [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'email' => $teacher->email,
                'avatar' => $teacher->avatar,
                'initials' => $teacher->initials,
                'city' => $teacher->city,
                'country_code' => $teacher->country_code,
                'is_restricted' => $teacher->isRestricted(),
            ],
            'profile' => [
                'headline' => $profile->headline,
                'is_active' => (bool) $profile->is_active,
                'is_verified' => (bool) $profile->is_verified,
                'verification_status' => $profile->verification_status,
            ],
            'profile_completeness' => [
                'required_passed_count' => $checklist['required_passed_count'],
                'required_total_count' => $checklist['required_total_count'],
                'required_complete' => $checklist['required_complete'],
            ],
            'active_offers_count' => $checklist['active_public_offers_count'],
            'open_incidents_count' => $checklist['open_incidents_count'],
            'review_count' => $reputation['published_review_count'],
            'average_rating' => $reputation['average_rating'],
            'url' => route('admin.teacher-verifications.show', $verificationRequest),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detailPayload(TeacherVerificationRequest $verificationRequest): array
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
            'admin_notes' => $verificationRequest->admin_notes,
            'public_note' => $verificationRequest->public_note,
            'created_at' => $verificationRequest->created_at?->toISOString(),
            'reviewed_at' => $verificationRequest->reviewed_at?->toISOString(),
            'reviewer' => $verificationRequest->reviewer ? [
                'name' => $verificationRequest->reviewer->name,
                'email' => $verificationRequest->reviewer->email,
            ] : null,
        ];
    }

    /**
     * @param  array<int, string>  $statuses
     */
    private function incidentCount(int $teacherUserId, array $statuses): int
    {
        return Incident::query()
            ->where('reported_user_id', $teacherUserId)
            ->whereIn('status', $statuses)
            ->count();
    }
}
