<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class OfficeSchedule extends Model
{
    use HasFactory;

    public const CACHE_KEY_ACTIVE = 'reo.office_schedules.active';

    public const TYPE_SUBMISSION = 'submission';
    public const TYPE_REVISION = 'revision';
    public const TYPE_CLAIMING = 'claiming';
    public const TYPE_OTHER = 'other';

    /**
     * @var array<string, string>
     */
    public const ACTIVITY_TYPES = [
        self::TYPE_SUBMISSION => 'Application Submission',
        self::TYPE_REVISION => 'Revision Submission',
        self::TYPE_CLAIMING => 'Inquiries & Clearance Claiming',
        self::TYPE_OTHER => 'Other Office Window',
    ];

    protected $fillable = [
        'day_range',
        'activity_title',
        'activity_type',
        'time_window',
        'notes',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->ordered();
    }

    public function typeLabel(): string
    {
        return self::ACTIVITY_TYPES[$this->activity_type] ?? 'Office Window';
    }

    public function typeToneClass(): string
    {
        return match ($this->activity_type) {
            self::TYPE_SUBMISSION => 'reo-status-assigned',
            self::TYPE_REVISION => 'reo-status-triage',
            self::TYPE_CLAIMING => 'reo-status-approved',
            default => 'reo-status-neutral',
        };
    }

    /**
     * Load active weekly schedules using the shared `reo.office_schedules.active`
     * array cache contract consumed by the public landing page.
     *
     * @return Collection<int, array{day_range: string, activity_title: string, activity_type: string, time_window: string, notes: string}>
     */
    public static function cachedActive(): Collection
    {
        try {
            if (! Schema::hasTable('office_schedules')) {
                return collect();
            }

            $rows = Cache::remember(self::CACHE_KEY_ACTIVE, 300, static function (): array {
                return static::query()
                    ->active()
                    ->get()
                    ->map(static fn (self $row): array => [
                        'day_range' => (string) $row->day_range,
                        'activity_title' => (string) $row->activity_title,
                        'activity_type' => (string) ($row->activity_type ?? self::TYPE_OTHER),
                        'time_window' => (string) $row->time_window,
                        'notes' => (string) ($row->notes ?? ''),
                    ])
                    ->values()
                    ->all();
            });

            return collect(is_array($rows) ? $rows : []);
        } catch (\Throwable) {
            return collect();
        }
    }

    public static function forgetActiveCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY_ACTIVE);
        } catch (\Throwable) {
            // Never fail mutations if cache store is temporarily unavailable
        }
    }
}
