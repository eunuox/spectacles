<?php

namespace App\Application\DTOs\Requirements;

use App\Domain\Requirements\Enums\RequirementStatus;
use App\Application\DTOs\Evidence\EvidenceData;

final readonly class RequirementData
{
    /**
     * @param EvidenceData[] $evidence
     */
    public function __construct(
        public string $description,
        public RequirementStatus $status,
        public array $evidence = [],
        public ?string $rationale = null,
        public int $sortOrder = 0,
    ) {}
}
