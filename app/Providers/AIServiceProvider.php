<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Infrastructure\AI\Providers\AdaptionLabs\AdaptionLabsClient;
use App\Infrastructure\AI\Providers\AdaptionLabs\AdaptionLabsConfig;

class AIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            AdaptionLabsConfig::class,
            fn () => AdaptionLabsConfig::fromConfig()
        );

        $this->app->singleton(
            LLMClientInterface::class,
            AdaptionLabsClient::class
        );
    }
}
