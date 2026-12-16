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
 *
 * @property string $id
 * @property string $user_id
 * @property string $name
 * @property string $token
 * @property Carbon|null $last_used_at
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
class AccessToken extends Model
{
    use HasUlids;

    /** Starts every token, so a leaked one is easy to recognize. */
    public const PREFIX = 'adminphp_';

    /** How often the last use of a token is written, in seconds. */
    protected const LAST_USED_PRECISION = 60;

    protected $fillable = ['user_id', 'name', 'token', 'last_used_at'];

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
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * Creates a token for the user.
     *
     * @return array{accessToken: AccessToken, plainTextToken: string}
     */
    public static function issue(User $user, string $name): array
    {
        $plainTextToken = self::PREFIX.Str::random(48);

        $accessToken = static::query()->create([
            'user_id' => $user->getKey(),
            'name' => $name,
            'token' => self::hash($plainTextToken),
        ]);

        return ['accessToken' => $accessToken, 'plainTextToken' => $plainTextToken];
    }

    /**
     * The token matching a plain text one, with its user.
     */
    public static function findByPlainText(string $plainTextToken): ?self
    {
        if (! str_starts_with($plainTextToken, self::PREFIX)) {
            return null;
        }

        return static::query()->with('user')->where('token', self::hash($plainTextToken))->first();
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
