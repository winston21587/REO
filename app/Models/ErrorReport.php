<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErrorReport extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_RESOLVED = 'resolved';

    /**
     * @var list<string>
     */
    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_ACKNOWLEDGED,
        self::STATUS_RESOLVED,
    ];

    protected $fillable = [
        'reference_code',
        'user_id',
        'user_role',
        'status',
        'http_status',
        'url',
        'method',
        'route_name',
        'exception_class',
        'error_message',
        'stack_trace',
        'user_notes',
        'user_agent',
        'context',
        'resolved_by',
        'resolved_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'context' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACKNOWLEDGED => 'Acknowledged',
            self::STATUS_RESOLVED => 'Resolved',
            default => 'Open',
        };
    }

    public function statusToneClass(): string
    {
        return match ($this->status) {
            self::STATUS_ACKNOWLEDGED => 'reo-status-triage',
            self::STATUS_RESOLVED => 'reo-status-approved',
            default => 'reo-status-action',
        };
    }

    public static function generateReferenceCode(): string
    {
        $year = now()->format('Y');
        $prefix = "ERR-{$year}-";

        $latestCode = static::query()
            ->where('reference_code', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('reference_code');

        $nextSeq = 1;
        if (is_string($latestCode) && str_starts_with($latestCode, $prefix)) {
            $suffix = substr($latestCode, strlen($prefix));
            if (ctype_digit($suffix)) {
                $nextSeq = ((int) $suffix) + 1;
            }
        }

        do {
            $candidate = sprintf('%s%04d', $prefix, $nextSeq);
            $nextSeq++;
        } while (static::query()->where('reference_code', $candidate)->exists());

        return $candidate;
    }
}
