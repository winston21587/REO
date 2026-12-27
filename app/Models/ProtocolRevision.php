<?php

namespace App\Models;

use App\Enums\RevisionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProtocolRevision extends Model
{
    use HasFactory;

    protected $fillable = [
        'protocol_id',
        'round_number',
        'status',
        'researcher_notes',
        'secretariat_notes',
        'submitted_at',
        'screened_by',
        'screened_at',
    ];

    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'status' => RevisionStatus::class,
            'submitted_at' => 'datetime',
            'screened_at' => 'datetime',
        ];
    }

    public function protocol(): BelongsTo
    {
        return $this->belongsTo(Protocol::class);
    }

    public function screener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'screened_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProtocolDocument::class, 'revision_id');
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(ProtocolFeedback::class, 'revision_id');
    }
}
