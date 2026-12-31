<?php

namespace App\Models;

use App\Domain\Risk\Enums\RiskLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskAssessment extends Model
{
    protected $fillable = [
        'analysis_id',
        'requirement_id',
        'level',
        'score',
        'explanation',
        'mitigation',
    ];

    protected function casts(): array
    {
        return [
            'level' => RiskLevel::class,
            'score' => 'integer',
        ];
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(Analysis::class);
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(Requirement::class);
    }
}
