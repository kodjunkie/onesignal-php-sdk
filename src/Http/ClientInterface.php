<?php

namespace Kodjunkie\OnesignalPhpSdk\Http;

interface ClientInterface
{
    /**
     * Return a copy of this client that sends the given key. The instance it is called on is not changed.
     * @param string $key
     * @return static
     */
    public function withAuthKey(string $key): static;

    /**
     * @param string $url
     * @param array $params
     * @return string
     */
    public function get(string $url, array $params = []): string;

    /**
     * @param string $url
     * @param array $data
     * @param array $params
     * @return string
     */
    public function put(string $url, array $data, array $params = []): string;

    /**
     * @param string $url
     * @param array $data
     * @param array $params
     * @return string
     */
    public function post(string $url, array $data, array $params = []): string;

    /**
     * @param string $url
     * @param array $params
     * @return string
     */
    public function delete(string $url, array $params = []): string;
}
