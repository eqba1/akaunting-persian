<?php

namespace App\Models\Auth;

use App\Abstracts\Model;
use App\Utilities\Date;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * An API key authenticates a request as one user, against exactly one company.
 *
 * The secret is shown once when the key is created and never stored: only its
 * SHA-256 hash is kept, alongside a plaintext prefix used to find the row.
 */
class ApiKey extends Model
{
    protected $table = 'api_keys';

    /**
     * Attributes that should be mass-assignable.
     *
     * @var array
     */
    protected $fillable = [
        'company_id', 'user_id', 'name', 'prefix', 'token',
        'last_used_at', 'expires_at', 'enabled', 'mcp_scope', 'created_from', 'created_by',
    ];

    /** MCP access: the key may call read-only tools. */
    public const MCP_READ = 'read';

    /** MCP access: the key may also call tools that create or change records. */
    public const MCP_WRITE = 'write';

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'enabled'      => 'boolean',
        'last_used_at' => 'datetime',
        'expires_at'   => 'datetime',
        'deleted_at'   => 'datetime',
    ];

    /**
     * The attributes that should be hidden.
     *
     * The hash is never useful to a caller and must not leak into a response.
     *
     * @var array
     */
    protected $hidden = ['token'];

    /**
     * Sortable columns.
     *
     * @var array
     */
    public $sortable = ['name', 'prefix', 'last_used_at', 'expires_at', 'enabled'];

    /**
     * Number of random characters in the secret, after the prefix.
     */
    public const SECRET_LENGTH = 32;

    public function user()
    {
        return $this->belongsTo('App\Models\Auth\User', 'user_id');
    }

    public function company()
    {
        return $this->belongsTo('App\Models\Common\Company', 'company_id');
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', 1);
    }

    public function scopeDisabled($query)
    {
        return $query->where('enabled', 0);
    }

    /**
     * Keys that are neither disabled nor past their expiry date.
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('enabled', 1)
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', Date::now());
            });
    }

    /**
     * Number of leading random characters kept in the plaintext prefix.
     */
    public const PREFIX_LENGTH = 6;

    /**
     * Mint a new secret for a company.
     *
     * Returns the plaintext secret to show the admin once, plus the prefix and
     * hash to persist. The secret itself is never stored.
     *
     * @return array{secret: string, prefix: string, token: string}
     */
    public static function mint(int $company_id): array
    {
        $random = Str::random(static::SECRET_LENGTH);
        $secret = 'ak_' . $company_id . '_' . $random;

        return [
            'secret' => $secret,
            'prefix' => 'ak_' . $company_id . '_' . Str::substr($random, 0, static::PREFIX_LENGTH),
            'token'  => static::hash($secret),
        ];
    }

    /**
     * The lookup handle for an incoming secret, or null when it is not our format.
     */
    public static function prefixFor(string $secret): ?string
    {
        $pattern = '/^(ak_\d+_.{' . static::PREFIX_LENGTH . '})/';

        return preg_match($pattern, $secret, $matches) ? $matches[1] : null;
    }

    /**
     * The company encoded in a secret, or null when it is not our format.
     */
    public static function companyIdIn(string $secret): ?int
    {
        return preg_match('/^ak_(\d+)_/', $secret, $matches) ? (int) $matches[1] : null;
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public function allowsMcp(): bool
    {
        return in_array($this->mcp_scope, [static::MCP_READ, static::MCP_WRITE], true);
    }

    public function allowsMcpWrites(): bool
    {
        return $this->mcp_scope === static::MCP_WRITE;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->enabled && ! $this->isExpired();
    }

    /**
     * Record usage, at most once a minute.
     *
     * A busy integration would otherwise write to this row on every request.
     */
    public function touchLastUsed(): void
    {
        if ($this->last_used_at !== null && $this->last_used_at->diffInSeconds(Date::now()) < 60) {
            return;
        }

        static::withoutGlobalScopes()
            ->where('id', $this->id)
            ->update(['last_used_at' => Date::now()]);
    }
}
