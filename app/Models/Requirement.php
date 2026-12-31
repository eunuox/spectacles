<?php

namespace App\Models;

use App\Domain\Requirements\Enums\RequirementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Requirement extends Model
{
    protected $fillable = [
        'analysis_id',
        'description',
        'status',
        'source_phrase',
        'rationale',
        'evidence',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'status' => RequirementStatus::class,
            'evidence' => 'array',
        ];
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(Analysis::class);
    }

    public function riskAssessments(): HasMany
    {
        return $this->hasMany(RiskAssessment::class);
    }

    public function clarificationQuestions(): HasMany
    {
        return $this->hasMany(ClarificationQuestion::class);
    }
}
