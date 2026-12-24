## Usage in Laravel

This package works with Laravel 10, 11, 12 and 13 and registers itself.

### Configuration

Set these values in your `.env` file

```dotenv
ONESIGNAL_API_KEY=
ONESIGNAL_AUTH_KEY=
ONESIGNAL_APP_ID=
```

Each key is needed only by the methods that use it, so you can leave the other one out. See
[which key each method uses](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#keys).

To publish the config file:

```bash
php artisan vendor:publish --tag=onesignal-config
```

The older tag `config` still works, but it also publishes the config of other packages that use it.

If your config is cached, cache it again after you install the package or change a key.

### Initialize the SDK

In Laravel, you have several options for getting the `OneSignal` class.

#### Using the Facade

With the help of facade, you can directly access each method statically

```php
$response = OneSignal::app()->getAll();
```

#### Resolve via the IoC container

```php
// Using the class
use Kodjunkie\OnesignalPhpSdk\OneSignal;

$oneSignal = app()->make(OneSignal::class);

// Or using the alias
$oneSignal = app()->make('onesignal');
```

#### Resolve via Dependency Injection

You can type hint the `OneSignal` class in any method or function, and it'll be resolved automatically for you. See the
example below

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;

class PodcastController extends Controller
{
    /**
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request, OneSignal $oneSignal)
    {
        // Get the user
        $user = $request->user();
        // Perform your logic
        $podcast = $user->podcast()->create($request->all());
        
        try {
            // Create a notification
            $oneSignal->notification()->create([
                'include_player_ids' => [$user->player_id],
                'contents' => ['en' => $request->content],
                'headings' => ['en' => 'Podcast created'],
                'data' => ['podcastId' => $podcast->id]
            ]);
        } catch (OneSignalException $exception) {
            // Catch any unexpected error
            \Log::error($exception->getMessage());
        }
        
        return response()->json($podcast);
    }
}

```

The SDK is created once per request, and once per job on a queue worker. The next one reads the config again, so a
worker can serve tenants with different keys. Set a tenant's keys before its first use.

Jobs that run in the current process (the `sync` driver and `dispatch_sync()`) share one instance with the code around
them, and so does a command that loops over tenants. If you change the keys there, drop the instance first, or the next
call still uses the old keys:

```php
app()->forgetInstance(\Kodjunkie\OnesignalPhpSdk\OneSignal::class);
```

Then use the facade or get `OneSignal` from the container again. One that was injected earlier keeps the old keys.

### Use your own HTTP client

To set a timeout or a proxy, bind `ClientInterface` to a `GuzzleHttpClient` that holds your own Guzzle client:

```php
use GuzzleHttp\Client;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;

// In a service provider of your app
public function register(): void
{
    $this->app->bind(ClientInterface::class, fn () => new GuzzleHttpClient(new Client([
        'timeout' => 10,
        'proxy' => 'http://proxy.example:8080',
    ])));
}
```

Every SDK call goes through your client. It replaces the default one and its 30 second timeout, so set `timeout`
yourself: Guzzle waits forever by default.

### Testing

Laravel's `Http::fake()` does not catch the SDK's calls.

Bind a client with canned answers before your code first uses the SDK, with one response for each call:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;

// In a test
config(['onesignal.api_key' => 'fake-api-key', 'onesignal.app_id' => 'app-1']);

$mock = new MockHandler([new Response(200, [], '{"id":"n-1"}')]);
$client = new Client(['handler' => HandlerStack::create($mock)]);

$this->app->instance(ClientInterface::class, new GuzzleHttpClient($client));
```

Or mock an endpoint through the facade. This also replaces a `OneSignal` that Laravel injects. A test that runs a queue
worker needs the canned client above, because the worker drops the mock before each job.

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;

// In a test
$notification = \Mockery::mock(Notification::class);
$notification->shouldReceive('create')->once()->andReturn('{"id":"n-1"}');

\OneSignal::shouldReceive('notification')->andReturn($notification);
```

### Queued jobs

A failed call throws, so it fails a queued job. That includes a notification nobody received. Catch
`NotificationNotSentException` when an empty audience is normal for the job.

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotificationNotSentException;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

// In a queued job
public function handle(OneSignal $oneSignal): void
{
    try {
        $oneSignal->notification()->create([
            'include_player_ids' => [$this->playerId],
            'contents' => ['en' => 'Your podcast is ready.']
        ]);
    } catch (NotificationNotSentException $exception) {
        // Nothing was sent, usually because nobody in the audience is subscribed
        \Log::info($exception->getMessage());
    }
}
```

Take care when a job retries after a `TransportException` or `ServerException`: the push may already have gone out, so a retry can send
it twice.
