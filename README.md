<div align="center">
  <img src="./onesignal.png" alt="OneSignal" height="100" width="auto" />
</div>

<h1 align="center">OneSignal PHP SDK</h1>

<div align="center">

OneSignal SDK for PHP developers with fluent API and supports Laravel out of the box.

[![Latest Stable Version](http://poser.pugx.org/kodjunkie/onesignal-php-sdk/v)](https://packagist.org/packages/kodjunkie/onesignal-php-sdk) [![PHP Version Require](http://poser.pugx.org/kodjunkie/onesignal-php-sdk/require/php)](https://packagist.org/packages/kodjunkie/onesignal-php-sdk) [![Total Downloads](http://poser.pugx.org/kodjunkie/onesignal-php-sdk/downloads)](https://packagist.org/packages/kodjunkie/onesignal-php-sdk) [![tests](https://github.com/kodjunkie/onesignal-php-sdk/actions/workflows/php.yml/badge.svg?branch=master)](https://github.com/kodjunkie/onesignal-php-sdk/actions/workflows/php.yml) <a href="https://github.com/kodjunkie/onesignal-php-sdk/blob/master/LICENSE"><img src="https://img.shields.io/badge/license-MIT-red.svg" alt="license: MIT" height="20"></a>

</div>

- How to use this package? [Click here](https://github.com/kodjunkie/onesignal-php-sdk/tree/master/docs)
- For the official documentation [click here](https://documentation.onesignal.com/reference)

## Why use this package?

> This is the only package out there that is a breeze to set up, and have a fluent / standardized API across endpoints.

## Versions

| Version | PHP | Laravel | Guzzle | Status |
|---|---|---|---|---|
| 2 | `^8.2` | 10 to 13 | `^7.8.2` or `^8.0` | current |
| 1 | `^7.0` or `^8.0` | 5.5 to 12, and Lumen | `^6.3` or `^7.0` | security fixes only, until 30 June 2027 |

Laravel 13 needs PHP 8.3 or newer. CI runs version 2 with Laravel 10 on PHP 8.2 and 8.3, Laravel 11 on PHP 8.2 to 8.4,
Laravel 12 on PHP 8.2 to 8.5 and Laravel 13 on PHP 8.3 to 8.6. Security support for PHP 8.2 ends on 31 December 2026.

Version 1 gets security fixes only, until 30 June 2027, from the `1.x` branch. Stay on `^1.1` if you use Lumen or
Laravel 5.5 to 9. Before you move to version 2, read the
[upgrade notes](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/UPGRADING.md).

## Installation

**NOTE:** For `laravel` users, this package registers itself automatically.

```bash
composer require kodjunkie/onesignal-php-sdk
```

### Usage in plain PHP

```php
use Kodjunkie\OnesignalPhpSdk\OneSignal;
use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;

$config = [
    // Onesignal API Key
    'api_key' => '',
    // Onesignal Auth Key
    'auth_key' => '',
    // Onesignal App ID (optional)
    // this is beneficial if you're working with a single OneSignal app
    // so, you could pass "null" to methods / functions that requires it.
    'app_id' => '',
];

try {
    // Initialize the SDK
    $oneSignal = new OneSignal($config);
    
    // Using the API
    // Get all apps
    $response = $oneSignal->app()->getAll();
    
    // Use json_decode() to get the response as an stdClass object
    var_dump($response);
} catch (ApiException $exception) {
    // OneSignal answered with an error
    var_dump($exception->getStatusCode(), $exception->getErrors());
} catch (OneSignalException $exception) {
    // No response, a missing key or a refused argument
    var_dump($exception->getMessage());
}
```

Each key is needed only by the methods that use it, so you can leave the other one out. See
[which key each method uses](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#keys) and
[errors](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/README.md#errors).

### Usage in Laravel

Set these values in your `.env` file

```dotenv
ONESIGNAL_API_KEY=
ONESIGNAL_AUTH_KEY=
ONESIGNAL_APP_ID=
```

See the [Laravel guide](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/docs/usage-laravel.md) for publishing
the config, using your own HTTP client and testing.

#### Code samples

```php
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;

try {
    // Initialize the SDK
    // Resolve from the IoC container
    $oneSignal = app()->make('onesignal');
    
    // Using the API
    // Get all notifications
    $response = $oneSignal->notification()->getAll($appId, $limit, $offset);
    
    // Using the facade, the code above will look like this
    // with "app_id" provided in the config
    $response = OneSignal::notification()->getAll(null, $limit, $offset);
    
    dd($response);
} catch (OneSignalException $exception) {
    dd($exception->getMessage());
}
```

## Tests

```bash
composer test
```

## License

This project is opened under the [MIT 2.0 License](https://github.com/kodjunkie/onesignal-php-sdk/blob/master/LICENSE)
which allows very broad use for both academic and commercial purposes.
