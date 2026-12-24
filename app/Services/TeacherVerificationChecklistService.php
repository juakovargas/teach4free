<?php

namespace App\Services;

use App\Models\ClassSession;
use App\Models\Incident;
use App\Models\TeacherProfile;
use App\Models\TeacherReview;

class TeacherVerificationChecklistService
{
    /**
     * @return array{
     *     required: array<int, array{key: string, passed: bool}>,
     *     recommended: array<int, array{key: string, passed: bool}>,
     *     required_complete: bool,
     *     required_passed_count: int,
     *     required_total_count: int,
     *     recommended_passed_count: int,
     *     recommended_total_count: int,
     *     active_public_offers_count: int,
     *     public_reviews_count: int,
     *     completed_sessions_count: int,
     *     open_incidents_count: int,
     *     urgent_open_incidents_count: int
     * }
     */
    public function forProfile(TeacherProfile $profile): array
    {
        $profile->loadMissing('user');
        $user = $profile->user;

        $teachableLanguagesCount = $user->userLanguages()
            ->where('teaches', true)
            ->count();
        $activePublicOffersCount = $user->teachingOffers()
            ->publiclyVisible()
            ->count();
        $publicReviewsCount = TeacherReview::query()
            ->publiclyVisible()
            ->where('teacher_user_id', $user->id)
            ->count();
        $completedSessionsCount = ClassSession::query()
            ->where('teacher_user_id', $user->id)
            ->where('status', ClassSession::STATUS_COMPLETED)
            ->count();
        $openIncidentsCount = Incident::query()
            ->where('reported_user_id', $user->id)
            ->whereIn('status', [Incident::STATUS_OPEN, Incident::STATUS_IN_REVIEW])
            ->count();
        $urgentOpenIncidentsCount = Incident::query()
            ->where('reported_user_id', $user->id)
            ->whereIn('status', [Incident::STATUS_OPEN, Incident::STATUS_IN_REVIEW])
            ->where('priority', Incident::PRIORITY_URGENT)
            ->count();

        $required = [
            ['key' => 'active_teacher_profile', 'passed' => (bool) $profile->is_active],
            ['key' => 'headline', 'passed' => filled($profile->headline)],
            ['key' => 'teaching_bio', 'passed' => filled($profile->teaching_bio)],
            ['key' => 'teachable_language', 'passed' => $teachableLanguagesCount > 0],
            ['key' => 'account_not_restricted', 'passed' => ! $user->isRestricted()],
        ];
        $recommended = [
            ['key' => 'avatar', 'passed' => filled($user->avatar)],
            ['key' => 'banner', 'passed' => filled($profile->banner_path)],
            ['key' => 'active_public_offer', 'passed' => $activePublicOffersCount > 0],
            ['key' => 'completed_sessions_or_reviews', 'passed' => $completedSessionsCount > 0 || $publicReviewsCount > 0],
            ['key' => 'no_urgent_open_incidents', 'passed' => $urgentOpenIncidentsCount === 0],
        ];

        $requiredPassedCount = collect($required)->where('passed', true)->count();
        $recommendedPassedCount = collect($recommended)->where('passed', true)->count();

        return [
            'required' => $required,
            'recommended' => $recommended,
            'required_complete' => $requiredPassedCount === count($required),
            'required_passed_count' => $requiredPassedCount,
            'required_total_count' => count($required),
            'recommended_passed_count' => $recommendedPassedCount,
            'recommended_total_count' => count($recommended),
            'active_public_offers_count' => $activePublicOffersCount,
            'public_reviews_count' => $publicReviewsCount,
            'completed_sessions_count' => $completedSessionsCount,
            'open_incidents_count' => $openIncidentsCount,
            'urgent_open_incidents_count' => $urgentOpenIncidentsCount,
        ];
    }

    public function hasRequiredProfileInformation(TeacherProfile $profile): bool
    {
        return $this->forProfile($profile)['required_complete'];
    }
}
