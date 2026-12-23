<?php

namespace Laravel;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Kodjunkie\OnesignalPhpSdk\Facade;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use Orchestra\Testbench\TestCase;

class ServiceProviderTest extends TestCase
{
    private const VARIABLES = ['ONESIGNAL_API_KEY', 'ONESIGNAL_AUTH_KEY', 'ONESIGNAL_APP_ID'];

    private array $history = [];

    protected function setUp(): void
    {
        $this->clearVariables();

        // Nothing listens on this port, so a request that escapes the mock fails instead of reaching OneSignal.
        $_SERVER['HTTPS_PROXY'] = 'http://127.0.0.1:9';
        unset($_SERVER['NO_PROXY'], $_SERVER['no_proxy']);
        putenv('NO_PROXY');
        putenv('no_proxy');

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->clearVariables();
    }

    protected function getPackageProviders($app)
    {
        return $this->discovered('providers');
    }

    protected function getPackageAliases($app)
    {
        return $this->discovered('aliases');
    }

    public function test_it_resolves_one_instance_and_sends_through_the_bound_client()
    {
        $this->boot(['ONESIGNAL_API_KEY' => 'fake-api-key', 'ONESIGNAL_APP_ID' => 'app-1']);
        $this->app->instance(ClientInterface::class, $this->client());

        $oneSignal = $this->app->make(OneSignal::class);

        $this->assertSame($oneSignal, $this->app->make('onesignal'));
        $this->assertSame($oneSignal, Facade::getFacadeRoot());
        $this->assertSame($oneSignal, \OneSignal::getFacadeRoot());

        $this->assertSame('{"id":"ok"}', \OneSignal::notification()->getAll());

        $this->assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame(
            'https://onesignal.com/api/v1/notifications?app_id=app-1&limit=50&offset=0',
            (string)$request->getUri()
        );
        $this->assertSame('Basic fake-api-key', $request->getHeaderLine('Authorization'));
    }

    // What package discovery reads, so the tests use the announced provider and alias.
    private function discovered(string $key): array
    {
        $composer = json_decode(file_get_contents(__DIR__ . '/../../composer.json'), true);

        return $composer['extra']['laravel'][$key];
    }

    private function boot(array $env): void
    {
        $this->clearVariables();

        foreach ($env as $name => $value) {
            $_ENV[$name] = $value;
        }

        $this->refreshApplication();
    }

    private function clearVariables(): void
    {
        foreach (self::VARIABLES as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }
    }

    private function client(): GuzzleHttpClient
    {
        $stack = HandlerStack::create(new MockHandler(array_fill(0, 4, new Response(200, [], '{"id":"ok"}'))));
        $stack->push(Middleware::history($this->history));

        return new GuzzleHttpClient(new Client(['handler' => $stack]));
    }

    private function sentKeys(): array
    {
        return array_map(fn(array $entry) => $entry['request']->getHeaderLine('Authorization'), $this->history);
    }
}
