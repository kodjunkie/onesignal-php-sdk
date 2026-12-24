<?php

namespace Kodjunkie\OnesignalPhpSdk\Endpoints;

use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;

class Segment extends Endpoint
{
    /**
     * Create a new segment
     * @param array $body
     * @param string|null $appId
     * @return string
     * @throws OneSignalException
     * @see https://documentation.onesignal.com/reference/create-segments
     */
    public function create(array $body, ?string $appId = null): string
    {
        return $this->client()->post('apps/' . $this->pathId($this->getAppId($appId)) . '/segments', $body);
    }

    /**
     * Delete a segment
     * @param string $segmentId
     * @param string|null $appId
     * @return string
     * @throws OneSignalException
     * @see https://documentation.onesignal.com/reference/delete-segments
     */
    public function delete(string $segmentId, ?string $appId = null): string
    {
        $path = 'apps/' . $this->pathId($this->getAppId($appId)) . '/segments/' . $this->pathId($segmentId);

        return $this->client()->delete($path);
    }

}
