<?php

namespace Kodjunkie\OnesignalPhpSdk\Exceptions;

/**
 * No complete response arrived, so the request may or may not have reached OneSignal. The code is always 0.
 * getPrevious() is always null: Guzzle's exception holds the request, and with it the API key.
 */
class TransportException extends OneSignalException {}
