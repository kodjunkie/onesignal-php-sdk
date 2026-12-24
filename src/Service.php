<?php

namespace Kodjunkie\OnesignalPhpSdk;

use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidEndpointException;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;
use Kodjunkie\OnesignalPhpSdk\Http\GuzzleHttpClient;

abstract class Service
{
    /**
     * @var \SensitiveParameterValue holds the config array, so that dumps and traces do not show the keys
     */
    private readonly \SensitiveParameterValue $config;

    /**
     * @var ClientInterface
     */
    private readonly ClientInterface $client;

    /**
     * @param array $config
     * @param ClientInterface|null $client
     */
    final public function __construct(#[\SensitiveParameter] array $config = [], ?ClientInterface $client = null)
    {
        $this->config = new \SensitiveParameterValue($config);
        $this->client = $client ?? new GuzzleHttpClient;
    }

    /**
     * Resolve the endpoint
     * @param $endpoint
     * @return mixed
     * @throws InvalidEndpointException
     */
    final protected function build($endpoint)
    {
        if (!class_exists($endpoint))
            throw new InvalidEndpointException("Endpoint not found [$endpoint].");

        return new $endpoint($this->client, $this->config->getValue());
    }
}