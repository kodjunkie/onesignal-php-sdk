<?php

namespace Kodjunkie\OnesignalPhpSdk\Exceptions;

/**
 * Status 403: not allowed. This can also mean the OneSignal plan does not include the feature.
 */
class PermissionException extends ApiException {}
