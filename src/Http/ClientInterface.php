<?php

namespace Kodjunkie\OnesignalPhpSdk\Http;

/**
 * The transport behind every endpoint. An implementation returns the raw response body for any 2xx status.
 * For any other status it throws an ApiException, which ErrorMapper::toException() builds from the status,
 * body and headers. When no complete response arrived it throws a TransportException.
 * For `POST notifications` it may also throw what ErrorMapper::notSent() returns for a 2xx response that
 * sent nothing, so that the exception carries the response headers.
 */
interface ClientInterface
{
    /**
     * Return a copy of this client that sends the given key. The instance it is called on is not changed.
     * Implementations should mark $key with the #[\SensitiveParameter] attribute to keep it out of stack
     * traces: PHP does not inherit attributes from an interface.
     * @param string $key
     * @return static
     */
    public function withAuthKey(string $key): static;

    /**
     * @param string $url
     * @param array $params
     * @return string
     * @throws \Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException
     */
    public function get(string $url, array $params = []): string;

    /**
     * @param string $url
     * @param array $data
     * @param array $params
     * @return string
     * @throws \Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException
     */
    public function put(string $url, array $data, array $params = []): string;

    /**
     * @param string $url
     * @param array $data
     * @param array $params
     * @return string
     * @throws \Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException
     */
    public function post(string $url, array $data, array $params = []): string;

    /**
     * @param string $url
     * @param array $params
     * @return string
     * @throws \Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException
     */
    public function delete(string $url, array $params = []): string;
}
