<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewerDocumentRemark extends Model
{
    use HasFactory;

    protected $fillable = [
        'protocol_document_id',
        'reviewer_id',
        'remarks',
        'action_required',
    ];

    protected function casts(): array
    {
        return [
            'action_required' => 'boolean',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ProtocolDocument::class, 'protocol_document_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
