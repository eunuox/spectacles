<?php

namespace App\Infrastructure\AI\Providers\AdaptionLabs;

use App\Exceptions\AIProviderException;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class AdaptionLabsClient implements LLMClientInterface
{
    public function __construct(
        private readonly AdaptionLabsConfig $config,
    ) {}

    public function generate(
        string $instructions,
        string $input,
        array $options = [],
    ): array {
        try {
            $response = Http::baseUrl($this->config->baseUrl)
                ->withToken($this->config->apiKey)
                ->acceptJson()
                ->asJson()
                ->timeout($this->config->timeout)
                ->post('/chat/completions', [
                    'model' => $this->config->model,

                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => $instructions,
                        ],
                        [
                            'role' => 'user',
                            'content' => $input,
                        ],
                    ],

                    // Disable reasoning-token generation.
                    'reasoning_effort' => 'none',

                    'max_tokens' => $options['max_output_tokens'] ?? 1024,
                    'temperature' => $options['temperature'] ?? 0.2,
                    'stream' => false,
                    'store' => false,
                ]);

            if ($response->failed()) {
                throw new AIProviderException(
                    'Adaption Labs request failed: '
                    . $response->status()
                    . ' - '
                    . $response->body()
                );
            }

            $data = $response->json();

            if (
                !is_array($data) ||
                !isset($data['choices'][0]['message']['content'])
            ) {
                throw new AIProviderException(
                    'Adaption Labs returned an invalid chat completion.'
                );
            }

            if ($data['choices'][0]['finish_reason'] === 'length') {
                throw new AIProviderException(
                    'AI response reached the output-token limit.'
                );
            }

            return $data;

        } catch (ConnectionException $exception) {
            throw new AIProviderException(
                'Could not connect to Adaption Labs: '
                . $exception->getMessage(),
                previous: $exception,
            );
        }
    }
}
