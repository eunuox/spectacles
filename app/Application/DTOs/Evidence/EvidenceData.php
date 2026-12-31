<?php

namespace App\Application\DTOs\Evidence;

final readonly class EvidenceData
{
    public function __construct(
        public string $sourcePhrase,
        public ?string $context = null,
        public ?int $startOffset = null,
        public ?int $endOffset = null,
        public bool $isVerbatim = true,
    ) {}
}
