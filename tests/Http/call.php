<?php

// Makes one call to the SDK for RequestTest and prints what came back as JSON.
// The SDK always calls the same address, so this runs only when Guzzle sends everything to the proxy that the test
// opened on this machine. The certificate shows that the test started it.

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$proxy = (string)getenv('HTTPS_PROXY');
$used = (new GuzzleHttp\Client)->getConfig('proxy');
$file = (string)ini_get('curl.cainfo');
$certificate = is_file($file) ? openssl_x509_parse(file_get_contents($file)) : false;

if (strpos($proxy, 'http://127.0.0.1:') !== 0 || $used !== ['https' => $proxy]
    || ($certificate['subject']['CN'] ?? null) !== 'onesignal.com') {
    fwrite(STDERR, "Run the tests with: composer test\n");
    exit(1);
}

list($config, $endpoint, $method, $arguments) = json_decode($argv[1], true);

try {
    $sdk = new Kodjunkie\OnesignalPhpSdk\OneSignal($config);
    $result = ['returned' => $sdk->$endpoint()->$method(...$arguments)];
} catch (Exception $exception) {
    $previous = $exception->getPrevious();
    $result = [
        'thrown' => get_class($exception),
        'code' => $exception->getCode(),
        'message' => $exception->getMessage(),
        'previous' => $previous ? get_class($previous) : null,
    ];
}

echo json_encode($result);
