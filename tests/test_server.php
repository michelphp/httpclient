<?php

$headers = getallheaders();
if (!isset($headers['Authorization']) || $headers['Authorization'] !== 'Bearer secret_token') {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit(0);
}

header('Content-Type: application/json');
$routes = [
    'GET' => [
        '/api/data' => function () {
            echo json_encode(['message' => 'GET request received']);
            exit(0);
        },
        '/api/search' => function () {
            $name = $_GET['name'] ?? 'Guest';
            $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
            $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;

            echo json_encode([
                'message' => "GET request received",
                'name' => $name,
                'page' => $page,
                'limit' => $limit
            ]);
            exit(0);
        },
        // Lightweight route for mass/benchmark GET tests
        '/api/mass/get' => function () {
            echo json_encode(['ok' => true, 'ts' => microtime(true)]);
            exit(0);
        },
        // Returns a large (~1 MB) JSON body for throughput benchmarking
        '/api/big' => function () {
            echo json_encode(['data' => str_repeat('x', 1_000_000)]);
            exit(0);
        },
        // 20 MB file
        '/api/file' => function () {
            header('Content-Type: application/octet-stream');
            header('Content-Length: ' . 20 * 1024 * 1024);
            for ($i = 0; $i < 20; $i++) {
                echo str_repeat(chr(65 + $i), 1024 * 1024);
            }
            exit(0);
        },
        // Announces more bytes than it sends
        '/api/cut' => function () {
            header('Content-Length: 1000');
            echo 'partial';
            exit(0);
        },
        // Stops sending in the middle of the body
        '/api/stall' => function () {
            echo 'partial';
            flush();
            sleep(3);
            exit(0);
        },
        '/api/redirect' => function () {
            header('X-From-Redirect: 1');
            header('Location: /api/data', true, 302);
            echo 'redirecting to another page';
            exit(0);
        },
        '/api/redirect/twice' => function () {
            header('Location: /api/redirect', true, 302);
            exit(0);
        },
        // Sleeps 3s to allow timeout testing
        '/api/slow' => function () {
            sleep(3);
            echo json_encode(['ok' => true]);
            exit(0);
        },
    ],
    'POST' => [
        '/api/redirect' => function () {
            header('Location: /api/data', true, 302);
            echo 'redirecting to another page';
            exit(0);
        },
        '/api/post/data' => function () {
            if ('application/json' !== $_SERVER['CONTENT_TYPE']) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid content type']);
                exit(0);
            }

            $input = json_decode(file_get_contents('php://input'), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid JSON']);
                exit(0);
            }

            echo json_encode($input);
            exit(0);
        },
        '/api/post/data/form' => function () {
            if ('application/x-www-form-urlencoded' !== $_SERVER['CONTENT_TYPE']) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid content type']);
                exit(0);
            }
            if (empty($_POST)) {
                http_response_code(400);
                echo json_encode(['error' => 'No data provided']);
                exit(0);
            }
            echo json_encode($_POST);
            exit(0);
        },
        '/api/upload' => function () {
            echo json_encode([
                'hash' => hash_file('sha256', 'php://input'),
                'type' => $_SERVER['CONTENT_TYPE'] ?? '',
                'query' => $_GET,
            ]);
            exit(0);
        },
        // Lightweight route for mass/benchmark POST tests
        '/api/mass/post' => function () {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
            echo json_encode(['ok' => true, 'received' => count($input), 'ts' => microtime(true)]);
            exit(0);
        },
    ],
    'PUT' => [
        '/api/put/data' => function () {
            if ('application/json' !== ($_SERVER['CONTENT_TYPE'] ?? '')) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid content type']);
                exit(0);
            }

            $input = json_decode(file_get_contents('php://input'), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid JSON']);
                exit(0);
            }

            echo json_encode($input);
            exit(0);
        },
        '/api/put/data/form' => function () {
            if ('application/x-www-form-urlencoded' !== ($_SERVER['CONTENT_TYPE'] ?? '')) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid content type']);
                exit(0);
            }
            parse_str(file_get_contents('php://input'), $data);
            if (empty($data)) {
                http_response_code(400);
                echo json_encode(['error' => 'No data provided']);
                exit(0);
            }
            echo json_encode($data);
            exit(0);
        },
    ]
];
if (array_key_exists($_SERVER['REQUEST_METHOD'], $routes)) {

    foreach ($routes[$_SERVER['REQUEST_METHOD']] as $route => $callback) {
        if ($route == strtok($_SERVER['REQUEST_URI'], '?')) {
            $callback();
            break;
        }
    }
}
http_response_code(404);
echo json_encode(['error' => 'Not found', 'route' => $_SERVER['REQUEST_URI']]);
exit(0);
