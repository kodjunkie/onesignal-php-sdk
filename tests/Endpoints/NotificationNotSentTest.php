<?php

namespace Endpoints;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotificationNotSentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\TransportException;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NotificationNotSentTest extends TestCase
{
    private const CONFIG = ['api_key' => 'rest-key', 'auth_key' => 'org-key', 'app_id' => 'app-1'];

    private const UNSENT = '{"id":"","errors":["All included players are not subscribed"]}';

    private array $history = [];

    public function tearDown(): void
    {
        \Mockery::close();
    }

    public function test_it_throws_when_nothing_was_sent()
    {
        $exception = $this->notSent($this->oneSignal(new Response(200, ['X-Test' => '1'], self::UNSENT)));

        $this->assertInstanceOf(ApiException::class, $exception);
        $this->assertSame(200, $exception->getStatusCode());
        $this->assertSame(200, $exception->getCode());
        $this->assertSame(['All included players are not subscribed'], $exception->getErrors());
        $this->assertSame(self::UNSENT, $exception->getResponseBody());
        $this->assertSame(['X-Test' => ['1']], $exception->getResponseHeaders());
        $this->assertSame(
            'OneSignal did not send the notification: All included players are not subscribed',
            $exception->getMessage()
        );
        $this->assertNull($exception->getPrevious());
        $this->assertCount(1, $this->history);
    }

    public function test_a_keyed_error_list_keeps_its_order_and_keys_and_hides_its_values()
    {
        $body = '{"id":"","errors":{"invalid_player_ids":["p-1"],"invalid_external_user_ids":["u-1"]},'
            . '"warnings":["w"]}';

        $exception = $this->notSent($this->oneSignal(new Response(200, [], $body)));

        $this->assertSame(
            ['invalid_player_ids' => ['p-1'], 'invalid_external_user_ids' => ['u-1']],
            $exception->getErrors()
        );
        $this->assertStringContainsString('invalid_player_ids', $exception->getMessage());
        $this->assertStringNotContainsString('p-1', $exception->getMessage());
    }

    public function test_it_keeps_the_real_status()
    {
        $exception = $this->notSent($this->oneSignal(new Response(202, [], self::UNSENT)));

        $this->assertSame(202, $exception->getStatusCode());
    }

    public function test_a_real_id_returns_the_body_even_with_errors()
    {
        $body = '{"id":"n-1","errors":{"invalid_player_ids":["p-1"]}}';
        $oneSignal = $this->oneSignal(new Response(200, [], $body));

        $this->assertSame($body, $oneSignal->notification()->create(['included_segments' => ['All']]));
    }

    public static function otherBodies(): array
    {
        return [
            'empty id without errors' => ['{"id":""}'],
            'empty id with null errors' => ['{"id":"","errors":null}'],
            'empty id with an empty errors list' => ['{"id":"","errors":[]}'],
            'null id' => ['{"id":null,"errors":["x"]}'],
            'missing id' => ['{"errors":["x"]}'],
            'not JSON' => ['ok'],
            'JSON true' => ['true'],
            'JSON list' => ['["x"]'],
        ];
    }

    #[DataProvider('otherBodies')]
    public function test_it_returns_any_other_body_unchanged(string $body)
    {
        $oneSignal = $this->oneSignal(new Response(200, [], $body));

        $this->assertSame($body, $oneSignal->notification()->create(['included_segments' => ['All']]));
    }

    #[DataProvider('emptyBodies')]
    public function test_an_empty_answer_throws_a_transport_exception(string $body)
    {
        $oneSignal = $this->oneSignal(new Response(200, [], $body));

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('The request to OneSignal failed: the response body was empty.');

        $oneSignal->notification()->create(['included_segments' => ['All']]);
    }

    public static function emptyBodies(): array
    {
        return ['no byte' => [''], 'only whitespace' => ["\r\n"]];
    }

    public function test_other_calls_return_an_empty_answer()
    {
        $this->assertSame('', $this->oneSignal(new Response(200))->device()->create(['device_type' => 1]));
    }

    public function test_other_calls_return_such_a_body()
    {
        $oneSignal = $this->oneSignal(new Response(200, [], self::UNSENT), new Response(200, [], self::UNSENT));

        $this->assertSame(self::UNSENT, $oneSignal->device()->create(['device_type' => 1]));
        $this->assertSame(self::UNSENT, $oneSignal->notification()->history('n-1', 'user@mail.com', 'sent'));
    }

    public function test_every_call_is_sent_and_throws()
    {
        $oneSignal = $this->oneSignal(new Response(200, [], self::UNSENT), new Response(200, [], self::UNSENT));

        $first = $this->notSent($oneSignal);
        $second = $this->notSent($oneSignal);

        $this->assertNotSame($first, $second);
        $this->assertCount(2, $this->history);
    }

    public function test_it_throws_for_a_custom_client_that_returns_the_body()
    {
        $client = \Mockery::mock(ClientInterface::class);
        $client->shouldReceive('withAuthKey')->with('rest-key')->andReturnSelf();
        $client->shouldReceive('post')->once()->andReturn(self::UNSENT);

        $exception = $this->notSent(new OneSignal(self::CONFIG, $client));

        $this->assertSame(200, $exception->getStatusCode());
        $this->assertSame(['All included players are not subscribed'], $exception->getErrors());
        $this->assertSame(self::UNSENT, $exception->getResponseBody());
        $this->assertSame([], $exception->getResponseHeaders());
    }

    private function oneSignal(Response ...$responses): OneSignal
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new OneSignal(self::CONFIG, new GuzzleHttpClient(new Client(['handler' => $stack])));
    }

    private function notSent(OneSignal $oneSignal): NotificationNotSentException
    {
        try {
            $oneSignal->notification()->create(['included_segments' => ['All']]);
        } catch (NotificationNotSentException $exception) {
            return $exception;
        }

        $this->fail('create() must throw when nothing was sent.');
    }
}
