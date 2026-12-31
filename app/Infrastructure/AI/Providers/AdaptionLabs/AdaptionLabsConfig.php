<?php

namespace App\Infrastructure\AI\Providers\AdaptionLabs;

use App\Exceptions\AIProviderException;

final readonly class AdaptionLabsConfig
{
    public function __construct(
        public string $apiKey,
        public string $baseUrl,
        public string $model,
        public int $timeout,
        public int $maxOutputTokens,
    ) {
        if ($this->apiKey === '') {
            throw new AIProviderException(
                'Adaption Labs API key is not configured.'
            );
        }
    }

    public static function fromConfig(): self
    {
        return new self(
            apiKey: (string) config('services.adaption.api_key'),
            baseUrl: rtrim(
                (string) config('services.adaption.base_url'),
                '/'
            ),
            model: (string) config('services.adaption.model'),
            timeout: (int) config('services.adaption.timeout'),
            maxOutputTokens: (int) config(
                'services.adaption.max_output_tokens'
            ),
        );
    }
}
