# Upgrading from version 1 to version 2

Stay on `^1.1` if you use Lumen, Laravel 5.5 to 9 or PHP below 8.2. Version 1 gets security fixes only, until
30 June 2027.

In the examples, lines with `-` are version 1 and lines with `+` are version 2. All exceptions are in
`Kodjunkie\OnesignalPhpSdk\Exceptions`.

## Checklist

1. Check your versions: PHP 8.2 or newer (8.3 for Laravel 13), Laravel 10 to 13, Guzzle 7.8.2 or newer 7.x, or 8.
2. Look for SDK objects in queued jobs, the cache and sessions. They
   [cannot be serialized](#onesignal-and-endpoint-objects-cannot-be-serialized) any more, and you change that before
   the new version goes live.
3. Run `composer require kodjunkie/onesignal-php-sdk:^2.0`. If Composer refuses because of a locked package, run this:

   ```bash
   composer require kodjunkie/onesignal-php-sdk:^2.0 guzzlehttp/guzzle:^7.8.2 --with-dependencies
   ```

   Composer may suggest `--with-all-dependencies` instead. That fails on Laravel 10 and 11, because Composer blocks all
   their releases for open security advisories.
4. List the files that use the SDK, then go through the sections below. [Small changes](#small-changes) is for you too.

   ```bash
   grep -rilE 'onesignal' --include='*.php' --exclude-dir=vendor --exclude-dir=storage .
   ```

5. In Laravel, clear a cached config, build it again and restart your queue workers.
6. Run your tests.

## Everyone

### Error responses throw

Version 1 returned the body of a 4xx answer like a result. Version 2 throws for every answer outside 2xx.

```diff
-$response = json_decode($oneSignal->notification()->get($notificationId));
-if (isset($response->errors)) {
-    // OneSignal refused the request
-}
+try {
+    $response = json_decode($oneSignal->notification()->get($notificationId));
+} catch (ApiException $exception) {
+    $status = $exception->getStatusCode();
+    $errors = $exception->getErrors();
+}
```

`getErrors()` returns the `errors` value as an array, empty if there is none. The exception message holds the text from
`errors` or `error`. A call without a `try` now throws where your code went on before.

If you catch several classes, put the narrow ones first: `NotificationNotSentException`, `ApiException`,
`OneSignalException`. See [all exceptions](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#errors).

**Find it:** every call to the SDK, and code that reads `errors` from a response.

### A notification nobody receives throws

OneSignal answers such a push with a success status, an empty `id` and `errors`. An answer with a real `id` still comes
back to you, also with `errors` beside it.

```diff
-$response = json_decode($oneSignal->notification()->create($notification));
-if (empty($response->id)) {
-    // Nothing was sent
-}
+try {
+    $response = json_decode($oneSignal->notification()->create($notification));
+} catch (NotificationNotSentException $exception) {
+    // Nothing was sent
+}
```

A queued job now fails here, and on a refused request. Your queue runs it again if the job has tries left. Catch the
exception in the job where an empty audience is normal.

**Find it:** `notification()->create(`.

### Server errors and network failures have their own classes

Version 1 threw a plain `OneSignalException` with the Guzzle exception behind it. `getPrevious()` is `null` now, and the
messages are new. After either error the push may already have gone out, so read the
[warning about retries](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#errors) first.

```diff
-} catch (OneSignalException $exception) {
-    if ($exception->getPrevious() instanceof ConnectException) {
-        // No connection
-    }
-}
+} catch (ServerException $exception) {
+    // A 5xx answer, see $exception->getStatusCode()
+} catch (TransportException $exception) {
+    // No usable response
+} catch (OneSignalException $exception) {
+    // Any other failure
+}
```

**Find it:** `getPrevious`, and code that reads the message of a `OneSignalException`.

### Keys are checked at the call that needs them

The constructor no longer throws `InvalidConfigurationException` for a missing key. The first call that needs a missing
or blank key does, so move your `try` there. See
[which key each method uses](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#keys).

**Find it:** `InvalidConfigurationException`, and each `try` around `new OneSignal(`.

### `updateTags()` sends the app API key

It sent `auth_key` before. In Laravel, check `ONESIGNAL_API_KEY` and `ONESIGNAL_AUTH_KEY` in your environment.

```diff
 $oneSignal = new OneSignal([
     'api_key' => $appApiKey,
-    'auth_key' => $appApiKey, // updateTags() sent this one
+    'auth_key' => $organizationApiKey, // updateTags() sends api_key now
 ]);
```

**Find it:** `updateTags`.

### IDs are encoded for you

Pass the raw ID, or it gets encoded twice. An ID that is empty, `.` or `..` throws `InvalidArgumentException`.

```diff
-$oneSignal->app()->updateTags($tags, rawurlencode($externalUserId));
+$oneSignal->app()->updateTags($tags, $externalUserId);
```

**Find it:** `urlencode`, which also finds `rawurlencode`.

### A blank app ID is refused

An empty or blank app ID throws `InvalidArgumentException`, as an argument and as `app_id` in the body. `null` means the
`app_id` from your config, so do not turn a tenant's missing ID into `null`: the request would go to your own app.

```diff
-$response = $oneSignal->notification()->getAll((string) $tenantAppId);
+if (trim((string) $tenantAppId) !== '') {
+    $response = $oneSignal->notification()->getAll($tenantAppId);
+}
```

**Find it:** `app_id`, and app IDs from a form or a database.

### `OneSignal` and endpoint objects cannot be serialized

A queued job, mailable, notification or closure that holds one fails when you dispatch it, also with the `sync` driver.
So does the cache or a session. Version 1 wrote both keys there in plain text.

```diff
-public function __construct(private OneSignal $oneSignal, private array $notification) {}
+public function __construct(private array $notification) {}

-public function handle(): void
+public function handle(OneSignal $oneSignal): void
 {
-    $this->oneSignal->notification()->create($this->notification);
+    $oneSignal->notification()->create($this->notification);
 }
```

The container builds the object from your config. If your job held one with other keys, such as a tenant's, pass the
tenant's ID to the job and build the object in `handle()`. Outside a job, get the object where you use it.

This change works on version 1 too. Make it first, let the old jobs finish, and remove such cache and session entries:
version 2 cannot load them. The keys stay readable in failed jobs and backups, so replace them if others can read those.

**Find it:** each file from step 4 of the checklist. Look at jobs, mailables, notifications, `Cache::put()`,
`session()->put()` and queued closures.

## Laravel apps

### The SDK reads the config again for each request and job

Version 1 kept the first keys for the life of a queue worker. Inside one process, such as a command that loops over
tenants, call `forgetInstance()` after you change the keys. The facade keeps nothing any more.

```diff
 foreach ($tenants as $tenant) {
     config(['onesignal.api_key' => $tenant->onesignal_api_key]);
     app()->forgetInstance(OneSignal::class);
-    \OneSignal::clearResolvedInstance(OneSignal::class);
-    \OneSignal::notification()->create($tenant->notification());
+    try {
+        \OneSignal::notification()->create($tenant->notification());
+    } catch (OneSignalException $exception) {
+        report($exception); // go on with the other tenants
+    }
 }
```

A job that changes the keys in the config leaves them changed for the next jobs on that worker. See the
[Laravel guide](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md#initialize-the-sdk).

**Find it:** `onesignal.` in `config()` calls, `forgetInstance`, `clearResolvedInstance`, `dispatch_sync`.

### Your own instance in the container lasts until the next job

The package binds `OneSignal` as scoped, so a queue worker and Octane drop an instance you set.

```diff
-$this->app->instance(OneSignal::class, new OneSignal(config('services.push')));
+$this->app->scoped(OneSignal::class, fn () => new OneSignal(config('services.push')));
```

**Find it:** `instance(OneSignal::class` and `OneSignal::swap(`.

## Your own HTTP client or subclasses

### `withAuthKey()` replaces `getAuthKey()` and `setAuthKey()`

It returns a copy, and the SDK sends through that copy.

```diff
-public function getAuthKey(): string { return $this->authKey; }
-public function setAuthKey(string $authKey): ClientInterface { $this->authKey = $authKey; return $this; }
+public function withAuthKey(#[\SensitiveParameter] string $key): static
+{
+    $copy = clone $this;
+    $copy->authKey = $key;
+
+    return $copy;
+}
```

- A client that wraps another one has no key of its own. Write `$copy->client = $this->client->withAuthKey($key);` in
  place of the `authKey` line.
- The property you set on the copy cannot be `readonly`.
- What your client writes to its own properties while it sends stays in the copy. Keep a counter or a log in an object
  that the copies share, such as an `ArrayObject` you create in the constructor.
- Your client has to throw for errors: the SDK takes what it returns as a success. See
  [the rules for a client](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#http-client).

**Find it:** `implements ClientInterface`, `extends GuzzleHttpClient`, `setAuthKey` and `getAuthKey`.

### Subclasses

| Your class | Version 1 | Version 2 |
|---|---|---|
| extends `GuzzleHttpClient` with a constructor | no parent constructor | call `parent::__construct()`, or the first request throws `TransportException` |
| extends an endpoint and reads `$this->config` | `$this->config['app_id']` | `$this->getAppId()`; for keys `$this->clientWithKey('api_key')` |
| extends `App` and calls `client()` | sent `auth_key` | sends `api_key`; use `$this->clientWithKey('auth_key')` |
| extends `App` and overrides `client()` | used by all its methods except `outcomes()` | used by `outcomes()` and `updateTags()` only |
| extends an endpoint and has a method `clientWithKey()` or `pathId()` | allowed | rename it: both are `final` in the base class |

**Find it:** `extends` with `GuzzleHttpClient`, `App`, `Device`, `Notification`, `Segment` or `Endpoint`.

## Small changes

| Change | Version 1 | Version 2 | How to find it |
|---|---|---|---|
| Redirects | followed | a 3xx answer throws `ApiException` | a proxy between you and OneSignal that redirects |
| A key with a line break at its end | `InvalidArgumentException` from Guzzle | trimmed | a workaround of yours |
| A key with a control character inside, or an array as key | `InvalidArgumentException` or `TypeError` | `InvalidConfigurationException` | a `catch` of those two |
| A payload that JSON cannot encode | a plain `OneSignalException` | `InvalidArgumentException`, which extends it | code that compares the class |
| A body that was cut off or is broken JSON | could come back as a success | `TransportException` | checks for `null` after `json_decode()` |
| An empty answer to `notification()->create()` | an empty string | `TransportException`, and the push may have gone out | `notification()->create(` |
| The email auth hash of `device()->get()` | in the URL path | the query parameter `email_auth_hash` | a client of yours that matches paths |
| A `ClientInterface` you bound in the container | ignored | used | `ClientInterface::class` in service providers |

## Legacy endpoints

OneSignal treats these endpoints as legacy, so they are marked as deprecated. This SDK has no replacement yet, and they
stay for all of version 2: `device()->getAll()`, `device()->get()`, `device()->create()`, `device()->update()`,
`device()->delete()`, `device()->export()` and `app()->updateTags()`. The constants of `Device` are not deprecated.
