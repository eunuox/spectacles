<?php

namespace App\Application\DTOs\Risk;

use App\Domain\Risk\Enums\RiskLevel;

final readonly class RiskAssessmentData
{
    public function __construct(
        public RiskLevel $level,
        public int $score,
        public string $explanation,
        public ?string $mitigation = null,
    ) {}
}
