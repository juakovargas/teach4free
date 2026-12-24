<?php

namespace App\Services;

use App\Models\ClassSession;
use App\Models\ClassSessionAttendee;
use App\Models\PlatformSetting;
use App\Models\TeacherProfile;
use App\Models\TeachingOffer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OpenSessionDiscoveryService
{
    public function __construct(private readonly TeacherReputationService $reputations) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function upcoming(array $filters = [], ?User $viewer = null, int $limit = 80): Collection
    {
        if (! PlatformSetting::current()->allow_open_public_sessions) {
            return collect();
        }

        $sessions = $this->baseQuery()
            ->when($filters['search'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('class_sessions.title', 'like', "%{$search}%")
                        ->orWhere('class_sessions.description', 'like', "%{$search}%")
                        ->orWhereHas('offer', fn (Builder $query) => $query->where('title', 'like', "%{$search}%"))
                        ->orWhereHas('teacher', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('offer.category', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('offer.subject', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['language'] ?? null, fn (Builder $query, string $language) => $query
                ->whereHas('offer.languages', fn (Builder $query) => $query->where('code', $language)))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query
                ->whereHas('offer.category', fn (Builder $query) => $query->where('slug', $category)))
            ->when($filters['subject'] ?? null, fn (Builder $query, string $subject) => $query
                ->whereHas('offer.subject', fn (Builder $query) => $query->where('slug', $subject)))
            ->when($filters['level'] ?? null, fn (Builder $query, string $level) => $query
                ->whereHas('offer', fn (Builder $query) => $query->where('level', $level)))
            ->when($filters['mode'] ?? null, fn (Builder $query, string $mode) => $query
                ->whereHas('offer', fn (Builder $query) => $query->where('teaching_mode', $mode)))
            ->when(($filters['date_range'] ?? 'all') !== 'all', fn (Builder $query) => $this->applyDateRange($query, (string) $filters['date_range']))
            ->orderBy('starts_at')
            ->limit($limit)
            ->get();

        $teachers = $sessions
            ->pluck('teacher')
            ->filter()
            ->unique('id')
            ->values();
        $reputationSummaries = $this->reputations->forTeachers($teachers);

        $payloads = $sessions
            ->map(fn (ClassSession $session): array => $this->payload(
                $session,
                $viewer,
                $reputationSummaries[$session->teacher_user_id] ?? null,
            ));

        return match ($filters['sort'] ?? 'soonest') {
            'highest_rated' => $payloads
                ->sortByDesc(fn (array $session): float => (float) ($session['teacher']['rating_summary']['average'] ?? -1))
                ->values(),
            'newest_teacher' => $payloads
                ->sortByDesc(fn (array $session): string => (string) ($session['teacher']['activated_at'] ?? ''))
                ->values(),
            default => $payloads->values(),
        };
    }

    public function isPubliclyJoinable(ClassSession $session): bool
    {
        if (! PlatformSetting::current()->allow_open_public_sessions) {
            return false;
        }

        $session->loadMissing(['offer.teacherProfile', 'teacher.teacherProfile']);

        return $session->status === ClassSession::STATUS_SCHEDULED
            && $session->starts_at?->isFuture()
            && $session->offer?->session_type === TeachingOffer::SESSION_OPEN_PUBLIC
            && (bool) $session->offer?->is_accepting_applications
            && (bool) $session->offer?->is_public
            && (bool) $session->offer?->is_active
            && $session->offer?->published_at !== null
            && (bool) $session->teacher?->teacherProfile?->is_active
            && ! $session->teacher?->isRestricted();
    }

    /**
     * @return Builder<ClassSession>
     */
    public function baseQuery(): Builder
    {
        return ClassSession::query()
            ->where('status', ClassSession::STATUS_SCHEDULED)
            ->where('starts_at', '>=', Carbon::now())
            ->whereHas('offer', fn (Builder $query) => $query
                ->publiclyVisible()
                ->where('is_accepting_applications', true)
                ->where('session_type', TeachingOffer::SESSION_OPEN_PUBLIC)
                ->whereHas('teacherProfile', fn (Builder $query) => $query->where('is_active', true)))
            ->whereHas('teacher', fn (Builder $query) => $query
                ->whereNull('banned_at')
                ->whereNull('blocked_at')
                ->whereHas('teacherProfile', fn (Builder $query) => $query->where('is_active', true)))
            ->with([
                'offer:id,user_id,teacher_profile_id,teaching_category_id,teaching_subject_id,title,slug,summary,level,teaching_mode,session_type,duration_minutes,meeting_tool,timezone,is_accepting_applications,allow_waiting_list,waiting_list_limit',
                'offer.category:id,name,slug,color',
                'offer.subject:id,name,slug',
                'offer.languages:id,code,name,native_name',
                'teacher:id,name,avatar_path,avatar_url,city,country_code,is_public,banned_at,blocked_at',
                'teacher.teacherProfile:id,user_id,is_active,is_verified,activated_at,show_badges,show_reviews,show_reputation_summary,show_completed_sessions_count,show_students_helped_count,show_teaching_hours,show_location',
                'teacher.userBadges' => fn ($query) => $query
                    ->publiclyVisible()
                    ->with('badge')
                    ->orderByDesc('is_featured')
                    ->orderBy('featured_sort_order'),
                'attendees:id,class_session_id,user_id,status,joined_at,cancelled_at',
            ])
            ->withCount([
                'attendees as enrolled_attendees_count' => fn (Builder $query) => $query
                    ->where('status', ClassSessionAttendee::STATUS_ENROLLED),
            ]);
    }

    /**
     * @param  array<string, mixed>|null  $reputation
     * @return array<string, mixed>
     */
    public function payload(ClassSession $session, ?User $viewer = null, ?array $reputation = null): array
    {
        $session->loadMissing([
            'offer.category',
            'offer.subject',
            'offer.languages',
            'teacher.teacherProfile',
            'teacher.userBadges.badge',
            'attendees',
        ]);

        $teacher = $session->teacher;
        $profile = $teacher?->teacherProfile;
        $reputation ??= $teacher ? $this->reputations->forTeacher($teacher) : [];
        $viewerAttendance = $viewer
            ? $session->attendees->firstWhere('user_id', $viewer->id)
            : null;
        $isEnrolled = $viewerAttendance?->status === ClassSessionAttendee::STATUS_ENROLLED;
        $isOwnSession = $viewer && (int) $session->teacher_user_id === (int) $viewer->id;
        $availableSeats = max(0, (int) $session->capacity - (int) $session->enrolled_attendees_count);
        $canViewMeetingUrl = $viewer
            && $session->meeting_url
            && ($viewer->isAdmin() || $isOwnSession || $isEnrolled);
        $languages = $session->offer?->languages ?? collect();

        return [
            'id' => $session->id,
            'title' => $session->title,
            'description' => $session->description,
            'starts_at' => $session->starts_at?->toISOString(),
            'ends_at' => $session->ends_at?->toISOString(),
            'timezone' => $session->timezone,
            'duration_minutes' => $session->starts_at && $session->ends_at
                ? (int) $session->starts_at->diffInMinutes($session->ends_at)
                : $session->offer?->duration_minutes,
            'capacity' => $session->capacity,
            'enrolled_attendees_count' => (int) $session->enrolled_attendees_count,
            'available_seats' => $availableSeats,
            'is_full' => $availableSeats <= 0,
            'meeting_tool' => $session->meeting_tool,
            'meeting_url' => $canViewMeetingUrl ? $session->meeting_url : null,
            'meeting_url_visible' => (bool) $canViewMeetingUrl,
            'attendee_status' => $viewerAttendance?->status,
            'is_enrolled' => $isEnrolled,
            'is_own_session' => (bool) $isOwnSession,
            'can_join' => $viewer !== null && ! $isOwnSession && ! $isEnrolled && $availableSeats > 0,
            'can_leave' => $viewer !== null && $isEnrolled && $session->starts_at?->isFuture(),
            'teacher' => [
                'id' => $teacher?->id,
                'name' => $teacher?->name,
                'avatar' => $teacher?->avatar,
                'initials' => $teacher?->initials,
                'city' => $profile?->show_location ? $teacher?->city : null,
                'country_code' => $profile?->show_location ? $teacher?->country_code : null,
                'profile_url' => $teacher?->isPublicTeacher() ? route('teachers.show', $teacher) : null,
                'is_verified' => (bool) $profile?->is_verified,
                'activated_at' => $profile?->activated_at?->toISOString(),
                'rating_summary' => $this->publicRatingSummary($profile, $reputation),
                'reputation_summary' => $this->publicReputationSummary($profile, $reputation),
            ],
            'offer' => [
                'id' => $session->offer?->id,
                'title' => $session->offer?->title,
                'slug' => $session->offer?->slug,
                'summary' => $session->offer?->summary,
                'url' => $session->offer ? route('offers.show', $session->offer) : null,
                'level' => $session->offer?->level,
                'teaching_mode' => $session->offer?->teaching_mode,
                'session_type' => $session->offer?->session_type,
                'category' => $session->offer?->category,
                'subject' => $session->offer?->subject,
                'languages' => $languages
                    ->map(fn ($language): array => [
                        'code' => $language->code,
                        'name' => $language->name,
                        'native_name' => $language->native_name,
                    ])
                    ->values(),
            ],
        ];
    }

    private function applyDateRange(Builder $query, string $range): void
    {
        match ($range) {
            'today' => $query->whereBetween('starts_at', [now(), now()->endOfDay()]),
            'week' => $query->whereBetween('starts_at', [now(), now()->endOfWeek()]),
            'month' => $query->whereBetween('starts_at', [now(), now()->endOfMonth()]),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $reputation
     * @return array<string, mixed>|null
     */
    private function publicRatingSummary(?TeacherProfile $profile, array $reputation): ?array
    {
        if (! $profile?->show_reviews || ! $profile?->show_reputation_summary) {
            return null;
        }

        return [
            'average' => $reputation['average_rating'] ?? null,
            'count' => $reputation['published_review_count'] ?? 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $reputation
     * @return array<string, mixed>|null
     */
    private function publicReputationSummary(?TeacherProfile $profile, array $reputation): ?array
    {
        if (! $profile?->show_reputation_summary) {
            return null;
        }

        $summary = $reputation;

        if (! $profile->show_reviews) {
            $summary['average_rating'] = null;
            $summary['published_review_count'] = 0;
        }

        foreach ([
            'show_completed_sessions_count' => 'completed_sessions_count',
            'show_students_helped_count' => 'students_helped_count',
            'show_teaching_hours' => 'teaching_hours',
        ] as $flag => $key) {
            if (! $profile->{$flag}) {
                $summary[$key] = 0;
            }
        }

        return $summary;
    }
}
