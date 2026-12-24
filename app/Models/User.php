<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable([
    'name',
    'email',
    'password',
    'preferred_locale',
    'timezone',
    'country_code',
    'city',
    'bio',
    'is_public',
    'learning_interests',
    'teaching_interests',
    'role',
    'google_id',
    'avatar_url',
    'avatar_path',
    'banned_at',
    'banned_reason',
    'blocked_at',
    'blocked_reason',
    'last_login_at',
    'last_login_ip',
])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_USER = 'user';

    /**
     * @var list<string>
     */
    protected $appends = ['avatar', 'initials'];

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function isRestricted(): bool
    {
        return $this->isBanned() || $this->isBlocked();
    }

    public function preferredLocale(): ?string
    {
        return $this->preferred_locale;
    }

    /**
     * Teachers whose offers can be shown: active teaching profile and no account restriction.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActiveTeacher(Builder $query): Builder
    {
        return $query
            ->whereNull('banned_at')
            ->whereNull('blocked_at')
            ->whereHas('teacherProfile', fn (Builder $query) => $query->where('is_active', true));
    }

    /**
     * Active teachers who also allow their personal profile page to be public.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopePublicTeacher(Builder $query): Builder
    {
        return $query->activeTeacher()->where('is_public', true);
    }

    public function isActiveTeacher(): bool
    {
        return ! $this->isRestricted() && (bool) $this->teacherProfile?->is_active;
    }

    public function isPublicTeacher(): bool
    {
        return $this->isActiveTeacher() && $this->is_public;
    }

    public function wantsEmailNotification(string $field): bool
    {
        if (! in_array($field, UserNotificationPreference::EMAIL_FIELDS, true)) {
            return false;
        }

        $preference = $this->notificationPreference;

        if (! $preference) {
            return $field !== 'email_platform_updates_enabled';
        }

        return (bool) $preference->{$field};
    }

    public function getAvatarAttribute(): ?string
    {
        if ($this->avatar_path) {
            return Storage::disk('public')->url($this->avatar_path);
        }

        return $this->avatar_url;
    }

    public function getInitialsAttribute(): string
    {
        $displayName = trim($this->name !== '' ? $this->name : $this->email);
        $names = preg_split('/\s+/', $displayName) ?: [];

        if ($names === []) {
            return '';
        }

        if (count($names) === 1) {
            return strtoupper(substr($names[0], 0, 1));
        }

        return strtoupper(substr($names[0], 0, 1).substr($names[count($names) - 1], 0, 1));
    }

    /**
     * @return HasMany<UserLanguage, $this>
     */
    public function userLanguages(): HasMany
    {
        return $this->hasMany(UserLanguage::class);
    }

    /**
     * @return HasOne<StudentProfile, $this>
     */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /**
     * @return HasOne<TeacherProfile, $this>
     */
    public function teacherProfile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class);
    }

    /**
     * @return HasMany<TeacherVerificationRequest, $this>
     */
    public function teacherVerificationRequests(): HasMany
    {
        return $this->hasMany(TeacherVerificationRequest::class);
    }

    /**
     * @return HasOne<UserNotificationPreference, $this>
     */
    public function notificationPreference(): HasOne
    {
        return $this->hasOne(UserNotificationPreference::class);
    }

    /**
     * @return HasMany<TeachingOffer, $this>
     */
    public function teachingOffers(): HasMany
    {
        return $this->hasMany(TeachingOffer::class);
    }

    /**
     * @return HasMany<TeacherAvailability, $this>
     */
    public function teacherAvailabilities(): HasMany
    {
        return $this->hasMany(TeacherAvailability::class);
    }

    /**
     * @return HasMany<TeacherAvailabilityException, $this>
     */
    public function teacherAvailabilityExceptions(): HasMany
    {
        return $this->hasMany(TeacherAvailabilityException::class);
    }

    /**
     * @return HasMany<TeachingOfferApplication, $this>
     */
    public function learningApplications(): HasMany
    {
        return $this->hasMany(TeachingOfferApplication::class, 'student_user_id');
    }

    /**
     * @return HasMany<TeachingOfferApplication, $this>
     */
    public function teachingApplications(): HasMany
    {
        return $this->hasMany(TeachingOfferApplication::class, 'teacher_user_id');
    }

    /**
     * @return HasMany<ClassSession, $this>
     */
    public function taughtSessions(): HasMany
    {
        return $this->hasMany(ClassSession::class, 'teacher_user_id');
    }

    /**
     * @return HasMany<ClassSessionAttendee, $this>
     */
    public function sessionAttendances(): HasMany
    {
        return $this->hasMany(ClassSessionAttendee::class);
    }

    /**
     * @return BelongsToMany<Conversation, $this>
     */
    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot(['role', 'last_read_at', 'archived_at', 'muted_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<ConversationParticipant, $this>
     */
    public function conversationParticipants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /**
     * @return HasMany<ConversationMessage, $this>
     */
    public function sentConversationMessages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class, 'sender_user_id');
    }

    /**
     * @return HasMany<ConversationReport, $this>
     */
    public function submittedConversationReports(): HasMany
    {
        return $this->hasMany(ConversationReport::class, 'reporter_user_id');
    }

    /**
     * @return HasMany<TeacherReview, $this>
     */
    public function receivedTeacherReviews(): HasMany
    {
        return $this->hasMany(TeacherReview::class, 'teacher_user_id');
    }

    /**
     * @return HasMany<UserBadge, $this>
     */
    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class);
    }

    /**
     * @return HasMany<TeacherReview, $this>
     */
    public function submittedTeacherReviews(): HasMany
    {
        return $this->hasMany(TeacherReview::class, 'student_user_id');
    }

    /**
     * @return HasMany<ReviewReport, $this>
     */
    public function submittedReviewReports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'reporter_user_id');
    }

    /**
     * @return HasMany<Incident, $this>
     */
    public function reportedIncidents(): HasMany
    {
        return $this->hasMany(Incident::class, 'reported_user_id');
    }

    /**
     * @return HasMany<Incident, $this>
     */
    public function submittedIncidents(): HasMany
    {
        return $this->hasMany(Incident::class, 'reporter_user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_public' => 'boolean',
            'banned_at' => 'datetime',
            'blocked_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
