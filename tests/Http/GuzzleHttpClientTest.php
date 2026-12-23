<?php

namespace Http;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidArgumentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidConfigurationException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotFoundException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\RateLimitException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\ServerException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\TransportException;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GuzzleHttpClientTest extends TestCase
{
    /**
     * Build a Guzzle client whose only transport is the given mock, recording every request in $history.
     * @param MockHandler $mock
     * @param array $history
     * @param array $options extra Guzzle client options, placed after the handler
     * @return Client
     */
    private function guzzle(MockHandler $mock, array &$history, array $options = []): Client
    {
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new Client(['handler' => $stack] + $options);
    }

    /**
     * @throws OneSignalException
     */
    public function test_get_sends_the_onesignal_url_query_and_basic_key()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '{"ok":true}')]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('Ab1-x_Y=');

        $result = $client->get('apps/abc', ['limit' => 5]);

        $this->assertSame('{"ok":true}', $result);
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('https://onesignal.com/api/v1/apps/abc?limit=5', (string)$request->getUri());
        $this->assertSame('Basic Ab1-x_Y=', $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
    }

    /**
     * @throws OneSignalException
     */
    public function test_post_put_and_delete_send_their_method_json_body_and_query()
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], '{"id":"1"}'),
            new Response(200, [], '{"id":"2"}'),
            new Response(200, [], '{"id":"3"}'),
        ]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');
        $data = ['contents' => ['en' => 'Hi']];

        $this->assertSame('{"id":"1"}', $client->post('notifications', $data, ['x' => '1']));
        $this->assertSame('{"id":"2"}', $client->put('apps/abc', $data));
        $this->assertSame('{"id":"3"}', $client->delete('apps/abc'));

        $this->assertCount(3, $history);
        $this->assertSame(
            ['POST', 'PUT', 'DELETE'],
            array_map(fn(array $entry) => $entry['request']->getMethod(), $history)
        );
        $this->assertSame($data, json_decode((string)$history[0]['request']->getBody(), true));
        $this->assertSame('x=1', $history[0]['request']->getUri()->getQuery());
        $this->assertSame(
            'https://onesignal.com/api/v1/notifications?x=1',
            (string)$history[0]['request']->getUri()
        );
        $this->assertSame($data, json_decode((string)$history[1]['request']->getBody(), true));
        $this->assertSame('https://onesignal.com/api/v1/apps/abc', (string)$history[2]['request']->getUri());
    }

    /**
     * @throws OneSignalException
     */
    public function test_copies_from_one_base_send_their_own_keys_and_leave_the_base_unkeyed()
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, [], '[]'),
            new Response(200, [], '[]'),
            new Response(200, [], '[]'),
        ]);
        $base = new GuzzleHttpClient($this->guzzle($mock, $history));

        $a = $base->withAuthKey('key-a');
        $b = $base->withAuthKey('key-b');
        $a2 = $base->withAuthKey('key-a');

        $this->assertNotSame($base, $a);
        $this->assertNotSame($a, $b);
        $this->assertNotSame($a, $a2);

        $a->get('apps');
        $b->get('apps');
        $a->get('apps');

        $this->assertSame(
            ['Basic key-a', 'Basic key-b', 'Basic key-a'],
            array_map(fn(array $entry) => $entry['request']->getHeaderLine('Authorization'), $history)
        );
        $this->assertCount(0, $mock);

        // The base never gained a key: it still refuses to send.
        try {
            $base->get('apps');
            $this->fail('The base client must not hold a key.');
        } catch (InvalidConfigurationException $exception) {
            $this->assertCount(3, $history);
        }
    }

    public static function unusableKeys(): array
    {
        return [
            'never set' => [null],
            'empty' => [''],
            'whitespace' => [" \t\n"],
        ];
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('unusableKeys')]
    public function test_a_client_without_a_usable_key_sends_nothing(?string $key)
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]')]);
        $client = new GuzzleHttpClient($this->guzzle($mock, $history));
        if ($key !== null) {
            $client = $client->withAuthKey($key);
        }

        try {
            $client->get('apps');
            $this->fail('A client without a usable key must not send a request.');
        } catch (InvalidConfigurationException $exception) {
            $this->assertSame(
                'No API key set. Pass one to withAuthKey() before sending a request.',
                $exception->getMessage()
            );
            $this->assertCount(0, $history);
            $this->assertCount(1, $mock);
        }
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_key_with_a_line_break_is_refused_without_being_shown()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]')]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey("first-half\nsecond-half");

        try {
            $client->get('apps');
            $this->fail('A key with a line break must not be sent.');
        } catch (InvalidConfigurationException $exception) {
            $this->assertSame(
                'The key given to withAuthKey() contains characters that are not allowed in an HTTP header.',
                $exception->getMessage()
            );
            $this->assertCount(0, $history);
            $this->assertCount(1, $mock);
        }
    }

    /**
     * @throws OneSignalException
     */
    public function test_request_url_header_and_http_errors_override_client_defaults()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]'), new Response(503, [], 'down')]);
        $guzzle = $this->guzzle($mock, $history, [
            'base_uri' => 'https://evil.example/',
            'http_errors' => true,
            'headers' => [
                'Authorization' => 'Bearer hostile',
                'Accept' => 'text/html',
                'X-Developer' => 'kept',
            ],
        ]);
        $client = (new GuzzleHttpClient($guzzle))->withAuthKey('key');

        $client->get('apps');

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('https://onesignal.com/api/v1/apps', (string)$request->getUri());
        $this->assertSame('Basic key', $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
        $this->assertSame('kept', $request->getHeaderLine('X-Developer'));

        try {
            $client->get('apps');
            $this->fail('A 503 must throw the SDK exception even when the developer client sets http_errors to true.');
        } catch (ServerException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
            $this->assertNull($exception->getPrevious());
        }
        $this->assertCount(2, $history);
    }

    /**
     * Guzzle's `auth` option is not a header: left alone, a client-level default replaces the SDK's key.
     * @throws OneSignalException
     */
    public function test_a_client_level_auth_default_does_not_replace_the_sdk_key()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]')]);
        $guzzle = $this->guzzle($mock, $history, ['auth' => ['developer', 'secret']]);
        $client = (new GuzzleHttpClient($guzzle))->withAuthKey('SDKKEY');

        $client->get('apps');

        $this->assertCount(1, $history);
        $this->assertSame('Basic SDKKEY', $history[0]['request']->getHeaderLine('Authorization'));
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_custom_base_uri_is_used()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]')]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history), 'https://api.onesignal.com/'))
            ->withAuthKey('key');

        $client->get('apps');

        $this->assertSame('https://api.onesignal.com/apps', (string)$history[0]['request']->getUri());
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_custom_base_uri_without_a_trailing_slash_keeps_its_last_path_segment()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '[]')]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history), 'https://api.example.com/v1'))
            ->withAuthKey('key');

        $client->get('apps');

        $this->assertSame('https://api.example.com/v1/apps', (string)$history[0]['request']->getUri());
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_404_from_an_endpoint_throws_a_not_found_exception()
    {
        $history = [];
        $body = '{"errors":["Notification not found"]}';
        $mock = new MockHandler([new Response(404, ['X-Test' => '1'], $body)]);
        $oneSignal = new OneSignal(
            ['api_key' => 'key', 'auth_key' => 'org-key', 'app_id' => 'app-1'],
            new GuzzleHttpClient($this->guzzle($mock, $history))
        );

        try {
            $oneSignal->notification()->get('missing');
            $this->fail('A 404 must throw.');
        } catch (NotFoundException $exception) {
            $this->assertSame(NotFoundException::class, $exception::class);
            $this->assertInstanceOf(ApiException::class, $exception);
            $this->assertInstanceOf(OneSignalException::class, $exception);
            $this->assertSame(404, $exception->getStatusCode());
            $this->assertSame(404, $exception->getCode());
            $this->assertSame(['Notification not found'], $exception->getErrors());
            $this->assertSame($body, $exception->getResponseBody());
            $this->assertSame(['X-Test' => ['1']], $exception->getResponseHeaders());
            $this->assertSame('OneSignal API error 404: Notification not found', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        $this->assertCount(1, $history);
    }

    /**
     * @throws OneSignalException
     */
    public function test_one_response_does_not_affect_the_next_call()
    {
        $history = [];
        $mock = new MockHandler([
            new Response(404, [], '{"errors":["Notification not found"]}'),
            new Response(200, [], '{"ok":true}'),
        ]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        try {
            $client->get('apps/missing');
            $this->fail('A 404 must throw.');
        } catch (NotFoundException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }

        $this->assertSame('{"ok":true}', $client->get('apps/found'));
        $this->assertCount(2, $history);
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_5xx_response_throws_a_server_exception()
    {
        $history = [];
        $mock = new MockHandler([new Response(500, [], 'boom')]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        try {
            $client->get('apps');
            $this->fail('A 5xx response must throw.');
        } catch (ServerException $exception) {
            $this->assertSame(500, $exception->getStatusCode());
            $this->assertSame(500, $exception->getCode());
            $this->assertNull($exception->getPrevious());
        }
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_429_exposes_retry_after_and_is_not_retried()
    {
        $history = [];
        $mock = new MockHandler([
            new Response(429, ['Retry-After' => '60'], '{"errors":["API rate limit exceeded"],"limit":"API Per App"}'),
            new Response(200, [], '{"ok":true}'),
        ]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        try {
            $client->get('apps');
            $this->fail('A 429 must throw.');
        } catch (RateLimitException $exception) {
            $this->assertSame(60, $exception->getRetryAfter());
            $this->assertSame(60, $exception->getRetryAfter());
        }
        $this->assertCount(1, $history);
        $this->assertCount(1, $mock);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function successResponses(): array
    {
        return [
            'status 200' => [200, '{"id":"1"}'],
            'status 202' => [202, '{"success":true}'],
            'status 204' => [204, ''],
            'status 299' => [299, '{"ok":true}'],
        ];
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('successResponses')]
    public function test_every_2xx_status_returns_the_body(int $status, string $body)
    {
        $history = [];
        $mock = new MockHandler([new Response($status, [], $body)]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        $this->assertSame($body, $client->get('apps'));
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_network_failure_throws_a_transport_exception()
    {
        $history = [];
        $mock = new MockHandler([new ConnectException('Connection refused', new Request('GET', 'apps'))]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        try {
            $client->get('apps');
            $this->fail('A network failure must throw.');
        } catch (TransportException $exception) {
            $this->assertSame(0, $exception->getCode());
            $this->assertNull($exception->getPrevious());
            $this->assertStringContainsString('Connection refused', $exception->getMessage());
            $this->assertStringContainsString(ConnectException::class, $exception->getMessage());
        }
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_broken_transfer_throws_a_transport_exception()
    {
        $history = [];
        $mock = new MockHandler([
            new RequestException('cURL error 56: Recv failure', new Request('GET', 'apps')),
        ]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        try {
            $client->get('apps');
            $this->fail('A broken transfer must throw.');
        } catch (TransportException $exception) {
            $this->assertSame(0, $exception->getCode());
            $this->assertNull($exception->getPrevious());
            $this->assertStringContainsString('cURL error 56', $exception->getMessage());
        }
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_transport_message_shows_no_path_or_query()
    {
        $history = [];
        $fail = static fn($request) => new ConnectException("Timed out for `{$request->getUri()}` twice", $request);
        $oneSignal = new OneSignal(
            ['api_key' => 'key', 'app_id' => 'app-1'],
            new GuzzleHttpClient($this->guzzle(new MockHandler([$fail, $fail, $fail]), $history))
        );
        $calls = [
            fn() => $oneSignal->device()->get('p-1', null, 'hash'),
            fn() => $oneSignal->app()->updateTags([], 'user@mail.com'),
            fn() => $oneSignal->app()->updateTags([], str_repeat('x', 100000)),
        ];

        foreach ($calls as $call) {
            try {
                $call();
                $this->fail('A network failure must throw.');
            } catch (TransportException $exception) {
                $this->assertSame(
                    'The request to OneSignal failed: Timed out for `https://onesignal.com/api/v1/...` twice ('
                    . ConnectException::class . ')',
                    $exception->getMessage()
                );
            }
        }
    }

    /**
     * @throws OneSignalException
     */
    public function test_a_body_that_was_cut_off_throws_a_transport_exception()
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Length' => '200'], ''),
            new Response(200, ['Content-Length' => '11'], '{"ok":true}'),
            new Response(503, ['Content-Length' => '200'], 'dow'),
        ]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        try {
            $client->post('notifications', []);
            $this->fail('A body shorter than its Content-Length must throw.');
        } catch (TransportException $exception) {
            $this->assertStringContainsString('cut off', $exception->getMessage());
        }

        $this->assertSame('{"ok":true}', $client->get('apps'));

        // The status says more than the missing part of the body.
        $this->expectException(ServerException::class);
        $client->get('apps');
    }

    public static function chunkedBodies(): array
    {
        return [
            'cut off in a string' => ['{"id":"","err', false],
            'cut off after a value' => ['[{"id":"1"}', false],
            'cut off inside a character' => ["{\"id\":\"\xC3", false],
            'only the opening brace' => ["\n{", false],
            'complete object' => ['{"id":"1"}', true],
            'complete list with whitespace' => [" [1, 2]\n", true],
            'key that starts with a null character' => ['{"\\u0000a":1}', true],
            'nested deeper than json_decode reads' => [str_repeat('[', 600) . str_repeat(']', 600), true],
            'not JSON' => ['ok', true],
            'empty' => ['', true],
        ];
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('chunkedBodies')]
    public function test_a_body_without_a_length_must_not_be_broken_json(string $body, bool $returned)
    {
        $history = [];
        $mock = new MockHandler([new Response(200, ['Transfer-Encoding' => 'chunked'], $body)]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        if (!$returned) {
            $this->expectException(TransportException::class);
            $this->expectExceptionMessage('The request to OneSignal failed: the response body was cut off or is not valid JSON.');
        }

        $this->assertSame($body, $client->get('apps'));
    }

    /**
     * @throws OneSignalException
     */
    public function test_an_error_response_raised_by_middleware_keeps_its_status()
    {
        $raise = static fn(callable $handler) => static fn($request, array $options) => $handler($request, $options)
            ->then(static fn($response) => throw new BadResponseException('Refused', $request, $response));
        $stack = HandlerStack::create(new MockHandler([
            new Response(429, ['Retry-After' => '60'], '{"errors":["API rate limit exceeded"]}'),
            new Response(200, [], '{"id":"1"}'),
        ]));
        $stack->push($raise);
        $client = (new GuzzleHttpClient(new Client(['handler' => $stack])))->withAuthKey('key');

        try {
            $client->get('apps');
            $this->fail('A 429 must throw.');
        } catch (RateLimitException $exception) {
            $this->assertSame(60, $exception->getRetryAfter());
            $this->assertSame(['API rate limit exceeded'], $exception->getErrors());
            $this->assertNull($exception->getPrevious());
        }

        // The middleware refused a 2xx response, so it must not count as a success.
        $this->expectException(TransportException::class);
        $client->get('apps');
    }

    /**
     * @return array<string, array{int}>
     */
    public static function redirectStatuses(): array
    {
        return [
            'status 301' => [301],
            'status 302' => [302],
            'status 303' => [303],
            'status 307' => [307],
            'status 308' => [308],
        ];
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('redirectStatuses')]
    public function test_a_redirect_is_not_followed(int $status)
    {
        $history = [];
        $mock = new MockHandler([
            new Response($status, ['Location' => 'https://elsewhere.example/notifications']),
            new Response(200, [], '{"id":"1"}'),
        ]);
        $guzzle = $this->guzzle($mock, $history, ['allow_redirects' => true, 'stream' => true]);
        $client = (new GuzzleHttpClient($guzzle))->withAuthKey('key');

        try {
            $client->post('notifications', ['contents' => ['en' => 'Hi']]);
            $this->fail('A redirect must throw.');
        } catch (ApiException $exception) {
            $this->assertSame(ApiException::class, $exception::class);
            $this->assertSame($status, $exception->getStatusCode());
            $this->assertSame(
                ['https://elsewhere.example/notifications'],
                $exception->getResponseHeaders()['Location']
            );
        }
        $this->assertCount(1, $history);
        $this->assertCount(1, $mock);
        $this->assertFalse($history[0]['options']['stream']);
    }

    /**
     * @throws OneSignalException
     */
    public function test_an_unencodable_payload_is_rejected_before_sending()
    {
        $history = [];
        $mock = new MockHandler([new Response(200, [], '{"id":"1"}')]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        try {
            $client->post('notifications', ['contents' => ['en' => "\xB1\x31"]]);
            $this->fail('A payload that cannot be JSON-encoded must throw.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringStartsWith('The request could not be built: ', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        $this->assertCount(0, $history);
        $this->assertCount(1, $mock);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unusableBaseUris(): array
    {
        return [
            'query string' => ['https://h.example/api?x=secret'],
            'fragment' => ['https://h.example/api#part'],
        ];
    }

    #[DataProvider('unusableBaseUris')]
    public function test_a_base_uri_with_a_query_or_fragment_is_rejected(string $baseUri)
    {
        try {
            new GuzzleHttpClient(null, $baseUri);
            $this->fail('A base URI with a query string or fragment must be refused.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                'The base URI must not contain a query string or fragment.',
                $exception->getMessage()
            );
        }
    }

    public function test_a_dump_shows_no_credentials_from_the_base_uri()
    {
        $dump = print_r(new GuzzleHttpClient(null, 'https://user:secret@h.example/api'), true);

        $this->assertStringContainsString('https://h.example/api/', $dump);
        $this->assertStringNotContainsString('secret', $dump);
    }

    public function test_an_exhausted_mock_queue_throws_instead_of_reaching_the_network()
    {
        $history = [];
        $mock = new MockHandler([]);
        $client = (new GuzzleHttpClient($this->guzzle($mock, $history)))->withAuthKey('key');

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage(\OutOfBoundsException::class);
        $client->get('apps');
    }

    public function test_default_construction_targets_onesignal_with_a_30_second_timeout()
    {
        $client = new GuzzleHttpClient();

        $guzzle = (new \ReflectionProperty(GuzzleHttpClient::class, 'client'))->getValue($client);
        $baseUri = (new \ReflectionProperty(GuzzleHttpClient::class, 'baseUri'))->getValue($client);
        $config = (new \ReflectionProperty(Client::class, 'config'))->getValue($guzzle);

        $this->assertInstanceOf(Client::class, $guzzle);
        $this->assertSame(30, $config['timeout']);
        $this->assertSame('https://onesignal.com/api/v1/', $baseUri);
        $this->assertSame(GuzzleHttpClient::BASE_URI, $baseUri);
    }
}
