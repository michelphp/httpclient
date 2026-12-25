<?php

namespace Test\Michel\HttpClient;

use Exception;
use LogicException;
use Michel\HttpClient\HttpClient;
use Michel\UniTester\TestCase;

class HttpClientTest extends TestCase
{
    const URL = 'http://localhost:4245';

    protected static ?string $serverProcess = null;

    protected function setUp(): void
    {
        $fileToRun = __DIR__ . DIRECTORY_SEPARATOR . 'test_server.php';
        $command = sprintf('php -S %s %s > /dev/null 2>&1 & echo $!;', str_replace('http://', '', self::URL), $fileToRun);
        self::$serverProcess = exec($command);
        if (empty(self::$serverProcess) || !is_numeric(self::$serverProcess)) {
            throw new Exception('Could not start test server');
        }
        $this->log(sprintf('Test web server started on %s', self::URL));
        // Wait for the server to be ready (retry up to 2s instead of fixed sleep)
        $ready = false;
        for ($i = 0; $i < 20; $i++) {
            usleep(100_000); // 100ms
            $sock = @fsockopen('localhost', 4245, $errno, $errstr, 0.1);
            if ($sock !== false) {
                fclose($sock);
                $ready = true;
                break;
            }
        }
        if (!$ready) {
            throw new Exception('Test server did not start in time');
        }
    }

    protected function tearDown(): void
    {
        if (is_numeric(self::$serverProcess)) {
            exec('kill ' . self::$serverProcess);
        }
    }

    protected function execute(): void
    {
        $this->testGetRequest();
        $this->testGetWithQueryRequest();
        $this->testPostJsonRequest();
        $this->testPostFormRequest();
        $this->testPostEmptyFormRequest();
        $this->testPutJsonRequest();
        $this->testPutFormRequest();
        $this->testPutEmptyFormRequest();
        $this->testHttpPutRequest();
        $this->testHttpPutJsonRequest();
        $this->testWrongOptions();
        $this->testWrongOptions2();
        $this->testWrongOptions3();
        $this->testWrongMethod();
        $this->testWrongUrl();

        $this->testMassGet();
        $this->testMassPost();

        $this->testLargeBody();
        $this->testDownload();
        $this->testDownloadNotFound();
        $this->testUpload();
        $this->testUploadErrors();
        $this->testTruncatedResponse();
        $this->testRedirectHeaders();
        $this->testNoRedirect();
        $this->testRedirectLimit();
        $this->testTimeout();
    }

    public function testGetRequest()
    {
        $response = http_client(
            ['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token']],
            function ($info) {
                $this->assertEquals( 'GET', $info['request']['method']);
                $this->assertEquals( 'Bearer secret_token', $info['request']['headers']['Authorization']);
                $this->assertEquals( '{"message":"GET request received"}', $info['response']['body']);
            }
        )->get('/api/data');
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertNotEmpty($response->getBody());
        $this->log(sprintf('[HTTP] GET /api/data — status: %d | body: received', $response->getStatusCode()));
    }

    public function testGetWithQueryRequest()
    {
        $client = new HttpClient(['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->get('/api/search', [
            'name' => 'foo',
        ]);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertNotEmpty($response->getBody());

        $data = $response->bodyToArray();
        $this->assertEquals('foo', $data['name']);
        $this->assertEquals(1, $data['page']);
        $this->assertEquals(10, $data['limit']);

        $response = $client->get('/api/search', [
            'name' => 'foo',
            'page' => 10,
            'limit' => 100
        ]);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertNotEmpty($response->getBody());

        $data = $response->bodyToArray();
        $this->assertEquals('foo', $data['name']);
        $this->assertEquals(10, $data['page']);
        $this->assertEquals(100, $data['limit']);
        $this->log(sprintf('[HTTP] GET /api/search — status: %d | query & pagination: verified', $response->getStatusCode()));
    }

    public function testPostJsonRequest()
    {
        $dataToPost = [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ];
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->post(self::URL . '/api/post/data', [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ], true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($dataToPost, $response->bodyToArray());
        $this->log(sprintf('[HTTP] POST /api/post/data (JSON) — status: %d | payload echoed', $response->getStatusCode()));
    }

    public function testPostFormRequest()
    {
        $dataToPost = [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ];
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->post(self::URL . '/api/post/data/form', $dataToPost);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($dataToPost, $response->bodyToArray());
        $this->log(sprintf('[HTTP] POST /api/post/data/form — status: %d | form data echoed', $response->getStatusCode()));
    }

    public function testPostEmptyFormRequest()
    {
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->post(self::URL . '/api/post/data/form', []);

        $this->assertEquals(400, $response->getStatusCode());
        $this->log(sprintf('[HTTP] POST /api/post/data/form (empty) — status: %d | rejected as expected', $response->getStatusCode()));
    }

    public function testPutJsonRequest()
    {
        $dataToPut = [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ];
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->put(self::URL . '/api/put/data', [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ], true);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($dataToPut, $response->bodyToArray());
        $this->log(sprintf('[HTTP] PUT /api/put/data (JSON) — status: %d | payload echoed', $response->getStatusCode()));
    }

    public function testPutFormRequest()
    {
        $dataToPut = [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ];
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->put(self::URL . '/api/put/data/form', $dataToPut);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($dataToPut, $response->bodyToArray());
        $this->log(sprintf('[HTTP] PUT /api/put/data/form — status: %d | form data echoed', $response->getStatusCode()));
    }

    public function testPutEmptyFormRequest()
    {
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->put(self::URL . '/api/put/data/form', []);

        $this->assertEquals(400, $response->getStatusCode());
        $this->log(sprintf('[HTTP] PUT /api/put/data/form (empty) — status: %d | rejected as expected', $response->getStatusCode()));
    }

    public function testHttpPutRequest()
    {
        $dataToPut = [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ];
        $response = http_put(self::URL . '/api/put/data/form', $dataToPut, ['Authorization' => 'Bearer secret_token']);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($dataToPut, $response->bodyToArray());
        $this->log(sprintf('[HTTP] Helper http_put() — status: %d | form data echoed', $response->getStatusCode()));
    }

    public function testHttpPutJsonRequest()
    {
        $dataToPut = [
            'title' => 'foo',
            'body' => 'bar',
            'userId' => 1
        ];
        $response = http_put_json(self::URL . '/api/put/data', $dataToPut, ['Authorization' => 'Bearer secret_token']);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals($dataToPut, $response->bodyToArray());
        $this->log(sprintf('[HTTP] Helper http_put_json() — status: %d | payload echoed', $response->getStatusCode()));
    }

    public function testWrongOptions()
    {
        $this->expectException(LogicException::class, function () {
            new HttpClient(['headers' => 'string']);
        });
        $this->log('[HTTP] Option "headers" — LogicException | invalid type rejected');
    }

    public function testWrongOptions2()
    {
        $this->expectException(LogicException::class, function () {
            new HttpClient(['options_not_supported' => 'value']);
        });
        $this->log('[HTTP] Option "options_not_supported" — LogicException | unsupported option rejected');
    }

    public function testWrongOptions3()
    {
        $this->expectException(LogicException::class, function () {
            new HttpClient(['timeout' => 'string']);
        });
        $this->log('[HTTP] Option "timeout" — LogicException | invalid type rejected');
    }

    public function testWrongMethod()
    {
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $this->expectException(LogicException::class, function () use($client) {
            $client->fetch(self::URL . '/api/data', ['method' => 'WRONG']);
        });
        $this->log('[HTTP] Method "WRONG" — LogicException | unsupported method rejected');
    }

    public function testWrongUrl()
    {
        $client = new HttpClient(['headers' => ['Authorization' => 'Bearer secret_token']]);
        $this->expectException(\InvalidArgumentException::class, function () use($client) {
            $client->fetch('WRONG_URL');
        });
        $this->log('[HTTP] URL "WRONG_URL" — InvalidArgumentException | invalid URL rejected');
    }

    // -------------------------------------------------------------------------
    // Mass / Benchmark tests
    // -------------------------------------------------------------------------

    /**
     * Sends N sequential GET requests and asserts correctness + measures throughput.
     * This serves both as a functional regression and a basic benchmark.
     */
    public function testMassGet(): void
    {
        $n = 50;
        $this->log(sprintf('Starting mass GET test (%d sequential requests to /api/mass/get)', $n));
        $client = new HttpClient([
            'base_url' => self::URL,
            'headers'  => ['Authorization' => 'Bearer secret_token'],
        ]);

        $start   = microtime(true);
        $errors  = 0;

        for ($i = 0; $i < $n; $i++) {
            $response = $client->get('/api/mass/get');
            if ($response->getStatusCode() !== 200) {
                $errors++;
            }
            $data = $response->bodyToArray();
            if (($data['ok'] ?? false) !== true) {
                $errors++;
            }
        }

        $elapsed   = microtime(true) - $start;
        $avgMs     = round(($elapsed / $n) * 1000, 2);
        $totalMs   = round($elapsed * 1000, 2);

        $this->log(sprintf(
            '[BENCH] Mass GET x%d — total: %s ms | avg: %s ms/req',
            $n, $totalMs, $avgMs
        ));

        $this->assertEquals(0, $errors, "Some mass GET requests failed");
        // Sanity bound: 50 local requests should complete in under 15 s
        $this->assertTrue($elapsed < 15, sprintf('Mass GET too slow: %.2fs for %d requests', $elapsed, $n));
    }

    /**
     * Sends N sequential POST JSON requests and asserts correctness + measures throughput.
     */
    public function testMassPost(): void
    {
        $n = 50;
        $this->log(sprintf('Starting mass POST test (%d sequential requests to /api/mass/post)', $n));
        $client = new HttpClient([
            'base_url' => self::URL,
            'headers'  => ['Authorization' => 'Bearer secret_token'],
        ]);

        $payload = ['key' => 'value', 'index' => 0, 'data' => str_repeat('x', 64)];
        $start   = microtime(true);
        $errors  = 0;

        for ($i = 0; $i < $n; $i++) {
            $payload['index'] = $i;
            $response = $client->post('/api/mass/post', $payload, true);
            if ($response->getStatusCode() !== 200) {
                $errors++;
            }
            $data = $response->bodyToArray();
            if (($data['ok'] ?? false) !== true) {
                $errors++;
            }
        }

        $elapsed   = microtime(true) - $start;
        $avgMs     = round(($elapsed / $n) * 1000, 2);
        $totalMs   = round($elapsed * 1000, 2);

        $this->log(sprintf(
            '[BENCH] Mass POST x%d — total: %s ms | avg: %s ms/req',
            $n, $totalMs, $avgMs
        ));

        $this->assertEquals(0, $errors, "Some mass POST requests failed");
        // Sanity bound: 50 local requests should complete in under 15 s
        $this->assertTrue($elapsed < 15, sprintf('Mass POST too slow: %.2fs for %d requests', $elapsed, $n));
    }

    // -------------------------------------------------------------------------
    // Additional benchmarks: large body, timeout, cURL comparison
    // -------------------------------------------------------------------------

    /**
     * Fetches a ~1 MB response body and asserts it is fully received.
     */
    public function testLargeBody(): void
    {
        $this->log('Fetching ~1 MB response from /api/big');
        $client = new HttpClient([
            'base_url' => self::URL,
            'headers'  => ['Authorization' => 'Bearer secret_token'],
        ]);

        $start    = microtime(true);
        $response = $client->get('/api/big');
        $elapsed  = microtime(true) - $start;

        $this->assertEquals(200, $response->getStatusCode());
        $data = $response->bodyToArray();
        $this->assertTrue(strlen($data['data'] ?? '') === 1_000_000, 'Large body not fully received');

        $this->log(sprintf(
            '[BENCH] Large body (~1 MB) — received in: %.2f ms',
            $elapsed * 1000
        ));
    }

    public function testDownload(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'dl');
        $client = new HttpClient(['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token']]);

        $before = memory_get_peak_usage();
        $response = $client->download('/api/file', $file);
        $used = memory_get_peak_usage() - $before;

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('', $response->getBody());
        $this->assertEquals(20 * 1024 * 1024, filesize($file));
        $this->assertEquals('ABT', file_get_contents($file, false, null, 0, 1)
            . file_get_contents($file, false, null, 1024 * 1024, 1)
            . file_get_contents($file, false, null, 20 * 1024 * 1024 - 1, 1));
        $this->assertTrue($used < 2 * 1024 * 1024, sprintf('Download used %d bytes of memory', $used));
        $this->assertEquals([], glob($file . '.*'));
        unlink($file);
        $this->log(sprintf('[HTTP] Download 20 MB — memory: %d KB', $used / 1024));
    }

    public function testDownloadNotFound(): void
    {
        $file = sys_get_temp_dir() . '/dl_' . uniqid();
        $client = new HttpClient(['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->download('/api/unknown', $file);

        $this->assertEquals(404, $response->getStatusCode());
        $this->assertEquals('Not found', $response->bodyToArray()['error']);
        $this->assertEquals([], glob($file . '*'));
        $this->log('[HTTP] Download 404 — no file written');
    }

    public function testUpload(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ul');
        for ($i = 0; $i < 5; $i++) {
            file_put_contents($file, random_bytes(1024 * 1024), FILE_APPEND);
        }
        $client = new HttpClient(['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token']]);

        $before = memory_get_peak_usage();
        $response = $client->upload('/api/upload?after=42', $file, ['Content-Type' => 'application/gzip']);
        $used = memory_get_peak_usage() - $before;

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(
            ['hash' => hash_file('sha256', $file), 'type' => 'application/gzip', 'query' => ['after' => '42']],
            $response->bodyToArray()
        );
        $this->assertTrue($used < 1024 * 1024, sprintf('Upload used %d bytes of memory', $used));
        unlink($file);
        $this->log(sprintf('[HTTP] Upload 5 MB — memory: %d KB', $used / 1024));
    }

    public function testUploadErrors(): void
    {
        $client = new HttpClient(['base_url' => self::URL]);
        $this->assertEquals(401, $client->upload('/api/upload', __FILE__)->getStatusCode());
        $this->expectException(\RuntimeException::class, function () use ($client) {
            $client->upload('/api/upload', '/unknown/file');
        });
        $this->expectException(LogicException::class, function () {
            (new HttpClient(['timeout' => 1]))->upload('http://127.0.0.1:1/api/upload', __FILE__);
        });
        $this->log('[HTTP] Upload errors — 401 returned | missing file and unreachable server rejected');
    }

    public function testTruncatedResponse(): void
    {
        $file = sys_get_temp_dir() . '/dl_' . uniqid();
        $client = new HttpClient(['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token'], 'timeout' => 1]);
        foreach (['/api/cut', '/api/stall'] as $url) {
            $this->expectException(LogicException::class, function () use ($client, $url) {
                $client->get($url);
            });
            $this->expectException(LogicException::class, function () use ($client, $url, $file) {
                $client->download($url, $file);
            });
        }
        $this->assertEquals([], glob($file . '*'));
        $this->log('[HTTP] Truncated responses — LogicException | no file written');
    }

    public function testRedirectHeaders(): void
    {
        $client = new HttpClient(['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token']]);
        $response = $client->get('/api/redirect');

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('GET request received', $response->bodyToArray()['message']);
        $this->assertFalse(array_key_exists('X-From-Redirect', $response->getHeaders()));
        $this->log('[HTTP] Redirect — only the final headers are kept');
    }

    public function testNoRedirect(): void
    {
        $file = sys_get_temp_dir() . '/dl_' . uniqid();
        $client = new HttpClient(['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token'], 'max_redirects' => 0]);
        $responses = [
            $client->get('/api/redirect'),
            $client->post('/api/redirect', ['key' => 'value'], true),
            $client->download('/api/redirect', $file),
        ];

        foreach ($responses as $response) {
            $this->assertEquals(302, $response->getStatusCode());
            $this->assertEquals('/api/data', $response->getHeaders()['Location']);
            $this->assertEquals('redirecting to another page', $response->getBody());
        }
        $this->assertEquals([], glob($file . '*'));
        $this->assertEquals(200, $client->get('/api/data')->getStatusCode());
        $this->log('[HTTP] max_redirects 0 — the 302 is returned, nothing is followed');
    }

    public function testRedirectLimit(): void
    {
        $options = ['base_url' => self::URL, 'headers' => ['Authorization' => 'Bearer secret_token']];
        // /api/redirect/twice -> /api/redirect -> /api/data
        $this->assertEquals(200, (new HttpClient($options))->get('/api/redirect/twice')->getStatusCode());
        $this->assertEquals(200, (new HttpClient($options + ['max_redirects' => 2]))->get('/api/redirect/twice')->getStatusCode());
        $this->assertEquals(200, (new HttpClient($options + ['max_redirects' => 1]))->get('/api/redirect')->getStatusCode());
        // Beyond the limit: the last redirect is returned
        $response = (new HttpClient($options + ['max_redirects' => 1]))->get('/api/redirect/twice');
        $this->assertEquals(302, $response->getStatusCode());
        $this->assertEquals('/api/data', $response->getHeaders()['Location']);

        foreach ([-1, '0', null] as $value) {
            $this->expectException(LogicException::class, function () use ($value) {
                new HttpClient(['max_redirects' => $value]);
            });
        }
        $this->log('[HTTP] max_redirects — limit respected | invalid values rejected');
    }

    /**
     * Asserts that a request to a slow endpoint is interrupted by the timeout.
     */
    public function testTimeout(): void
    {
        $this->log('Testing request timeout (timeout=1s) on slow endpoint /api/slow');
        $client = new HttpClient([
            'base_url' => self::URL,
            'headers'  => ['Authorization' => 'Bearer secret_token'],
            'timeout'  => 1,
        ]);

        $start = microtime(true);
        $this->expectException(LogicException::class, function () use ($client) {
            $client->get('/api/slow');
        });
        $elapsed = microtime(true) - $start;

        $this->log(sprintf(
            '[BENCH] Timeout triggered after: %.2f ms (limit: 1s)',
            $elapsed * 1000
        ));
    }


}
