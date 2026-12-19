<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Jetstream\JetstreamConnection;
use App\Services\Jetstream\WebSocketJetstreamConnection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(JetstreamConnection::class, fn (): JetstreamConnection => new WebSocketJetstreamConnection(
            hosts: array_values(config()->array('services.jetstream.hosts')),
            timeoutSeconds: config()->integer('services.jetstream.timeout'),
        ));
    }

    public function boot(): void
    {
        $this->configureDefaults();

        if ($this->app->runningInConsole()) {
            DevCommands::artisan('schedule:work', 'scheduler');
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    private function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        $production = app()->isProduction();
        DB::prohibitDestructiveCommands($production);

        if (app()->runningUnitTests()) {
            Http::preventStrayRequests();
        }

        Model::shouldBeStrict(! $production);

        Password::defaults(static fn (): ?Password => $production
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
