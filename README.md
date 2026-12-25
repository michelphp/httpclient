# PHP Http Client

A minimal PHP HTTP client — no cURL, no dependencies, no magic. Just PHP streams.


## Philosophy

This library is built around one principle: **do more with less**.

- **No cURL** — uses PHP's native stream wrapper (`fopen`, `stream_context_create`, `stream_get_contents`).
- **No dependencies** — zero `require` beyond PHP itself. Nothing in `vendor/` is needed at runtime.
- **No abstraction layers** — one class, one file, straightforward to read and audit.
- **KISS over features** — if a use case requires significant complexity, it is out of scope.

The goal is a library you can drop into any PHP 7.4+ project, understand in five minutes, and trust.

## Installation

You can install this library via [Composer](https://getcomposer.org/). Ensure your project meets the minimum PHP version requirement of 7.4.

```bash
composer require michel/httpclient
```
## Requirements

- PHP version 7.4 or higher

## What it does

- `GET`, `POST`, and `PUT` requests (form-encoded or JSON body)
- Per-request and global headers (e.g. `Authorization`)
- Configurable base URL and timeout
- `bodyToArray()` for JSON responses
- `download()` and `upload()` for large files, without loading them into memory
- Throws on invalid URLs, bad options, or exceeded timeout, or truncated responses — no silent failures

## Usage

### Basic GET Request

```php
use Michel\HttpClient\HttpClient;

$client = new HttpClient(['base_url' => 'http://example.com']);

// Perform a GET request
$response = $client->get('/api/data');

if ($response->getStatusCode() === 200) {
    echo $response->getBody(); // Raw response body
    print_r($response->bodyToArray()); // JSON decoded response
}
```

### GET Request with Query Parameters

```php
$response = $client->get('/api/search', ['query' => 'test']);
```

### POST Request (Form-Encoded)

```php
$data = [
    'username' => 'testuser',
    'password' => 'secret'
];

$response = $client->post('/api/login', $data);
```

### POST Request (JSON)

```php
$data = [
    'title' => 'Hello World',
    'content' => 'This is a post content'
];

$response = $client->post('/api/posts', $data, true); // `true` specifies JSON content type
```

### PUT Request (Form-Encoded)

```php
$data = [
    'username' => 'testuser',
    'email' => 'user@example.com'
];

$response = $client->put('/api/user/1', $data);
```

### PUT Request (JSON)

```php
$data = [
    'title' => 'Updated Title',
    'content' => 'Updated content'
];

$response = $client->put('/api/posts/1', $data, true); // `true` specifies JSON content type
```

### Download a File

The response is written straight to disk, so memory usage does not depend on the file size.

```php
$response = $client->download('/files/export.gz', '/tmp/export.gz');

if ($response->getStatusCode() === 200) {
    // /tmp/export.gz is complete
}
```

The file only appears once it is complete. When the status is not 200, no file is written and `getBody()` returns the error body.

### Upload a File

The file is sent as the body of a `POST` request, block by block. Redirects and proxies are not supported.

```php
$response = $client->upload('/files', '/tmp/export.gz', ['Content-Type' => 'application/gzip']);
```

### Redirects

Up to 20 redirects are followed by default; beyond the limit, the last 3xx response is returned. The headers, including an API key, are sent again to the target, even on another host. With `0`, nothing is followed and the 3xx response is returned:

```php
$client = new HttpClient([
    'base_url' => 'https://example.com',
    'headers' => ['X-API-Key' => 'your_key'],
    'max_redirects' => 0
]);
```

### Custom Headers

```php
$client = new HttpClient([
    'base_url' => 'http://example.com',
    'headers' => ['Authorization' => 'Bearer your_token']
]);

$response = $client->get('/api/protected');
```

---

## Helper Functions

To make the HTTP client easier to use, we provide a set of helper functions that allow you to quickly send `GET`, `POST`, and `PUT` requests without needing to manually instantiate the `HttpClient` class every time.

### Available Helper Functions

#### 1. `http_client()`

This function creates and returns a new `HttpClient` instance with the provided configuration options.

```php
$client = http_client([
    'base_url' => 'http://example.com',
    'headers' => ['Authorization' => 'Bearer your_token']
]);
```

#### 2. `http_post()`

Use this function to make a POST request with form-encoded data. It sends a request to the given URL with optional data and headers.

```php
$response = http_post('http://example.com/api/login', [
    'username' => 'user123',
    'password' => 'secret'
]);
```

#### 3. `http_post_json()`

This function sends a POST request with JSON-encoded data. Useful for APIs expecting JSON input.

```php
$response = http_post_json('http://example.com/api/create', [
    'title' => 'New Post',
    'body' => 'This is the content of the new post.'
]);
```

#### 4. `http_put()`

Use this function to make a PUT request with form-encoded data.

```php
$response = http_put('http://example.com/api/users/1', [
    'name' => 'John Doe'
]);
```

#### 5. `http_put_json()`

This function sends a PUT request with JSON-encoded data.

```php
$response = http_put_json('http://example.com/api/users/1', [
    'name' => 'John Doe',
    'email' => 'john@example.com'
]);
```

#### 6. `http_get()`

Make a GET request using this function. You can include query parameters and headers as needed.

```php
$response = http_get('http://example.com/api/users', [
    'page' => 1,
    'limit' => 10
]);
```

### Example Usage of Helpers

```php
// Make a GET request
$response = http_get('http://api.example.com/items', ['category' => 'books']);
$data = $response->bodyToArray();

// Make a POST request with form data
$response = http_post('http://api.example.com/login', [
    'username' => 'user123',
    'password' => 'secret'
]);

// Make a POST request with JSON data
$response = http_post_json('http://api.example.com/posts', [
    'title' => 'Hello World',
    'content' => 'This is my first post!'
]);
```

These helper functions simplify making HTTP requests by reducing the need to manually create and configure the `HttpClient` for each request.



