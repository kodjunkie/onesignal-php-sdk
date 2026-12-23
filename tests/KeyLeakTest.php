<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;
use Kodjunkie\OnesignalPhpSdk\Exceptions\AuthenticationException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidArgumentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotificationNotSentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\TransportException;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/*
 * The fake keys are literals inside each method or closure. A property or provider value would show up in
 * PHPUnit's own stack frames. They stay within 15 characters, the length getTraceAsString() cuts strings at.
 */
class KeyLeakTest extends TestCase
{
    private string|false $ignoreArgs = false;

    public function setUp(): void
    {
        // Production settings often drop trace arguments, which would make these tests pass for free.
        $this->ignoreArgs = ini_set('zend.exception_ignore_args', '0');
    }

    public function tearDown(): void
    {
        ini_set('zend.exception_ignore_args', (string)$this->ignoreArgs);
    }

    public static function failures(): array
    {
        return [
            'error response' => [
                new Response(401, [], '{"errors":["Access denied."]}'),
                AuthenticationException::class,
                'getAll',
                [],
            ],
            'transport failure' => [
                static fn(RequestInterface $request) => new ConnectException('Connection refused', $request),
                TransportException::class,
                'getAll',
                [],
            ],
            'transport failure with a very long ID' => [
                static fn(RequestInterface $request) =>
                    new ConnectException("Timed out for {$request->getUri()}", $request),
                TransportException::class,
                'get',
                [str_repeat('x', 100000)],
            ],
            'payload that fails to serialize' => [
                new Response(200),
                TransportException::class,
                'create',
                [['data' => new class implements JsonSerializable {
                    public function jsonSerialize(): mixed
                    {
                        throw new RuntimeException('No such record');
                    }
                }]],
            ],
            'warning turned into an exception inside Guzzle' => [
                static fn() => throw new ErrorException('fopen(): failed'),
                TransportException::class,
                'getAll',
                [],
            ],
            'setting that Guzzle refuses' => [
                static fn() => throw new \InvalidArgumentException('SSL CA bundle not found'),
                InvalidArgumentException::class,
                'getAll',
                [],
            ],
            'notification not sent' => [
                new Response(200, [], '{"id":"","errors":["All included players are not subscribed"]}'),
                NotificationNotSentException::class,
                'create',
                [['included_segments' => ['All']]],
            ],
        ];
    }

    #[DataProvider('failures')]
    public function test_it_never_shows_a_key(
        Response|\Closure $failure,
        string $expected,
        string $method,
        array $arguments
    ) {
        $guzzle = new Client(['handler' => HandlerStack::create(new MockHandler([$failure]))]);
        $oneSignal = new OneSignal(
            ['api_key' => 'SECRET-app-key', 'auth_key' => 'SECRET-org-key', 'app_id' => 'app-1'],
            new GuzzleHttpClient($guzzle)
        );
        // The caller's frame holds everything that knows a key.
        $call = static fn(OneSignal $sdk, Notification $endpoint, GuzzleHttpClient $keyed) =>
            $endpoint->$method(...$arguments);

        try {
            $call($oneSignal, $oneSignal->notification(), (new GuzzleHttpClient($guzzle))->withAuthKey('SECRET-app-key'));
            $this->fail('The call must fail.');
        } catch (OneSignalException $exception) {
            $this->assertInstanceOf($expected, $exception);
            $arguments = array_merge(...array_column($exception->getTrace(), 'args'));
            $this->assertContains($oneSignal, $arguments, 'Trace arguments are not being recorded.');

            ob_start();
            var_dump($exception);
            $forms = [
                'getMessage()' => $exception->getMessage(),
                'the string cast' => (string)$exception,
                'getTraceAsString()' => $exception->getTraceAsString(),
                'var_dump' => ob_get_clean(),
                'print_r' => print_r($exception, true),
            ];

            foreach ($forms as $form => $text) {
                $this->assertStringNotContainsString('SECRET-', $text, "A key shows in $form.");
            }
            $this->assertNull($exception->getPrevious());
        }
    }

    public function test_an_array_cast_shows_no_key()
    {
        $oneSignal = new OneSignal(['api_key' => 'SECRET-app-key', 'auth_key' => 'SECRET-org-key']);
        $objects = [
            'the OneSignal object' => $oneSignal,
            'an endpoint' => $oneSignal->notification(),
            'a keyed client' => (new GuzzleHttpClient())->withAuthKey('SECRET-app-key'),
        ];

        foreach ($objects as $name => $object) {
            $this->assertStringNotContainsString('SECRET-', print_r((array)$object, true), "A key shows in $name.");
        }
    }

    public function test_a_refused_base_uri_is_not_shown()
    {
        try {
            new GuzzleHttpClient(null, 'https://h.example/api?token=SECRET-token');
            $this->fail('A base URI with a query string must be refused.');
        } catch (InvalidArgumentException $exception) {
            $this->assertNotEmpty($exception->getTrace()[0]['args'], 'Trace arguments are not being recorded.');
            $this->assertStringNotContainsString('SECRET-', print_r($exception, true));
        }
    }

    public static function wrongArgumentTypes(): array
    {
        return [
            'OneSignal constructor' => [
                static fn() => new OneSignal(['api_key' => 'SECRET-app-key'], 'not a client'),
            ],
            'endpoint constructor' => [
                static fn() => new Notification('not a client', ['api_key' => 'SECRET-app-key']),
            ],
            'withAuthKey()' => [
                static fn() => (new GuzzleHttpClient())->withAuthKey(['SECRET-app-key']),
            ],
        ];
    }

    #[DataProvider('wrongArgumentTypes')]
    public function test_a_type_error_shows_no_key(\Closure $call)
    {
        try {
            $call();
            $this->fail('A wrong argument type must raise a TypeError.');
        } catch (\TypeError $error) {
            $this->assertNotEmpty($error->getTrace()[0]['args'], 'Trace arguments are not being recorded.');
            $this->assertStringNotContainsString('SECRET-', print_r($error, true));
        }
    }
}
