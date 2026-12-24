# OneSignal PHP SDK

PHP SDK for the OneSignal REST API (`kodjunkie/onesignal-php-sdk`), usable in plain PHP, with Laravel integration. Version 2 is current; version 1 gets security fixes only, from the `1.x` branch, until 30 June 2027.

**Core value:** a call either succeeds or fails loudly. API errors must never reach the caller disguised as a successful response.

## Constraints

- PHP 8.2 minimum.
- Target range is Laravel 10 to 13 and Guzzle `^7.8.2 || ^8.0`. Do not rely on APIs removed in Guzzle 8.
- Breaking changes ship only in a new major version. `1.x` is for security fixes to version 1; `master` is the default branch; work happens on `dev`.
- Merging a pull request titled `Release x.y.z`, `Release patch`, `Release minor` or `Release major` (more text after a colon) from a branch of this repository into `master` publishes that version once CI is green there (`.github/workflows/release.yml`). Only the maintainer merges it. A published tag never moves, and versions of `1.x` are released by hand.
- Existing endpoints only, no new OneSignal API surface.
- Settle which key an endpoint needs, and how an HTTP 200 with an empty `id` behaves, by live API calls with keys the maintainer provides, not from docs alone.

## Commands

- `composer test` runs the suites `core` and `laravel`. `tests/run.php` picks `phpunit.10.xml` or `phpunit.xml` from the installed PHPUnit major; keep the two in step.
- `composer test -- --filter <name>` runs a subset. The Laravel tests live in `tests/Laravel`, use Testbench, and run alone with `composer test -- --testsuite laravel`.
- CI tests Laravel 10 to 13 on PHP 8.2 to 8.6, plus the lowest versions, Guzzle 7 on Laravel 13 and no Laravel. It also runs `composer validate --strict` and lints `src/` with every error level on.

## Architecture

`OneSignal` (factory, extends `Service`) → `Endpoints/*` (extend `Endpoint`) → `Http/ClientInterface` (default `GuzzleHttpClient`).

- `new OneSignal($config, $client)` takes an optional `ClientInterface`. One transport is shared by every endpoint.
- `withAuthKey()` returns a clone. Never mutate the shared transport.
- `Endpoint::client()` sends `api_key`. `App` uses `orgClient()` to send `auth_key`; only `outcomes()` and `updateTags()` use `client()`.
- Keys are checked at the call that needs them: a missing or blank one throws `InvalidConfigurationException` before any request.
- Any non-2xx status throws through `ErrorMapper`, no usable response throws `TransportException`, and `Notification::create()` throws `NotificationNotSentException` when a 2xx answer sent nothing.

## Conventions

- Endpoint methods return the raw JSON `string` and catch no HTTP errors. Only `Notification::create()` looks into the body, through `ErrorMapper::notSent()`.
- Build endpoints through `Service::build()`, and resolve the app id through `getAppId()`.
- All SDK exceptions extend `OneSignalException`.
- Use explicit nullable types (`?string $appId = null`) and native typed properties in new code. Do not add `declare(strict_types=1)`.
- Payload and config keys stay snake_case, matching the API. Use the class constants (`Device::ANDROID`), not raw integers.
- Public methods have docblocks with `@param`, `@return` and `@throws`; endpoint methods add `@see` with the OneSignal reference URL.
- No logging in `src/`.
- Tests are named `test_it_does_something()`. Prove request and response behaviour on the wire with Guzzle's `MockHandler` (see `tests/Http/GuzzleHttpClientTest.php`).
- No formatter or static analyser is configured. Match the surrounding file.

## Workflow

- Keep planning IDs, phase references and planning paths out of code, comments, commit messages and docs. Commit scopes name the surface touched, such as `fix(http)`.
- No em dashes in text users read.
