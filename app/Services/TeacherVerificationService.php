<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\TeacherProfile;
use App\Models\TeacherVerificationRequest;
use App\Models\User;
use App\Notifications\TeacherVerificationNotification;
use Illuminate\Support\Facades\DB;

class TeacherVerificationService
{
    /**
     * @param  array{request_message?: string|null, teaching_experience_summary?: string|null}  $data
     */
    public function request(TeacherProfile $profile, User $user, array $data, ?string $ipAddress = null): TeacherVerificationRequest
    {
        return DB::transaction(function () use ($profile, $user, $data, $ipAddress): TeacherVerificationRequest {
            $verificationRequest = TeacherVerificationRequest::create([
                'teacher_profile_id' => $profile->id,
                'user_id' => $user->id,
                'status' => TeacherProfile::VERIFICATION_PENDING,
                'request_message' => $data['request_message'] ?? null,
                'teaching_experience_summary' => $data['teaching_experience_summary'] ?? null,
                'free_teaching_agreement' => true,
                'no_payment_agreement' => true,
                'accurate_information_agreement' => true,
            ]);

            $profile->forceFill([
                'verification_status' => TeacherProfile::VERIFICATION_PENDING,
                'verification_requested_at' => now(),
                'verification_reviewed_at' => null,
                'verification_reviewed_by' => null,
                'verification_rejected_reason' => null,
                'verification_admin_notes' => null,
                'verification_public_note' => null,
                'is_verified' => false,
                'verified_at' => null,
            ])->save();

            User::query()
                ->where('role', User::ROLE_ADMIN)
                ->get()
                ->each(fn (User $admin) => $admin->notify(new TeacherVerificationNotification(
                    $verificationRequest,
                    TeacherVerificationNotification::EVENT_REQUESTED,
                )));

            $this->audit($user, $user, 'teacher_verification.requested', [
                'teacher_profile_id' => $profile->id,
                'teacher_verification_request_id' => $verificationRequest->id,
            ], $ipAddress);

            return $verificationRequest;
        });
    }

    /**
     * @param  array{public_note?: string|null, admin_notes?: string|null}  $data
     */
    public function approve(TeacherVerificationRequest $verificationRequest, User $admin, array $data, ?string $ipAddress = null): TeacherVerificationRequest
    {
        return DB::transaction(function () use ($verificationRequest, $admin, $data, $ipAddress): TeacherVerificationRequest {
            $verificationRequest->forceFill([
                'status' => TeacherProfile::VERIFICATION_APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
                'admin_notes' => $data['admin_notes'] ?? null,
                'public_note' => $data['public_note'] ?? null,
            ])->save();

            $profile = $verificationRequest->teacherProfile;
            $profile->forceFill([
                'verification_status' => TeacherProfile::VERIFICATION_APPROVED,
                'verification_reviewed_at' => $verificationRequest->reviewed_at,
                'verification_reviewed_by' => $admin->id,
                'verification_rejected_reason' => null,
                'verification_admin_notes' => $data['admin_notes'] ?? null,
                'verification_public_note' => $data['public_note'] ?? null,
                'is_verified' => true,
                'verified_at' => now(),
            ])->save();

            $verificationRequest->user->notify(new TeacherVerificationNotification(
                $verificationRequest,
                TeacherVerificationNotification::EVENT_APPROVED,
            ));

            $this->audit($admin, $verificationRequest->user, 'teacher_verification.approved', [
                'teacher_profile_id' => $profile->id,
                'teacher_verification_request_id' => $verificationRequest->id,
            ], $ipAddress);

            return $verificationRequest;
        });
    }

    /**
     * @param  array{rejection_reason: string, admin_notes?: string|null}  $data
     */
    public function reject(TeacherVerificationRequest $verificationRequest, User $admin, array $data, ?string $ipAddress = null): TeacherVerificationRequest
    {
        return DB::transaction(function () use ($verificationRequest, $admin, $data, $ipAddress): TeacherVerificationRequest {
            $verificationRequest->forceFill([
                'status' => TeacherProfile::VERIFICATION_REJECTED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['rejection_reason'],
                'admin_notes' => $data['admin_notes'] ?? null,
                'public_note' => null,
            ])->save();

            $profile = $verificationRequest->teacherProfile;
            $profile->forceFill([
                'verification_status' => TeacherProfile::VERIFICATION_REJECTED,
                'verification_reviewed_at' => $verificationRequest->reviewed_at,
                'verification_reviewed_by' => $admin->id,
                'verification_rejected_reason' => $data['rejection_reason'],
                'verification_admin_notes' => $data['admin_notes'] ?? null,
                'verification_public_note' => null,
                'is_verified' => false,
                'verified_at' => null,
            ])->save();

            $verificationRequest->user->notify(new TeacherVerificationNotification(
                $verificationRequest,
                TeacherVerificationNotification::EVENT_REJECTED,
            ));

            $this->audit($admin, $verificationRequest->user, 'teacher_verification.rejected', [
                'teacher_profile_id' => $profile->id,
                'teacher_verification_request_id' => $verificationRequest->id,
            ], $ipAddress);

            return $verificationRequest;
        });
    }

    /**
     * @param  array{rejection_reason: string, public_note?: string|null, admin_notes?: string|null}  $data
     */
    public function revoke(TeacherVerificationRequest $sourceRequest, User $admin, array $data, ?string $ipAddress = null): TeacherVerificationRequest
    {
        return DB::transaction(function () use ($sourceRequest, $admin, $data, $ipAddress): TeacherVerificationRequest {
            $profile = $sourceRequest->teacherProfile;
            $revocation = TeacherVerificationRequest::create([
                'teacher_profile_id' => $profile->id,
                'user_id' => $sourceRequest->user_id,
                'status' => TeacherProfile::VERIFICATION_REVOKED,
                'request_message' => null,
                'teaching_experience_summary' => null,
                'free_teaching_agreement' => $sourceRequest->free_teaching_agreement,
                'no_payment_agreement' => $sourceRequest->no_payment_agreement,
                'accurate_information_agreement' => $sourceRequest->accurate_information_agreement,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['rejection_reason'],
                'admin_notes' => $data['admin_notes'] ?? null,
                'public_note' => $data['public_note'] ?? null,
            ]);

            $profile->forceFill([
                'verification_status' => TeacherProfile::VERIFICATION_REVOKED,
                'verification_reviewed_at' => $revocation->reviewed_at,
                'verification_reviewed_by' => $admin->id,
                'verification_rejected_reason' => $data['rejection_reason'],
                'verification_admin_notes' => $data['admin_notes'] ?? null,
                'verification_public_note' => $data['public_note'] ?? null,
                'is_verified' => false,
                'verified_at' => null,
            ])->save();

            $revocation->user->notify(new TeacherVerificationNotification(
                $revocation,
                TeacherVerificationNotification::EVENT_REVOKED,
            ));

            $this->audit($admin, $revocation->user, 'teacher_verification.revoked', [
                'teacher_profile_id' => $profile->id,
                'teacher_verification_request_id' => $revocation->id,
                'source_teacher_verification_request_id' => $sourceRequest->id,
            ], $ipAddress);

            return $revocation;
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function audit(User $actor, User $target, string $action, array $metadata, ?string $ipAddress): void
    {
        AuditLog::create([
            'actor_user_id' => $actor->id,
            'target_user_id' => $target->id,
            'action' => $action,
            'metadata' => $metadata,
            'ip_address' => $ipAddress,
        ]);
    }
}
