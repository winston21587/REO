<?php

namespace App\Models;

use App\Enums\DocumentScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProtocolDocument extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'protocol_id',
        'revision_id',
        'document_requirement_id',
        'slot_label_snapshot',
        'role_scope',
        'version',
        'supersedes_document_id',
        'is_current',
        'disk',
        'storage_key',
        'original_filename',
        'mime_type',
        'extension',
        'size_bytes',
        'sha256',
        'uploaded_by',
        'is_visible_to_researcher',
    ];

    protected function casts(): array
    {
        return [
            'role_scope' => DocumentScope::class,
            'version' => 'integer',
            'is_current' => 'boolean',
            'size_bytes' => 'integer',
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

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(DocumentRequirement::class, 'document_requirement_id');
    }

    public function supersededDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_document_id');
    }

    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewerRemarks(): HasMany
    {
        return $this->hasMany(ReviewerDocumentRemark::class);
    }

    public function isPdf(): bool
    {
        return strtolower($this->extension) === 'pdf';
    }

    public function isImage(): bool
    {
        return in_array(strtolower($this->extension), ['jpg', 'jpeg', 'png', 'webp'], true);
    }

    public function isWord(): bool
    {
        return in_array(strtolower($this->extension), ['doc', 'docx'], true);
    }

    public function getHumanSizeAttribute(): string
    {
        if ($this->size_bytes >= 1048576) {
            return number_format($this->size_bytes / 1048576, 2) . ' MB';
        }

        return number_format(max(1, $this->size_bytes) / 1024, 1) . ' KB';
    }
}
