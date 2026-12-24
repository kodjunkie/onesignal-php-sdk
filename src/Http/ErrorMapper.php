<?php

namespace Kodjunkie\OnesignalPhpSdk\Http;

use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\AuthenticationException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\BadRequestException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotFoundException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotificationNotSentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\PermissionException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\RateLimitException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\ServerException;

final class ErrorMapper
{
    /**
     * Build the exception for an error response. A custom ClientInterface can use it to fail the same way
     * as the default client.
     * @param int $status
     * @param string $body
     * @param array<string, string[]> $headers
     * @return ApiException
     */
    public static function toException(int $status, string $body, array $headers = []): ApiException
    {
        $decoded = self::decode($body);
        $errors = self::errors($decoded);

        $class = match (true) {
            $status === 400, $status === 422 => BadRequestException::class,
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionException::class,
            $status === 404 => NotFoundException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 && $status <= 599 => ServerException::class,
            default => ApiException::class,
        };

        $message = self::message("OneSignal API error $status", $errors, $decoded['error'] ?? null);

        return new $class($message, $status, $errors, $body, $headers);
    }

    /**
     * Build the exception for a create-notification answer that sent nothing: an empty string `id` together
     * with errors. A custom ClientInterface can use it for `POST notifications`.
     * @param int $status the 2xx status of the response
     * @param string $body
     * @param array<string, string[]> $headers
     * @return NotificationNotSentException|null null when the body does not report that
     */
    public static function notSent(int $status, string $body, array $headers = []): ?NotificationNotSentException
    {
        $decoded = self::decode($body);
        // A real id means the push went out, so errors beside it must not make a caller send it again.
        if (($decoded['id'] ?? null) !== '')
            return null;

        $errors = self::errors($decoded);
        if (!$errors)
            return null;

        $message = self::message('OneSignal did not send the notification', $errors, $decoded['error'] ?? null);

        return new NotificationNotSentException($message, $status, $errors, $body, $headers);
    }

    /**
     * The Content-Type is ignored: OneSignal sends some JSON errors as text/plain.
     * @param string $body
     * @return array empty when the body is not a JSON object or list
     */
    private static function decode(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array $decoded
     * @return array the `errors` value as an array, empty when there is none
     */
    private static function errors(array $decoded): array
    {
        $errors = $decoded['errors'] ?? [];
        if (is_array($errors))
            return $errors;

        return is_string($errors) && $errors !== '' ? [$errors] : [];
    }

    /**
     * Messages end up in logs, so a keyed list contributes its name only: its values can be recipients.
     * @param string $prefix
     * @param array $errors
     * @param mixed $error the `error` value of the body, used when `errors` gives no text
     * @return string
     */
    private static function message(string $prefix, array $errors, mixed $error): string
    {
        $texts = [];
        foreach ($errors as $key => $value) {
            $text = match (true) {
                is_string($key) => $key,
                is_array($value) => $value['title'] ?? null,
                default => $value,
            };

            if (is_string($text) && $text !== '')
                $texts[] = $text;
        }

        if (!$texts && is_string($error) && $error !== '')
            $texts[] = $error;

        return $prefix . ($texts ? ': ' . implode('; ', $texts) : '.');
    }
}
