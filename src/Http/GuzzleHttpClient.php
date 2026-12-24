<?php

namespace Kodjunkie\OnesignalPhpSdk\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidArgumentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidConfigurationException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\TransportException;

class GuzzleHttpClient implements ClientInterface
{
    public const BASE_URI = 'https://onesignal.com/api/v1/';

    /**
     * @var \GuzzleHttp\ClientInterface
     */
    private readonly \GuzzleHttp\ClientInterface $client;

    /**
     * @var string
     */
    private readonly string $baseUri;

    /**
     * @var \SensitiveParameterValue|null holds the key, so that dumps and traces do not show it
     */
    private ?\SensitiveParameterValue $authKey = null;

    /**
     * @param \GuzzleHttp\ClientInterface|null $client
     * @param string|null $baseUri
     * @throws InvalidArgumentException when the base URI contains a query string or fragment
     */
    public function __construct(?\GuzzleHttp\ClientInterface $client = null, #[\SensitiveParameter] ?string $baseUri = null)
    {
        // Either would silently send every request to the wrong path. The URI is not repeated: it may hold a secret.
        if ($baseUri !== null && strpbrk($baseUri, '?#') !== false)
            throw new InvalidArgumentException('The base URI must not contain a query string or fragment.');

        $this->client = $client ?? new Client(['timeout' => 30]);
        // Guzzle drops the last path segment of a base URI that has no trailing slash.
        $this->baseUri = rtrim($baseUri ?? self::BASE_URI, '/') . '/';
    }

    /**
     * Return a copy of this client that sends the given key. The instance it is called on is not changed.
     * @param string $key
     * @return static
     */
    public function withAuthKey(#[\SensitiveParameter] string $key): static
    {
        $copy = clone $this;
        $copy->authKey = new \SensitiveParameterValue($key);
        return $copy;
    }

    /**
     * The Guzzle client is left out: its handlers can hold past requests, with their Authorization header.
     * So is a user name or password in the base URI.
     * @return array
     */
    public function __debugInfo(): array
    {
        return ['baseUri' => preg_replace('~//[^/]*@~', '//', $this->baseUri)];
    }

    /**
     * The Authorization header value for the key this copy holds
     * @return string
     * @throws InvalidConfigurationException when the key is missing, blank or not a valid header value
     */
    private function authorization(): string
    {
        $key = trim((string)$this->authKey?->getValue());

        if ($key === '')
            throw new InvalidConfigurationException('No API key set. Pass one to withAuthKey() before sending a request.');

        // psr7 repeats an invalid header value in its exception message, so it must never see one.
        if (preg_match('/[\x00-\x1F\x7F]/', $key))
            throw new InvalidConfigurationException('The key given to withAuthKey() contains characters that are not allowed in an HTTP header.');

        return 'Basic ' . $key;
    }

    /**
     * @param string $url
     * @param array $params
     * @return string
     * @throws OneSignalException
     */
    public function get(string $url, array $params = []): string
    {
        return $this->request('GET', $url, ['query' => $params]);
    }

    /**
     * @param string $url
     * @param array $data
     * @param array $params
     * @return string
     * @throws OneSignalException
     */
    public function post(string $url, array $data, array $params = []): string
    {
        return $this->request('POST', $url, [
            'json' => $data,
            'query' => $params
        ]);
    }

    /**
     * @param string $url
     * @param array $data
     * @param array $params
     * @return string
     * @throws OneSignalException
     */
    public function put(string $url, array $data, array $params = []): string
    {
        return $this->request('PUT', $url, [
            'json' => $data,
            'query' => $params
        ]);
    }

    /**
     * @param string $url
     * @param array $params
     * @return string
     * @throws OneSignalException
     */
    public function delete(string $url, array $params = []): string
    {
        return $this->request('DELETE', $url, ['query' => $params]);
    }

    /**
     * Make the request
     * @param string $method
     * @param string $uri
     * @param array $options
     * @return string
     * @throws OneSignalException
     */
    private function request(string $method, string $uri, array $options = []): string
    {
        // A new array for the headers: stack traces show a parameter's current value, and these hold the key.
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Authorization' => $this->authorization(),
        ];

        try {
            try {
                $response = $this->client->request($method, $uri, [
                    'base_uri' => $this->baseUri,
                    'http_errors' => false,
                    'allow_redirects' => false, // a followed redirect can turn a POST into a GET that answers 200
                    'stream' => false, // a streamed body can break off after the status was checked
                    'auth' => null, // a client-level default must not replace the key below
                    'headers' => $headers,
                ] + $options);
            } catch (BadResponseException $exception) {
                // Raised by the caller's own middleware. An error response is mapped by its status below.
                $response = $exception->getResponse();
                if ($response->getStatusCode() >= 200 && $response->getStatusCode() <= 299)
                    throw $exception;
            }
            // Cast, not getContents(): a middleware may already have read the stream.
            $body = (string)$response->getBody();
        } catch (\InvalidArgumentException $exception) {
            // Guzzle could not build the request, for example from a payload that cannot be JSON-encoded.
            throw new InvalidArgumentException('The request could not be built: ' . $this->reason($exception->getMessage(), $uri));
        } catch (\Throwable $exception) {
            // Everything, and no previous exception: the frames inside Guzzle hold the Authorization header.
            throw new TransportException(
                'The request to OneSignal failed: ' . $this->reason($exception->getMessage(), $uri) . ' (' . $exception::class . ')'
            );
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status > 299)
            throw ErrorMapper::toException($status, $body, $response->getHeaders());

        // Guzzle's stream handler, used when the curl extension is missing, returns a body that broke off.
        $length = $response->getHeaderLine('Content-Length');
        $short = ctype_digit($length) && strlen($body) < (int)$length && !$response->hasHeader('Content-Encoding');
        if ($short || $this->isBrokenJson($body))
            throw new TransportException('The request to OneSignal failed: the response body was cut off or is not valid JSON.');

        // OneSignal answers 2xx with an empty id when nobody can receive the push.
        if ($method === 'POST' && $uri === 'notifications') {
            $notSent = ErrorMapper::notSent($status, $body, $response->getHeaders());
            if ($notSent !== null)
                throw $notSent;
        }

        return $body;
    }

    /**
     * Whether the body opens as a JSON object or list but does not parse. A chunked response has no length to compare.
     * @param string $body
     * @return bool
     */
    private function isBrokenJson(string $body): bool
    {
        if (!preg_match('/^\s*[{\[]/', $body))
            return false;

        json_decode($body, true);

        // Nesting deeper than json_decode() reads by default is not a broken body.
        return !in_array(json_last_error(), [JSON_ERROR_NONE, JSON_ERROR_DEPTH], true);
    }

    /**
     * The message of an exception raised while sending, without the path and query of the request. They can
     * hold personal data, such as an external user ID or an email auth hash, and messages end up in logs.
     * Plain string functions, because a pattern built from a very long ID does not compile.
     * @param string $message
     * @param string $uri
     * @return string
     */
    private function reason(string $message, string $uri): string
    {
        $parts = explode('/' . $uri, $message);
        foreach ($parts as $index => $part) {
            if ($index > 0 && str_starts_with($part, '?'))
                $parts[$index] = substr($part, strcspn($part, " \t\r\n`"));
        }

        return implode('/...', $parts);
    }
}
