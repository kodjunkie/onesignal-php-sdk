<?php

namespace Http;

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
    }

    public function test_it_sends_a_notification_and_returns_the_answer()
    {
        list($request, $result) = $this->call(
            'notification',
            'create',
            [['contents' => ['en' => 'Hi']]],
            $this->answer('200 OK', '{"id":"n-1"}')
        );

        $this->assertRequest(
            'POST notifications',
            $this->config['api_key'],
            '{"app_id":"test-app-id","contents":{"en":"Hi"}}',
            $request
        );
        $this->assertSame(['returned' => '{"id":"n-1"}'], $result);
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
            ['HTTPS_PROXY' => 'http://' . stream_socket_get_name($this->server, false)]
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
