<?php

use App\Http\Controllers\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Admin\BadgeController as AdminBadgeController;
use App\Http\Controllers\Admin\CalendarOverviewController as AdminCalendarOverviewController;
use App\Http\Controllers\Admin\CategoryProposalController as AdminCategoryProposalController;
use App\Http\Controllers\Admin\ConversationController as AdminConversationController;
use App\Http\Controllers\Admin\ConversationReportController as AdminConversationReportController;
use App\Http\Controllers\Admin\CookieSettingsController as AdminCookieSettingsController;
use App\Http\Controllers\Admin\ImpersonationController as AdminImpersonationController;
use App\Http\Controllers\Admin\IncidentController as AdminIncidentController;
use App\Http\Controllers\Admin\LanguageController as AdminLanguageController;
use App\Http\Controllers\Admin\PlaceholderController as AdminPlaceholderController;
use App\Http\Controllers\Admin\PlatformSettingsController as AdminPlatformSettingsController;
use App\Http\Controllers\Admin\ReputationController as AdminReputationController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\ReviewReportController as AdminReviewReportController;
use App\Http\Controllers\Admin\SessionController as AdminSessionController;
use App\Http\Controllers\Admin\StudentController as AdminStudentController;
use App\Http\Controllers\Admin\SubjectProposalController as AdminSubjectProposalController;
use App\Http\Controllers\Admin\TeacherController as AdminTeacherController;
use App\Http\Controllers\Admin\TeacherVerificationController as AdminTeacherVerificationController;
use App\Http\Controllers\Admin\TeachingCategoryController as AdminTeachingCategoryController;
use App\Http\Controllers\Admin\TeachingOfferApplicationController as AdminTeachingOfferApplicationController;
use App\Http\Controllers\Admin\TeachingOfferController as AdminTeachingOfferController;
use App\Http\Controllers\Admin\TeachingSubjectController as AdminTeachingSubjectController;
use App\Http\Controllers\Admin\UserBadgeController as AdminUserBadgeController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\WorldMapController as AdminWorldMapController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\ContentPageController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MyReportController;
use App\Http\Controllers\MySessionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\OpenSessionController;
use App\Http\Controllers\ProfilePreferencesController;
use App\Http\Controllers\PublicOfferController;
use App\Http\Controllers\PublicTeacherController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewReportController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StudentApplicationController;
use App\Http\Controllers\StudentProfileController;
use App\Http\Controllers\SupportReportController;
use App\Http\Controllers\TeacherApplicationController;
use App\Http\Controllers\TeacherApplicationSessionController;
use App\Http\Controllers\TeacherAvailabilityController;
use App\Http\Controllers\TeacherBadgeController;
use App\Http\Controllers\TeacherOfferController;
use App\Http\Controllers\TeacherProfileController;
use App\Http\Controllers\TeacherProposalController;
use App\Http\Controllers\TeacherReviewController;
use App\Http\Controllers\TeacherSessionController;
use App\Http\Controllers\TeacherVerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsController::class)->name('robots');

Route::get('/about', [ContentPageController::class, 'about'])->name('about');
Route::get('/terms', [ContentPageController::class, 'terms'])->name('terms');
Route::get('/privacy', [ContentPageController::class, 'privacy'])->name('privacy');
Route::get('/cookie-policy', [ContentPageController::class, 'cookiePolicy'])->name('cookie-policy');
Route::get('/community-guidelines', [ContentPageController::class, 'communityGuidelines'])->name('community-guidelines');
Route::get('/teacher-guidelines', [ContentPageController::class, 'teacherGuidelines'])->name('teacher-guidelines');
Route::get('/free-learning-rules', [ContentPageController::class, 'freeLearningRules'])->name('free-learning-rules');

Route::get('/teachers', [PublicTeacherController::class, 'index'])->name('teachers.index');
Route::get('/teachers/{user}', [PublicTeacherController::class, 'show'])->name('teachers.show');
Route::get('/offers', [PublicOfferController::class, 'index'])->name('offers.index');
Route::get('/offers/{offer}', [PublicOfferController::class, 'show'])->name('offers.show');
Route::get('/open-sessions', [OpenSessionController::class, 'index'])->name('open-sessions.index');
Route::get('/support/report', [SupportReportController::class, 'create'])->name('support.report.create');
Route::post('/support/report', [SupportReportController::class, 'store'])->middleware('throttle:reports')->name('support.report.store');

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->middleware('throttle:auth-social')->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:auth-social')->name('auth.google.callback');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('offers/{offer}/apply', [StudentApplicationController::class, 'store'])->middleware('throttle:applications')->name('offers.apply');
    Route::post('open-sessions/{session}/join', [OpenSessionController::class, 'join'])->middleware('throttle:open-session-actions')->name('open-sessions.join');
    Route::delete('open-sessions/{session}/leave', [OpenSessionController::class, 'leave'])->middleware('throttle:open-session-actions')->name('open-sessions.leave');

    Route::get('my-applications', [StudentApplicationController::class, 'index'])->name('my-applications.index');
    Route::patch('my-applications/{application}/cancel', [StudentApplicationController::class, 'cancel'])->name('my-applications.cancel');
    Route::get('my-sessions', [MySessionController::class, 'index'])->name('my-sessions.index');
    Route::patch('my-sessions/{session}/cancel', [MySessionController::class, 'cancel'])->name('my-sessions.cancel');
    Route::get('my-sessions/{session}/review', [ReviewController::class, 'create'])->name('my-sessions.review.create');
    Route::post('my-sessions/{session}/review', [ReviewController::class, 'store'])->middleware('throttle:reviews')->name('my-sessions.review.store');
    Route::get('my-reports', [MyReportController::class, 'index'])->name('my-reports.index');
    Route::get('my-reports/incidents/{incident}', [MyReportController::class, 'showIncident'])->name('my-reports.incidents.show');
    Route::get('my-reports/conversation-reports/{report}', [MyReportController::class, 'showConversationReport'])->name('my-reports.conversation-reports.show');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('messages', [ConversationController::class, 'index'])->name('messages.index');
    Route::get('messages/{conversation}', [ConversationController::class, 'show'])->name('messages.show');
    Route::post('messages/{conversation}', [ConversationController::class, 'store'])->middleware('throttle:messages')->name('messages.store');
    Route::patch('messages/{conversation}/read', [ConversationController::class, 'read'])->name('messages.read');
    Route::post('messages/{conversation}/archive', [ConversationController::class, 'archive'])->name('messages.archive');
    Route::post('messages/{conversation}/report', [ConversationController::class, 'report'])->middleware('throttle:reports')->name('messages.report');
    Route::post('messages/{conversation}/messages/{message}/report', [ConversationController::class, 'reportMessage'])->middleware('throttle:reports')->name('messages.messages.report');
    Route::post('reviews/{review}/report', [ReviewReportController::class, 'store'])->middleware('throttle:reports')->name('reviews.report');
    Route::post('admin/impersonation/stop', [AdminImpersonationController::class, 'stop'])->name('admin.impersonation.stop');

    Route::get('profile/preferences', [ProfilePreferencesController::class, 'edit'])->name('profile.preferences.edit');
    Route::put('profile/preferences', [ProfilePreferencesController::class, 'update'])->name('profile.preferences.update');
    Route::post('profile/preferences/avatar', [ProfilePreferencesController::class, 'updateAvatar'])->name('profile.preferences.avatar.update');
    Route::delete('profile/preferences/avatar', [ProfilePreferencesController::class, 'destroyAvatar'])->name('profile.preferences.avatar.destroy');
    Route::get('profile/notification-preferences', [NotificationPreferenceController::class, 'edit'])->name('profile.notification-preferences.edit');
    Route::put('profile/notification-preferences', [NotificationPreferenceController::class, 'update'])->name('profile.notification-preferences.update');

    Route::get('profile/student', [StudentProfileController::class, 'edit'])->name('profile.student.edit');
    Route::put('profile/student', [StudentProfileController::class, 'update'])->name('profile.student.update');

    Route::get('profile/teacher', [TeacherProfileController::class, 'edit'])->name('profile.teacher.edit');
    Route::put('profile/teacher', [TeacherProfileController::class, 'update'])->name('profile.teacher.update');
    Route::post('profile/teacher/banner', [TeacherProfileController::class, 'updateBanner'])->name('profile.teacher.banner.update');
    Route::delete('profile/teacher/banner', [TeacherProfileController::class, 'destroyBanner'])->name('profile.teacher.banner.destroy');
    Route::get('profile/teacher/badges', [TeacherBadgeController::class, 'edit'])->name('profile.teacher.badges.edit');
    Route::put('profile/teacher/badges', [TeacherBadgeController::class, 'update'])->name('profile.teacher.badges.update');
    Route::get('profile/teacher/verification', [TeacherVerificationController::class, 'show'])->name('profile.teacher.verification.show');
    Route::post('profile/teacher/verification/request', [TeacherVerificationController::class, 'request'])->middleware('throttle:teacher-verification')->name('profile.teacher.verification.request');
    Route::post('profile/teacher/activate', [TeacherProfileController::class, 'activate'])->name('profile.teacher.activate');
    Route::post('profile/teacher/pause', [TeacherProfileController::class, 'pause'])->name('profile.teacher.pause');

    Route::prefix('teacher')->name('teacher.')->group(function () {
        Route::get('availability', [TeacherAvailabilityController::class, 'index'])->name('availability.index');
        Route::post('availability', [TeacherAvailabilityController::class, 'store'])->name('availability.store');
        Route::patch('availability/{availability}', [TeacherAvailabilityController::class, 'update'])->name('availability.update');
        Route::delete('availability/{availability}', [TeacherAvailabilityController::class, 'destroy'])->name('availability.destroy');
        Route::post('availability/exceptions', [TeacherAvailabilityController::class, 'storeException'])->name('availability.exceptions.store');
        Route::patch('availability/exceptions/{exception}', [TeacherAvailabilityController::class, 'updateException'])->name('availability.exceptions.update');
        Route::delete('availability/exceptions/{exception}', [TeacherAvailabilityController::class, 'destroyException'])->name('availability.exceptions.destroy');
        Route::get('applications', [TeacherApplicationController::class, 'index'])->name('applications.index');
        Route::patch('applications/{application}/accept', [TeacherApplicationController::class, 'accept'])->name('applications.accept');
        Route::patch('applications/{application}/reject', [TeacherApplicationController::class, 'reject'])->name('applications.reject');
        Route::patch('applications/{application}/cancel', [TeacherApplicationController::class, 'cancel'])->name('applications.cancel');
        Route::post('applications/{application}/schedule-session', [TeacherApplicationSessionController::class, 'store'])->name('applications.schedule-session');
        Route::get('sessions', [TeacherSessionController::class, 'index'])->name('sessions.index');
        Route::post('sessions', [TeacherSessionController::class, 'store'])->name('sessions.store');
        Route::patch('sessions/{session}/complete', [TeacherSessionController::class, 'complete'])->name('sessions.complete');
        Route::patch('sessions/{session}/cancel', [TeacherSessionController::class, 'cancel'])->name('sessions.cancel');
        Route::patch('sessions/{session}/no-show', [TeacherSessionController::class, 'noShow'])->name('sessions.no-show');
        Route::get('reviews', [TeacherReviewController::class, 'index'])->name('reviews.index');
        Route::patch('reviews/{review}/response', [TeacherReviewController::class, 'updateResponse'])->name('reviews.response.update');
        Route::resource('offers', TeacherOfferController::class)
            ->except(['show', 'destroy'])
            ->parameters(['offers' => 'offer']);
        Route::get('offers/{offer}/applications', [TeacherApplicationController::class, 'offerIndex'])->name('offers.applications.index');
        Route::post('offers/{offer}/publish', [TeacherOfferController::class, 'publish'])->name('offers.publish');
        Route::post('offers/{offer}/unpublish', [TeacherOfferController::class, 'unpublish'])->name('offers.unpublish');
        Route::post('offers/{offer}/pause-applications', [TeacherOfferController::class, 'pauseApplications'])->name('offers.pause-applications');
        Route::post('offers/{offer}/resume-applications', [TeacherOfferController::class, 'resumeApplications'])->name('offers.resume-applications');
        Route::post('category-proposals', [TeacherProposalController::class, 'storeCategory'])->name('category-proposals.store');
        Route::post('subject-proposals', [TeacherProposalController::class, 'storeSubject'])->name('subject-proposals.store');
    });

    Route::middleware('admin')->group(function () {
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('/', AdminDashboardController::class)->name('dashboard');
            Route::get('dashboard', AdminDashboardController::class)->name('dashboard.show');
            Route::get('world-map', AdminWorldMapController::class)->name('world-map');
            Route::get('analytics', [AdminAnalyticsController::class, 'edit'])->name('analytics.edit');
            Route::put('analytics', [AdminAnalyticsController::class, 'update'])->name('analytics.update');
            Route::get('calendar-overview', AdminCalendarOverviewController::class)->name('calendar-overview');
            Route::get('platform-settings', [AdminPlatformSettingsController::class, 'edit'])->name('platform-settings.edit');
            Route::put('platform-settings', [AdminPlatformSettingsController::class, 'update'])->name('platform-settings.update');
            Route::get('cookie-settings', [AdminCookieSettingsController::class, 'edit'])->name('cookie-settings.edit');
            Route::put('cookie-settings', [AdminCookieSettingsController::class, 'update'])->name('cookie-settings.update');
            Route::get('teachers', [AdminTeacherController::class, 'index'])->name('teachers.index');
            Route::get('teacher-verifications', [AdminTeacherVerificationController::class, 'index'])->name('teacher-verifications.index');
            Route::get('teacher-verifications/{teacherVerification}', [AdminTeacherVerificationController::class, 'show'])->name('teacher-verifications.show');
            Route::patch('teacher-verifications/{teacherVerification}/approve', [AdminTeacherVerificationController::class, 'approve'])->name('teacher-verifications.approve');
            Route::patch('teacher-verifications/{teacherVerification}/reject', [AdminTeacherVerificationController::class, 'reject'])->name('teacher-verifications.reject');
            Route::patch('teacher-verifications/{teacherVerification}/revoke', [AdminTeacherVerificationController::class, 'revoke'])->name('teacher-verifications.revoke');
            Route::get('reputation', [AdminReputationController::class, 'index'])->name('reputation.index');
            Route::get('reputation/teachers', [AdminReputationController::class, 'index'])->name('reputation.teachers');
            Route::resource('badges', AdminBadgeController::class)
                ->except(['show', 'destroy']);
            Route::get('user-badges', [AdminUserBadgeController::class, 'index'])->name('user-badges.index');
            Route::get('users/{user}/badges', [AdminUserBadgeController::class, 'user'])->name('users.badges.index');
            Route::post('users/{user}/badges/{badge}/revoke', [AdminUserBadgeController::class, 'revoke'])->name('users.badges.revoke');
            Route::post('users/{user}/badges/{badge}/restore', [AdminUserBadgeController::class, 'restore'])->name('users.badges.restore');
            Route::get('students', [AdminStudentController::class, 'index'])->name('students.index');
            Route::resource('users', AdminUserController::class)
                ->only(['index', 'show', 'update']);
            Route::post('users/{user}/ban', [AdminUserController::class, 'ban'])->name('users.ban');
            Route::post('users/{user}/unban', [AdminUserController::class, 'unban'])->name('users.unban');
            Route::post('users/{user}/block', [AdminUserController::class, 'block'])->name('users.block');
            Route::post('users/{user}/unblock', [AdminUserController::class, 'unblock'])->name('users.unblock');
            Route::post('users/{user}/impersonate', [AdminImpersonationController::class, 'start'])->name('users.impersonate');
            Route::resource('incidents', AdminIncidentController::class)
                ->only(['index', 'show', 'update']);
            Route::get('reports', fn () => redirect()->route('admin.incidents.index'))->name('reports.index');
            Route::get('conversations', [AdminConversationController::class, 'index'])->name('conversations.index');
            Route::get('conversations/{conversation}', [AdminConversationController::class, 'show'])->name('conversations.show');
            Route::patch('conversations/{conversation}', [AdminConversationController::class, 'update'])->name('conversations.update');
            Route::get('conversation-reports', [AdminConversationReportController::class, 'index'])->name('conversation-reports.index');
            Route::get('conversation-reports/{report}', [AdminConversationReportController::class, 'show'])->name('conversation-reports.show');
            Route::patch('conversation-reports/{report}', [AdminConversationReportController::class, 'update'])->name('conversation-reports.update');
            Route::get('reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
            Route::get('reviews/{review}', [AdminReviewController::class, 'show'])->name('reviews.show');
            Route::patch('reviews/{review}', [AdminReviewController::class, 'update'])->name('reviews.update');
            Route::get('review-reports', [AdminReviewReportController::class, 'index'])->name('review-reports.index');
            Route::get('review-reports/{report}', [AdminReviewReportController::class, 'show'])->name('review-reports.show');
            Route::patch('review-reports/{report}', [AdminReviewReportController::class, 'update'])->name('review-reports.update');
            Route::resource('languages', AdminLanguageController::class)
                ->except(['show', 'destroy']);
            Route::resource('categories', AdminTeachingCategoryController::class)
                ->except(['show'])
                ->parameters(['categories' => 'category']);
            Route::get('category-proposals', [AdminCategoryProposalController::class, 'index'])->name('category-proposals.index');
            Route::patch('category-proposals/{proposal}', [AdminCategoryProposalController::class, 'update'])->name('category-proposals.update');
            Route::resource('subjects', AdminTeachingSubjectController::class)
                ->except(['show'])
                ->parameters(['subjects' => 'subject']);
            Route::get('subject-proposals', [AdminSubjectProposalController::class, 'index'])->name('subject-proposals.index');
            Route::patch('subject-proposals/{proposal}', [AdminSubjectProposalController::class, 'update'])->name('subject-proposals.update');
            Route::get('teaching-offers', [AdminTeachingOfferController::class, 'index'])->name('teaching-offers.index');
            Route::get('teaching-offers/{offer}', [AdminTeachingOfferController::class, 'show'])->name('teaching-offers.show');
            Route::patch('teaching-offers/{offer}/toggle-active', [AdminTeachingOfferController::class, 'toggleActive'])->name('teaching-offers.toggle-active');
            Route::get('applications', [AdminTeachingOfferApplicationController::class, 'index'])->name('applications.index');
            Route::get('sessions', [AdminSessionController::class, 'index'])->name('sessions.index');
            Route::get('{section}', AdminPlaceholderController::class)->name('placeholder');
        });
    });
});

require __DIR__.'/settings.php';
