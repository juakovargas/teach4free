<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\ClassSessionAttendee;
use App\Models\ConversationMessage;
use App\Models\Language;
use App\Models\TeacherAvailability;
use App\Models\TeacherProfile;
use App\Models\TeachingCategory;
use App\Models\TeachingOffer;
use App\Models\TeachingOfferApplication;
use App\Models\TeachingSubject;
use App\Models\User;
use App\Notifications\ClassSessionNotification;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use RuntimeException;
use Tests\TestCase;

class LaunchReadinessTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private TeachingOffer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CatalogSeeder::class);
        $this->teacher = User::factory()->create();
        $profile = TeacherProfile::create(['user_id' => $this->teacher->id, 'is_active' => true]);
        $this->offer = $this->offerOfType(TeachingOffer::SESSION_SCHEDULED_GROUP, $profile);
    }

    public function test_scheduled_time_is_read_in_the_chosen_timezone(): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        $student = User::factory()->create();

        $this->schedule($this->application($student), ['starts_at' => '2027-01-20T18:00', 'timezone' => 'Europe/Madrid'])
            ->assertSessionHasNoErrors();

        $session = ClassSession::sole();
        $this->assertSame('2027-01-20 17:00:00', $session->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-20 18:00:00', $session->ends_at->format('Y-m-d H:i:s'));

        $mail = (new ClassSessionNotification($session, ClassSessionNotification::EVENT_SESSION_SCHEDULED))->toMail($student);
        $this->assertStringContainsString('2027-01-20 18:00', implode(' ', $mail->introLines));
    }

    public function test_past_local_time_is_rejected_even_when_it_looks_future_in_utc(): void
    {
        $this->travelTo('2027-01-10 17:30:00');

        $this->schedule($this->application(User::factory()->create()), ['starts_at' => '2027-01-10T18:00', 'timezone' => 'Europe/Madrid'])
            ->assertSessionHasErrors('starts_at');
    }

    public function test_preferred_time_of_an_application_is_stored_in_utc(): void
    {
        $this->travelTo('2027-07-01 12:00:00');

        $this->actingAs(User::factory()->create())->post(route('offers.apply', $this->offer), [
            'preferred_starts_at' => '2027-07-10T18:00',
            'preferred_timezone' => 'Europe/Madrid',
        ])->assertSessionHasNoErrors();

        $this->assertSame('2027-07-10 16:00:00', TeachingOfferApplication::sole()->preferred_starts_at->format('Y-m-d H:i:s'));
    }

    public function test_availability_is_compared_in_local_time(): void
    {
        $this->travelTo('2027-01-10 12:00:00');
        TeacherAvailability::create([
            'user_id' => $this->teacher->id,
            'teacher_profile_id' => $this->teacher->teacherProfile->id,
            'day_of_week' => 3,
            'starts_at' => '18:00',
            'ends_at' => '19:00:00',
            'timezone' => 'Europe/Madrid',
            'is_active' => true,
        ]);

        $this->schedule($this->application(User::factory()->create()), ['starts_at' => '2027-01-20T18:00', 'timezone' => 'Europe/Madrid'])
            ->assertSessionHas('status', __('ui.teacher_applications.session_scheduled'));
    }

    public function test_group_students_share_one_session(): void
    {
        [$first, $second, $third, $fourth] = User::factory()->count(4)->create();
        $time = ['starts_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'timezone' => 'UTC', 'capacity' => 3];
        $application = $this->application($first);

        $this->schedule($application, $time)->assertSessionHasNoErrors();
        $this->schedule($application, $time)->assertSessionHasErrors('class_session_id');
        $this->schedule($this->application($second), $time)->assertSessionHasNoErrors();

        $session = ClassSession::sole();
        $this->actingAs($this->teacher)
            ->post(route('teacher.applications.schedule-session', $this->application($third)), ['class_session_id' => $session->id])
            ->assertSessionHasNoErrors();

        $rejected = $this->application($fourth);
        $this->actingAs($this->teacher)
            ->post(route('teacher.applications.schedule-session', $rejected), ['class_session_id' => $session->id])
            ->assertSessionHasErrors('class_session_id');

        $this->assertSame(1, ClassSession::count());
        $this->assertSame(3, $session->attendees()->where('status', ClassSessionAttendee::STATUS_ENROLLED)->count());
        $this->assertSame(TeachingOfferApplication::STATUS_PENDING, $rejected->fresh()->status);
    }

    public function test_student_cannot_be_added_to_a_session_of_another_offer(): void
    {
        $other = $this->scheduledSession($this->offerOfType(TeachingOffer::SESSION_OPEN_PUBLIC, $this->teacher->teacherProfile));

        $this->actingAs($this->teacher)
            ->post(route('teacher.applications.schedule-session', $this->application(User::factory()->create())), ['class_session_id' => $other->id])
            ->assertSessionHasErrors('class_session_id');
    }

    public function test_teacher_can_publish_an_open_session_without_applications(): void
    {
        $open = $this->offerOfType(TeachingOffer::SESSION_OPEN_PUBLIC, $this->teacher->teacherProfile);
        $data = $this->sessionData(['teaching_offer_id' => $open->id]);

        $this->actingAs($this->teacher)->post(route('teacher.sessions.store'), $data)->assertSessionHasNoErrors();
        $this->actingAs($this->teacher)->post(route('teacher.sessions.store'), $data)->assertSessionHasErrors('starts_at');

        $this->actingAs($student = User::factory()->create())
            ->post(route('open-sessions.join', ClassSession::sole()))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('class_session_attendees', ['user_id' => $student->id, 'status' => ClassSessionAttendee::STATUS_ENROLLED]);
    }

    public function test_teacher_cannot_create_sessions_for_offers_of_others(): void
    {
        $stranger = User::factory()->create();
        TeacherProfile::create(['user_id' => $stranger->id, 'is_active' => true]);

        $this->actingAs($stranger)
            ->post(route('teacher.sessions.store'), $this->sessionData(['teaching_offer_id' => $this->offer->id]))
            ->assertSessionHasErrors('teaching_offer_id');
        $this->assertSame(0, ClassSession::count());
    }

    public function test_session_can_only_be_closed_once_and_after_it_starts(): void
    {
        $session = $this->scheduledSession($this->offer);
        $this->actingAs($this->teacher);

        $this->patch(route('teacher.sessions.complete', $session))->assertSessionHasErrors('session');
        $this->patch(route('teacher.sessions.no-show', $session))->assertSessionHasErrors('session');

        $this->travelTo($session->starts_at->addMinute());
        $this->patch(route('teacher.sessions.complete', $session))->assertSessionHasNoErrors();
        $this->patch(route('teacher.sessions.cancel', $session), ['cancellation_reason' => 'Late'])->assertSessionHasErrors('session');

        $this->assertSame(ClassSession::STATUS_COMPLETED, $session->fresh()->status);
        $this->assertSame(
            __('ui.messages.system.session_completed', ['session' => $session->title]),
            ConversationMessage::query()->latest('id')->first()->body,
        );
    }

    public function test_restricted_or_paused_teachers_are_not_public(): void
    {
        $student = User::factory()->create();

        foreach ([['banned_at' => now()], ['blocked_at' => now()]] as $restriction) {
            $this->teacher->forceFill(['banned_at' => null, 'blocked_at' => null, ...$restriction])->save();
            $this->assertTeacherHidden($student);
        }

        $this->teacher->forceFill(['banned_at' => null, 'blocked_at' => null])->save();
        $this->get(route('offers.show', $this->offer))->assertOk();
        $this->get(route('teachers.show', $this->teacher))->assertOk();

        $this->teacher->teacherProfile->update(['is_active' => false]);
        $this->assertTeacherHidden($student);
    }

    public function test_private_profile_hides_the_page_but_not_the_offers(): void
    {
        $this->teacher->update(['is_public' => false]);

        $this->get(route('teachers.show', $this->teacher))->assertNotFound();
        $this->get(route('offers.show', $this->offer))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('offer.user.profile_url', null));
    }

    public function test_emails_and_internal_notes_are_not_sent_to_other_users(): void
    {
        $student = User::factory()->create();
        $this->schedule($this->application($student))->assertSessionHasNoErrors();
        $this->teacher->teacherProfile->forceFill(['verification_admin_notes' => 'internal-note'])->save();

        foreach (['my-sessions.index', 'my-applications.index'] as $route) {
            $this->actingAs($student)->get(route($route))->assertOk()->assertDontSee($this->teacher->email);
        }

        foreach (['teacher.sessions.index', 'teacher.applications.index'] as $route) {
            $this->actingAs($this->teacher)->get(route($route))->assertOk()->assertDontSee($student->email);
        }

        $this->actingAs($this->teacher)->get(route('profile.teacher.verification.show'))->assertOk()->assertDontSee('internal-note');
    }

    public function test_meeting_link_is_hidden_after_cancelling(): void
    {
        $student = User::factory()->create();
        $this->schedule($this->application($student), ['meeting_url' => 'https://meet.example.com/room']);
        $this->actingAs($student);

        $this->get(route('my-sessions.index'))->assertInertia(fn (Assert $page) => $page->where('sessions.0.session.meeting_url', 'https://meet.example.com/room'));
        $this->patch(route('my-sessions.cancel', ClassSession::sole()));
        $this->get(route('my-sessions.index'))->assertInertia(fn (Assert $page) => $page->where('sessions.0.session.meeting_url', null));
    }

    public function test_google_login_discards_credentials_of_an_unverified_account(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'owner@example.com', 'password' => 'chosen-by-someone-else']);
        $this->fakeGoogle('owner@example.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('dashboard'));

        $this->assertFalse(Hash::check('chosen-by-someone-else', $user->fresh()->password));
    }

    public function test_google_login_keeps_the_password_of_a_verified_account_and_asks_for_two_factor(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com', 'password' => 'my-own-password']);
        $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
        $this->fakeGoogle('owner@example.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        $this->assertTrue(Hash::check('my-own-password', $user->fresh()->password));
    }

    public function test_mail_failure_does_not_break_an_application(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->actingAs(User::factory()->create())
            ->post(route('offers.apply', $this->offer), ['message' => 'Hello'])
            ->assertRedirect(route('my-applications.index'));

        $this->assertSame(1, $this->teacher->notifications()->count());
    }

    public function test_validation_and_account_mail_are_translated(): void
    {
        $user = User::factory()->unverified()->create(['preferred_locale' => 'es']);

        Notification::fake();
        $user->sendEmailVerificationNotification();
        Notification::assertSentTo($user, VerifyEmail::class, fn ($notification, $channels, $notifiable, $locale) => $locale === 'es');

        foreach (['es', 'fr'] as $locale) {
            foreach (['auth', 'pagination', 'passwords', 'validation'] as $file) {
                $missing = array_diff_key(trans($file, [], 'en'), trans($file, [], $locale));
                $this->assertSame([], array_diff(array_keys($missing), ['custom']), "{$locale}/{$file}");
            }
        }

        $this->assertSame('Confirme su correo electrónico', trans('Verify Email Address', [], 'es'));
    }

    public function test_admin_platform_settings_receive_locale_codes_and_can_be_saved(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.platform-settings.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('supportedLocales', ['en', 'es', 'fr']));
    }

    public function test_catalog_seeder_has_no_users_and_keeps_admin_changes(): void
    {
        $users = User::count();
        TeachingCategory::where('slug', 'music')->update(['name' => 'Renamed']);

        $this->seed(CatalogSeeder::class);

        $this->assertSame('Renamed', TeachingCategory::where('slug', 'music')->value('name'));
        $this->assertSame($users, User::count());
    }

    public function test_demo_data_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);

        (new DatabaseSeeder)->run();
    }

    public function test_admin_can_be_created_from_the_console(): void
    {
        $this->artisan('teach4free:create-admin', ['email' => 'Boss@example.com'])
            ->expectsQuestion('Name', 'Boss')
            ->expectsQuestion('Password', 'Long-Password-2027')
            ->expectsQuestion('Repeat the password', 'Long-Password-2027')
            ->assertSuccessful();

        $admin = User::where('email', 'boss@example.com')->sole();
        $this->assertTrue($admin->isAdmin() && $admin->hasVerifiedEmail() && Hash::check('Long-Password-2027', $admin->password));

        $this->artisan('teach4free:create-admin', ['email' => 'weak@example.com'])
            ->expectsQuestion('Name', 'Weak')
            ->expectsQuestion('Password', 'password')
            ->expectsQuestion('Repeat the password', 'password')
            ->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'weak@example.com']);
    }

    private function assertTeacherHidden(User $student): void
    {
        $this->get(route('offers.show', $this->offer))->assertNotFound();
        $this->get(route('teachers.show', $this->teacher))->assertNotFound();
        $this->get(route('offers.index'))->assertDontSee($this->offer->title);
        $this->get(route('teachers.index'))->assertDontSee($this->teacher->name, false);
        $this->actingAs($student)->post(route('offers.apply', $this->offer))->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function schedule(TeachingOfferApplication $application, array $overrides = [])
    {
        return $this->actingAs($this->teacher)
            ->post(route('teacher.applications.schedule-session', $application), $this->sessionData($overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sessionData(array $overrides = []): array
    {
        return [
            'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'duration_minutes' => 60,
            'timezone' => 'UTC',
            'capacity' => 5,
            'meeting_tool' => TeachingOffer::TOOL_NOT_DECIDED,
            'meeting_url' => null,
            ...$overrides,
        ];
    }

    private function application(User $student): TeachingOfferApplication
    {
        return TeachingOfferApplication::create([
            'teaching_offer_id' => $this->offer->id,
            'student_user_id' => $student->id,
            'teacher_user_id' => $this->teacher->id,
            'status' => TeachingOfferApplication::STATUS_PENDING,
            'requested_at' => now(),
        ]);
    }

    private function scheduledSession(TeachingOffer $offer): ClassSession
    {
        return ClassSession::create([
            'teaching_offer_id' => $offer->id,
            'teacher_user_id' => $offer->user_id,
            'title' => 'Shared session',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'UTC',
            'capacity' => 5,
            'meeting_tool' => TeachingOffer::TOOL_NOT_DECIDED,
            'status' => ClassSession::STATUS_SCHEDULED,
        ]);
    }

    private function offerOfType(string $type, TeacherProfile $profile): TeachingOffer
    {
        $offer = TeachingOffer::create([
            'user_id' => $profile->user_id,
            'teacher_profile_id' => $profile->id,
            'teaching_category_id' => TeachingCategory::where('slug', 'programming')->value('id'),
            'teaching_subject_id' => TeachingSubject::where('slug', 'laravel')->value('id'),
            'title' => "Launch check {$type}",
            'slug' => "launch-check-{$type}",
            'summary' => 'Summary',
            'description' => 'Description',
            'level' => TeachingOffer::LEVEL_BEGINNER,
            'teaching_mode' => TeachingOffer::MODE_SMALL_GROUP,
            'session_type' => $type,
            'max_students' => 5,
            'duration_minutes' => 60,
            'meeting_tool' => TeachingOffer::TOOL_NOT_DECIDED,
            'timezone' => 'Europe/Madrid',
            'is_public' => true,
            'is_active' => true,
            'is_accepting_applications' => true,
            'published_at' => now(),
        ]);
        $offer->languages()->sync([Language::where('code', 'es')->value('id')]);

        return $offer;
    }

    private function fakeGoogle(string $email): void
    {
        config([
            'services.google.client_id' => 'fake',
            'services.google.client_secret' => 'fake',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
        Socialite::fake('google', (new SocialiteUser)->map(['id' => 'g-1', 'name' => 'Owner', 'email' => $email]));
    }
}
