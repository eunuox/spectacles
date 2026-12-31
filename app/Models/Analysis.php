<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Analysis extends Model
{
    protected $fillable = [
        'source_request',
        'status',
        'result_summary',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(Requirement::class);
    }

    public function riskAssessments(): HasMany
    {
        return $this->hasMany(RiskAssessment::class);
    }

    public function clarificationQuestions(): HasMany
    {
        return $this->hasMany(ClarificationQuestion::class);
    }

    public function brief(): HasOne
    {
        return $this->hasOne(Brief::class);
    }
}
