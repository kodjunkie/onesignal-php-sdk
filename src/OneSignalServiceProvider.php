<?php

namespace Kodjunkie\OnesignalPhpSdk;

use Illuminate\Support\ServiceProvider;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;

/**
 * Class OneSignalServiceProvider.
 */
class OneSignalServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any package services.
     *
     * @return void
     */
    public function boot()
    {
        $this->publishes([
            __DIR__ . '/../config/onesignal.php' => config_path('onesignal.php')
        ], ['onesignal-config', 'config']);
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/onesignal.php', 'onesignal');

        // A closure, or the container would autowire a Guzzle client that the app bound for something else.
        $this->app->bindIf(ClientInterface::class, fn () => new GuzzleHttpClient());

        // Scoped, so the next request or job reads the config again.
        $this->app->scoped(OneSignal::class, function ($app) {
            // The section is missing when the config was cached before the package was installed.
            return new OneSignal($app['config']->get('onesignal') ?? [], $app->make(ClientInterface::class));
        });

        $this->app->alias(OneSignal::class, 'onesignal');
    }
}