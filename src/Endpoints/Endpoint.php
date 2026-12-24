<?php

namespace Kodjunkie\OnesignalPhpSdk\Endpoints;

use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidArgumentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidConfigurationException;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;

abstract class Endpoint
{
    /**
     * @var \SensitiveParameterValue holds the config array, so that dumps and traces do not show the keys
     */
    private readonly \SensitiveParameterValue $config;

    /**
     * @var ClientInterface
     */
    protected $client;

    /**
     * @param ClientInterface $client
     * @param array $config
     */
    final public function __construct(ClientInterface $client, #[\SensitiveParameter] array $config = [])
    {
        $this->client = $client;
        $this->config = new \SensitiveParameterValue($config);
    }

    /**
     * The client that sends the app's API key
     * @return ClientInterface
     * @throws InvalidConfigurationException when api_key is missing
     */
    protected function client(): ClientInterface
    {
        return $this->clientWithKey('api_key');
    }

    /**
     * The client that sends the key held under the given config name
     * @param string $name
     * @return ClientInterface
     * @throws InvalidConfigurationException when the key is missing or blank
     */
    final protected function clientWithKey(string $name): ClientInterface
    {
        $key = trim($this->configValue($name));

        if ($key === '')
            throw new InvalidConfigurationException("Missing required credential [$name].");

        return $this->client->withAuthKey($key);
    }

    /**
     * The given app ID, or the configured one when it is null. The result is not URL encoded.
     * @param string|null $appId
     * @return string
     * @throws InvalidArgumentException when the app ID that applies is blank or missing
     */
    final protected function getAppId(?string $appId = null): string
    {
        $appId = trim($appId ?? $this->configValue('app_id'));

        if ($appId === '')
            throw new InvalidArgumentException('Missing required parameter [app_id].');

        return $appId;
    }

    /**
     * Encode an ID for use as one segment of a URL path. Pass the raw ID: an encoded one is encoded again.
     * @param string $id
     * @return string
     * @throws InvalidArgumentException when the ID is empty, "." or ".."
     */
    final protected function pathId(string $id): string
    {
        if (in_array($id, ['', '.', '..'], true))
            throw new InvalidArgumentException('An ID used in a URL path must not be empty, "." or "..".');

        return rawurlencode($id);
    }

    /**
     * @param string $name
     * @return string the config value, or an empty string when it is absent or null
     * @throws InvalidConfigurationException when the value cannot be read as a string
     */
    private function configValue(string $name): string
    {
        $value = $this->config->getValue()[$name] ?? '';

        if (!is_scalar($value) && !$value instanceof \Stringable)
            throw new InvalidConfigurationException("The config value [$name] must be a string.");

        return (string)$value;
    }
}
