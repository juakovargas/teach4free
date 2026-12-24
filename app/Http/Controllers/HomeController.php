<?php

namespace App\Http\Controllers;

use App\Models\ClassSession;
use App\Models\Language;
use App\Models\PlatformSetting;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\TeachingOffer;
use App\Models\User;
use App\Services\OpenSessionDiscoveryService;
use App\Services\SeoService;
use App\Services\TeacherReputationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class HomeController extends Controller
{
    public function __construct(
        private readonly TeacherReputationService $reputations,
        private readonly SeoService $seo,
        private readonly OpenSessionDiscoveryService $openSessions,
    ) {}

    public function __invoke(Request $request): Response
    {
        $locale = app()->getLocale();
        $currentLanguage = Language::query()
            ->where('code', $locale)
            ->first(['id', 'code', 'name', 'native_name'])
            ?? Language::query()->where('code', 'en')->first(['id', 'code', 'name', 'native_name']);

        $featuredOffers = $this->featuredOffers($locale);
        $openOffers = $this->openPublicOffers($locale);
        $allowOpenSessions = PlatformSetting::current()->allow_open_public_sessions;
        $upcomingOpenSessions = $this->openSessions->upcoming([], $request->user(), 6);
        $openSessionsCount = $allowOpenSessions
            ? ClassSession::query()
                ->where('status', ClassSession::STATUS_SCHEDULED)
                ->where('starts_at', '>=', now())
                ->whereHas('offer', fn ($query) => $query
                    ->publiclyVisible()
                    ->where('session_type', TeachingOffer::SESSION_OPEN_PUBLIC))
                ->count()
            : 0;
        $featuredTeachers = $this->featuredTeachers();

        return Inertia::render('welcome', [
            'canRegister' => Features::enabled(Features::registration()),
            'currentLanguage' => $currentLanguage,
            'featuredTeachers' => $featuredTeachers,
            'featuredOffers' => $featuredOffers,
            'openOffers' => $openOffers,
            'openSessions' => $upcomingOpenSessions,
            'stats' => [
                'teachers' => TeacherProfile::query()->where('is_active', true)->count(),
                'students' => StudentProfile::query()->where('is_active', true)->count(),
                'offers' => TeachingOffer::query()->publiclyVisible()->count(),
                'languages' => Language::query()->where('is_active', true)->count(),
                'countries' => User::query()->whereNotNull('country_code')->distinct('country_code')->count('country_code'),
                'open_sessions' => $openSessionsCount,
            ],
            'languageOfferUrl' => route('offers.index', ['language' => $locale]),
            'allOffersUrl' => route('offers.index'),
            'startTeachingUrl' => $request->user()
                ? route('profile.teacher.edit')
                : route('register'),
            'seo' => $this->seo->metadata([
                'title' => __('ui.seo.home.title'),
                'description' => __('ui.seo.home.description'),
                'canonicalUrl' => route('home'),
                'ogType' => 'website',
                'structuredData' => [
                    $this->seo->organizationSchema(),
                    $this->seo->websiteSchema(),
                ],
            ]),
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function featuredOffers(string $locale)
    {
        $matchingOffers = TeachingOffer::query()
            ->publiclyVisible()
            ->with([
                'user:id,name,avatar_path,avatar_url,city,country_code,is_public,banned_at,blocked_at',
                'user.teacherProfile:id,user_id,is_active,is_verified,show_badges,show_reviews,show_reputation_summary,show_completed_sessions_count,show_students_helped_count,show_teaching_hours,show_location',
                'user.userBadges' => fn ($query) => $query
                    ->publiclyVisible()
                    ->with('badge')
                    ->orderByDesc('is_featured')
                    ->orderBy('featured_sort_order'),
                'category:id,name,slug,color',
                'subject:id,name,slug',
                'languages:id,code,name,native_name',
            ])
            ->whereHas('languages', fn ($query) => $query->where('code', $locale))
            ->latest('published_at')
            ->limit(6)
            ->get();

        if ($matchingOffers->count() < 6) {
            $fallbackOffers = TeachingOffer::query()
                ->publiclyVisible()
                ->with([
                    'user:id,name,avatar_path,avatar_url,city,country_code,is_public,banned_at,blocked_at',
                    'user.teacherProfile:id,user_id,is_active,is_verified,show_badges,show_reviews,show_reputation_summary,show_completed_sessions_count,show_students_helped_count,show_teaching_hours,show_location',
                    'user.userBadges' => fn ($query) => $query
                        ->publiclyVisible()
                        ->with('badge')
                        ->orderByDesc('is_featured')
                        ->orderBy('featured_sort_order'),
                    'category:id,name,slug,color',
                    'subject:id,name,slug',
                    'languages:id,code,name,native_name',
                ])
                ->whereNotIn('id', $matchingOffers->pluck('id'))
                ->latest('published_at')
                ->limit(6 - $matchingOffers->count())
                ->get();

            $matchingOffers = $matchingOffers->merge($fallbackOffers);
        }

        $reputationSummaries = $this->reputations->forTeachers($matchingOffers->pluck('user')->filter()->unique('id'));

        return $matchingOffers
            ->map(fn (TeachingOffer $offer): array => $this->offerPayload(
                $offer,
                $reputationSummaries[$offer->user_id] ?? null,
            ))
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function openPublicOffers(string $locale)
    {
        $openOffers = TeachingOffer::query()
            ->publiclyVisible()
            ->with([
                'user:id,name,avatar_path,avatar_url,city,country_code,is_public,banned_at,blocked_at',
                'user.teacherProfile:id,user_id,is_active,is_verified,show_badges,show_reviews,show_reputation_summary,show_completed_sessions_count,show_students_helped_count,show_teaching_hours,show_location',
                'user.userBadges' => fn ($query) => $query
                    ->publiclyVisible()
                    ->with('badge')
                    ->orderByDesc('is_featured')
                    ->orderBy('featured_sort_order'),
                'category:id,name,slug,color',
                'subject:id,name,slug',
                'languages:id,code,name,native_name',
            ])
            ->where('session_type', TeachingOffer::SESSION_OPEN_PUBLIC)
            ->whereHas('languages', fn ($query) => $query->where('code', $locale))
            ->latest('published_at')
            ->limit(3)
            ->get();

        if ($openOffers->count() < 3) {
            $fallbackOffers = TeachingOffer::query()
                ->publiclyVisible()
                ->with([
                    'user:id,name,avatar_path,avatar_url,city,country_code,is_public,banned_at,blocked_at',
                    'user.teacherProfile:id,user_id,is_active,is_verified,show_badges,show_reviews,show_reputation_summary,show_completed_sessions_count,show_students_helped_count,show_teaching_hours,show_location',
                    'user.userBadges' => fn ($query) => $query
                        ->publiclyVisible()
                        ->with('badge')
                        ->orderByDesc('is_featured')
                        ->orderBy('featured_sort_order'),
                    'category:id,name,slug,color',
                    'subject:id,name,slug',
                    'languages:id,code,name,native_name',
                ])
                ->where('session_type', TeachingOffer::SESSION_OPEN_PUBLIC)
                ->whereNotIn('id', $openOffers->pluck('id'))
                ->latest('published_at')
                ->limit(3 - $openOffers->count())
                ->get();

            $openOffers = $openOffers->merge($fallbackOffers);
        }

        $reputationSummaries = $this->reputations->forTeachers($openOffers->pluck('user')->filter()->unique('id'));

        return $openOffers
            ->map(fn (TeachingOffer $offer): array => $this->offerPayload(
                $offer,
                $reputationSummaries[$offer->user_id] ?? null,
            ))
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function featuredTeachers()
    {
        $teachers = User::query()
            ->publicTeacher()
            ->with([
                'teacherProfile:id,user_id,headline,teaching_bio,is_verified,is_accepting_requests,show_badges,show_reviews,show_reputation_summary,show_completed_sessions_count,show_students_helped_count,show_teaching_hours,show_location',
                'userBadges' => fn ($query) => $query
                    ->publiclyVisible()
                    ->with('badge')
                    ->orderByDesc('is_featured')
                    ->orderBy('featured_sort_order'),
                'userLanguages' => fn ($query) => $query
                    ->where('teaches', true)
                    ->with('language:id,code,name,native_name'),
                'teachingOffers' => fn ($query) => $query
                    ->publiclyVisible()
                    ->with(['category:id,name,slug,color', 'subject:id,name,slug'])
                    ->latest('published_at'),
            ])
            ->withCount(['teachingOffers as active_offers_count' => fn ($query) => $query->publiclyVisible()])
            ->orderByDesc('active_offers_count')
            ->limit(6)
            ->get();
        $reputationSummaries = $this->reputations->forTeachers($teachers);

        return $teachers->map(function (User $teacher) use ($reputationSummaries): array {
            /** @var Collection<int, TeachingOffer> $offers */
            $offers = $teacher->teachingOffers;
            $reputation = $reputationSummaries[$teacher->id] ?? $this->reputations->forTeacher($teacher);

            return [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'avatar' => $teacher->avatar,
                'initials' => $teacher->initials,
                'headline' => $teacher->teacherProfile?->headline,
                'city' => $teacher->teacherProfile?->show_location ? $teacher->city : null,
                'country_code' => $teacher->teacherProfile?->show_location ? $teacher->country_code : null,
                'is_verified' => (bool) $teacher->teacherProfile?->is_verified,
                'active_offers_count' => (int) $teacher->active_offers_count,
                'rating_summary' => $this->publicRatingSummary($teacher->teacherProfile, $reputation),
                'reputation_summary' => $this->publicReputationSummary($teacher->teacherProfile, $reputation),
                'featured_badges' => $this->badgePayloads($teacher, 3),
                'visible_badges_count' => $teacher->teacherProfile?->show_badges ? $teacher->userBadges->count() : 0,
                'teaching_bio_excerpt' => str($teacher->teacherProfile?->teaching_bio ?? '')->limit(180)->toString(),
                'languages' => $teacher->userLanguages
                    ->map(fn ($userLanguage): array => [
                        'code' => $userLanguage->language->code,
                        'name' => $userLanguage->language->name,
                        'native_name' => $userLanguage->language->native_name,
                    ])
                    ->take(4)
                    ->values(),
                'categories' => $offers
                    ->pluck('category')
                    ->filter()
                    ->unique('id')
                    ->take(3)
                    ->map(fn ($category): array => [
                        'name' => $category->name,
                        'slug' => $category->slug,
                        'color' => $category->color,
                    ])
                    ->values(),
                'subjects' => $offers
                    ->pluck('subject')
                    ->filter()
                    ->unique('id')
                    ->take(3)
                    ->map(fn ($subject): array => [
                        'name' => $subject->name,
                        'slug' => $subject->slug,
                    ])
                    ->values(),
                'profile_url' => route('teachers.show', $teacher),
                'offers_url' => route('offers.index', ['teacher' => $teacher->id]),
            ];
        })->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function offerPayload(TeachingOffer $offer, ?array $reputation = null): array
    {
        $reputation ??= $this->reputations->forTeacher($offer->user);

        return [
            'id' => $offer->id,
            'slug' => $offer->slug,
            'title' => $offer->title,
            'summary' => $offer->summary,
            'level' => $offer->level,
            'teaching_mode' => $offer->teaching_mode,
            'session_type' => $offer->session_type,
            'duration_minutes' => $offer->duration_minutes,
            'availability_summary' => $offer->availability_summary,
            'teacher' => [
                'id' => $offer->user->id,
                'name' => $offer->user->name,
                'avatar' => $offer->user->avatar,
                'city' => $offer->user->teacherProfile?->show_location ? $offer->user->city : null,
                'country_code' => $offer->user->teacherProfile?->show_location ? $offer->user->country_code : null,
                'profile_url' => $offer->user->isPublicTeacher() ? route('teachers.show', $offer->user) : null,
                'is_verified' => (bool) $offer->user->teacherProfile?->is_verified,
                'rating_summary' => $this->publicRatingSummary($offer->user->teacherProfile, $reputation),
                'reputation_summary' => $this->publicReputationSummary($offer->user->teacherProfile, $reputation),
                'featured_badges' => $this->badgePayloads($offer->user, 2),
                'visible_badges_count' => $offer->user->teacherProfile?->show_badges ? $offer->user->userBadges->count() : 0,
            ],
            'category' => $offer->category,
            'subject' => $offer->subject,
            'languages' => $offer->languages,
            'url' => route('offers.show', $offer),
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function badgePayloads(User $teacher, int $limit)
    {
        if (! $teacher->teacherProfile?->show_badges) {
            return collect();
        }

        $badges = $teacher->relationLoaded('userBadges')
            ? $teacher->userBadges
            : $teacher->userBadges()
                ->publiclyVisible()
                ->with('badge')
                ->orderByDesc('is_featured')
                ->orderBy('featured_sort_order')
                ->latest('awarded_at')
                ->get();

        return $badges
            ->where('is_featured', true)
            ->take($limit)
            ->map(fn ($badge): array => $badge->publicPayload())
            ->values();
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

        if (! $profile->show_completed_sessions_count) {
            $summary['completed_sessions_count'] = 0;
        }

        if (! $profile->show_students_helped_count) {
            $summary['students_helped_count'] = 0;
        }

        if (! $profile->show_teaching_hours) {
            $summary['teaching_hours'] = 0;
        }

        return $summary;
    }
}
