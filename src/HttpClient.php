<?php

namespace Michel\HttpClient;

use InvalidArgumentException;
use LogicException;
use Michel\HttpClient\Http\HttpStatusCode;
use Michel\HttpClient\Http\Response;

final class HttpClient
{
    /**
     * The options for configuring the HttpClient.
     *
     * @var array
     *
     * Possible options:
     * - string user_agent The user agent to use for the request.
     * - int timeout The timeout value in seconds for the request.
     * - array headers An associative array of HTTP headers to include in the request.
     * - string base_url The base URL to prepend to relative URLs in the request.
     * - int max_redirects The number of redirects to follow (20 by default). 0 = none: the 3xx response is returned.
     */
    private array $options;

    private $logger;

    /**
     * HttpClient constructor.
     *
     * @param array $options An array of options for HttpClient.
     *                      Possible options:
     *                      - string user_agent The user agent to use for the request.
     *                      - int timeout The timeout value in seconds for the request.
     *                      - array headers An associative array of HTTP headers to include in the request.
     *                      - string base_url The base URL to prepend to relative URLs in the request.
     *                      - int max_redirects The number of redirects to follow (20 by default). 0 = none: the 3xx response is returned.
     */
    public function __construct(array $options = [], ?callable $logger = null)
    {
        self::validateOptions($options, ['user_agent', 'timeout', 'headers', 'base_url', 'max_redirects']);
        $this->options = array_replace([
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/89.0.4389.90 Safari/537.36',
            'timeout' => 30,
            'headers' => [],
            'base_url' => null,
            'max_redirects' => 20,
        ], $options);

        if (!isset($this->options['headers']['Connection'])) {
            $this->options['headers']['Connection'] = 'close';
        }
        $this->logger = $logger;
    }

    /**
     * Perform a GET request.
     *
     * @param string $url The URL to send the GET request to.
     * @param array $query An associative array of query parameters.
     * @param array $headers An associative array of HTTP headers to include in the request.
     * @return Response The response object.
     */
    public function get(string $url, array $query = [], array $headers = []): Response
    {
        $options['headers'] = $headers;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }
        return $this->fetch($url, $options);
    }

    /**
     * Perform a POST request.
     *
     * @param string $url The URL to send the POST request to.
     * @param array $data An associative array of data to be sent in the request body.
     * @param bool $json Whether to send the data as JSON.
     * @param array $headers An associative array of HTTP headers to include in the request.
     * @return Response The response object.
     */
    public function post(string $url, array $data, bool $json = false, array $headers = []): Response
    {
        $options['method'] = 'POST';
        $options['body'] = $data;
        $options['headers'] = $headers;
        if ($json) {
            $options['headers']['Content-Type'] = 'application/json';
        }
        return $this->fetch($url, $options);
    }

    /**
     * Perform a PUT request.
     *
     * @param string $url The URL to send the PUT request to.
     * @param array $data An associative array of data to be sent in the request body.
     * @param bool $json Whether to send the data as JSON.
     * @param array $headers An associative array of HTTP headers to include in the request.
     * @return Response The response object.
     */
    public function put(string $url, array $data, bool $json = false, array $headers = []): Response
    {
        $options['method'] = 'PUT';
        $options['body'] = $data;
        $options['headers'] = $headers;
        if ($json) {
            $options['headers']['Content-Type'] = 'application/json';
        }
        return $this->fetch($url, $options);
    }

    /**
     * Perform a fetch request.
     *
     * @param string $url The URL to fetch.
     * @param array $options An associative array of options for the fetch request.
     *                      Possible options:
     *                      - string user_agent The user agent to use for the request.
     *                      - int timeout The timeout value in seconds for the request.
     *                      - array headers An associative array of HTTP headers to include in the request.
     *                      - string base_url The base URL to prepend to relative URLs in the request.
     *                      - int max_redirects The number of redirects to follow. 0 = none: the 3xx response is returned.
     *                      - string body The body of the request.
     *                      - string method The HTTP method to use for the request.
     * @return Response The response object.
     */
    public function fetch(string $url, array $options = []): Response
    {
        [$fp, $headers, $info] = $this->open($url, $options);

        // stream_get_contents is faster than a PHP-level fread() loop
        $response = (string)stream_get_contents($fp);
        $complete = $info['request']['method'] === 'HEAD' || self::isComplete($fp, strlen($response), $headers);
        fclose($fp);

        $info['response']['body'] = $response;
        $this->log($info);
        if (!$complete) {
            throw new LogicException(sprintf('Incomplete response from %s', $info['url']));
        }

        return new Response($response, $headers['status_code'], $headers);
    }

    /**
     * Download a file without loading it into memory.
     *
     * The file only appears once it is complete. When the status is not 200, no file
     * is written and the returned response contains the body, as with get().
     *
     * @param string $url The URL to download.
     * @param string $file The path of the file to write. It is replaced if it exists.
     * @param array $headers An associative array of HTTP headers to include in the request.
     * @return Response The response object. Its body is empty when the file has been written.
     */
    public function download(string $url, string $file, array $headers = []): Response
    {
        if (!is_writable(dirname($file))) {
            throw new \RuntimeException(sprintf('Cannot write %s', $file));
        }

        [$fp, $headers, $info] = $this->open($url, ['headers' => $headers]);

        $tmp = $file . '.tmp';
        $size = (int)file_put_contents($tmp, $fp);
        $complete = self::isComplete($fp, $size, $headers);
        fclose($fp);

        $this->log($info);
        if (!$complete) {
            unlink($tmp);
            throw new LogicException(sprintf('Incomplete response from %s', $info['url']));
        }

        if ($headers['status_code'] !== HttpStatusCode::OK) {
            $body = file_get_contents($tmp);
            unlink($tmp);
            return new Response($body, $headers['status_code'], $headers);
        }

        rename($tmp, $file);
        return new Response('', $headers['status_code'], $headers);
    }

    /**
     * Upload a file with a POST request, without loading it into memory.
     *
     * fopen() needs the whole body as a string, so the request is written on a socket.
     * Redirects and proxies are not supported.
     *
     * @param string $url The URL to send the file to.
     * @param string $file The path of the file to send.
     * @param array $headers An associative array of HTTP headers to include in the request.
     * @return Response The response object.
     */
    public function upload(string $url, string $file, array $headers = []): Response
    {
        $body = @fopen($file, 'rb');
        if ($body === false) {
            throw new \RuntimeException(sprintf('Cannot read %s', $file));
        }

        $url = $this->buildUrl($url);
        $parts = parse_url($url);
        $https = $parts['scheme'] === 'https';
        $port = $parts['port'] ?? ($https ? 443 : 80);
        $path = $parts['path'] ?? '/';
        if (isset($parts['query'])) {
            $path .= '?' . $parts['query'];
        }

        $headers = array_replace($this->options['headers'], $headers, [
            'Host' => $parts['host'] . ':' . $port,
            'User-Agent' => $this->options['user_agent'],
            'Content-Length' => filesize($file),
            'Connection' => 'close',
        ]);

        $address = ($https ? 'ssl' : 'tcp') . '://' . $parts['host'] . ':' . $port;
        $fp = @stream_socket_client($address, $code, $error, $this->options['timeout']);
        if ($fp === false) {
            throw new LogicException(sprintf('Error opening request to %s: %s', $url, $error));
        }
        stream_set_timeout($fp, $this->options['timeout']);

        // HTTP/1.0: the server answers in one piece, then closes the connection
        fwrite($fp, "POST $path HTTP/1.0\r\n" . self::formatHttpRequestHeaders($headers) . "\r\n");
        @stream_copy_to_stream($body, $fp);
        fclose($body);

        [$head, $response] = explode("\r\n\r\n", stream_get_contents($fp), 2) + ['', ''];
        $responseHeaders = self::parseHttpResponseHeaders(array_filter(explode("\r\n", $head)));
        $complete = $head !== '' && self::isComplete($fp, strlen($response), $responseHeaders);
        fclose($fp);

        $this->log([
            'url' => $url,
            'request' => ['user_agent' => $this->options['user_agent'], 'method' => 'POST', 'headers' => $headers, 'body' => ''],
            'response' => ['body' => $response, 'headers' => $responseHeaders],
        ]);
        if (!$complete) {
            throw new LogicException(sprintf('Incomplete response from %s', $url));
        }

        return new Response($response, $responseHeaders['status_code'], $responseHeaders);
    }

    private function buildUrl(string $url): string
    {
        if (!empty($this->options['base_url'])) {
            $url = rtrim($this->options['base_url'], '/') . '/' . ltrim($url, '/');
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException(sprintf('Invalid URL: %s', $url));
        }

        return $url;
    }

    /**
     * Send the request and read the response headers.
     *
     * @return array{0: resource, 1: array, 2: array} The body stream, the response headers, the log info.
     */
    private function open(string $url, array $options): array
    {
        $options['method'] = strtoupper($options['method'] ?? 'GET');
        $options['body'] = $options['body'] ?? '';
        // Only validate fetch-specific options (method, body) — global options were validated in __construct
        self::validateOptions(
            array_intersect_key($options, array_flip(['method', 'body', 'headers'])),
            ['user_agent', 'timeout', 'headers', 'body', 'method']
        );

        // array_replace_recursive is correct here: per-request headers override global ones
        // (array_merge_recursive would concatenate values instead of overriding)
        $options = array_replace_recursive($this->options, $options);
        $context = $this->createContext($options);

        $url = $this->buildUrl($url);

        $info = [
            'url' => $url,
            'request' => [
                'user_agent' => $options['user_agent'],
                'method' => $options['method'],
                'headers' => $options['headers'],
                'body' => $options['body'],
            ],
            'response' => [
                'body' => '',
                'headers' => [],
            ]
        ];

        $fp = @fopen($url, 'rb', false, $context);
        // $http_response_header is populated by fopen() even on failure
        $httpResponseHeaders = $http_response_header ?? [];
        $headers = self::parseHttpResponseHeaders($httpResponseHeaders);
        $info['response']['headers'] = $headers;
        if ($fp === false) {
            $this->log($info);
            throw new LogicException(sprintf('Error opening request to %s: %s', $url, $httpResponseHeaders[0] ?? ''));
        }

        return [$fp, $headers, $info];
    }

    /**
     * A body is complete when it did not time out and has the announced size.
     *
     * @param resource $fp
     */
    private static function isComplete($fp, int $size, array $headers): bool
    {
        if (stream_get_meta_data($fp)['timed_out']) {
            return false;
        }

        $headers = array_change_key_case($headers);
        return (int)($headers['content-length'] ?? $size) === $size;
    }

    /**
     * Create a stream context based on the provided options.
     *
     * @param array $options An associative array of options for creating the stream context.
     * @return resource The created stream context.
     */
    private function createContext(array $options)
    {
        $body = $options['body'];
        if (in_array($options['method'], ['POST', 'PUT']) && is_array($body)) {
            $body = self::prepareRequestBody($body, $options['headers']);
        }

        $opts = [
            'http' => [
                'method' => $options['method'],
                'header' => self::formatHttpRequestHeaders($options['headers']),
                'content' => $body,
                'user_agent' => $options['user_agent'],
                'ignore_errors' => true,
                'timeout' => $options['timeout'],
                // Custom headers (API keys...) are sent again to the target of a redirect, even on another host
                'follow_location' => $options['max_redirects'] > 0 ? 1 : 0,
                // PHP counts the first request: 1 would follow nothing
                'max_redirects' => $options['max_redirects'] + 1,
            ]
        ];

        return stream_context_create($opts);
    }

    private function log(array $info): void
    {
        $logger = $this->logger;
        if (is_callable($logger)) {
            $logger($info);
        }
    }

    /**
     * Format HTTP headers from the provided associative array.
     *
     * @param array $headers An associative array of HTTP headers.
     * @return string The formatted HTTP headers.
     */
    private static function formatHttpRequestHeaders(array $headers): string
    {
        $formattedHeaders = '';
        foreach ($headers as $name => $value) {
            $formattedHeaders .= "$name: $value\r\n";
        }
        return $formattedHeaders;
    }

    /**
     * Prepare the request body based on content type.
     *
     * @param array $body The body of the request.
     * @param array $headers The headers to be sent with the request.
     * @return string The prepared request body.
     */
    private static function prepareRequestBody(array $body, array &$headers): string
    {
        if (($headers['Content-Type'] ?? '') === 'application/json') {
            return json_encode($body);
        }

        $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        return http_build_query($body);
    }

    /**
     * Parse the HTTP response headers into an associative array.
     *
     * @param array $responseHeaders The headers from the HTTP response.
     * @return array The parsed response headers.
     */
    private static function parseHttpResponseHeaders(array $responseHeaders): array
    {
        $headers = [];
        foreach ($responseHeaders as $header) {
            $headerParts = explode(':', $header, 2);
            if (count($headerParts) == 2) {
                $key = trim($headerParts[0]);
                $value = trim($headerParts[1]);
                $headers[$key] = $value;
            } else {
                // Status line: a redirect sends several, only the last response counts
                $headers = ['status_code' => (int)explode(' ', $header)[1]];
            }
        }

        if (!isset($headers['status_code'])) {
            $headers['status_code'] = HttpStatusCode::HTTP_VERSION_NOT_SUPPORTED;
        }
        return $headers;
    }

    /**
     * Validate the options passed for the HTTP request.
     *
     * @param array $options An associative array of options for the HTTP request.
     * @param array $allowedOptions An array of allowed options.
     * @throws LogicException If any of the options are invalid.
     */
    private static function validateOptions(array $options, array $allowedOptions = []): void
    {
        foreach ($options as $key => $value) {
            if (!in_array($key, $allowedOptions)) {
                throw new LogicException('Invalid option: ' . $key);
            }

            switch ($key) {
                case 'headers':
                    if (!is_array($value)) {
                        throw new LogicException('Headers must be an array of key-value pairs');
                    }
                    break;
                case 'user_agent':
                    if (!is_string($value)) {
                        throw new LogicException('User agent must be a string');
                    }
                    break;
                case 'timeout':
                    if (!is_int($value)) {
                        throw new LogicException('Timeout must be an integer');
                    }
                    break;
                case 'max_redirects':
                    if (!is_int($value) || $value < 0) {
                        throw new LogicException('Max redirects must be a positive integer or 0');
                    }
                    break;
                case 'method':
                    if (!is_string($value) || !in_array($value, ['GET', 'POST', 'PUT', 'DELETE', 'HEAD'])) {
                        throw new LogicException('Method must be GET, POST, PUT, DELETE, or HEAD');
                    }
                    break;
                case 'base_url':
                    if (!empty($value) && !filter_var($value, FILTER_VALIDATE_URL)) {
                        throw new LogicException('Base URL must be a valid URL');
                    }
                    break;
            }
        }
    }
}
