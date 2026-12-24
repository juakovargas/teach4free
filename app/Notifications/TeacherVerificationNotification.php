<?php

namespace App\Notifications;

use App\Models\TeacherVerificationRequest;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TeacherVerificationNotification extends Notification
{
    use Queueable;

    public const EVENT_REQUESTED = 'teacher_verification_requested';

    public const EVENT_APPROVED = 'teacher_verification_approved';

    public const EVENT_REJECTED = 'teacher_verification_rejected';

    public const EVENT_REVOKED = 'teacher_verification_revoked';

    public function __construct(
        private readonly TeacherVerificationRequest $verificationRequest,
        private readonly string $event,
    ) {
        $this->verificationRequest->loadMissing('user');
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $locale = $notifiable->preferred_locale ?? config('app.locale');
        $teacher = $this->verificationRequest->user;

        return [
            'event' => $this->event,
            'title' => __('ui.teacher_verification.notifications.'.$this->event.'.title', [
                'teacher' => $teacher->name,
            ], $locale),
            'message' => __('ui.teacher_verification.notifications.'.$this->event.'.message', [
                'teacher' => $teacher->name,
            ], $locale),
            'action_url' => $this->actionUrl($notifiable),
            'teacher_verification_request_id' => $this->verificationRequest->id,
            'teacher_profile_id' => $this->verificationRequest->teacher_profile_id,
            'status' => $this->verificationRequest->status,
        ];
    }

    private function actionUrl(object $notifiable): string
    {
        if ($notifiable instanceof User && $notifiable->isAdmin()) {
            return route('admin.teacher-verifications.show', $this->verificationRequest);
        }

        return route('profile.teacher.verification.show');
    }
}
