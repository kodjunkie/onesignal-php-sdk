<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Kodjunkie\OnesignalPhpSdk\Endpoints\App;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Device;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Segment;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidConfigurationException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Endpoint;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\Service;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OneSignalTest extends TestCase
{
    /**
     * @var OneSignal
     */
    public $oneSignal;

    /**
     * This method is called before each test.
     * @throws InvalidConfigurationException
     */
    public function setUp(): void
    {
        $config = ['api_key' => "1234", 'auth_key' => "4321"];
        $this->oneSignal = new OneSignal($config);
    }

    /**
     * @throws OneSignalException
     */
    public function test_has_support_for_apps()
    {
        $expected = $this->oneSignal->app();
        $this->assertInstanceOf(App::class, $expected);
    }

    /**
     * @throws OneSignalException
     */
    public function test_has_support_for_devices()
    {
        $expected = $this->oneSignal->device();
        $this->assertInstanceOf(Device::class, $expected);
    }

    /**
     * @throws OneSignalException
     */
    public function test_has_support_for_notifications()
    {
        $expected = $this->oneSignal->notification();
        $this->assertInstanceOf(Notification::class, $expected);
    }

    /**
     * @throws OneSignalException
     */
    public function test_has_support_for_segments()
    {
        $expected = $this->oneSignal->segment();
        $this->assertInstanceOf(Segment::class, $expected);
    }

    /**
     * @throws OneSignalException
     */
    public function test_it_can_be_built_without_keys()
    {
        $configs = [null, [], ['api_key' => null, 'auth_key' => null]];

        foreach ($configs as $config) {
            $oneSignal = $config === null ? new OneSignal() : new OneSignal($config);

            $this->assertInstanceOf(App::class, $oneSignal->app());
            $this->assertInstanceOf(Device::class, $oneSignal->device());
            $this->assertInstanceOf(Notification::class, $oneSignal->notification());
            $this->assertInstanceOf(Segment::class, $oneSignal->segment());
        }
    }

    public static function missingKeys(): array
    {
        $cases = [];
        foreach (['api_key' => 'device', 'auth_key' => 'app'] as $name => $endpoint) {
            $other = $name === 'api_key' ? 'auth_key' : 'api_key';
            $config = [$other => 'other-key', 'app_id' => 'app-1'];

            $cases["$name missing"] = [$config, $endpoint, $name];
            $cases["$name null"] = [$config + [$name => null], $endpoint, $name];
            $cases["$name empty"] = [$config + [$name => ''], $endpoint, $name];
            $cases["$name whitespace"] = [$config + [$name => " \t\n"], $endpoint, $name];
        }

        return $cases;
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('missingKeys')]
    public function test_a_call_names_the_key_it_is_missing(array $config, string $endpoint, string $name)
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]')]);
        $oneSignal = $this->oneSignalOn($mock, $history, $config);

        try {
            $oneSignal->$endpoint()->getAll();
            $this->fail("A call without $name must fail.");
        } catch (InvalidConfigurationException $exception) {
            $this->assertSame("Missing required credential [$name].", $exception->getMessage());
            $this->assertCount(0, $history);
        }
    }

    public function test_a_key_that_is_not_a_string_is_refused()
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The config value [api_key] must be a string.');

        (new OneSignal(['api_key' => ['key'], 'app_id' => 'app-1']))->device()->getAll();
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_call_works_when_only_its_own_key_is_set()
    {
        $history = [];
        $mock = new MockHandler(array_fill(0, 4, new Response(200, [], '{}')));

        $appKeyOnly = $this->oneSignalOn($mock, $history, ['api_key' => 'rest-key', 'auth_key' => null, 'app_id' => 'app-1']);
        $appKeyOnly->device()->getAll();
        $appKeyOnly->app()->outcomes();
        $appKeyOnly->app()->updateTags(['plan' => 'pro'], 'user-1');

        $orgKeyOnly = $this->oneSignalOn($mock, $history, ['api_key' => null, 'auth_key' => 'org-key']);
        $orgKeyOnly->app()->getAll();

        $this->assertSame(
            ['Basic rest-key', 'Basic rest-key', 'Basic rest-key', 'Basic org-key'],
            array_map(fn(array $entry) => $entry['request']->getHeaderLine('Authorization'), $history)
        );
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_key_is_trimmed_before_it_is_sent()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '{}'), new Response(200, [], '[]')]);
        $oneSignal = $this->oneSignalOn($mock, $history, [
            'api_key' => " rest-key\n",
            'auth_key' => "\torg-key ",
            'app_id' => 'app-1',
        ]);

        $oneSignal->device()->getAll();
        $oneSignal->app()->getAll();

        $this->assertSame(
            ['Basic rest-key', 'Basic org-key'],
            array_map(fn(array $entry) => $entry['request']->getHeaderLine('Authorization'), $history)
        );
    }

    /**
     * @throws OneSignalException
     */
    public function test_update_tags_sends_the_api_key_and_an_encoded_user_id()
    {
        $history = [];
        $mock = new MockHandler([new Response(202, [], '{"success":true}')]);
        $oneSignal = $this->oneSignalOn($mock, $history, ['api_key' => 'rest-key', 'app_id' => 'app-1']);

        $body = $oneSignal->app()->updateTags(['plan' => 'pro'], 'user@mail.com/x');

        $this->assertSame('{"success":true}', $body);
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PUT', $request->getMethod());
        $this->assertSame(
            'https://onesignal.com/api/v1/apps/app-1/users/user%40mail.com%2Fx',
            (string)$request->getUri()
        );
        $this->assertSame('Basic rest-key', $request->getHeaderLine('Authorization'));
        $this->assertSame(['tags' => ['plan' => 'pro']], json_decode((string)$request->getBody(), true));
    }

    /**
     * @throws OneSignalException
     */
    public function test_alternating_endpoints_on_one_shared_client_each_send_their_own_key()
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], '[]'),
            new Response(200, [], '[]'),
            new Response(200, [], '[]'),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $shared = new GuzzleHttpClient(new Client(['handler' => $stack]));

        $oneSignal = new OneSignal(
            ['api_key' => 'rest-key', 'auth_key' => 'org-key', 'app_id' => 'app-1'],
            $shared
        );
        $app = $oneSignal->app();
        $notification = $oneSignal->notification();

        $app->getAll();
        $notification->getAll();
        $app->getAll();

        $this->assertCount(3, $history);
        $this->assertSame(
            ['Basic org-key', 'Basic rest-key', 'Basic org-key'],
            array_map(fn(array $entry) => $entry['request']->getHeaderLine('Authorization'), $history)
        );
        $this->assertSame(
            [
                'https://onesignal.com/api/v1/apps',
                'https://onesignal.com/api/v1/notifications?app_id=app-1&limit=50&offset=0',
                'https://onesignal.com/api/v1/apps',
            ],
            array_map(fn(array $entry) => (string)$entry['request']->getUri(), $history)
        );
        $this->assertSame(
            ['GET', 'GET', 'GET'],
            array_map(fn(array $entry) => $entry['request']->getMethod(), $history)
        );
        $this->assertCount(0, $mock);
    }

    /**
     * @throws OneSignalException
     */
    public function test_every_endpoint_uses_the_client_passed_to_the_constructor()
    {
        $client = \Mockery::mock(ClientInterface::class);
        $client->expects()->withAuthKey('org-key')->once()->andReturn($client);
        $client->expects()->withAuthKey('rest-key')->times(3)->andReturn($client);
        $client->expects()->get('apps')->once()->andReturn('apps-body');
        $client->expects()->get('players', ['app_id' => 'app-1', 'limit' => 300, 'offset' => 0])
            ->once()->andReturn('devices-body');
        $client->expects()->get('notifications', ['app_id' => 'app-1', 'limit' => 50, 'offset' => 0])
            ->once()->andReturn('notifications-body');
        $client->expects()->delete('apps/app-1/segments/seg-1')->once()->andReturn('segment-body');

        $oneSignal = new OneSignal(
            ['api_key' => 'rest-key', 'auth_key' => 'org-key', 'app_id' => 'app-1'],
            $client
        );
        $property = new \ReflectionProperty(Endpoint::class, 'client');
        $app = $oneSignal->app();
        $device = $oneSignal->device();
        $notification = $oneSignal->notification();
        $segment = $oneSignal->segment();

        foreach ([$app, $device, $notification, $segment] as $endpoint) {
            $this->assertSame($client, $property->getValue($endpoint));
        }
        $this->assertSame('apps-body', $app->getAll());
        $this->assertSame('devices-body', $device->getAll());
        $this->assertSame('notifications-body', $notification->getAll());
        $this->assertSame('segment-body', $segment->delete('seg-1'));
    }

    public function test_without_a_client_the_guzzle_client_is_used()
    {
        $config = ['api_key' => '1234', 'auth_key' => '4321'];
        $property = new \ReflectionProperty(Service::class, 'client');

        $this->assertInstanceOf(GuzzleHttpClient::class, $property->getValue(new OneSignal($config)));
        $this->assertInstanceOf(GuzzleHttpClient::class, $property->getValue(new OneSignal($config, null)));
    }

    private function oneSignalOn(MockHandler $mock, array &$history, array $config): OneSignal
    {
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new OneSignal($config, new GuzzleHttpClient(new Client(['handler' => $stack])));
    }

    /**
     * This method is called after each test.
     */
    public function tearDown(): void
    {
        $this->oneSignal = null;
        \Mockery::close();
    }
}
