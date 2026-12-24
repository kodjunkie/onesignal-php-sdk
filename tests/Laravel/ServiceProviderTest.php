<?php

namespace Laravel;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidConfigurationException;
use Kodjunkie\OnesignalPhpSdk\Facade;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

// Stands for a provider of the app, listed before or after the SDK's.
class RegistrationProvider extends ServiceProvider
{
    public static ?\Closure $registration = null;

    public function register()
    {
        (self::$registration)($this->app);
    }
}

class ServiceProviderTest extends TestCase
{
    private const VARIABLES = ['ONESIGNAL_API_KEY', 'ONESIGNAL_AUTH_KEY', 'ONESIGNAL_APP_ID'];

    private array $history = [];

    // Replaces the provider list of composer.json.
    private ?array $providers = null;

    // Runs after the providers have registered and before they boot.
    private ?\Closure $environment = null;

    private ?string $configCache = null;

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
        RegistrationProvider::$registration = null;

        if ($this->configCache !== null) {
            unset($_ENV['APP_CONFIG_CACHE'], $_SERVER['APP_CONFIG_CACHE']);
            unlink($this->configCache);
        }
    }

    protected function getPackageProviders($app)
    {
        return $this->providers ?? $this->discovered('providers');
    }

    protected function getPackageAliases($app)
    {
        return $this->discovered('aliases');
    }

    protected function defineEnvironment($app)
    {
        if ($this->environment !== null) {
            ($this->environment)($app);
        }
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

    public static function singleKeys(): array
    {
        $organizationKey = ['ONESIGNAL_AUTH_KEY' => 'fake-org-key', 'ONESIGNAL_APP_ID' => 'app-1'];

        return [
            'only the API key' => [
                ['ONESIGNAL_API_KEY' => 'fake-api-key', 'ONESIGNAL_APP_ID' => 'app-1'],
                'notification', 'Basic fake-api-key', 'app', 'auth_key',
            ],
            'only the Organization key' => [$organizationKey, 'app', 'Basic fake-org-key', 'notification', 'api_key'],
            'an empty API key' => [
                ['ONESIGNAL_API_KEY' => ''] + $organizationKey,
                'app', 'Basic fake-org-key', 'notification', 'api_key',
            ],
        ];
    }

    #[DataProvider('singleKeys')]
    public function test_it_needs_only_the_key_a_call_uses(
        array $env,
        string $works,
        string $sent,
        string $refused,
        string $missing
    ) {
        $this->boot($env);
        $this->app->instance(ClientInterface::class, $this->client());

        \OneSignal::{$works}()->getAll();
        $this->assertMissing($missing, fn() => \OneSignal::{$refused}()->getAll());

        $this->assertSame([$sent], $this->sentKeys());
    }

    public function test_it_resolves_without_a_config_section()
    {
        $this->bootWithCachedConfig(['ONESIGNAL_API_KEY' => 'fake-api-key'], null);
        $this->app->instance(ClientInterface::class, $this->client());

        $this->assertNull($this->app['config']->get('onesignal'));
        $oneSignal = $this->app->make(OneSignal::class);

        $this->assertMissing('api_key', fn() => $oneSignal->notification()->getAll('app-1'));
        $this->assertMissing('auth_key', fn() => $oneSignal->app()->getAll());
        $this->assertSame([], $this->history);
    }

    public function test_it_reads_one_key_from_a_cached_config()
    {
        $this->bootWithCachedConfig(
            ['ONESIGNAL_API_KEY' => 'fake-api-key', 'ONESIGNAL_AUTH_KEY' => 'fake-org-key'],
            ['api_key' => 'cached-api-key', 'app_id' => 'cached-app-1']
        );
        $this->app->instance(ClientInterface::class, $this->client());

        \OneSignal::notification()->getAll();
        $this->assertMissing('auth_key', fn() => \OneSignal::app()->getAll());

        $this->assertSame(['Basic cached-api-key'], $this->sentKeys());
    }

    public static function providerOrders(): array
    {
        $rows = [];

        foreach (['bind', 'singleton', 'instance'] as $method) {
            $rows["$method before the SDK"] = [$method, true];
            $rows["$method after the SDK"] = [$method, false];
        }

        return $rows;
    }

    #[DataProvider('providerOrders')]
    public function test_it_prefers_the_apps_client_in_any_provider_order(string $method, bool $before)
    {
        $client = $this->client();
        RegistrationProvider::$registration = fn($app) => $app->{$method}(
            ClientInterface::class,
            $method === 'instance' ? $client : fn() => $client
        );
        $sdk = $this->discovered('providers');
        $this->providers = $before ? [RegistrationProvider::class, ...$sdk] : [...$sdk, RegistrationProvider::class];
        $this->boot([
            'ONESIGNAL_API_KEY' => 'fake-api-key',
            'ONESIGNAL_AUTH_KEY' => 'fake-org-key',
            'ONESIGNAL_APP_ID' => 'app-1',
        ]);

        // Before any call, so a client that is not the app's never gets to send.
        $this->assertSame($client, $this->app->make(ClientInterface::class));

        \OneSignal::app()->getAll();
        \OneSignal::notification()->getAll();

        $this->assertSame(['Basic fake-org-key', 'Basic fake-api-key'], $this->sentKeys());
    }

    // The one test of the SDK's default client. It makes no call.
    public function test_it_ignores_a_guzzle_client_bound_for_something_else()
    {
        $this->boot(['ONESIGNAL_API_KEY' => 'fake-api-key']);
        $foreign = new Client(['base_uri' => 'https://example.com/']);
        $this->app->instance(\GuzzleHttp\ClientInterface::class, $foreign);

        $client = $this->app->make(ClientInterface::class);

        $this->assertInstanceOf(GuzzleHttpClient::class, $client);
        $property = new \ReflectionProperty(GuzzleHttpClient::class, 'client');
        $this->assertNotSame($foreign, $property->getValue($client));
    }

    // Only the scope is reset. A queue worker also clears the facade, a long-running HTTP server does not.
    public function test_it_reads_the_config_again_in_a_new_scope()
    {
        $this->boot(['ONESIGNAL_API_KEY' => 'fake-tenant-a', 'ONESIGNAL_APP_ID' => 'app-1']);
        $this->app->instance(ClientInterface::class, $this->client());

        \OneSignal::notification()->getAll();
        $first = Facade::getFacadeRoot();

        $this->app['config']->set('onesignal.api_key', 'fake-tenant-b');
        $this->app->forgetScopedInstances();

        \OneSignal::notification()->getAll();
        $this->app->make(OneSignal::class)->notification()->getAll();

        $this->assertSame(['Basic fake-tenant-a', 'Basic fake-tenant-b', 'Basic fake-tenant-b'], $this->sentKeys());
        $this->assertNotSame($first, Facade::getFacadeRoot());
        $this->assertSame($this->app->make(OneSignal::class), Facade::getFacadeRoot());
    }

    public static function publishTags(): array
    {
        return ['onesignal-config' => ['onesignal-config'], 'config' => ['config']];
    }

    #[DataProvider('publishTags')]
    public function test_it_publishes_the_config(string $tag)
    {
        $folder = sys_get_temp_dir() . '/' . uniqid('onesignal-publish-');
        mkdir($folder);
        $this->environment = fn($app) => $app->useConfigPath($folder);
        $this->boot([]);
        $published = $folder . '/onesignal.php';

        try {
            Artisan::call('vendor:publish', ['--tag' => $tag]);
            $this->assertFileEquals(__DIR__ . '/../../config/onesignal.php', $published);

            file_put_contents($published, "<?php return ['app_id' => 'edited-by-the-app'];");
            Artisan::call('vendor:publish', ['--tag' => $tag]);
            $this->assertStringEqualsFile($published, "<?php return ['app_id' => 'edited-by-the-app'];");
        } finally {
            array_map('unlink', glob($folder . '/*'));
            rmdir($folder);
        }
    }

    public function test_it_can_be_faked_through_the_facade()
    {
        $this->boot(['ONESIGNAL_API_KEY' => 'fake-api-key']);
        $this->app->instance(ClientInterface::class, $this->client());

        $notification = \Mockery::mock(Notification::class);
        $notification->shouldReceive('create')->once()->andReturn('{"id":"faked"}');
        Facade::shouldReceive('notification')->andReturn($notification);

        // app->call() injects the OneSignal argument, as a controller or job gets it.
        $answer = $this->app->call(fn(OneSignal $oneSignal) => $oneSignal->notification()->create([]));

        $this->assertSame('{"id":"faked"}', $answer);
        $this->assertSame([], $this->history);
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

    // A null section leaves the config without one, as with a cache made before the package was installed.
    private function bootWithCachedConfig(array $env, ?array $section): void
    {
        $this->configCache = tempnam(sys_get_temp_dir(), 'onesignal');
        $_ENV['APP_CONFIG_CACHE'] = $_SERVER['APP_CONFIG_CACHE'] = $this->configCache;

        if ($section !== null) {
            $this->environment = fn($app) => $app['config']->set('onesignal', $section);
        }

        $this->boot($env);
        $this->assertTrue($this->app->configurationIsCached());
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

    private function assertMissing(string $key, \Closure $call): void
    {
        try {
            $call();
            $this->fail('The call must be refused.');
        } catch (InvalidConfigurationException $exception) {
            $this->assertSame("Missing required credential [$key].", $exception->getMessage());
        }
    }
}
