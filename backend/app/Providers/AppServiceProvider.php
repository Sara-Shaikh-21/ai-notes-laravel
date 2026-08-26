<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Bind a Summarizer implementation based on configuration. By default we
        // use the native Mistral provider. The concrete implementation is
        // tolerant about response shapes so it can work with different Mistral
        // hosting providers. Configure options in config/ai.php and via env.
        $this->app->singleton(\App\Services\SummarizerInterface::class, function ($app) {
            $provider = config('ai.summarizer.provider', 'mistral');

            if ($provider === 'mistral') {
                return new \App\Services\MistralSummarizer(config('ai.summarizer.mistral', []));
            }

            if ($provider === 'huggingface') {
                // A different implementation could be added for Hugging Face.
                return new \App\Services\MistralSummarizer(array_merge(config('ai.summarizer.huggingface', []), ['api_base' => 'https://api-inference.huggingface.co']));
            }

            throw new \RuntimeException("Unsupported AI summarizer provider: {$provider}");
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
