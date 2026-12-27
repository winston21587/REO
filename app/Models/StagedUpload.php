<?php

namespace App\Models;

use App\Enums\DocumentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StagedUpload extends Model
{
    use HasFactory;

    protected $fillable = [
        'token',
        'user_id',
        'protocol_id',
        'document_requirement_id',
        'slot_label',
        'role_scope',
        'disk',
        'storage_key',
        'upload_mode',
        'multipart_upload_id',
        'original_filename',
        'mime_type',
        'extension',
        'size_bytes',
        'total_chunks',
        'uploaded_chunks',
        'sha256',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'role_scope' => DocumentScope::class,
            'size_bytes' => 'integer',
            'total_chunks' => 'integer',
            'uploaded_chunks' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'completed'])
            ->where('expires_at', '<', now());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function protocol(): BelongsTo
    {
        return $this->belongsTo(Protocol::class);
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(DocumentRequirement::class, 'document_requirement_id');
    }
}
