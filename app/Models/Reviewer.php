<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reviewer extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'expertise',
        'affiliation',
        'show_researcher_identity',
        'is_available',
    ];

    protected function casts(): array
    {
        return [
            'show_researcher_identity' => 'boolean',
            'is_available' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ProtocolReviewerAssignment::class, 'reviewer_id', 'user_id');
    }
}
