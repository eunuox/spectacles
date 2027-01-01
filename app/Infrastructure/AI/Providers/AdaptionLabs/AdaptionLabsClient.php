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
            // Resolve output limit from explicit options first,
            // then fall back to Laravel application configuration.
            $maxOutputTokens = (int) (
                $options['max_output_tokens']
                ?? config('services.adaption.max_output_tokens', 32768)
            );

            $maxOutputTokens = max(1, $maxOutputTokens);

            $temperature = (float) (
                $options['temperature'] ?? 0.2
            );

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

                    'reasoning_effort' => 'none',

                    'max_tokens' => $maxOutputTokens,

                    'temperature' => $temperature,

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
                !isset($data['choices'][0]['message'])
            ) {
                throw new AIProviderException(
                    'Adaption Labs returned an invalid chat completion.'
                );
            }

            $choice = $data['choices'][0];

            $finishReason = $choice['finish_reason'] ?? null;

            if ($finishReason === 'length') {
                throw new AIProviderException(
                    "AI response reached the output-token limit "
                    . "({$maxOutputTokens} tokens)."
                );
            }

            $content = $choice['message']['content'] ?? null;

            if (!is_string($content) || trim($content) === '') {
                throw new AIProviderException(
                    'Adaption Labs returned an empty AI response.'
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
