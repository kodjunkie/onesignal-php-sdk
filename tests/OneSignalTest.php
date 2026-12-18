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
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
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
     * This method is called after each test.
     */
    public function tearDown(): void
    {
        $this->oneSignal = null;
    }
}
