<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (!isset($_GET['lat'], $_GET['lng'])) {
    respondWithError('Latitude and longitude are required.', 422);
}

$lat = filter_var($_GET['lat'], FILTER_VALIDATE_FLOAT);
$lng = filter_var($_GET['lng'], FILTER_VALIDATE_FLOAT);

if ($lat === false || $lng === false) {
    respondWithError('Invalid coordinates provided.', 422);
}

global $config;
$apiKey = $config['opencage']['key'] ?? '';

if ($apiKey === '' || str_starts_with($apiKey, 'YOUR_')) {
    respondWithError('OpenCage API key not configured.', 500);
}

$result = getJson(
    'https://api.opencagedata.com/geocode/v1/json',
    [
        'q' => sprintf('%f,%f', $lat, $lng),
        'key' => $apiKey,
        'pretty' => 0,
        'no_annotations' => 0,
    ]
);

if ($result === null || empty($result['results'])) {
    respondWithError('Unable to determine location from coordinates.', 502);
}

$first = $result['results'][0];
$components = $first['components'] ?? [];

$response = [
    'formatted' => $first['formatted'] ?? null,
    'bounds' => $first['bounds'] ?? null,
    'geometry' => $first['geometry'] ?? null,
    'country' => [
        'name' => $components['country'] ?? null,
        'code' => $components['ISO_3166-1_alpha-2'] ?? null,
        'capital' => $components['state'] ?? null,
        'continent' => $components['continent'] ?? null,
    ],
    'annotations' => [
        'currency' => $first['annotations']['currency'] ?? null,
        'timezone' => $first['annotations']['timezone'] ?? null,
        'flag' => $first['annotations']['flag'] ?? null,
    ],
];

respond($response);

