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
     * @throws InvalidConfigurationException
     */
    public function test_throws_exception_for_invalid_api_key()
    {
        $this->expectException(InvalidConfigurationException::class);
        new OneSignal(['api_key' => '']);
    }

    /**
     * @throws InvalidConfigurationException
     */
    public function test_throws_exception_for_invalid_auth_key()
    {
        $this->expectException(InvalidConfigurationException::class);
        new OneSignal(['auth_key' => '']);
    }

    /**
     */
    public function test_throws_exception_for_invalid_configuration()
    {
        $this->expectException(InvalidConfigurationException::class);
        new OneSignal();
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

    /**
     * @throws OneSignalException
     */
    public function test_a_null_key_fails_as_in_v1()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]')]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $shared = new GuzzleHttpClient(new Client(['handler' => $stack]));
        $oneSignal = new OneSignal(['api_key' => null, 'auth_key' => 'org-key'], $shared);

        try {
            $oneSignal->device()->getAll();
            $this->fail('A null api_key must fail when the endpoint attaches it.');
        } catch (\TypeError $error) {
            $this->assertStringContainsString('withAuthKey()', $error->getMessage());
            $this->assertCount(0, $history);
        }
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
