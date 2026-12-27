<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Researcher extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'affiliation_type',
        'college_id',
        'department_id',
        'program_id',
        'college_name',
        'department_name',
        'program_name',
        'contact_number',
    ];

    public function isExternal(): bool
    {
        return $this->affiliation_type === 'external';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function protocols(): HasMany
    {
        return $this->hasMany(Protocol::class);
    }

    public function submissionAttempts(): HasMany
    {
        return $this->hasMany(SubmissionAttempt::class);
    }

    public function getResolvedCollegeNameAttribute(): ?string
    {
        return $this->college?->name ?? $this->college_name;
    }

    public function getResolvedDepartmentNameAttribute(): ?string
    {
        return $this->department?->name ?? $this->department_name;
    }

    public function getResolvedProgramNameAttribute(): ?string
    {
        return $this->program?->name ?? $this->program_name;
    }
}
