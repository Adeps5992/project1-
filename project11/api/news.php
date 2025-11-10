<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (!isset($_GET['country'])) {
    respondWithError('Country code is required.', 422);
}

$country = strtolower(trim((string) $_GET['country']));
$countryName = trim((string) ($_GET['countryName'] ?? ''));

if ($country === '' || strlen($country) !== 2) {
    respondWithError('Country code must be a two-letter ISO code.', 422);
}

global $config;
$apiKey = $config['newsdata']['key'] ?? '';

if ($apiKey === '' || str_starts_with($apiKey, 'YOUR_')) {
    respondWithError('News API key not configured.', 500);
}

$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$pageSize = 20;

$articles = getJson(
    'https://newsapi.org/v2/top-headlines',
    [
        'country' => $country,
        'pageSize' => $pageSize,
        'page' => $page,
    ],
    [
        'X-Api-Key' => $apiKey,
    ]
);

if ($articles === null || ($articles['status'] ?? null) !== 'ok') {
    respondWithError('Unable to fetch news stories.', 502);
}

$status = $articles['status'] ?? null;
$totalResults = $articles['totalResults'] ?? 0;
$hasMore = ($page * $pageSize) < $totalResults;

$results = array_map(static function (array $article): array {
    return [
        'title' => $article['title'] ?? null,
        'description' => $article['description'] ?? null,
        'pubDate' => $article['publishedAt'] ?? null,
        'source_id' => $article['source']['name'] ?? null,
        'link' => $article['url'] ?? null,
        'image_url' => $article['urlToImage'] ?? null,
        'content' => $article['content'] ?? null,
    ];
}, $articles['articles'] ?? []);

if ($totalResults === 0 && $countryName !== '') {
    $fallback = getJson(
        'https://newsapi.org/v2/everything',
        [
            'q' => $countryName,
            'language' => 'en',
            'sortBy' => 'publishedAt',
            'pageSize' => $pageSize,
            'page' => $page,
        ],
        [
            'X-Api-Key' => $apiKey,
        ]
    );

    if ($fallback !== null && ($fallback['status'] ?? null) === 'ok') {
        $status = $fallback['status'];
        $totalResults = $fallback['totalResults'] ?? 0;
        $hasMore = ($page * $pageSize) < $totalResults;
        $results = array_map(static function (array $article): array {
            return [
                'title' => $article['title'] ?? null,
                'description' => $article['description'] ?? null,
                'pubDate' => $article['publishedAt'] ?? null,
                'source_id' => $article['source']['name'] ?? null,
                'link' => $article['url'] ?? null,
                'image_url' => $article['urlToImage'] ?? null,
                'content' => $article['content'] ?? null,
            ];
        }, $fallback['articles'] ?? []);
    }
}

respond([
    'status' => $status,
    'totalResults' => $totalResults,
    'nextPage' => $hasMore ? (string) ($page + 1) : null,
    'results' => $results,
]);

