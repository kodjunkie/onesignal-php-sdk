<?php

namespace Kodjunkie\OnesignalPhpSdk\Exceptions;

/**
 * Status 400 or 422: the request was refused. OneSignal answers some unknown IDs with 400 rather than 404.
 */
class BadRequestException extends ApiException {}
