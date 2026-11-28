<?php

declare(strict_types=1);

// Router for the built-in PHP web server used by CurlTransportTest.

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url(\is_string($uri) ? $uri : '/', \PHP_URL_PATH);

if (is_string($path) && str_starts_with($path, '/slow')) {
    usleep(1_500_000);
    echo 'late';

    return;
}

switch ($path) {
    case '/api/station/ABC123/observations/latest':
        header('Content-Type: application/json');
        header('X-RateLimit-Limit: 100');
        header('X-RateLimit-Remaining: 42');
        echo json_encode([
            'stationId' => 'ABC123',
            'name' => 'Test station',
            'lat' => '50.5',
            'lon' => '7.25',
            'apiKeySeen' => ($_SERVER['HTTP_X_API_KEY'] ?? '') !== '',
            'data' => [['name' => 'temp', 'value' => 3.5, 'unit' => 'degC']],
        ], \JSON_THROW_ON_ERROR);
        break;
    case '/json':
        header('Content-Type: application/json');
        header('X-RateLimit-Limit: 100');
        header('X-RateLimit-Remaining: 99');
        echo json_encode(['ok' => true, 'query' => $_GET], \JSON_THROW_ON_ERROR);
        break;
    case '/echo-headers':
        header('Content-Type: application/json');
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (str_starts_with((string) $name, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $name, 5)))] = $value;
            }
        }
        echo json_encode($headers, \JSON_THROW_ON_ERROR);
        break;
    case '/redirect':
        header('Location: /json', true, 302);
        break;
    case '/error':
        http_response_code(404);
        header('Content-Type: application/problem+json');
        echo json_encode(['title' => 'Not Found', 'detail' => 'No such station'], \JSON_THROW_ON_ERROR);
        break;
    default:
        http_response_code(404);
        echo 'unknown route';
}
