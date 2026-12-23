<?php

namespace Kodjunkie\OnesignalPhpSdk\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;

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
     * @var string
     */
    private $authKey;

    /**
     * @param \GuzzleHttp\ClientInterface|null $client
     * @param string|null $baseUri
     */
    public function __construct(?\GuzzleHttp\ClientInterface $client = null, ?string $baseUri = null)
    {
        $this->client = $client ?? new Client(['timeout' => 30]);
        // Guzzle drops the last path segment of a base URI that has no trailing slash.
        $this->baseUri = rtrim($baseUri ?? self::BASE_URI, '/') . '/';
    }

    /**
     * Return a copy of this client that sends the given key. The instance it is called on is not changed.
     * @param string $key
     * @return static
     */
    public function withAuthKey(string $key): static
    {
        $copy = clone $this;
        $copy->authKey = $key;
        return $copy;
    }

    /**
     * Return the key this copy sends. A copy that never received a key fails here with a TypeError
     * before any request is sent, as v1 did.
     * @return string
     */
    private function authKey(): string
    {
        return $this->authKey;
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
            'Authorization' => 'Basic ' . $this->authKey(),
        ];

        try {
            $response = $this->client->request($method, $uri, [
                'base_uri' => $this->baseUri,
                'http_errors' => false,
                'auth' => null, // a client-level default must not replace the key below
                'headers' => $headers,
            ] + $options);
            // Cast, not getContents(): a middleware may already have read the stream.
            $body = (string)$response->getBody();
        } catch (GuzzleException $exception) {
            throw new OneSignalException($exception->getMessage(), $exception->getCode(), $exception);
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status > 299)
            throw ErrorMapper::toException($status, $body, $response->getHeaders());

        return $body;
    }
}
