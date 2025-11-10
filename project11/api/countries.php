<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$countries = getJson('https://restcountries.com/v3.1/all?fields=name,cca2,cca3');

if ($countries === null) {
    respondWithError('Unable to fetch country list.', 502);
}

$list = array_map(
    static function (array $country): array {
        return [
            'name' => $country['name']['common'] ?? null,
            'official' => $country['name']['official'] ?? null,
            'cca2' => $country['cca2'] ?? null,
            'cca3' => $country['cca3'] ?? null,
        ];
    },
    $countries
);

usort($list, static fn ($a, $b) => strcmp($a['name'], $b['name']));

respond(['countries' => $list]);

