<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * Customer API key pair (WP-19, spec §2.14.1).
 *
 * `public_key` identifies the key on the wire; the secret lives as a SHA-256
 * hash (pair/Bearer verification) plus an encrypted copy (HMAC signature
 * verification). Revoking = deleting the row; regeneration swaps both secret
 * columns atomically via ApiKeyService.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $name
 * @property string $public_key
 * @property string $secret_hash
 * @property string $secret_encrypted
 * @property list<string>|null $ip_whitelist
 * @property list<string>|null $scopes
 * @property Carbon|null $last_used_at
 */
class ApiKey extends Model
{
    use BelongsToCustomer;
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ip_whitelist' => 'array',
            'scopes' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(ApiRequestLog::class);
    }

    /** Constant-time verification of a presented plaintext secret. */
    public function secretMatches(string $secret): bool
    {
        return hash_equals($this->secret_hash, hash('sha256', $secret));
    }

    /** Plaintext secret for HMAC recomputation — never expose in responses. */
    public function plainSecret(): string
    {
        return Crypt::decryptString($this->secret_encrypted);
    }

    /**
     * @return list<string>
     */
    public function ipWhitelist(): array
    {
        return array_values(array_filter(array_map(
            static fn ($entry): string => trim((string) $entry),
            $this->ip_whitelist ?? [],
        ), static fn (string $entry): bool => $entry !== ''));
    }
}
