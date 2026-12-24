<?php

namespace Kodjunkie\OnesignalPhpSdk\Exceptions;

/**
 * Status 429: too many requests.
 */
class RateLimitException extends ApiException
{
    /**
     * The Retry-After header in seconds. Null means the header was absent or was not a number of seconds.
     * The SDK never waits or retries by itself.
     * @return int|null
     */
    public function getRetryAfter(): ?int
    {
        foreach ($this->getResponseHeaders() as $name => $value) {
            // HTTP/2 sends header names in lower case.
            if (strcasecmp($name, 'Retry-After') !== 0)
                continue;

            $seconds = trim(is_array($value) ? (string)($value[0] ?? '') : (string)$value);

            return ctype_digit($seconds) ? (int)$seconds : null;
        }

        return null;
    }
}
