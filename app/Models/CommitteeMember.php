<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommitteeMember extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'position_label',
        'signature_path',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getFormattedSignatoryNameAttribute(): string
    {
        $name = $this->user?->full_name ?? '';

        return trim(implode(' ', array_filter([$this->title, $name])));
    }
}
