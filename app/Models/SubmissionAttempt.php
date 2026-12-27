<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubmissionAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'researcher_id',
        'status',
        'response_code',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'response_code' => 'integer',
        ];
    }

    public function researcher(): BelongsTo
    {
        return $this->belongsTo(Researcher::class);
    }
}
