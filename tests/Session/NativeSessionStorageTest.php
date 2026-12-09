<?php

namespace Session;

use PHPUnit\Framework\TestCase;

class NativeSessionStorageTest extends TestCase
{
    private string $savePath;

    private $server;

    private array $pipes = [];

    private string $baseUrl;

    protected function setUp(): void
    {
        $this->savePath = sys_get_temp_dir() . '/vxphp-session-' . bin2hex(random_bytes(8));
        mkdir($this->savePath, 0700, true);

        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if ($socket === false) {
            $this->fail(sprintf('Could not allocate a test server port: %s', $errorMessage));
        }

        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $port = substr(strrchr($address, ':'), 1);

        $environment = getenv();
        if (!is_array($environment)) {
            $environment = [];
        }
        $environment['SESSION_TEST_SAVE_PATH'] = $this->savePath;

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/session-server.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $this->pipes,
            dirname(__DIR__, 2),
            $environment
        );

        if (!is_resource($this->server)) {
            $this->fail('Could not start the test web server.');
        }

        fclose($this->pipes[0]);
        stream_set_blocking($this->pipes[1], false);
        stream_set_blocking($this->pipes[2], false);
        $this->baseUrl = 'http://127.0.0.1:' . $port;

        $deadline = microtime(true) + 5;
        do {
            $response = @file_get_contents($this->baseUrl . '/?action=ready');
            if ($response !== false) {
                break;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);

        if ($response === false) {
            $this->fail('The test web server did not start in time.');
        }
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            foreach ([1, 2] as $pipe) {
                if (isset($this->pipes[$pipe]) && is_resource($this->pipes[$pipe])) {
                    fclose($this->pipes[$pipe]);
                }
            }
            proc_close($this->server);
        }

        if (is_dir($this->savePath)) {
            foreach (new \FilesystemIterator($this->savePath) as $file) {
                if ($file->isFile()) {
                    unlink($file->getPathname());
                }
            }
            rmdir($this->savePath);
        }
    }

    public function testStoragePreservesConfiguredSessionHandler(): void
    {
        $response = $this->request('write', null, ['customHandler' => '1', 'value' => 'custom']);

        $this->assertTrue($response['customHandlerOpened']);
        $this->assertSame('custom', $response['value']);
    }

    public function testSessionPersistenceStrictModeAndLifecycle(): void
    {
        $created = $this->request('write', null, ['value' => 'persisted']);
        $this->assertNotEmpty($created['id']);

        $read = $this->request('read', $created['id']);
        $this->assertSame('persisted', $read['value']);

        $unknownId = session_create_id();
        $this->assertNotFalse($unknownId);
        $unknown = $this->request('read', $unknownId);
        $this->assertNotSame($unknownId, $unknown['id']);
        $this->assertNull($unknown['value']);

        $regenerated = $this->request('regenerate', $created['id']);
        $this->assertNotSame($created['id'], $regenerated['id']);
        $this->assertSame('persisted', $regenerated['value']);

        $afterRegeneration = $this->request('read', $regenerated['id']);
        $this->assertSame('persisted', $afterRegeneration['value']);

        $this->request('destroy', $regenerated['id']);
        $afterDestruction = $this->request('read', $regenerated['id']);
        $this->assertNotSame($regenerated['id'], $afterDestruction['id']);
        $this->assertNull($afterDestruction['value']);
    }

    private function request(string $action, ?string $sessionId = null, array $parameters = []): array
    {
        $query = http_build_query(['action' => $action] + $parameters);
        $headers = ['Connection: close'];
        if ($sessionId !== null) {
            $headers[] = 'Cookie: VXPHPTESTSESSID=' . $sessionId;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => 3,
                'ignore_errors' => true,
            ],
        ]);
        $response = file_get_contents($this->baseUrl . '/?' . $query, false, $context);

        $this->assertNotFalse($response);

        return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    }
}