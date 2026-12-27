<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentRequirement extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'description',
        'file_type',
        'is_mandatory',
        'is_multiple',
        'is_viewable_for_reviewer',
        'is_downloadable_for_reviewer',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_mandatory' => 'boolean',
            'is_multiple' => 'boolean',
            'is_viewable_for_reviewer' => 'boolean',
            'is_downloadable_for_reviewer' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        $map = config('reo.uploads.allowed_extensions_by_type', []);

        return $map[$this->file_type] ?? ['pdf'];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProtocolDocument::class);
    }
}
