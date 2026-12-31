<?php

namespace App\Application\DTOs\Analysis;

final readonly class AnalysisInputData
{
    public function __construct(
        public string $sourceRequest,
    ) {}
}
