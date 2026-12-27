<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProtocolFeedback extends Model
{
    use HasFactory;

    protected $table = 'protocol_feedbacks';

    protected $fillable = [
        'protocol_id',
        'revision_id',
        'user_id',
        'author_role',
        'category',
        'message',
        'missing_requirement_ids',
        'is_visible_to_researcher',
    ];

    protected function casts(): array
    {
        return [
            'missing_requirement_ids' => 'array',
            'is_visible_to_researcher' => 'boolean',
        ];
    }

    public function protocol(): BelongsTo
    {
        return $this->belongsTo(Protocol::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ProtocolRevision::class, 'revision_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
