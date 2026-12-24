<?php

namespace Kodjunkie\OnesignalPhpSdk\Endpoints;

use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use Kodjunkie\OnesignalPhpSdk\Http\ClientInterface;

class App extends Endpoint
{
    /**
     * View all apps
     * @return string
     * @throws OneSignalException
     * @see https://documentation.onesignal.com/reference/view-apps-apps
     */
    public function getAll(): string
    {
        return $this->orgClient()->get('apps');
    }

    /**
     * View an app
     * @param string|null $appId
     * @return string
     * @throws OneSignalException
     * @see https://documentation.onesignal.com/reference/view-an-app
     */
    public function get(?string $appId = null): string
    {
        return $this->orgClient()->get('apps/' . $this->pathId($this->getAppId($appId)));
    }

    /**
     * Create a new app
     * @param array $body OneSignal also requires organization_id here
     * @return string
     * @throws OneSignalException
     * @see https://documentation.onesignal.com/reference/create-an-app
     */
    public function create(array $body): string
    {
        return $this->orgClient()->post('apps', $body);
    }

    /**
     * Update an app
     * @param array $body
     * @param string|null $appId
     * @return string
     * @throws OneSignalException
     * @see https://documentation.onesignal.com/reference/update-an-app
     */
    public function update(array $body, ?string $appId = null): string
    {
        return $this->orgClient()->put('apps/' . $this->pathId($this->getAppId($appId)), $body);
    }

    /**
     * View the outcome of an app
     * @param string|null $appId
     * @param array $params
     * @return string
     * @throws OneSignalException
     * @see https://documentation.onesignal.com/reference/view-outcomes
     */
    public function outcomes(?string $appId = null, array $params = []): string
    {
        return $this->client()->get('apps/' . $this->pathId($this->getAppId($appId)) . '/outcomes', $params);
    }

    /**
     * Update an existing device's tags using the External User ID.
     * @param array $tags
     * @param string $externalUserId
     * @param string|null $appId
     * @return string
     * @throws OneSignalException
     * @deprecated OneSignal treats this endpoint as legacy. This SDK has no replacement yet, and the method stays for all of version 2.
     * @see https://documentation.onesignal.com/reference/edit-tags-with-external-user-id
     */
    public function updateTags(array $tags, string $externalUserId, ?string $appId = null): string
    {
        $path = 'apps/' . $this->pathId($this->getAppId($appId)) . '/users/' . $this->pathId($externalUserId);

        return $this->client()->put($path, [
            'tags' => $tags
        ]);
    }

    /**
     * The client that sends the organization key
     * @return ClientInterface
     * @throws OneSignalException
     */
    private function orgClient(): ClientInterface
    {
        return $this->clientWithKey('auth_key');
    }
}
