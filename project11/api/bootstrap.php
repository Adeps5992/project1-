<?php

declare(strict_types=1);

/**
 * Common bootstrap utilities for API endpoints.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$config = require __DIR__ . '/config.php';

/**
 * Perform an HTTP GET request and decode the JSON response.
 *
 * @param string $url
 * @param array<string, mixed> $query
 * @param array<string, string> $headers
 *
 * @return array<string, mixed>|null
 */
function getJson(string $url, array $query = [], array $headers = []): ?array
{
    $ch = curl_init();

    if ($ch === false) {
        return null;
    }

    if (!empty($query)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array_map(
            static fn ($key, $value) => sprintf('%s: %s', $key, $value),
            array_keys($headers),
            array_values($headers)
        ),
        CURLOPT_USERAGENT => 'GazetteerPortfolioProject/1.0',
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $status >= 400) {
        error_log(sprintf('External API error (%s): %s', $url, $error ?: $response));

        return null;
    }

    /** @var array<string, mixed>|null $decoded */
    $decoded = json_decode($response, true);

    return $decoded;
}

/**
 * Send a JSON response with optional status code.
 *
 * @param array<string, mixed> $payload
 * @param int                  $status
 */
function respond(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Send an error response.
 */
function respondWithError(string $message, int $status = 400): void
{
    respond(['error' => $message], $status);
}

