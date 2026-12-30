<?php

namespace AdminPhp\Models;

use AdminPhp\AdminPhp;
use AdminPhp\Database\Factories\UserFactory;
use AdminPhp\Enums\UserRole;
use AdminPhp\Notifications\ResetPasswordNotification;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A person who can log in to the admin, distinct from the users of the site.
 *
 * An invited user has no password until they choose one from the invitation
 * link; a deactivated user can no longer log in but stays the author of
 * what they did.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property UserRole $role
 * @property string|null $two_factor_secret
 * @property array<int, string>|null $two_factor_recovery_codes Hashes of the recovery codes left.
 * @property int|null $two_factor_last_step Period of 30 seconds of the last code accepted.
 * @property Carbon|null $two_factor_enabled_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $deactivated_at
 * @property Carbon|null $created_at
 */
class User extends Model implements AuthenticatableContract, CanResetPassword
{
    use Authenticatable;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasUlids;
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'editor',
    ];

    public function getTable(): string
    {
        return app(AdminPhp::class)->table('users');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_last_step' => 'integer',
            'two_factor_enabled_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    public function hasPendingInvitation(): bool
    {
        return $this->password === null;
    }

    /**
     * Whether a code is asked after the password. Also answers while the migration adding the
     * columns has not run yet, so an update of the package does not lock anyone out.
     */
    public function hasTwoFactor(): bool
    {
        return ($this->getAttributes()['two_factor_enabled_at'] ?? null) !== null;
    }

    /**
     * Whether the configuration requires two-factor authentication from this user. A value it does
     * not know requires it from everybody, rather than being ignored.
     */
    public function requiresTwoFactor(): bool
    {
        $required = config('adminphp.two_factor.required');

        return $required === 'admin' ? $this->isAdmin() : (filter_var($required, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true);
    }

    public function mustTurnOnTwoFactor(): bool
    {
        return ! $this->hasTwoFactor() && $this->requiresTwoFactor();
    }

    public function deactivate(): void
    {
        // A new remember token invalidates the "stay logged in" cookies already handed out.
        $this->forceFill(['deactivated_at' => now()])->setRememberToken(Str::random(60));
        $this->save();
    }

    public function activate(): void
    {
        $this->forceFill(['deactivated_at' => null])->save();
    }

    public function getEmailForPasswordReset(): string
    {
        return $this->email;
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * The logged in user, as the admin front knows it.
     *
     * @return array{id: string, name: string, email: string, role: string, canManageUsers: bool, canManageSettings: bool, hasTwoFactor: bool, requiresTwoFactor: bool, version: string|null}
     */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'canManageUsers' => $this->isAdmin(),
            'canManageSettings' => $this->isAdmin(),
            'hasTwoFactor' => $this->hasTwoFactor(),
            'requiresTwoFactor' => $this->requiresTwoFactor(),
            'version' => AdminPhp::version(),
        ];
    }

    /**
     * A row of the users page.
     *
     * @return array{id: string, name: string, email: string, role: string, roleLabel: string, status: 'active'|'invited'|'deactivated', hasTwoFactor: bool, lastLoginAt: string|null, createdAt: string|null}
     */
    public function toManagementArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'roleLabel' => $this->role->label(),
            'status' => match (true) {
                ! $this->isActive() => 'deactivated',
                $this->hasPendingInvitation() => 'invited',
                default => 'active',
            },
            'hasTwoFactor' => $this->hasTwoFactor(),
            'lastLoginAt' => $this->last_login_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * The tokens the user gave to tools, like MCP clients, to act with their account.
     *
     * @return HasMany<AccessToken, $this>
     */
    public function accessTokens(): HasMany
    {
        return $this->hasMany(AccessToken::class);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
