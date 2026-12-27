<?php

namespace App\Models;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Protocol extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'protocol_code',
        'reoc_code',
        'researcher_id',
        'research_category_id',
        'project_type',
        'category_name_snapshot',
        'category_fee_snapshot',
        'research_type',
        'study_title',
        'adviser_name',
        'status',
        'review_type',
        'ai_suggested_review_type',
        'ai_confidence',
        'ai_reasoning',
        'or_number',
        'or_status',
        'or_rejection_remarks',
        'or_verified_by',
        'or_verified_at',
        'cv_status',
        'cv_remarks',
        'hardcopy_received_at',
        'hardcopy_received_by',
        'chair_decision',
        'chair_synthesis_notes',
        'approved_at',
        'expires_at',
        'current_revision_round',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProtocolStatus::class,
            'review_type' => ReviewType::class,
            'ai_suggested_review_type' => ReviewType::class,
            'or_status' => OrStatus::class,
            'category_fee_snapshot' => 'decimal:2',
            'ai_confidence' => 'decimal:2',
            'or_verified_at' => 'datetime',
            'hardcopy_received_at' => 'datetime',
            'approved_at' => 'datetime',
            'expires_at' => 'datetime',
            'current_revision_round' => 'integer',
        ];
    }

    public function getDisplayCodeAttribute(): string
    {
        if ($this->reoc_code) {
            return $this->reoc_code;
        }
        if ($this->protocol_code) {
            return $this->protocol_code;
        }

        $year = ($this->created_at ?? now())->format('Y');

        return sprintf('%s-%s-%04d', config('reo.certificate.code_prefix', 'REO'), $year, $this->id);
    }

    public function researcher(): BelongsTo
    {
        return $this->belongsTo(Researcher::class);
    }

    public function researchCategory(): BelongsTo
    {
        return $this->belongsTo(ResearchCategory::class);
    }

    public function orVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'or_verified_by');
    }

    public function hardcopyReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hardcopy_received_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ProtocolRevision::class)->orderBy('round_number');
    }

    public function latestRevision(): HasOne
    {
        return $this->hasOne(ProtocolRevision::class)->latestOfMany('round_number');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProtocolDocument::class);
    }

    public function currentDocuments(): HasMany
    {
        return $this->hasMany(ProtocolDocument::class)->where('is_current', true);
    }

    public function officialDocuments(): HasMany
    {
        return $this->hasMany(ProtocolDocument::class)->whereIn('role_scope', [
            DocumentScope::RecommendationLetter->value,
            DocumentScope::CoverLetter->value,
            DocumentScope::ClearanceCertificate->value,
        ]);
    }

    public function reviewerAssignments(): HasMany
    {
        return $this->hasMany(ProtocolReviewerAssignment::class)->orderBy('blind_slot_number');
    }

    public function reviewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'protocol_reviewer_assignments', 'protocol_id', 'reviewer_id')
            ->withPivot(['revision_round', 'assigned_by', 'blind_slot_number', 'status', 'decision', 'summary_remarks', 'completed_at'])
            ->withTimestamps();
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(ProtocolFeedback::class)->latest();
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ProtocolAuditLog::class)->latest();
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->latest('appointment_date');
    }

    public function agendaItems(): HasMany
    {
        return $this->hasMany(MeetingAgendaItem::class);
    }

    /**
     * SOP 4.3 anonymized reviewer alias for researcher-facing views.
     */
    public function blindReviewerLabel(int $reviewerUserId): string
    {
        $assignment = $this->relationLoaded('reviewerAssignments')
            ? $this->reviewerAssignments->firstWhere('reviewer_id', $reviewerUserId)
            : $this->reviewerAssignments()->where('reviewer_id', $reviewerUserId)->first();

        $slot = $assignment?->blind_slot_number ?? 1;

        return "Reviewer {$slot}";
    }
}
