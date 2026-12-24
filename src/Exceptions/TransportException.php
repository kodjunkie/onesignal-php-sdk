<?php

namespace Kodjunkie\OnesignalPhpSdk\Exceptions;

/**
 * The request failed without a usable response, so it may or may not have reached OneSignal. The code is always 0.
 * getPrevious() is always null: the original exception can hold the request, and with it the API key.
 */
class TransportException extends OneSignalException {}
