<?php

namespace Kodjunkie\OnesignalPhpSdk\Exceptions;

/**
 * OneSignal accepted the request but sent nothing, usually because nobody in the audience is subscribed.
 * Catch this class alone where an empty audience is normal. getResponseHeaders() is empty when a custom
 * client returned the body.
 */
class NotificationNotSentException extends ApiException {}
