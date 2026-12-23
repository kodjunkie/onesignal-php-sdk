<?php

namespace Kodjunkie\OnesignalPhpSdk\Exceptions;

/**
 * Thrown for any response outside 2xx, and for a 2xx answer to create-notification that sent nothing.
 * Subclasses cover the common statuses and that case.
 */
class ApiException extends OneSignalException
{
    /**
     * @var int
     */
    private readonly int $statusCode;

    /**
     * @var array
     */
    private readonly array $errors;

    /**
     * @var string
     */
    private readonly string $responseBody;

    /**
     * @var array<string, string[]>
     */
    private readonly array $responseHeaders;

    /**
     * @param string $message
     * @param int $statusCode
     * @param array $errors
     * @param string $responseBody
     * @param array<string, string[]> $responseHeaders
     */
    public function __construct(
        string $message,
        int $statusCode,
        array $errors = [],
        string $responseBody = '',
        array $responseHeaders = []
    ) {
        parent::__construct($message, $statusCode);

        $this->statusCode = $statusCode;
        $this->errors = $errors;
        $this->responseBody = $responseBody;
        $this->responseHeaders = $responseHeaders;
    }

    /**
     * @return int
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * The `errors` value of the response body as OneSignal sent it: strings stay strings, objects
     * become arrays and keyed lists keep their keys. Empty when the body has no `errors` or is not JSON.
     * @return array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return string
     */
    public function getResponseBody(): string
    {
        return $this->responseBody;
    }

    /**
     * @return array<string, string[]>
     */
    public function getResponseHeaders(): array
    {
        return $this->responseHeaders;
    }
}
