<?php

namespace Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\InvalidArgumentException;
use Kodjunkie\OnesignalPhpSdk\Exceptions\OneSignalException;
use PHPUnit\Framework\TestCase;

/**
 * Records what the SDK sends and what it returns, on the wire.
 *
 * Each call runs call.php in a PHP process of its own, and the test is the proxy of that process. So it reads the
 * request as it was sent and writes the answer, and nothing leaves this machine.
 */
class RequestTest extends TestCase
{
    /**
     * @var string File with the certificate and the key of this run
     */
    private static $certificate;
    /**
     * @var resource The proxy
     */
    private $server;
    /**
     * @var string Address of the proxy
     */
    private $address;
    /**
     * @var resource|null The process that makes the call
     */
    private $process;
    /**
     * @var resource|null What that process prints
     */
    private $output;
    /**
     * @var array
     */
    public $config = [
        'api_key' => "test-api-key",
        'auth_key' => "test-auth-key",
        "app_id" => "test-app-id"
    ];

    /**
     * Every endpoint method: the arguments, the request line below /api/v1/, the key and the body
     *
     * @return array
     */
    public function calls()
    {
        return [
            'list the apps' => [
                'app', 'getAll', [],
                'GET apps', 'auth_key', '',
            ],
            'view the configured app' => [
                'app', 'get', [],
                'GET apps/test-app-id', 'auth_key', '',
            ],
            'view an app, ID with spaces around it' => [
                'app', 'get', [' app-2 '],
                'GET apps/app-2', 'auth_key', '',
            ],
            'view an app, encoded ID' => [
                'app', 'get', ['app%202'],
                'GET apps/app%202', 'auth_key', '',
            ],
            'create an app' => [
                'app', 'create', [['name' => 'x']],
                'POST apps', 'auth_key', '{"name":"x"}',
            ],
            'update the configured app' => [
                'app', 'update', [['name' => 'x']],
                'PUT apps/test-app-id', 'auth_key', '{"name":"x"}',
            ],
            'update an app, encoded ID' => [
                'app', 'update', [['name' => 'x'], 'app%202'],
                'PUT apps/app%202', 'auth_key', '{"name":"x"}',
            ],
            'view outcomes' => [
                'app', 'outcomes', [],
                'GET apps/test-app-id/outcomes', 'api_key', '',
            ],
            'view outcomes, encoded app ID and a query' => [
                'app', 'outcomes', ['app%202', ['outcome_names' => 'a,b c']],
                'GET apps/app%202/outcomes?outcome_names=a%2Cb%20c', 'api_key', '',
            ],
            'update tags' => [
                'app', 'updateTags', [['a' => '1'], 'user-1'],
                'PUT apps/test-app-id/users/user-1', 'auth_key', '{"tags":{"a":"1"}}',
            ],
            'update tags, encoded IDs' => [
                'app', 'updateTags', [['a' => '1'], 'user%401', 'app%202'],
                'PUT apps/app%202/users/user%401', 'auth_key', '{"tags":{"a":"1"}}',
            ],
            'update tags, encoded user ID' => [
                'app', 'updateTags', [['a' => '1'], 'user%20one'],
                'PUT apps/test-app-id/users/user%20one', 'auth_key', '{"tags":{"a":"1"}}',
            ],
            'update tags, user ID with an at sign' => [
                'app', 'updateTags', [['a' => '1'], 'user@1'],
                'PUT apps/test-app-id/users/user@1', 'auth_key', '{"tags":{"a":"1"}}',
            ],
            'update tags, user ID with a plus sign' => [
                'app', 'updateTags', [['a' => '1'], 'user+1'],
                'PUT apps/test-app-id/users/user+1', 'auth_key', '{"tags":{"a":"1"}}',
            ],
            'update tags, user ID with a space' => [
                'app', 'updateTags', [['a' => '1'], 'user one'],
                'PUT apps/test-app-id/users/user%20one', 'auth_key', '{"tags":{"a":"1"}}',
            ],
            'update tags, user ID with an umlaut' => [
                'app', 'updateTags', [['a' => '1'], 'jürgen'],
                'PUT apps/test-app-id/users/j%C3%BCrgen', 'auth_key', '{"tags":{"a":"1"}}',
            ],
            'list devices' => [
                'device', 'getAll', [],
                'GET players?app_id=test-app-id&limit=300&offset=0', 'api_key', '',
            ],
            'list devices of another app, one page' => [
                'device', 'getAll', ['app-2', 10, 20],
                'GET players?app_id=app-2&limit=10&offset=20', 'api_key', '',
            ],
            'view a device' => [
                'device', 'get', ['p-1'],
                'GET players/p-1?app_id=test-app-id', 'api_key', '',
            ],
            'view a device with an email hash' => [
                'device', 'get', ['p-1', 'app-2', 'hash-1'],
                'GET players/p-1/hash-1?app_id=app-2', 'api_key', '',
            ],
            'view a device, encoded ID' => [
                'device', 'get', ['p%401'],
                'GET players/p%401?app_id=test-app-id', 'api_key', '',
            ],
            'view a device with an email hash, encoded values' => [
                'device', 'get', ['p%401', 'app%202', 'hash%201'],
                'GET players/p%401/hash%201?app_id=app%25202', 'api_key', '',
            ],
            'add a device' => [
                'device', 'create', [['device_type' => 5]],
                'POST players', 'api_key', '{"app_id":"test-app-id","device_type":5}',
            ],
            'edit a device' => [
                'device', 'update', ['p-1', ['tags' => ['a' => '1']]],
                'PUT players/p-1', 'api_key', '{"app_id":"test-app-id","tags":{"a":"1"}}',
            ],
            'edit a device, encoded ID' => [
                'device', 'update', ['p%401', ['tags' => ['a' => '1']]],
                'PUT players/p%401', 'api_key', '{"app_id":"test-app-id","tags":{"a":"1"}}',
            ],
            'delete a device' => [
                'device', 'delete', ['p-1'],
                'DELETE players/p-1?app_id=test-app-id', 'api_key', '',
            ],
            'delete a device, encoded ID' => [
                'device', 'delete', ['p%401', 'app-2'],
                'DELETE players/p%401?app_id=app-2', 'api_key', '',
            ],
            'export devices' => [
                'device', 'export', [],
                'POST players/csv_export?app_id=test-app-id', 'api_key', '[]',
            ],
            'export devices of another app with more fields' => [
                'device', 'export', ['app-2', ['extra_fields' => ['country']]],
                'POST players/csv_export?app_id=app-2', 'api_key', '{"extra_fields":["country"]}',
            ],
            'list notifications' => [
                'notification', 'getAll', [],
                'GET notifications?app_id=test-app-id&limit=50&offset=0', 'api_key', '',
            ],
            'list notifications of one kind' => [
                'notification', 'getAll', ['app-2', 10, 20, 1],
                'GET notifications?app_id=app-2&limit=10&offset=20&kind=1', 'api_key', '',
            ],
            'view a notification' => [
                'notification', 'get', ['n-1'],
                'GET notifications/n-1?app_id=test-app-id', 'api_key', '',
            ],
            'view a notification, encoded IDs' => [
                'notification', 'get', ['n%401', 'app%202'],
                'GET notifications/n%401?app_id=app%25202', 'api_key', '',
            ],
            'send a notification' => [
                'notification', 'create', [['contents' => ['en' => 'Hi']]],
                'POST notifications', 'api_key', '{"app_id":"test-app-id","contents":{"en":"Hi"}}',
            ],
            'send a notification for another app' => [
                'notification', 'create', [['app_id' => 'app-2']],
                'POST notifications', 'api_key', '{"app_id":"app-2"}',
            ],
            'cancel a notification' => [
                'notification', 'cancel', ['n-1'],
                'DELETE notifications/n-1?app_id=test-app-id', 'api_key', '',
            ],
            'cancel a notification, encoded ID' => [
                'notification', 'cancel', ['n%401', 'app-2'],
                'DELETE notifications/n%401?app_id=app-2', 'api_key', '',
            ],
            'view the history of a notification' => [
                'notification', 'history', ['n-1', 'a@b', 'sent'],
                'POST notifications/n-1/history', 'api_key', '{"app_id":"test-app-id","email":"a@b","events":"sent"}',
            ],
            'view the history of a notification, encoded IDs' => [
                'notification', 'history', ['n%401', 'a@b', 'clicked', 'app%202'],
                'POST notifications/n%401/history', 'api_key', '{"app_id":"app%202","email":"a@b","events":"clicked"}',
            ],
            'create a segment' => [
                'segment', 'create', [['name' => 'x']],
                'POST apps/test-app-id/segments', 'api_key', '{"name":"x"}',
            ],
            'create a segment, encoded app ID' => [
                'segment', 'create', [['name' => 'x'], 'app%202'],
                'POST apps/app%202/segments', 'api_key', '{"name":"x"}',
            ],
            'delete a segment' => [
                'segment', 'delete', ['s-1'],
                'DELETE apps/test-app-id/segments/s-1', 'api_key', '',
            ],
            'delete a segment, encoded IDs' => [
                'segment', 'delete', ['s%201', 'app%202'],
                'DELETE apps/app%202/segments/s%201', 'api_key', '',
            ],
        ];
    }

    /**
     * @return array
     */
    public function returnedAnswers()
    {
        return [
            'nothing sent' => ['200 OK', '{"id":"","errors":["All included players are not subscribed"]}'],
            'bad request' => ['400 Bad Request', '{"errors":["Invalid value"]}'],
            'unauthorized' => ['401 Unauthorized', '{"errors":["Access denied"]}'],
            'not found' => ['404 Not Found', '{"errors":["No such notification"]}'],
            'too many requests' => ['429 Too Many Requests', '{"errors":["Slow down"]}'],
        ];
    }

    /**
     * @return array
     */
    public function serverErrors()
    {
        return [
            'internal server error' => ['500 Internal Server Error', 500],
            'service unavailable' => ['503 Service Unavailable', 503],
        ];
    }

    /**
     * This method is called before the first test of this class.
     */
    public static function setUpBeforeClass(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $request = openssl_csr_new(['commonName' => 'onesignal.com'], $key, ['digest_alg' => 'sha256']);

        openssl_x509_export(openssl_csr_sign($request, null, $key, 1, ['digest_alg' => 'sha256']), $certificate);
        openssl_pkey_export($key, $privateKey);

        self::$certificate = tempnam(sys_get_temp_dir(), 'onesignal');
        file_put_contents(self::$certificate, $certificate . $privateKey);
    }

    /**
     * This method is called before each test.
     */
    public function setUp(): void
    {
        $context = stream_context_create(['ssl' => ['local_cert' => self::$certificate]]);
        $this->server = stream_socket_server(
            'tcp://127.0.0.1:0',
            $errorNumber,
            $error,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
            $context
        );
        $this->address = stream_socket_get_name($this->server, false);
    }

    /**
     * @dataProvider calls
     */
    public function test_it_sends_the_request_and_returns_the_answer(
        $endpoint,
        $method,
        array $arguments,
        $line,
        $key,
        $body
    ) {
        list($request, $result) = $this->call($endpoint, $method, $arguments, $this->answer('200 OK', '{"id":"n-1"}'));

        $this->assertRequest($line, $this->config[$key], $body, $request);
        $this->assertSame(['returned' => '{"id":"n-1"}'], $result);
    }

    /**
     * @dataProvider returnedAnswers
     */
    public function test_it_returns_the_body_of_a_200_or_4xx_answer($status, $body)
    {
        list(, $result) = $this->call('notification', 'create', [[]], $this->answer($status, $body));

        $this->assertSame(['returned' => $body], $result);
    }

    /**
     * @dataProvider serverErrors
     */
    public function test_it_throws_on_a_5xx_answer($status, $code)
    {
        list(, $result) = $this->call('notification', 'create', [[]], $this->answer($status, '<h1>Down</h1>'));

        $this->assertSame(OneSignalException::class, $result['thrown']);
        $this->assertSame($code, $result['code']);
        $this->assertStringContainsString($status, $result['message']);
        $this->assertStringContainsString('<h1>Down</h1>', $result['message']);
        $this->assertSame(ServerException::class, $result['previous']);
    }

    public function test_it_throws_when_the_connection_fails()
    {
        // Nobody listens on the port any more.
        fclose($this->server);

        $this->start($this->config, 'notification', 'create', [[]]);
        $result = $this->result();

        $this->assertSame(OneSignalException::class, $result['thrown']);
        $this->assertSame(0, $result['code']);
        $this->assertStringContainsString('cURL error 7', $result['message']);
        $this->assertSame(ConnectException::class, $result['previous']);
    }

    public function test_it_throws_when_no_answer_comes()
    {
        list(, $result) = $this->call('notification', 'create', [[]], '');

        $this->assertSame(OneSignalException::class, $result['thrown']);
        $this->assertSame(0, $result['code']);
        $this->assertSame(ConnectException::class, $result['previous']);
    }

    public function test_it_throws_without_an_app_id_before_it_connects()
    {
        unset($this->config['app_id']);

        $this->start($this->config, 'notification', 'create', [[]]);
        $result = $this->result();

        $this->assertSame(InvalidArgumentException::class, $result['thrown']);
        $this->assertSame('Missing required parameter [app_id].', $result['message']);

        $waiting = [$this->server];
        $write = $except = null;
        $this->assertSame(0, stream_select($waiting, $write, $except, 0), 'A connection was made.');
    }

    /**
     * This method is called after each test.
     */
    public function tearDown(): void
    {
        if ($this->process) {
            fclose($this->output);
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }

        if (is_resource($this->server))
            fclose($this->server);
    }

    /**
     * This method is called after the last test of this class.
     */
    public static function tearDownAfterClass(): void
    {
        unlink(self::$certificate);
    }

    /**
     * An HTTP answer as the server sends it
     *
     * @param string $status
     * @param string $body
     * @return string
     */
    private function answer($status, $body)
    {
        return "HTTP/1.1 $status\r\nContent-Type: application/json\r\nContent-Length: " . strlen($body)
            . "\r\nConnection: close\r\n\r\n" . $body;
    }

    /**
     * Makes one call of the SDK and serves its request
     *
     * @param string $endpoint
     * @param string $method
     * @param array $arguments
     * @param string $answer What to send back, an empty string closes the connection without an answer
     * @return array The request and the result of the call
     */
    private function call($endpoint, $method, array $arguments, $answer)
    {
        $this->start($this->config, $endpoint, $method, $arguments);
        $request = $this->serve($answer);

        return [$request, $this->result()];
    }

    /**
     * Starts call.php with this test as its proxy
     *
     * @param array $config
     * @param string $endpoint
     * @param string $method
     * @param array $arguments
     */
    private function start(array $config, $endpoint, $method, array $arguments)
    {
        $command = [
            PHP_BINARY,
            '-d',
            'curl.cainfo=' . self::$certificate,
            // src/ has to run on PHP 7.0, so newer versions print deprecations that would end up in the output.
            '-d',
            'error_reporting=' . (E_ALL & ~E_DEPRECATED),
            __DIR__ . '/call.php',
            json_encode([$config, $endpoint, $method, $arguments]),
        ];

        $this->process = proc_open(
            implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1',
            [1 => ['pipe', 'w']],
            $pipes,
            null,
            ['HTTPS_PROXY' => 'http://' . $this->address]
        );
        $this->output = $pipes[1];
    }

    /**
     * Takes the connection of the call, reads its request and answers it
     *
     * @param string $answer
     * @return array The lines of the request head and the body
     */
    private function serve($answer)
    {
        $connection = @stream_socket_accept($this->server, 10);

        if (!$connection)
            $this->fail('No connection was made. call.php printed: ' . $this->printed());

        stream_set_timeout($connection, 10);

        $this->assertStringStartsWith('CONNECT onesignal.com:443 ', $this->head($connection)[0]);
        fwrite($connection, "HTTP/1.1 200 OK\r\n\r\n");
        $this->assertTrue(stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER));

        $head = $this->head($connection);
        $length = 0;

        foreach ($head as $line) {
            if (stripos($line, 'Content-Length:') === 0)
                $length = (int)trim(substr($line, strlen('Content-Length:')));
        }

        $body = $length ? stream_get_contents($connection, $length) : '';
        $this->assertSame($length, strlen($body), 'The body did not arrive.');

        fwrite($connection, $answer);
        fclose($connection);

        return ['head' => $head, 'body' => $body];
    }

    /**
     * The lines up to the next empty one
     *
     * @param resource $connection
     * @return array
     */
    private function head($connection)
    {
        $lines = [];

        while (($line = fgets($connection)) !== false && $line !== "\r\n") {
            $lines[] = rtrim($line, "\r\n");
        }

        $this->assertSame("\r\n", $line, 'The request head did not arrive.');

        return $lines;
    }

    /**
     * Everything call.php printed, once it has ended
     *
     * @return string
     */
    private function printed()
    {
        $printed = '';
        $end = time() + 10;

        while (!feof($this->output)) {
            $read = [$this->output];
            $write = $except = null;

            if (!stream_select($read, $write, $except, max(0, $end - time())))
                $this->fail('call.php did not end. It printed: ' . $printed);

            $printed .= fread($this->output, 8192);
        }

        return $printed;
    }

    /**
     * What the call returned or threw
     *
     * @return array
     */
    private function result()
    {
        $printed = $this->printed();
        $result = json_decode($printed, true);
        $this->assertIsArray($result, "call.php printed: $printed");

        return $result;
    }

    /**
     * Compares a request with what it has to be
     *
     * @param string $line Method and path below /api/v1/
     * @param string $key
     * @param string $body
     * @param array $request
     */
    private function assertRequest($line, $key, $body, array $request)
    {
        list($method, $path) = explode(' ', $line, 2);
        $this->assertSame("$method /api/v1/$path HTTP/1.1", $request['head'][0]);

        $headers = [
            'Host' => 'onesignal.com',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Authorization' => "Basic $key",
        ];

        foreach ($headers as $name => $value) {
            $sent = array_values(preg_grep("/^$name:/i", $request['head']));
            $this->assertSame(["$name: $value"], $sent);
        }

        $this->assertSame($body, $request['body']);
    }
}
