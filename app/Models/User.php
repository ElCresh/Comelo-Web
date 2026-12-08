<?php

namespace App\Models;

use App\Http\Middleware\SetLocale;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
        'timezone',
        'showcase_threshold_days',
        'notifications_enabled',
        'notification_time',
        'notification_scope',
        'appearance',
    ];

    /**
     * Defaults of the personal settings, as in the database, so new models carry them too.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => 'en',
        'timezone' => 'UTC',
        'showcase_threshold_days' => 7,
        'notifications_enabled' => true,
        'notification_time' => '08:00',
        'notification_scope' => 'due_soon',
        'appearance' => 'system',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'locale',
        'timezone',
        'showcase_threshold_days',
        'notifications_enabled',
        'notification_time',
        'notification_scope',
        'appearance',
        'web_household_id',
        'is_admin',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'showcase_threshold_days' => 'integer',
            'notifications_enabled' => 'boolean',
            'is_admin' => 'boolean',
        ];
    }

    /**
     * Language of the notifications and mails sent to the person: their saved locale when supported.
     */
    public function preferredLocale(): ?string
    {
        return in_array($this->locale, SetLocale::LOCALES, true) ? $this->locale : null;
    }

    /**
     * The admin panel is for administrators with a verified address (when the instance requires one).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin && $this->hasVerifiedEmail();
    }

    /**
     * Email verification applies only when the instance requires it (COMELO_EMAIL_VERIFICATION);
     * otherwise every address counts as verified.
     */
    public function hasVerifiedEmail(): bool
    {
        return ! config('comelo.email_verification') || parent::hasVerifiedEmail();
    }

    /**
     * Sends the verification email only when the instance requires verification.
     */
    public function sendEmailVerificationNotification(): void
    {
        if (config('comelo.email_verification')) {
            parent::sendEmailVerificationNotification();
        }
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    /**
     * Households the user belongs to, with their membership data.
     *
     * @return BelongsToMany<Household, $this>
     */
    public function households(): BelongsToMany
    {
        return $this->belongsToMany(Household::class, 'household_members')
            ->using(HouseholdMember::class)
            ->withPivot(['role', 'notifications_muted', 'joined_at']);
    }
}
