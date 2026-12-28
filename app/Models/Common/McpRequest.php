<?php

namespace App\Models\Common;

use App\Abstracts\Model;
use App\Models\Auth\ApiKey;
use Illuminate\Database\Eloquent\Prunable;

/**
 * One JSON-RPC message received on the MCP endpoint and what became of it.
 */
class McpRequest extends Model
{
    use Prunable;

    public const STATUS_SUCCESS = 'success';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_ERROR = 'error';

    protected $table = 'mcp_requests';

    protected $fillable = [
        'company_id', 'api_key_id', 'user_id', 'session_id', 'client_name', 'client_version',
        'method', 'tool', 'arguments', 'status', 'reason', 'http_status', 'message', 'response',
        'subject_type', 'subject_id', 'duration_ms', 'ip', 'user_agent', 'created_from', 'created_by',
    ];

    protected $casts = [
        'deleted_at' => 'datetime',
    ];

    public $sortable = ['created_at', 'status', 'method', 'tool', 'duration_ms'];

    public function api_key()
    {
        return $this->belongsTo(ApiKey::class)->withTrashed()->withDefault(['name' => trans('general.na')]);
    }

    public function user()
    {
        return $this->belongsTo(user_model_class())->withDefault(['name' => trans('general.na')]);
    }

    /**
     * Rows past the retention period, removed by the scheduled `model:prune`.
     */
    public function prunable()
    {
        return static::allCompanies()->withTrashed()->where('created_at', '<', now()->subDays((int) config('mcp.log_retention_days', 90)));
    }

    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /** "tools/call · create_invoice" or just the method. */
    public function getActionAttribute(): string
    {
        return $this->tool ? $this->tool : (string) $this->method;
    }

    public function getStatusLabelAttribute(): string
    {
        return trans('mcp.statuses.' . $this->status);
    }

    public function getReasonLabelAttribute(): string
    {
        if (empty($this->reason)) {
            return '';
        }

        $key = 'mcp.reasons.' . $this->reason;
        $label = trans($key);

        return $label === $key ? $this->reason : $label;
    }

    /** Pretty-printed JSON of a stored column, or the raw text when it is not JSON. */
    public function pretty(string $column): string
    {
        $value = (string) $this->{$column};
        $decoded = json_decode($value, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $value;
        }

        return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
