# API Reference

Using this package in a Laravel
project? [Click for more examples](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md)

Moving from version 1? Read the [upgrade notes](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/UPGRADING.md).

## OneSignal PHP SDK

**See**: https://documentation.onesignal.com/reference

* [$config](#configuration) ⇒ <code>array</code>
* [new OneSignal($config)](#new_OneSignal_object)
    * _instance_
        * [->app()](#app+getAll) ⇒ <code>App::class</code>
            * [->getAll()](#app+getAll) ⇒ <code>JSON</code>
            * [->get(string $appId = null)](#app+get) ⇒ <code>JSON</code>
            * [->create(array $body)](#app+create) ⇒ <code>JSON</code>
            * [->update(array $body, string $appId = null)](#app+update) ⇒ <code>JSON</code>
            * [->outcomes(string $appId = null, array $params = [])](#app+outcomes) ⇒ <code>JSON</code>
            * [->updateTags(array $tags, string $externalUserId, string $appId = null)](#app+updateTags) ⇒ <code>
              JSON</code>
        * [->device()](#device+object) ⇒ <code>Device::class</code>
            * [->getAll(string $appId = null, int $limit = 300, int $offset = 0)](#device+getAll) ⇒ <code>JSON</code>
            * [->get(string $playerId, string $appId = null, string $emailAuthHash = null)](#device+get) ⇒ <code>
              JSON</code>
            * [->create(array $body)](#device+create) ⇒ <code>JSON</code>
            * [->update(string $playerId, array $body)](#device+update) ⇒ <code>JSON</code>
            * [->delete(string $playerId, string $appId = null)](#device+delete) ⇒ <code>JSON</code>
            * [->export(string $appId = null, array $body = [])](#device+export) ⇒ <code>JSON</code>
        * [->notification()](#notification+object) ⇒ <code>Notification::class</code>
            * [->getAll(string $appId = null, int $limit = 50, int $offset = 0, int $kind = null)](#notification+getAll)
              ⇒ <code>JSON</code>
            * [->get(string $notificationId, string $appId = null)](#notification+get) ⇒ <code>JSON</code>
            * [->create(array $body)](#notification+create) ⇒ <code>JSON</code>
            * [->cancel(string $notificationId, string $appId = null)](#notification+cancel) ⇒ <code>JSON</code>
            * [->history(string $notificationId, string $email, string $event, string $appId = null)](#notification+history)
              ⇒ <code>JSON</code>
        * [->segment()](#segment+object) ⇒ <code>Segment::class</code>
            * [->create(array $body, string $appId = null)](#segment+create) ⇒ <code>JSON</code>
            * [->delete(string $segmentId, string $appId = null)](#segment+delete) ⇒ <code>JSON</code>
* [Errors](#errors)
* [Which key each method uses](#keys)
* [IDs](#ids)
* [Using your own HTTP client](#http-client)

### Configuration

**NOTE:** Providing your `app_id` is beneficial if, you're working with a single `OneSignal` app and don't want to
provide it as argument to methods that requires it; the examples below assume you have it set.

```php
$config = [
    // Onesignal API Key
    'api_key' => '',
    // Onesignal Auth Key
    'auth_key' => '',
    // Onesignal App ID (optional)
    'app_id' => '',
];
```

<a name="new_OneSignal_object"></a>

### Initialize the SDK

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;

$oneSignal = new OneSignal($config);
```

<a name="errors"></a>

### Errors

Every method returns the raw JSON string on success and throws otherwise. All exceptions live in
`Kodjunkie\OnesignalPhpSdk\Exceptions` and extend `OneSignalException`.

| Exception | Thrown when |
|---|---|
| `BadRequestException` | the status is 400 or 422 |
| `AuthenticationException` | the status is 401 |
| `PermissionException` | the status is 403 |
| `NotFoundException` | the status is 404 |
| `RateLimitException` | the status is 429 |
| `ServerException` | the status is 500 to 599 |
| `ApiException` | the status is any other one outside 2xx |
| `NotificationNotSentException` | `notification()->create()` got a 2xx answer with an empty `id` and `errors` |
| `TransportException` | the request failed without a usable response, for example on a timeout, when the body was cut off or when `notification()->create()` got an empty answer |
| `InvalidConfigurationException` | a key is missing or blank, cannot be read as a string (an array, for example) or holds a control character |
| `InvalidArgumentException` | an ID, app ID or base URI is missing or refused, or the request could not be built |

The status classes and `NotificationNotSentException` extend `ApiException`, so catching it catches them all.
OneSignal answers some unknown IDs with 400 rather than 404, some plan limits with 403, and an Organization API key
it cannot read with 400 rather than 401.

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\RateLimitException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\TransportException;

try {
    $response = $oneSignal->notification()->getAll();
} catch (RateLimitException $exception) {
    // Seconds to wait, or null when OneSignal did not say
    $seconds = $exception->getRetryAfter();
} catch (ApiException $exception) {
    $status = $exception->getStatusCode();
    $errors = $exception->getErrors(); // the "errors" value of the body, as OneSignal sent it
    $body = $exception->getResponseBody();
    $headers = $exception->getResponseHeaders();
} catch (TransportException $exception) {
    $reason = $exception->getMessage();
}
```

The SDK never retries and never follows redirects. After a `TransportException` or `ServerException` on
`notification()->create()` the push may already have gone out, so a retry can send it twice.

<a name="keys"></a>

### Which key each method uses

In the OneSignal dashboard, `api_key` is the App API key and `auth_key` is the Organization API key. You only need
the keys for the methods you call: a missing or blank one throws `InvalidConfigurationException`, naming it, at the
first call that needs it and before any request is sent.

The last column shows what a check against the live API proved in December 2026. "OneSignal did not check the key"
means the route also answered a wrong key with success.

| Method | Request | Key | Live check |
|---|---|---|---|
| `app()->getAll()` | `GET apps` | `auth_key` | Confirmed |
| `app()->get()` | `GET apps/{app_id}` | `auth_key` | Confirmed, `api_key` also works |
| `app()->create()` | `POST apps` | `auth_key` | Confirmed, needs `organization_id` in the body |
| `app()->update()` | `PUT apps/{app_id}` | `auth_key` | Confirmed |
| `app()->outcomes()` | `GET apps/{app_id}/outcomes` | `api_key` | Confirmed |
| `app()->updateTags()` | `PUT apps/{app_id}/users/{external_user_id}` | `api_key` | Confirmed |
| `device()->getAll()` | `GET players` | `api_key` | Confirmed |
| `device()->get()` | `GET players/{player_id}` | `api_key` | OneSignal did not check the key |
| `device()->create()` | `POST players` | `api_key` | OneSignal did not check the key |
| `device()->update()` | `PUT players/{player_id}` | `api_key` | OneSignal did not check the key |
| `device()->delete()` | `DELETE players/{player_id}` | `api_key` | Confirmed |
| `device()->export()` | `POST players/csv_export` | `api_key` | Confirmed |
| `notification()->getAll()` | `GET notifications` | `api_key` | Confirmed |
| `notification()->get()` | `GET notifications/{notification_id}` | `api_key` | Key accepted, successful response unverified |
| `notification()->create()` | `POST notifications` | `api_key` | Key accepted, a delivered push unverified |
| `notification()->cancel()` | `DELETE notifications/{notification_id}` | `api_key` | Key accepted, successful response unverified |
| `notification()->history()` | `POST notifications/{notification_id}/history` | `api_key` | Key accepted, successful response unverified |
| `segment()->create()` | `POST apps/{app_id}/segments` | `api_key` | Key accepted, successful response unverified |
| `segment()->delete()` | `DELETE apps/{app_id}/segments/{segment_id}` | `api_key` | Key accepted, successful response unverified |

<a name="ids"></a>

### IDs

Pass IDs as they are. The SDK encodes every ID it puts in a URL path, so remove any `rawurlencode()` of your own, or
the ID is encoded twice. An ID that is empty, `.` or `..` throws `InvalidArgumentException` before any request.

For the app ID, only `null` means the `app_id` from the config. An empty or blank string is refused, whether you pass
it as an argument or as `app_id` in the body of `notification()->create()`, `device()->create()` or
`device()->update()`.

<a name="http-client"></a>

### Using your own HTTP client

The second constructor argument replaces the HTTP client. To change Guzzle settings such as the timeout or a proxy,
pass your own Guzzle client to `GuzzleHttpClient`. Always set `timeout` on it: the SDK's 30 seconds no longer apply,
and Guzzle waits forever by default.

```php
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;
use Kodjunkie\OnesignalPhpSdk\OneSignal;

$guzzle = new \GuzzleHttp\Client(['timeout' => 10]);

$oneSignal = new OneSignal($config, new GuzzleHttpClient($guzzle));
```

In a Laravel app, bind the client in the container instead, as the
[Laravel guide](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md#use-your-own-http-client) shows.

You can also pass any class that implements `Kodjunkie\OnesignalPhpSdk\Http\ClientInterface`. It gets paths relative
to `https://onesignal.com/api/v1/`, and it must:

* return a copy from `withAuthKey()`, and send that key as `Authorization: Basic <key>`
* send `$params` as the query string and `$data` as JSON
* return the response body for any 2xx status
* throw `ErrorMapper::toException($status, $body, $headers)` for any other status
* throw `TransportException` when no complete response arrived
* not follow redirects, because a followed redirect can turn a `POST` into a `GET` that answers 200

For `POST notifications` it may also throw `ErrorMapper::notSent($status, $body, $headers)` when that returns an
exception. If it only returns the body, `notification()->create()` still throws `NotificationNotSentException`, with
no response headers.

<a name="app+getAll"></a>

### View all apps

See: [https://documentation.onesignal.com/reference/view-apps-apps](https://documentation.onesignal.com/reference/view-apps-apps)

```php
$response = $oneSignal->app()->getAll();
```

<a name="app+get"></a>

### View an app

See: [https://documentation.onesignal.com/reference/view-an-app](https://documentation.onesignal.com/reference/view-an-app)

```php
// Optionally: You can use with no argument
// To get the details for the app you provided in the config
$response = $oneSignal->app()->get();

// To get the details for a different app
// or when no "app_id" is provided in the config
// then pass the "app_id" as an argument
$response = $oneSignal->app()->get($appId);
```

<a name="app+create"></a>

### Create a new app

See: [https://documentation.onesignal.com/reference/create-an-app](https://documentation.onesignal.com/reference/create-an-app)

OneSignal answers 400 without `organization_id`, with a message that blames the key.

```php
$response = $oneSignal->app()->create([
    'name' => 'Demo App',
    'organization_id' => $organizationId
]);
```

<a name="app+update"></a>

### Update an app

See: [https://documentation.onesignal.com/reference/update-an-app](https://documentation.onesignal.com/reference/update-an-app)

```php
$response = $oneSignal->app()->update([
    'name' => 'Updated Demo App',
    'apns_env' => 'production'
]);
```

<a name="app+outcomes"></a>

### View app outcomes

See: [https://documentation.onesignal.com/reference/view-outcomes](https://documentation.onesignal.com/reference/view-outcomes)

```php
$response = $oneSignal->app()->outcomes(null, [
    'outcome_names' => ['os__session_duration.count', 'os__click.count']
]);
```

<a name="app+updateTags"></a>

### Edit tags with external user id

See: [https://documentation.onesignal.com/reference/edit-tags-with-external-user-id](https://documentation.onesignal.com/reference/edit-tags-with-external-user-id)

```php
$response = $oneSignal->app()->updateTags([
    'country_code' => "NG",
    'state' => "F.C.T"
], $externalUserId);
```

OneSignal treats this endpoint as [legacy](#legacy). This SDK has no replacement yet, and `updateTags()` stays for all of version 2.

<a name="legacy"></a>

### Legacy device endpoints

OneSignal treats all `device()` endpoints as legacy. This SDK has no replacement yet, and the methods stay for all of
version 2.

<a name="device+getAll"></a>

### View all devices

See: [https://documentation.onesignal.com/reference/view-devices](https://documentation.onesignal.com/reference/view-devices)

```php
$response = $oneSignal->device()->getAll(null, $limit);
```

<a name="device+get"></a>

### View a device

See: [https://documentation.onesignal.com/reference/view-device](https://documentation.onesignal.com/reference/view-device)

```php
$response = $oneSignal->device()->get($playerId);

// The third argument is the email auth hash
$response = $oneSignal->device()->get($playerId, null, $emailAuthHash);
```

<a name="device+create"></a>

### Create a new device

See: [https://documentation.onesignal.com/reference/add-a-device](https://documentation.onesignal.com/reference/add-a-device)

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Device;

$response = $oneSignal->device()->create([
    'app_id' => $appId, // optional if already provided in the config
    'device_type' => Device::IOS,
    'country' => 'US',
    'tags' => [
        'full_name' => 'John Doe'
    ]
]);
```

<a name="device+update"></a>

### Update a device

See: [https://documentation.onesignal.com/reference/edit-device](https://documentation.onesignal.com/reference/edit-device)

```php
$response = $oneSignal->device()->update($playerId, [
    'app_id' => $appId, // optional if already provided in the config
    'country' => 'NG',
    'tags' => [
        'full_name' => 'Jane Doe'
    ]
]);
```

<a name="device+delete"></a>

### Delete a device / user

See: [https://documentation.onesignal.com/reference/delete-user-record](https://documentation.onesignal.com/reference/delete-user-record)

```php
$response = $oneSignal->device()->delete($playerId);
```

<a name="device+export"></a>

### Export all of your current device data in CSV

See: [https://documentation.onesignal.com/reference/csv-export](https://documentation.onesignal.com/reference/csv-export)

```php
$response = $oneSignal->device()->export(null, [
    'extra_fields' => [
        "country", "notification_types", "external_user_id", "location", "ip", "country"
    ],
    'last_active_since' => '1469392779',
    'segment_name' => 'Subscribed Users'
]);
```

<a name="notification+getAll"></a>

### View all notifications

See: [https://documentation.onesignal.com/reference/view-notifications](https://documentation.onesignal.com/reference/view-notifications)

```php
$response = $oneSignal->notification()->getAll(null, $limit);
```

> To view API only notifications

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;

$response = $oneSignal->notification()->getAll(null, $limit, $offset, Notification::API_ONLY);
```

<a name="notification+get"></a>

### View a notification

See: [https://documentation.onesignal.com/reference/view-notification](https://documentation.onesignal.com/reference/view-notification)

```php
$response = $oneSignal->notification()->get($notificationId);
```

<a name="notification+create"></a>

### Create a new notification

See: [https://documentation.onesignal.com/reference/create-notification](https://documentation.onesignal.com/reference/create-notification)

When nobody can receive the push, OneSignal sends nothing and `create()` throws `NotificationNotSentException`.
When only some recipients are invalid, OneSignal can answer with a real `id` and an `errors` value. The push went
out, so `create()` returns the body and you read `errors` from it. Do not send it again.

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotificationNotSentException;

try {
    $response = $oneSignal->notification()->create([
        'app_id' => $appId, // optional if already provided in the config
        'include_player_ids' => [$playerId],
        'contents' => ['en' => 'Thank you for subscribing.'],
        'headings' => ['en' => 'Subscription success'],
        'data' => ['extra' => 'Some extra details']
    ]);

    $errors = json_decode($response, true)['errors'] ?? [];
} catch (NotificationNotSentException $exception) {
    // Nobody received it, usually because nobody in the audience is subscribed
    $errors = $exception->getErrors();
}
```

<a name="notification+cancel"></a>

### Cancel a notification

See: [https://documentation.onesignal.com/reference/cancel-notification](https://documentation.onesignal.com/reference/cancel-notification)

```php
$response = $oneSignal->notification()->cancel($notificationId);
```

<a name="notification+history"></a>

### View notification history

See: [https://documentation.onesignal.com/reference/notification-history](https://documentation.onesignal.com/reference/notification-history)

```php
use Kodjunkie\OnesignalPhpSdk\Endpoints\Notification;

$response = $oneSignal->notification()->history($notificationId, $email, Notification::CLICKED_EVENT);
```

<a name="segment+create"></a>

### Create a new segment

See: [https://documentation.onesignal.com/reference/create-segments](https://documentation.onesignal.com/reference/create-segments)

```php
$response = $oneSignal->segment()->create([
    "name" => "Demo Segment",
    "filters" => [
        ["field" => "session_count", "relation" => ">", "value" => "1"],
        ["operator" => "AND"],
        ["field" => "tag", "relation" => "!=", "key" => "tag_key", "value" => "1"],
        ["operator" => "OR"],
        ["field" => "last_session", "relation" => "<", "hours_ago" => "30"]
    ]
]);
```

<a name="segment+delete"></a>

### Delete a segment

See: [https://documentation.onesignal.com/reference/delete-segments](https://documentation.onesignal.com/reference/delete-segments)

```php
$response = $oneSignal->segment()->delete($segmentId);
```
