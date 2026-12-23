<?php

namespace Endpoints;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Kodjunkie\OnesignalPhpSdk\Endpoints\App;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Device;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;
use Kodjunkie\OnesignalPhpSdk\Endpoints\Segment;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidArgumentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    private const CONFIG = ['api_key' => 'rest-key', 'auth_key' => 'org-key', 'app_id' => 'app-1'];

    private const BASE_URI = 'https://onesignal.com/api/v1/';

    /**
     * One row per public endpoint method: endpoint class, method, arguments, verb, path with query,
     * Authorization header and decoded JSON body.
     */
    public static function requests(): array
    {
        $appId = 'a/b?c#d';
        $encodedAppId = 'a%2Fb%3Fc%23d';
        $id = 'e f%2F@é';
        $encodedId = 'e%20f%252F%40%C3%A9';

        $appKey = 'Basic rest-key';
        $orgKey = 'Basic org-key';

        return [
            'App::getAll' => [App::class, 'getAll', [], 'GET', 'apps', $orgKey, null],
            'App::get' => [App::class, 'get', [$appId], 'GET', "apps/$encodedAppId", $orgKey, null],
            'App::create' => [
                App::class, 'create', [['name' => 'New', 'organization_id' => 'org-1']],
                'POST', 'apps', $orgKey, ['name' => 'New', 'organization_id' => 'org-1'],
            ],
            'App::update' => [
                App::class, 'update', [['name' => 'New'], $appId],
                'PUT', "apps/$encodedAppId", $orgKey, ['name' => 'New'],
            ],
            'App::outcomes' => [
                App::class, 'outcomes', [$appId, ['outcome_names' => 'os__click.count']],
                'GET', "apps/$encodedAppId/outcomes?outcome_names=os__click.count", $appKey, null,
            ],
            'App::updateTags' => [
                App::class, 'updateTags', [['plan' => 'pro'], $id, $appId],
                'PUT', "apps/$encodedAppId/users/$encodedId", $appKey, ['tags' => ['plan' => 'pro']],
            ],
            'Device::getAll' => [
                Device::class, 'getAll', [], 'GET', 'players?app_id=app-1&limit=300&offset=0', $appKey, null,
            ],
            'Device::get' => [
                Device::class, 'get', [$id, $appId],
                'GET', "players/$encodedId?app_id=$encodedAppId", $appKey, null,
            ],
            'Device::create' => [
                Device::class, 'create', [['device_type' => Device::ANDROID]],
                'POST', 'players', $appKey, ['app_id' => 'app-1', 'device_type' => Device::ANDROID],
            ],
            'Device::update' => [
                Device::class, 'update', [$id, ['language' => 'en']],
                'PUT', "players/$encodedId", $appKey, ['app_id' => 'app-1', 'language' => 'en'],
            ],
            'Device::delete' => [
                Device::class, 'delete', [$id, $appId],
                'DELETE', "players/$encodedId?app_id=$encodedAppId", $appKey, null,
            ],
            'Device::export' => [
                Device::class, 'export', [null, ['extra_fields' => ['country']]],
                'POST', 'players/csv_export?app_id=app-1', $appKey, ['extra_fields' => ['country']],
            ],
            'Notification::getAll' => [
                Notification::class, 'getAll', [],
                'GET', 'notifications?app_id=app-1&limit=50&offset=0', $appKey, null,
            ],
            'Notification::get' => [
                Notification::class, 'get', [$id, $appId],
                'GET', "notifications/$encodedId?app_id=$encodedAppId", $appKey, null,
            ],
            'Notification::create' => [
                Notification::class, 'create', [['included_segments' => ['All']]],
                'POST', 'notifications', $appKey, ['app_id' => 'app-1', 'included_segments' => ['All']],
            ],
            'Notification::cancel' => [
                Notification::class, 'cancel', [$id, $appId],
                'DELETE', "notifications/$encodedId?app_id=$encodedAppId", $appKey, null,
            ],
            'Notification::history' => [
                Notification::class, 'history', [$id, 'user@mail.com', Notification::SENT_EVENT, $appId],
                'POST', "notifications/$encodedId/history", $appKey,
                ['app_id' => $appId, 'email' => 'user@mail.com', 'events' => 'sent'],
            ],
            'Segment::create' => [
                Segment::class, 'create', [['name' => 'Seg'], $appId],
                'POST', "apps/$encodedAppId/segments", $appKey, ['name' => 'Seg'],
            ],
            'Segment::delete' => [
                Segment::class, 'delete', [$id, $appId],
                'DELETE', "apps/$encodedAppId/segments/$encodedId", $appKey, null,
            ],
        ];
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('requests')]
    public function test_it_sends_the_expected_request(
        string $class,
        string $method,
        array $arguments,
        string $verb,
        string $path,
        string $authorization,
        ?array $body
    ) {
        $history = [];
        $oneSignal = $this->oneSignal($history);
        $endpoint = strtolower((new \ReflectionClass($class))->getShortName());

        $response = $oneSignal->$endpoint()->$method(...$arguments);

        $this->assertSame('{"id":"ok"}', $response);
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame($verb, $request->getMethod());
        $this->assertSame(self::BASE_URI . $path, (string)$request->getUri());
        $this->assertSame($authorization, $request->getHeaderLine('Authorization'));
        $this->assertSame($body, json_decode((string)$request->getBody(), true));
    }

    public function test_every_public_endpoint_method_has_a_row()
    {
        $methods = [];
        foreach ([App::class, Device::class, Notification::class, Segment::class] as $class) {
            $reflection = new \ReflectionClass($class);
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if (!$method->isConstructor())
                    $methods[] = $reflection->getShortName() . '::' . $method->getName();
            }
        }

        $rows = self::requests();
        $this->assertEqualsCanonicalizing($methods, array_keys($rows));

        foreach ($rows as $name => [$class, $method]) {
            $this->assertSame($name, (new \ReflectionClass($class))->getShortName() . '::' . $method);
        }
    }

    public static function unsafeIds(): array
    {
        $resourceIds = [
            'Device::get' => fn(OneSignal $sdk, string $id) => $sdk->device()->get($id),
            'Device::update' => fn(OneSignal $sdk, string $id) => $sdk->device()->update($id, []),
            'Device::delete' => fn(OneSignal $sdk, string $id) => $sdk->device()->delete($id),
            'Notification::get' => fn(OneSignal $sdk, string $id) => $sdk->notification()->get($id),
            'Notification::cancel' => fn(OneSignal $sdk, string $id) => $sdk->notification()->cancel($id),
            'Notification::history' => fn(OneSignal $sdk, string $id) => $sdk->notification()->history($id, 'a@b.c', 'sent'),
            'Segment::delete' => fn(OneSignal $sdk, string $id) => $sdk->segment()->delete($id),
            'App::updateTags' => fn(OneSignal $sdk, string $id) => $sdk->app()->updateTags([], $id),
        ];
        // A blank app ID has its own rule and message, so only the dot segments apply here.
        $appIds = [
            'App::get' => fn(OneSignal $sdk, string $id) => $sdk->app()->get($id),
            'App::update' => fn(OneSignal $sdk, string $id) => $sdk->app()->update([], $id),
            'App::outcomes' => fn(OneSignal $sdk, string $id) => $sdk->app()->outcomes($id),
            'App::updateTags' => fn(OneSignal $sdk, string $id) => $sdk->app()->updateTags([], 'user-1', $id),
            'Segment::create' => fn(OneSignal $sdk, string $id) => $sdk->segment()->create([], $id),
            'Segment::delete' => fn(OneSignal $sdk, string $id) => $sdk->segment()->delete('seg-1', $id),
        ];

        $cases = [];
        foreach ($resourceIds as $name => $call) {
            foreach (['', '.', '..'] as $id) {
                $cases["$name with ID '$id'"] = [$call, $id];
            }
        }
        foreach ($appIds as $name => $call) {
            foreach (['.', '..'] as $id) {
                $cases["$name with app ID '$id'"] = [$call, $id];
            }
        }

        return $cases;
    }

    #[DataProvider('unsafeIds')]
    public function test_an_unsafe_id_is_rejected_before_sending(\Closure $call, string $id)
    {
        $this->assertRejected(
            'An ID used in a URL path must not be empty, "." or "..".',
            fn(OneSignal $sdk) => $call($sdk, $id)
        );
    }

    public static function blankAppIds(): array
    {
        $calls = [
            'App::get' => fn(OneSignal $sdk, string $appId) => $sdk->app()->get($appId),
            'App::update' => fn(OneSignal $sdk, string $appId) => $sdk->app()->update([], $appId),
            'App::outcomes' => fn(OneSignal $sdk, string $appId) => $sdk->app()->outcomes($appId),
            'App::updateTags' => fn(OneSignal $sdk, string $appId) => $sdk->app()->updateTags([], 'user-1', $appId),
            'Device::getAll' => fn(OneSignal $sdk, string $appId) => $sdk->device()->getAll($appId),
            'Device::get' => fn(OneSignal $sdk, string $appId) => $sdk->device()->get('p-1', $appId),
            'Device::create' => fn(OneSignal $sdk, string $appId) => $sdk->device()->create(['app_id' => $appId]),
            'Device::update' => fn(OneSignal $sdk, string $appId) => $sdk->device()->update('p-1', ['app_id' => $appId]),
            'Device::delete' => fn(OneSignal $sdk, string $appId) => $sdk->device()->delete('p-1', $appId),
            'Device::export' => fn(OneSignal $sdk, string $appId) => $sdk->device()->export($appId),
            'Notification::getAll' => fn(OneSignal $sdk, string $appId) => $sdk->notification()->getAll($appId),
            'Notification::get' => fn(OneSignal $sdk, string $appId) => $sdk->notification()->get('n-1', $appId),
            'Notification::create' => fn(OneSignal $sdk, string $appId) => $sdk->notification()->create(['app_id' => $appId]),
            'Notification::cancel' => fn(OneSignal $sdk, string $appId) => $sdk->notification()->cancel('n-1', $appId),
            'Notification::history' => fn(OneSignal $sdk, string $appId) => $sdk->notification()->history('n-1', 'a@b.c', 'sent', $appId),
            'Segment::create' => fn(OneSignal $sdk, string $appId) => $sdk->segment()->create([], $appId),
            'Segment::delete' => fn(OneSignal $sdk, string $appId) => $sdk->segment()->delete('seg-1', $appId),
        ];

        $cases = [];
        foreach ($calls as $name => $call) {
            $cases["$name empty"] = [$call, ''];
            $cases["$name whitespace"] = [$call, '  '];
        }

        return $cases;
    }

    #[DataProvider('blankAppIds')]
    public function test_a_blank_app_id_is_rejected_instead_of_using_the_configured_app(\Closure $call, string $appId)
    {
        $this->assertRejected('Missing required parameter [app_id].', fn(OneSignal $sdk) => $call($sdk, $appId));
    }

    public static function bodyAppIds(): array
    {
        $calls = [
            'Device::create' => fn(OneSignal $sdk, array $body) => $sdk->device()->create($body),
            'Device::update' => fn(OneSignal $sdk, array $body) => $sdk->device()->update('p-1', $body),
            'Notification::create' => fn(OneSignal $sdk, array $body) => $sdk->notification()->create($body),
        ];
        // configured app ID, app_id in the body, app_id expected on the wire (null when nothing may be sent)
        $appIds = [
            'from the body without a configured app' => [null, ['app_id' => 'other'], 'other'],
            'from the body over the configured app' => ['app-1', ['app_id' => 'other'], 'other'],
            'null in the body' => ['app-1', ['app_id' => null], 'app-1'],
            'zero in the body' => ['app-1', ['app_id' => '0'], '0'],
            'zero in the config' => ['0', [], '0'],
            'nowhere' => [null, [], null],
        ];

        $cases = [];
        foreach ($calls as $name => $call) {
            foreach ($appIds as $label => $appId) {
                $cases["$name $label"] = [$call, ...$appId];
            }
        }

        return $cases;
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('bodyAppIds')]
    public function test_an_app_id_in_the_body_is_used(\Closure $call, ?string $configured, array $body, ?string $expected)
    {
        $history = [];
        $oneSignal = $this->oneSignal($history, ['app_id' => $configured] + self::CONFIG);
        $body += ['language' => 'en'];

        try {
            $call($oneSignal, $body);
        } catch (InvalidArgumentException $exception) {
            $this->assertNull($expected, $exception->getMessage());
            $this->assertCount(0, $history);
            return;
        }

        $this->assertNotNull($expected, 'The call must be rejected.');
        $this->assertCount(1, $history);
        $this->assertSame(
            ['app_id' => $expected, 'language' => 'en'],
            json_decode((string)$history[0]['request']->getBody(), true)
        );
    }

    public static function safeIds(): array
    {
        return [
            'UUID' => ['6b0f8a4e-1c2d-4e5f-8a9b-0c1d2e3f4a5b'],
            'unreserved characters' => ['Az09-_.~'],
            'zero' => ['0'],
        ];
    }

    /**
     * @throws OneSignalException
     */
    #[DataProvider('safeIds')]
    public function test_url_safe_ids_are_unchanged(string $id)
    {
        $history = [];
        $oneSignal = $this->oneSignal($history);

        $oneSignal->segment()->delete($id, $id);
        $oneSignal->device()->get($id);

        $this->assertSame(
            [self::BASE_URI . "apps/$id/segments/$id", self::BASE_URI . "players/$id?app_id=app-1"],
            $this->urls($history)
        );
    }

    /**
     * @throws OneSignalException
     */
    public function test_an_encoded_id_is_encoded_again()
    {
        $history = [];
        $this->oneSignal($history)->app()->updateTags([], 'user%40mail.com');

        $this->assertSame([self::BASE_URI . 'apps/app-1/users/user%2540mail.com'], $this->urls($history));
    }

    /**
     * @throws OneSignalException
     */
    public function test_the_email_auth_hash_is_a_query_parameter()
    {
        $history = [];
        $oneSignal = $this->oneSignal($history);

        $oneSignal->device()->get('p-1', null, 'hash');
        $oneSignal->device()->get('p-1');

        $this->assertSame(
            [
                self::BASE_URI . 'players/p-1?app_id=app-1&email_auth_hash=hash',
                self::BASE_URI . 'players/p-1?app_id=app-1',
            ],
            $this->urls($history)
        );
    }

    private function oneSignal(array &$history, array $config = self::CONFIG): OneSignal
    {
        $stack = HandlerStack::create(new MockHandler(array_fill(0, 2, new Response(200, [], '{"id":"ok"}'))));
        $stack->push(Middleware::history($history));

        return new OneSignal($config, new GuzzleHttpClient(new Client(['handler' => $stack])));
    }

    private function urls(array $history): array
    {
        return array_map(fn(array $entry) => (string)$entry['request']->getUri(), $history);
    }

    private function assertRejected(string $message, \Closure $call): void
    {
        $history = [];
        $oneSignal = $this->oneSignal($history);

        try {
            $call($oneSignal);
            $this->fail('The call must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertCount(0, $history);
        }
    }
}
