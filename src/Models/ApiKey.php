<?php

namespace Uniparticle\FilamentEngagement\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A credential for the reporting API, held by another system such as a marketing dashboard. */
class ApiKey extends Model
{
    /** Totals and per-content figures, with no personal data. */
    public const REPORTS = 'reports';

    /** Lists of users with their names and units. */
    public const USERS = 'users';

    /** Creating, changing and refreshing segments. */
    public const SEGMENTS = 'segments';

    /** Sending push campaigns. */
    public const SEND = 'send';

    private const PREFIX = 'eng_';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'abilities'    => 'array',
        'expires_at'   => 'datetime',
        'revoked_at'   => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('engagement.reports.keys_table');
    }

    public function getConnectionName(): ?string
    {
        return config('engagement.connection');
    }

    /**
     * @param array<int, string> $abilities
     * @return array{0: self, 1: string}  [the stored key, the secret to show once]
     */
    public static function issue(string $name, array $abilities, ?DateTimeInterface $expiresAt = null): array
    {
        $token = self::PREFIX . Str::random(48);

        $key = self::query()->create([
            'name'       => $name,
            'token_hash' => hash('sha256', $token),
            'abilities'  => array_values($abilities),
            'expires_at' => $expiresAt,
        ]);

        return [$key, $token];
    }

    /** The key for this secret, if it exists and may still be used. */
    public static function usable(?string $token): ?self
    {
        if ($token === null || ! str_starts_with($token, self::PREFIX)) {
            return null;
        }

        $key = self::query()->where('token_hash', hash('sha256', $token))->first();

        return $key !== null && $key->status() === 'active' ? $key : null;
    }

    public function status(): string
    {
        return match (true) {
            $this->revoked_at !== null                            => 'revoked',
            $this->expires_at !== null && $this->expires_at->isPast() => 'expired',
            default                                               => 'active',
        };
    }

    public function allows(string $ability): bool
    {
        return in_array($ability, $this->abilities ?? [], true);
    }
}
