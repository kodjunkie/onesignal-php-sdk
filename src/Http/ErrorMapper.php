<?php

namespace Kodjunkie\OnesignalPhpSdk\Http;

use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotFoundException;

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
        // The Content-Type is ignored: OneSignal sends some JSON errors as text/plain.
        $decoded = json_decode($body, true);
        if (!is_array($decoded))
            $decoded = [];

        $errors = $decoded['errors'] ?? [];
        if (!is_array($errors))
            $errors = is_string($errors) && $errors !== '' ? [$errors] : [];

        $class = $status === 404 ? NotFoundException::class : ApiException::class;

        return new $class(self::message($status, $errors, $decoded['error'] ?? null), $status, $errors, $body, $headers);
    }

    /**
     * Messages end up in logs, so a keyed list contributes its name only: its values can be recipients.
     * @param int $status
     * @param array $errors
     * @param mixed $error the `error` value of the body, used when `errors` gives no text
     * @return string
     */
    private static function message(int $status, array $errors, mixed $error): string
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

        return "OneSignal API error $status" . ($texts ? ': ' . implode('; ', $texts) : '.');
    }
}
