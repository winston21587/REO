<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProtocolReviewerAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'protocol_id',
        'reviewer_id',
        'revision_round',
        'assigned_by',
        'blind_slot_number',
        'status',
        'decision',
        'summary_remarks',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'revision_round' => 'integer',
            'blind_slot_number' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function getBlindLabelAttribute(): string
    {
        return 'Reviewer ' . ($this->blind_slot_number ?: 1);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function protocol(): BelongsTo
    {
        return $this->belongsTo(Protocol::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
