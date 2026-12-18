<?php

// Runs the suite with the configuration that matches the installed PHPUnit major:
// phpunit.10.xml for PHPUnit 10, phpunit.xml for PHPUnit 11 and later.
// Extra arguments are passed through to PHPUnit.

require __DIR__ . '/../vendor/autoload.php';

$root = dirname(__DIR__);
$config = version_compare(\PHPUnit\Runner\Version::id(), '11.0', '<') ? 'phpunit.10.xml' : 'phpunit.xml';

$command = array_merge(
    [PHP_BINARY, $root . '/vendor/bin/phpunit', '--configuration', $root . '/' . $config],
    array_slice($argv, 1)
);

passthru(implode(' ', array_map('escapeshellarg', $command)), $exitCode);
exit($exitCode);
