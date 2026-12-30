<?php

namespace AdminPhp\Models;

use AdminPhp\AdminPhp;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A token an admin user gives to a tool, like an MCP client, to act with their account.
 * Only its SHA-256 hash is stored: the token itself is shown once, when it is issued.
 * It always expires, and only reads the content unless it is issued with writing.
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property string $token
 * @property bool $can_write
 * @property Carbon|null $last_used_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
class AccessToken extends Model
{
    use HasUlids;

    /** Starts every token, so a leaked one is easy to recognize. */
    public const PREFIX = 'adminphp_';

    /** How long a token may last, in days. */
    public const LIFETIMES = [30, 90, 365];

    public const DEFAULT_LIFETIME = 90;

    /** How often the last use of a token is written, in seconds. */
    protected const LAST_USED_PRECISION = 60;

    protected $fillable = ['user_id', 'name', 'token', 'can_write', 'last_used_at', 'expires_at'];

    protected $hidden = ['token'];

    public function getTable(): string
    {
        return app(AdminPhp::class)->table('access_tokens');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'can_write' => 'boolean',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Creates a token for the user, reading only unless told otherwise.
     *
     * @return array{accessToken: AccessToken, plainTextToken: string}
     */
    public static function issue(User $user, string $name, int $days = self::DEFAULT_LIFETIME, bool $canWrite = false): array
    {
        $plainTextToken = self::PREFIX.Str::random(48);

        $accessToken = static::query()->create([
            'user_id' => $user->getKey(),
            'name' => $name,
            'token' => self::hash($plainTextToken),
            'can_write' => $canWrite,
            'expires_at' => now()->addDays($days),
        ]);

        return ['accessToken' => $accessToken, 'plainTextToken' => $plainTextToken];
    }

    /**
     * The token matching a plain text one, with its user, unless it has expired.
     */
    public static function findByPlainText(string $plainTextToken): ?self
    {
        if (! str_starts_with($plainTextToken, self::PREFIX)) {
            return null;
        }

        return static::query()
            ->with('user')
            ->where('token', self::hash($plainTextToken))
            ->where('expires_at', '>', now())
            ->first();
    }

    public static function hash(string $plainTextToken): string
    {
        return hash('sha256', $plainTextToken);
    }

    /**
     * Notes that the token was just used, at most once a minute to spare the database.
     */
    public function touchLastUsed(): void
    {
        if ($this->last_used_at === null || $this->last_used_at->lt(now()->subSeconds(self::LAST_USED_PRECISION))) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }

    public function isExpired(): bool
    {
        return $this->expires_at === null || $this->expires_at->isPast();
    }

    /**
     * The token as the account page lists it, never with the token itself.
     *
     * @return array{id: string, name: string, canWrite: bool, isExpired: bool, expiresAt: string|null, lastUsedAt: string|null}
     */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'canWrite' => $this->can_write,
            'isExpired' => $this->isExpired(),
            'expiresAt' => $this->expires_at?->toIso8601String(),
            'lastUsedAt' => $this->last_used_at?->toIso8601String(),
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
