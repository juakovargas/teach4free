<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\TeacherProfile;
use App\Models\TeacherVerificationRequest;
use App\Models\User;
use App\Models\UserLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeacherVerificationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_teacher_can_request_verification_and_admin_is_notified(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = $this->teacherReadyForVerification();

        $this->actingAs($teacher)
            ->post(route('profile.teacher.verification.request'), $this->requestPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $profile = $teacher->teacherProfile()->firstOrFail();

        $this->assertDatabaseHas('teacher_verification_requests', [
            'teacher_profile_id' => $profile->id,
            'user_id' => $teacher->id,
            'status' => TeacherProfile::VERIFICATION_PENDING,
            'free_teaching_agreement' => true,
            'no_payment_agreement' => true,
            'accurate_information_agreement' => true,
        ]);
        $this->assertSame(TeacherProfile::VERIFICATION_PENDING, $profile->refresh()->verification_status);
        $this->assertFalse($profile->is_verified);
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_non_teacher_cannot_request_verification(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.teacher.verification.request'), $this->requestPayload())
            ->assertSessionHasErrors('verification');

        $this->assertDatabaseCount('teacher_verification_requests', 0);
    }

    public function test_restricted_teacher_cannot_request_verification(): void
    {
        $teacher = $this->teacherReadyForVerification(['blocked_at' => now(), 'blocked_reason' => 'Demo block']);

        $this->actingAs($teacher)
            ->post(route('profile.teacher.verification.request'), $this->requestPayload())
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('teacher_verification_requests', 0);
    }

    public function test_request_requires_free_teaching_agreements(): void
    {
        $teacher = $this->teacherReadyForVerification();

        $this->actingAs($teacher)
            ->post(route('profile.teacher.verification.request'), [
                'request_message' => 'Please review my profile.',
                'teaching_experience_summary' => 'I help beginners.',
                'free_teaching_agreement' => false,
                'no_payment_agreement' => true,
                'accurate_information_agreement' => true,
            ])
            ->assertSessionHasErrors('free_teaching_agreement');

        $this->assertDatabaseCount('teacher_verification_requests', 0);
    }

    public function test_admin_can_approve_request_and_teacher_receives_notification(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = $this->teacherReadyForVerification();
        $request = $this->pendingVerificationRequest($teacher);

        $this->actingAs($admin)
            ->patch(route('admin.teacher-verifications.approve', $request), [
                'public_note' => 'Reviewed for completeness and platform rule compliance.',
                'admin_notes' => 'Looks coherent.',
            ])
            ->assertRedirect();

        $profile = $teacher->teacherProfile()->firstOrFail()->refresh();
        $request->refresh();

        $this->assertSame(TeacherProfile::VERIFICATION_APPROVED, $profile->verification_status);
        $this->assertTrue($profile->is_verified);
        $this->assertNotNull($profile->verified_at);
        $this->assertSame(TeacherProfile::VERIFICATION_APPROVED, $request->status);
        $this->assertSame(1, $teacher->notifications()->count());
    }

    public function test_admin_can_reject_request_with_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = $this->teacherReadyForVerification();
        $request = $this->pendingVerificationRequest($teacher);

        $this->actingAs($admin)
            ->patch(route('admin.teacher-verifications.reject', $request), [
                'rejection_reason' => 'Please add more detail to the teaching bio.',
                'admin_notes' => 'Short profile.',
            ])
            ->assertRedirect();

        $profile = $teacher->teacherProfile()->firstOrFail()->refresh();

        $this->assertSame(TeacherProfile::VERIFICATION_REJECTED, $profile->verification_status);
        $this->assertFalse($profile->is_verified);
        $this->assertSame('Please add more detail to the teaching bio.', $profile->verification_rejected_reason);
        $this->assertSame(TeacherProfile::VERIFICATION_REJECTED, $request->refresh()->status);
    }

    public function test_admin_can_revoke_approved_verification(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = $this->teacherReadyForVerification();
        $request = $this->pendingVerificationRequest($teacher);

        $this->actingAs($admin)
            ->patch(route('admin.teacher-verifications.approve', $request), [
                'public_note' => null,
                'admin_notes' => null,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('admin.teacher-verifications.revoke', $request), [
                'rejection_reason' => 'Verification revoked after later admin review.',
                'public_note' => 'Verification removed after admin review.',
                'admin_notes' => 'Demo revoke.',
            ])
            ->assertRedirect();

        $profile = $teacher->teacherProfile()->firstOrFail()->refresh();

        $this->assertSame(TeacherProfile::VERIFICATION_REVOKED, $profile->verification_status);
        $this->assertFalse($profile->is_verified);
        $this->assertDatabaseHas('teacher_verification_requests', [
            'teacher_profile_id' => $profile->id,
            'status' => TeacherProfile::VERIFICATION_REVOKED,
        ]);
    }

    public function test_public_teacher_profile_shows_verified_badge_only_for_approved_teachers(): void
    {
        $approved = $this->teacherReadyForVerification();
        $approved->teacherProfile()->firstOrFail()->forceFill([
            'verification_status' => TeacherProfile::VERIFICATION_APPROVED,
            'is_verified' => true,
            'verified_at' => now(),
        ])->save();
        $rejected = $this->teacherReadyForVerification();
        $rejected->teacherProfile()->firstOrFail()->forceFill([
            'verification_status' => TeacherProfile::VERIFICATION_REJECTED,
            'is_verified' => false,
            'verification_rejected_reason' => 'Needs updates.',
        ])->save();

        $this->get(route('teachers.show', $approved))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('teachers/show')
                ->where('teacher.is_verified', true)
            );

        $this->get(route('teachers.show', $rejected))
            ->assertOk()
            ->assertDontSee('Needs updates', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('teachers/show')
                ->where('teacher.is_verified', false)
            );
    }

    public function test_admin_dashboard_counts_pending_teacher_verifications(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = $this->teacherReadyForVerification();
        $this->pendingVerificationRequest($teacher);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.pending_teacher_verifications', 1)
            );
    }

    /**
     * @param  array<string, mixed>  $userOverrides
     */
    private function teacherReadyForVerification(array $userOverrides = []): User
    {
        $language = Language::firstOrCreate([
            'code' => 'en',
        ], [
            'name' => 'English',
            'native_name' => 'English',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $teacher = User::factory()->create($userOverrides);
        TeacherProfile::create([
            'user_id' => $teacher->id,
            'headline' => 'Free Laravel mentor',
            'teaching_bio' => 'I help learners understand Laravel basics for free.',
            'experience_summary' => 'Community teaching and mentoring experience.',
            'is_active' => true,
            'is_accepting_requests' => true,
            'verification_status' => TeacherProfile::VERIFICATION_NOT_REQUESTED,
        ]);
        UserLanguage::create([
            'user_id' => $teacher->id,
            'language_id' => $language->id,
            'understands' => true,
            'speaks' => true,
            'teaches' => true,
            'level' => UserLanguage::LEVEL_ADVANCED,
        ]);

        return $teacher;
    }

    private function pendingVerificationRequest(User $teacher): TeacherVerificationRequest
    {
        $this->actingAs($teacher)
            ->post(route('profile.teacher.verification.request'), $this->requestPayload())
            ->assertRedirect();

        return TeacherVerificationRequest::query()->where('user_id', $teacher->id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(): array
    {
        return [
            'request_message' => 'Please review my profile.',
            'teaching_experience_summary' => 'I teach beginners for free.',
            'free_teaching_agreement' => true,
            'no_payment_agreement' => true,
            'accurate_information_agreement' => true,
        ];
    }
}
