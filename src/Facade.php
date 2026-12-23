<?php

namespace Kodjunkie\OnesignalPhpSdk;

/**
 * @method static \Kodjunkie\OnesignalPhpSdk\Endpoints\App app()
 * @method static \Kodjunkie\OnesignalPhpSdk\Endpoints\Device device()
 * @method static \Kodjunkie\OnesignalPhpSdk\Endpoints\Notification notification()
 * @method static \Kodjunkie\OnesignalPhpSdk\Endpoints\Segment segment()
 *
 * @see OneSignal
 */
class Facade extends \Illuminate\Support\Facades\Facade
{
    /**
     * The facade asks the container each time, so it never keeps the instance of an earlier request or job.
     *
     * @var bool
     */
    protected static $cached = false;

    /**
     * {@inheritDoc}
     */
    protected static function getFacadeAccessor(): string
    {
        return OneSignal::class;
    }
}
