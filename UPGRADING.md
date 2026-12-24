# Upgrading from version 1 to version 2

Read these notes before you change the version in your `composer.json`. Each entry says what version 2 does, how to
find the affected code in your project and what to write instead.

Stay on `^1.1` if you use Lumen, Laravel 5.5 to 9 or PHP below 8.2. Version 1 gets security fixes only, until
30 June 2027, from the `1.x` branch.

## Checklist

1. Check your versions against the [new requirements](#version-2-needs-php-82-laravel-10-and-guzzle-782). `php -v` and
   `composer show` tell you what you have.
2. List each place that uses the SDK:

   ```bash
   grep -rniE 'onesignal' --include='*.php' --exclude-dir=vendor --exclude-dir=storage .
   ```

   In each one, look whether the SDK object, or an object that holds it, goes into a job, mailable or notification,
   into a queued closure, or into the cache or a session. If it does, follow
   [`OneSignal` and endpoint objects cannot be serialized](#onesignal-and-endpoint-objects-cannot-be-serialized), and
   let queued jobs that hold an SDK object finish before the new version goes live.
3. Run `composer require kodjunkie/onesignal-php-sdk:^2.0`. If Composer refuses because of a locked package, such as an
   older Guzzle, let it update that package too:

   ```bash
   composer require kodjunkie/onesignal-php-sdk:^2.0 guzzlehttp/guzzle:^7.8.2 --with-dependencies
   ```

   On Laravel 10 and 11, leave out `--with-all-dependencies`. All releases of those two versions have open security
   advisories, so current Composer versions refuse to resolve `laravel/framework` again.
4. Go through your calls to the SDK. Each one now throws when it fails, so read
   [Error responses throw](#error-responses-throw),
   [A notification nobody receives throws](#a-notification-nobody-receives-throws) and
   [Server errors and network failures have their own classes](#server-errors-and-network-failures-have-their-own-classes).
   If you pass app IDs yourself, read [A blank app ID is refused](#a-blank-app-id-is-refused). In Laravel, read
   [Laravel apps](#laravel-apps) if queued jobs send your pushes.
5. Search for the other changed uses:

   ```bash
   grep -rnE 'getPrevious|urlencode|updateTags|app_id|device\(\)->get\(|AuthKey|ClientInterface|GuzzleHttpClient|InvalidConfigurationException' --include='*.php' --exclude-dir=vendor --exclude-dir=storage .
   grep -rnE 'OnesignalPhpSdk\\(Endpoints|Http)|onesignal\.|forgetInstance|clearResolvedInstance|dispatch_?[Ss]ync|instance\(.*[Oo]ne[Ss]ignal|[Oo]ne[Ss]ignal::swap' --include='*.php' --exclude-dir=vendor --exclude-dir=storage .
   ```

   A hit is a place to look at: read the entry, or the row under [Small changes](#small-changes), that names the term.
   Read the table of small changes also if both print nothing. For a class that uses `Endpoints` or `Http`, read
   [Your own HTTP client or subclasses](#your-own-http-client-or-subclasses).
6. In Laravel, clear a cached config, build it again and restart your queue workers.
7. Run your tests.

## Everyone

### Error responses throw

Version 1 returned the body of a 4xx answer as if the call had worked. Version 2 throws an exception for every answer
outside 2xx. `ApiException` gives you the status, the error list, the body and the headers. An existing
`catch (OneSignalException $exception)` now catches these errors too. Where you catch more than one class, put the
narrower one first: `NotificationNotSentException`, then `ApiException`, then `OneSignalException`. The
[errors section](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#errors) lists the class for
each status.

**Find it:** every call to `app()`, `device()`, `notification()` and `segment()`, and each place that reads `errors`
from what such a call returned.

**Before**

```php
$response = json_decode($oneSignal->notification()->get($notificationId));

if (isset($response->errors)) {
    // OneSignal refused the request
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;

try {
    $response = json_decode($oneSignal->notification()->get($notificationId));
} catch (ApiException $exception) {
    $status = $exception->getStatusCode();
    $errors = $exception->getErrors();
}
```

### Version 2 needs PHP 8.2, Laravel 10 and Guzzle 7.8.2

| | Version 1 | Version 2 |
|---|---|---|
| PHP | 7.0 or newer 7.x, or 8.x | 8.2 or newer 8.x; Laravel 13 needs 8.3 |
| Laravel (`illuminate/support`) | 5.5 to 12 | 10 to 13 |
| Guzzle | 6.3 or newer 6.x, or 7 | 7.8.2 or newer 7.x, or 8 |

PHP 8.1, Laravel 9 and Guzzle 7.8.1 are too old for version 2. The package requires `illuminate/support` in a project
without Laravel too. Composer also refuses to install version 2 next to Lumen.

**Find it:** `php`, `laravel/framework`, `laravel/lumen-framework` and `guzzlehttp/guzzle` in your `composer.json`.

**Before**

```json
{
    "require": {
        "php": "^8.0",
        "guzzlehttp/guzzle": "^6.3",
        "kodjunkie/onesignal-php-sdk": "^1.1"
    }
}
```

**After**

```json
{
    "require": {
        "php": "^8.2",
        "guzzlehttp/guzzle": "^7.8.2",
        "kodjunkie/onesignal-php-sdk": "^2.0"
    }
}
```

### A notification nobody receives throws

When nobody can receive a push, OneSignal answers with a success status, an empty `id` and `errors`. Version 1 returned
that body. Version 2 throws `NotificationNotSentException`. It extends `ApiException`, so catch it before
`ApiException`. A response with a real `id` still comes back to you, also with `errors` beside it, because the push
went out.

**Find it:** `notification()->create(`.

**Before**

```php
$response = json_decode($oneSignal->notification()->create($notification));

if (empty($response->id)) {
    // Nothing was sent
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotificationNotSentException;

try {
    $response = json_decode($oneSignal->notification()->create($notification));
} catch (NotificationNotSentException $exception) {
    // Nothing was sent
    $errors = $exception->getErrors();
} catch (ApiException $exception) {
    // OneSignal refused the request
}
```

### Server errors and network failures have their own classes

Version 1 threw a plain `OneSignalException` for a 5xx answer or a network failure, with the Guzzle exception behind
it. Version 2 throws `ServerException` for a 5xx answer and `TransportException` when no usable response arrives.
`getPrevious()` returns `null` for both, and the messages are new. `getCode()` still gives the status, or 0 without a
response. `ServerException` extends `ApiException`; `TransportException` does not. After either one on
`notification()->create()` the push may already have gone out, so read the
[warning about retries](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#errors) before you
send it again.

**Find it:** `getPrevious`, and code that reads the message of a `OneSignalException`.

**Before**

```php
use GuzzleHttp\Exception\ConnectException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;

try {
    $oneSignal->notification()->create($notification);
} catch (OneSignalException $exception) {
    if ($exception->getPrevious() instanceof ConnectException) {
        // No connection to OneSignal
    }
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\ServerException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\TransportException;

try {
    $oneSignal->notification()->create($notification);
} catch (ServerException $exception) {
    // OneSignal answered with a 5xx status
    $status = $exception->getStatusCode();
} catch (TransportException $exception) {
    // No usable response
} catch (OneSignalException $exception) {
    // Any other failure, such as a refused request or a missing key
}
```

### Keys are checked at the call that needs them

Version 1 threw `InvalidConfigurationException` from the constructor when `api_key` or `auth_key` was absent from the
config array. Version 2 accepts the array and throws that exception at the first call that needs a missing or blank
key, before any request. In version 1 a `null` key ended in a `TypeError` at the call, and a blank one went to
OneSignal. [Which key each method uses](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#keys)
tells you what you need.

Not breaking: one key is enough if you only call methods that use it.

**Find it:** `InvalidConfigurationException`, and each `try` around `new OneSignal(`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidConfigurationException;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

try {
    $oneSignal = new OneSignal($config);
} catch (InvalidConfigurationException $exception) {
    // A key is not in the config
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidConfigurationException;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

$oneSignal = new OneSignal($config);

try {
    $response = $oneSignal->app()->getAll();
} catch (InvalidConfigurationException $exception) {
    // The key that app()->getAll() needs is missing or blank
}
```

### IDs are encoded for you

Version 1 put an ID into the URL path as you passed it. Version 2 encodes every one, so
[pass the raw ID](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#ids): an ID you encode
yourself gets encoded twice. It also refuses an ID that is empty, `.` or `..` with `InvalidArgumentException`, before
any request.

**Find it:** `urlencode`, which also finds `rawurlencode`.

**Before**

```php
$oneSignal->app()->updateTags($tags, rawurlencode($externalUserId));
```

**After**

```php
$oneSignal->app()->updateTags($tags, $externalUserId);
```

### A blank app ID is refused

Only `null` means the `app_id` from your config. Version 2 refuses an empty or blank app ID with
`InvalidArgumentException`. Version 1 sent a blank one to OneSignal, and an empty one too when your config had an
`app_id`. The rule covers the `$appId` argument and `app_id` in the body of `notification()->create()`,
`device()->create()` and `device()->update()`.

Decide what an empty value means before you replace it with `null`. In an app with tenants, `null` sends the request to
the app in your config and not to the tenant's. Write `$appId ?: null` only where you want that.

**Find it:** `app_id`, and each app ID you pass that can be an empty string, such as a form field or a database column.

**Before**

```php
// An empty string went out as the app ID
$response = $oneSignal->notification()->getAll((string) $tenantAppId);
```

**After**

```php
// A tenant without an app ID gets no request
if (trim((string) $tenantAppId) !== '') {
    $response = $oneSignal->notification()->getAll($tenantAppId);
}
```

### `updateTags()` sends the app API key

Version 1 sent `auth_key` for `updateTags()`. Version 2 sends `api_key`, which is the key the live API accepts for this
call. If you put the app API key under `auth_key` to make `updateTags()` work, move it back to `api_key`
(`ONESIGNAL_API_KEY` in Laravel) and keep the Organization API key under `auth_key` (`ONESIGNAL_AUTH_KEY`).

**Find it:** `updateTags`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;

$oneSignal = new OneSignal([
    'api_key' => $appApiKey,
    'auth_key' => $appApiKey, // updateTags() sent this one
    'app_id' => $appId,
]);

$oneSignal->app()->updateTags($tags, $externalUserId);
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;

$oneSignal = new OneSignal([
    'api_key' => $appApiKey, // updateTags() sends this one
    'auth_key' => $organizationApiKey,
    'app_id' => $appId,
]);

$oneSignal->app()->updateTags($tags, $externalUserId);
```

### `OneSignal` and endpoint objects cannot be serialized

A queued job, mailable, notification or closure that holds one now fails when you dispatch it, also with the `sync`
driver. Storing one in the cache or a session fails too. This is on purpose: version 1 wrote both keys there in plain
text, unless you encrypted the job or the session. In a job, take the object in `handle()` instead. Anywhere else,
create it or get it from the container where you use it. You can make that change while you are still on version 1.

The container builds the object from the keys in your config. If your job held one with other keys or another app ID,
such as one per tenant, pass the tenant's ID to the job and build the object in `handle()` with that tenant's keys.

Version 2 cannot load what version 1 stored that way (you get a `TypeError`), so let those jobs finish and remove such
cache and session entries before the upgrade. The keys stay readable in what is left, such as failed jobs and backups,
so replace them if somebody can read that storage who should not have them.

**Find it:** search for `onesignal` without regard to case, which lists each place that uses the SDK. In each one, look
whether the object, or an object that holds it, goes into a job, mailable or notification, into a closure you queue, or
into the cache or a session. A search for `ShouldQueue` or `serialize(` alone is not enough: a queued closure, a
mailable sent with `->queue()`, `Cache::put()` and `session()->put()` contain neither.

**Before**

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

class SendPush implements ShouldQueue
{
    public function __construct(private OneSignal $oneSignal, private array $notification) {}

    public function handle(): void
    {
        $this->oneSignal->notification()->create($this->notification);
    }
}
```

**After**

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

class SendPush implements ShouldQueue
{
    public function __construct(private array $notification) {}

    public function handle(OneSignal $oneSignal): void
    {
        $oneSignal->notification()->create($this->notification);
    }
}
```

## Laravel apps

Not breaking: `php artisan vendor:publish --tag=onesignal-config` publishes the config file. The tag `config` still
works, and so does a file you published with version 1.

Not breaking: the Laravel guide moved to
[docs/usage-laravel.md](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md).

### The SDK reads the config again for each request and job

Version 1 built the SDK once per process and the facade kept it, so a queue worker held on to the first keys. Version 2
builds it again for each request and each queued job, and the facade keeps nothing. On a queue worker, a job that
changes the keys in the config leaves them changed for the jobs after it. Jobs that run in the current process (the
`sync` driver and `dispatch_sync()`) still share one instance with the code around them, and so does a command that
loops over tenants. Call `forgetInstance()` there after you change the keys. An object you injected earlier keeps the
old ones. The
[Laravel guide](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md#initialize-the-sdk)
has the details.

**Find it:** `onesignal.` (as in `config(['onesignal.api_key' => $key])`), `forgetInstance`, `clearResolvedInstance` and
`dispatch_sync`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;

foreach ($tenants as $tenant) {
    config(['onesignal.api_key' => $tenant->onesignal_api_key]);
    app()->forgetInstance(OneSignal::class);
    \OneSignal::clearResolvedInstance(OneSignal::class);

    \OneSignal::notification()->create($tenant->notification());
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

foreach ($tenants as $tenant) {
    config(['onesignal.api_key' => $tenant->onesignal_api_key]);
    app()->forgetInstance(OneSignal::class);

    try {
        \OneSignal::notification()->create($tenant->notification());
    } catch (OneSignalException $exception) {
        // A refused request throws now. Go on with the other tenants
        report($exception);
    }
}
```

### Your own instance in the container lasts until the next job

The package now binds `OneSignal` as scoped. A queue worker and Octane drop scoped instances before the next job or
request, including one you set for `OneSignal::class` with `instance()` or `OneSignal::swap()`. The package then builds
its own from the config. Bind a closure, and the container calls it again each time.

**Find it:** `instance(OneSignal::class` and `OneSignal::swap(`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;

// In a service provider of your app
public function register(): void
{
    $this->app->instance(OneSignal::class, new OneSignal(config('services.push')));
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;

// In a service provider of your app
public function register(): void
{
    $this->app->scoped(OneSignal::class, fn () => new OneSignal(config('services.push')));
}
```

### Failed and unsent notifications fail a queued job

In version 1 a job succeeded when OneSignal refused its request or sent nothing. Now the exception fails the job, and
your queue retries it the way you configured. Catch `NotificationNotSentException` where an empty audience is normal.
See [queued jobs](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md#queued-jobs).

**Find it:** `notification()->create(` in jobs, listeners and other classes that implement `ShouldQueue`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;

// In a queued job
public function handle(OneSignal $oneSignal): void
{
    $oneSignal->notification()->create($this->notification);
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotificationNotSentException;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

// In a queued job
public function handle(OneSignal $oneSignal): void
{
    try {
        $oneSignal->notification()->create($this->notification);
    } catch (NotificationNotSentException $exception) {
        // Nobody in the audience can receive it, and that is fine for this job
    }
}
```

## Your own HTTP client or subclasses

Not breaking: `new OneSignal($config, $client)` takes your client as an optional second argument. In Laravel,
[bind it in the container](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md#use-your-own-http-client).

### `withAuthKey()` replaces `getAuthKey()` and `setAuthKey()`

`ClientInterface` has one method, `withAuthKey()`, where it had those two. Your client also has to throw for errors
now, because the SDK treats what your client returns as a success. The full list of rules is under
[Using your own HTTP client](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#http-client).

If your client wraps another one, pass the key on: call `withAuthKey($key)` on the wrapped client too, and keep what it
returns in your copy (`$copy->client = $this->client->withAuthKey($key);`). That property cannot be `readonly`.

**Find it:** `implements ClientInterface`, `setAuthKey` and `getAuthKey`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;

class MyClient implements ClientInterface
{
    private string $authKey = '';

    public function getAuthKey(): string
    {
        return $this->authKey;
    }

    public function setAuthKey(string $authKey): ClientInterface
    {
        $this->authKey = $authKey;

        return $this;
    }

    // get(), post(), put() and delete()
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\ErrorMapper;

class MyClient implements ClientInterface
{
    private string $authKey = '';

    public function withAuthKey(#[\SensitiveParameter] string $key): static
    {
        $copy = clone $this;
        $copy->authKey = $key;

        return $copy;
    }

    public function get(string $url, array $params = []): string
    {
        // send() is your own code. It throws TransportException when no complete response arrives.
        [$status, $body, $headers] = $this->send('GET', $url, $params);

        if ($status < 200 || $status > 299) {
            throw ErrorMapper::toException($status, $body, $headers);
        }

        return $body;
    }

    // post(), put() and delete() work the same way
}
```

### `withAuthKey()` returns a copy

The SDK calls `withAuthKey()` before each request and sends through the copy it gets back. What your client or your
`GuzzleHttpClient` subclass notes in its own plain properties stays in that copy, so the object you created never sees
it. Keep such state in an object that the copies share.

**Find it:** `implements ClientInterface` and `extends GuzzleHttpClient`, then each property the class writes while it
sends.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;

class CountingClient extends GuzzleHttpClient
{
    public int $calls = 0;

    public function get(string $url, array $params = []): string
    {
        $this->calls++;

        return parent::get($url, $params);
    }
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;

class CountingClient extends GuzzleHttpClient
{
    public function __construct(public \stdClass $stats = new \stdClass())
    {
        parent::__construct();
        $this->stats->calls = 0;
    }

    public function get(string $url, array $params = []): string
    {
        $this->stats->calls++;

        return parent::get($url, $params);
    }
}
```

### A `GuzzleHttpClient` subclass with a constructor calls `parent::__construct()`

Version 1 had no constructor to call. Version 2 sets up its Guzzle client and base URI in one. A subclass that skips
`parent::__construct()` fails at its first request with a `TransportException` whose message says that a property
`must not be accessed before initialization`.

**Find it:** `extends GuzzleHttpClient`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Psr\Log\LoggerInterface;

class LoggingClient extends GuzzleHttpClient
{
    public function __construct(private LoggerInterface $logger) {}
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Psr\Log\LoggerInterface;

class LoggingClient extends GuzzleHttpClient
{
    public function __construct(private LoggerInterface $logger)
    {
        parent::__construct();
    }
}
```

### Subclasses cannot read or change `$this->config`

The property is private now. In a subclass of an endpoint, reading `$this->config` gives `null` and a PHP warning,
which Laravel turns into an `ErrorException`. A write throws no exception: it creates a property on your subclass that
the SDK never reads, and PHP raises a deprecation. Use `getAppId()` for the app ID and `client()` or `clientWithKey()`
for the keys. Read any other value from your own config.

**Find it:** `$this->config` in a class that extends `App`, `Device`, `Notification`, `Segment` or `Endpoint`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;

class ReportNotification extends Notification
{
    public function appId(): string
    {
        return $this->config['app_id'];
    }
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;

class ReportNotification extends Notification
{
    public function appId(): string
    {
        return $this->getAppId();
    }
}
```

### `client()` in an `App` subclass sends the API key

In version 1, `client()` in `App` sent `auth_key`. Now `client()` sends `api_key` in every endpoint, so use
`clientWithKey('auth_key')` for an organization call of your own. If you override `client()`, check that too:
`App::getAll()`, `get()`, `create()` and `update()` no longer go through it, and `outcomes()` now does. To send another
key on those four, put it under `auth_key` in the config.

**Find it:** `extends App`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\App;

class TeamApp extends App
{
    public function view(string $appId): string
    {
        return $this->client()->get('apps/' . $appId);
    }
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\App;

class TeamApp extends App
{
    public function view(string $appId): string
    {
        return $this->clientWithKey('auth_key')->get('apps/' . $this->pathId($appId));
    }
}
```

### `clientWithKey` and `pathId` are taken

The base class of the endpoints has two new `final` methods with these names. A subclass with a method of either name
stops PHP with a fatal error.

**Find it:** `function clientWithKey` and `function pathId`.

**Before**

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Segment;

class ReportSegment extends Segment
{
    protected function pathId(string $id): string
    {
        return 'reports/' . $id;
    }
}
```

**After**

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Segment;

class ReportSegment extends Segment
{
    protected function reportPath(string $id): string
    {
        return 'reports/' . $id;
    }
}
```

## Small changes

| Change | Version 1 | Version 2 | How to find it |
|---|---|---|---|
| Redirects | followed | not followed, so a 3xx answer throws `ApiException` | only matters if something between you and OneSignal redirects requests |
| A key with a line break at its end | an `InvalidArgumentException` from Guzzle | trimmed, so the call works | a `catch` or workaround of yours for this |
| A key with a control character inside, or of a wrong type | an `InvalidArgumentException` or `TypeError` from Guzzle or PHP | `InvalidConfigurationException` | a `catch` of `\InvalidArgumentException` or `\TypeError` around SDK calls |
| A payload that JSON cannot encode | a plain `OneSignalException` | `InvalidArgumentException`, which extends it | code that compares the class of a `OneSignalException` |
| A response body that was cut off or is broken JSON | could come back as a success | `TransportException` | checks for `null` after `json_decode()` |
| An empty answer to `notification()->create()` | an empty string came back | `TransportException`, and the push may have gone out | `notification()->create(` |
| The email auth hash of `device()->get()` | part of the URL path | the query parameter `email_auth_hash` | `device()->get(` with a third argument, and your own client if it matches paths |
| A `ClientInterface` you bound in the Laravel container | ignored | the SDK sends through it | `ClientInterface::class` in your service providers |

## Legacy endpoints

OneSignal treats the player endpoints and the edit of tags by external user ID as legacy. These methods are now marked
as deprecated:

- `device()->getAll()`
- `device()->get()`
- `device()->create()`
- `device()->update()`
- `device()->delete()`
- `device()->export()`
- `app()->updateTags()`

This SDK has no replacement yet. Your calls keep working, apart from the changes in these notes, and the SDK keeps all
seven methods for all of version 2. The device type constants, such as `Device::ANDROID`, are not deprecated.
