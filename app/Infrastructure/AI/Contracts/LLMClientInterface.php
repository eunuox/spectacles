<?php

namespace App\Infrastructure\AI\Contracts;

interface LLMClientInterface
{
    public function generate(
        string $instructions,
        string $input,
        array $options = [],
    ): array;
}
