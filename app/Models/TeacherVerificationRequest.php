<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'teacher_profile_id',
    'user_id',
    'status',
    'request_message',
    'teaching_experience_summary',
    'free_teaching_agreement',
    'no_payment_agreement',
    'accurate_information_agreement',
    'reviewed_by',
    'reviewed_at',
    'rejection_reason',
    'admin_notes',
    'public_note',
])]
class TeacherVerificationRequest extends Model
{
    /**
     * @return BelongsTo<TeacherProfile, $this>
     */
    public function teacherProfile(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'free_teaching_agreement' => 'boolean',
            'no_payment_agreement' => 'boolean',
            'accurate_information_agreement' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }
}
