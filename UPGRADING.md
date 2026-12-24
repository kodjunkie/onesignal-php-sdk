# Upgrading from version 1 to version 2

Read these notes before you change the version in your `composer.json`. Each entry says what version 2 does, how to
find the affected code in your project and what to write instead.

Stay on `^1.1` if you use Lumen, Laravel 5.5 to 9 or PHP below 8.2. Version 1 gets security fixes only, until
30 June 2027, from the `1.x` branch.

## Checklist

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

## Laravel apps

## Your own HTTP client or subclasses

## Small changes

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
