<?php

namespace Http;

use Kodjunkie\OnesignalPhpSdk\Exceptions\ApiException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\AuthenticationException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\BadRequestException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\NotFoundException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\PermissionException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\RateLimitException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\ServerException;
use Kodjunkie\OnesignalPhpSdk\Http\ErrorMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ErrorMapperTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function statuses(): array
    {
        $statuses = [
            400 => BadRequestException::class,
            422 => BadRequestException::class,
            401 => AuthenticationException::class,
            403 => PermissionException::class,
            404 => NotFoundException::class,
            429 => RateLimitException::class,
            500 => ServerException::class,
            503 => ServerException::class,
            599 => ServerException::class,
            300 => ApiException::class,
            302 => ApiException::class,
            399 => ApiException::class,
            402 => ApiException::class,
            405 => ApiException::class,
            409 => ApiException::class,
            413 => ApiException::class,
            499 => ApiException::class,
            600 => ApiException::class,
        ];

        $sets = [];
        foreach ($statuses as $status => $class) {
            $sets["status $status"] = [$status, $class];
        }

        return $sets;
    }

    #[DataProvider('statuses')]
    public function test_it_picks_the_exception_class_from_the_status(int $status, string $class)
    {
        $exception = ErrorMapper::toException($status, '');

        $this->assertSame($class, $exception::class);
        $this->assertSame($status, $exception->getStatusCode());
        $this->assertSame($status, $exception->getCode());
    }

    /**
     * Body, expected errors, expected message after the status.
     * @return array<string, array{string, array, string}>
     */
    public static function bodies(): array
    {
        return [
            'list of strings' => ['{"errors":["a","b","a"]}', ['a', 'b', 'a'], ': a; b; a'],
            'list of objects' => [
                '{"errors":[{"code":"x","title":"T","meta":{}}]}',
                [['code' => 'x', 'title' => 'T', 'meta' => []]],
                ': T',
            ],
            'keyed list' => [
                '{"errors":{"invalid_player_ids":["p-1"]}}',
                ['invalid_player_ids' => ['p-1']],
                ': invalid_player_ids',
            ],
            'errors string' => ['{"errors":"plain"}', ['plain'], ': plain'],
            'errors and error' => ['{"errors":["a"],"error":"b"}', ['a'], ': a'],
            'error string only' => ['{"status":404,"error":"Not Found"}', [], ': Not Found'],
            'empty body' => ['', [], '.'],
            'HTML page' => ['<html>503</html>', [], '.'],
            'JSON string' => ['"text"', [], '.'],
            'JSON list' => ['["x"]', [], '.'],
            'null errors' => ['{"errors":null}', [], '.'],
            'empty errors list' => ['{"errors":[]}', [], '.'],
            'invalid UTF-8' => ["{\"errors\":[\"\xB1\x31\"]}", [], '.'],
            'entries without text' => ['{"errors":[null,[],5]}', [null, [], 5], '.'],
        ];
    }

    #[DataProvider('bodies')]
    public function test_it_reads_the_errors_from_the_body(string $body, array $errors, string $messageEnd)
    {
        $headers = ['Content-Type' => ['text/plain']];

        $exception = ErrorMapper::toException(400, $body, $headers);

        $this->assertSame($errors, $exception->getErrors());
        $this->assertSame('OneSignal API error 400' . $messageEnd, $exception->getMessage());
        $this->assertSame($body, $exception->getResponseBody());
        $this->assertSame($headers, $exception->getResponseHeaders());
    }

    public function test_it_keeps_recipients_out_of_the_message()
    {
        $exception = ErrorMapper::toException(400, '{"errors":{"invalid_player_ids":["p-1"]}}');

        $this->assertStringNotContainsString('p-1', $exception->getMessage());
        $this->assertSame(['p-1'], $exception->getErrors()['invalid_player_ids']);
    }

    /**
     * @return array<string, array{array, int|null}>
     */
    public static function retryAfterHeaders(): array
    {
        return [
            'seconds' => [['Retry-After' => ['60']], 60],
            'zero' => [['Retry-After' => ['0']], 0],
            'surrounding spaces' => [['Retry-After' => [' 5 ']], 5],
            'lower case name' => [['retry-after' => ['60']], 60],
            'bare string value' => [['Retry-After' => '60'], 60],
            'lower case name and bare string' => [['retry-after' => '60'], 60],
            'empty value' => [['Retry-After' => ['']], null],
            'negative' => [['Retry-After' => ['-1']], null],
            'fraction' => [['Retry-After' => ['1.5']], null],
            'HTTP date' => [['Retry-After' => ['Wed, 21 Oct 2015 07:28:00 GMT']], null],
            'absent' => [[], null],
        ];
    }

    #[DataProvider('retryAfterHeaders')]
    public function test_it_reads_retry_after_as_whole_seconds(array $headers, ?int $seconds)
    {
        $exception = ErrorMapper::toException(429, '', $headers);

        $this->assertInstanceOf(RateLimitException::class, $exception);
        $this->assertSame($seconds, $exception->getRetryAfter());
        $this->assertSame($headers, $exception->getResponseHeaders());
    }
}
