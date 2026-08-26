<?php

namespace App\Providers;

use App\Models\Note;
use App\Observers\NoteObserver;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureRateLimiting();

        Note::observe(NoteObserver::class);
    }

    /**
     * Stricter limiter for endpoints that call out to the OpenAI API,
     * so a single client can't burn through API credits or hit OpenAI's
     * own rate limits on our behalf.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('ai', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });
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
