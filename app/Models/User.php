<?php

namespace App\Models;

use App\Notifications\Auth\ResetPasswordNotification;
use App\Notifications\Auth\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar, HasEmailAuthentication, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable, SoftDeletes;

    /** Roles and permissions all live on the `web` guard; the `admin` guard reuses them. */
    protected string $guard_name = 'web';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
    ];

    protected $fillable = [
        'name', 'email', 'password', 'phone', 'avatar', 'status', 'locale', 'admin_locale', 'currency', 'country',
        'email_marketing_consent', 'email_marketing_consent_at', 'phone_marketing_consent', 'phone_marketing_consent_at',
        'source', 'last_login_at', 'last_login_ip',
    ];

    protected $hidden = [
        'password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_marketing_consent' => 'boolean',
            'email_marketing_consent_at' => 'datetime',
            'phone_marketing_consent' => 'boolean',
            'phone_marketing_consent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'has_email_authentication' => 'boolean',
            'must_set_password' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Any password change (account page, reset link, set-password page) means the customer chose their own,
        // unless the same save sets the flag on purpose (a generated password at checkout).
        static::saving(function (User $user) {
            if ($user->exists && $user->isDirty('password') && ! $user->isDirty('must_set_password')) {
                $user->must_set_password = false;
            }
        });
    }

    /** Has no password, or still the one generated at checkout. */
    public function needsPassword(): bool
    {
        return ! $this->hasPassword() || $this->must_set_password;
    }

    // ---------------------------------------------------------------- relations

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Wishlist (saved products). */
    public function affiliate(): HasOne
    {
        return $this->hasOne(Affiliate::class);
    }

    public function wishlist(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'wishlists')->withPivot('created_at')->orderByPivot('created_at', 'desc');
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }

    // ---------------------------------------------------------------- roles

    /** Names of roles that may sign in to the admin panel. */
    public static function staffRoles(): array
    {
        return collect(config('shebafile.roles'))->filter(fn ($r) => $r['staff'] ?? false)->keys()->all();
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function isStaff(): bool
    {
        // Custom roles created in the panel count as staff unless they are the customer role.
        return $this->roles->contains(fn ($role) => $role->name !== 'customer');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function hasPassword(): bool
    {
        return filled($this->getAuthPassword());
    }

    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereHas('roles', fn ($q) => $q->where('name', '!=', 'customer'));
    }

    public function scopeCustomers(Builder $query): Builder
    {
        return $query->whereDoesntHave('roles', fn ($q) => $q->where('name', '!=', 'customer'));
    }

    // ---------------------------------------------------------------- Filament

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isActive() && $this->isStaff();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar ?: null;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }

    public function hasEmailAuthentication(): bool
    {
        return (bool) $this->has_email_authentication;
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->has_email_authentication = $condition;
        $this->save();
    }

    // ---------------------------------------------------------------- notifications

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /** E-mails go out in the customer's language. */
    public function preferredLocale(): ?string
    {
        return $this->locale ?: null;
    }

    // ---------------------------------------------------------------- activity log

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'status', 'email_verified_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('users');
    }
}
