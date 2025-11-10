<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (!isset($_GET['code'])) {
    respondWithError('ISO country code is required.', 422);
}

$code = strtoupper(trim((string) $_GET['code']));

if ($code === '' || strlen($code) > 3) {
    respondWithError('Invalid country code.', 422);
}

$restCountries = getJson("https://restcountries.com/v3.1/alpha/{$code}");

if ($restCountries === null || !is_array($restCountries) || empty($restCountries[0])) {
    respondWithError('Country not found.', 404);
}

$country = $restCountries[0];
$capital = $country['capital'][0] ?? null;
$capitalCoords = $country['capitalInfo']['latlng'] ?? $country['latlng'] ?? [null, null];
$lat = $capitalCoords[0] ?? null;
$lng = $capitalCoords[1] ?? null;

$currencyKey = array_key_first($country['currencies'] ?? []);
$currencyInfo = $currencyKey ? ($country['currencies'][$currencyKey] ?? null) : null;

$response = [
    'name' => $country['name']['common'] ?? null,
    'officialName' => $country['name']['official'] ?? null,
    'cca2' => $country['cca2'] ?? strtoupper($code),
    'cca3' => $country['cca3'] ?? null,
    'capital' => $capital,
    'region' => $country['region'] ?? null,
    'subregion' => $country['subregion'] ?? null,
    'population' => $country['population'] ?? null,
    'languages' => $country['languages'] ?? [],
    'currencies' => $country['currencies'] ?? [],
    'flag' => $country['flags']['svg'] ?? $country['flags']['png'] ?? null,
    'coatOfArms' => $country['coatOfArms']['svg'] ?? $country['coatOfArms']['png'] ?? null,
    'latlng' => $country['latlng'] ?? [$lat, $lng],
    'capitalInfo' => [
        'coordinates' => [
            'lat' => $lat,
            'lng' => $lng,
        ],
    ],
    'borders' => $country['borders'] ?? [],
    'idd' => $country['idd'] ?? [],
    'maps' => $country['maps'] ?? [],
];

global $config;

// Four-day weather forecast using Open-Meteo (no API key required)
if ($lat !== null && $lng !== null) {
    $weatherResponse = getJson(
        'https://api.open-meteo.com/v1/forecast',
        [
            'latitude' => $lat,
            'longitude' => $lng,
            'hourly' => 'temperature_2m,relative_humidity_2m,precipitation_probability,weathercode,wind_speed_10m',
            'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_probability_max,weathercode',
            'forecast_days' => 4,
            'timezone' => 'auto',
        ]
    );

    if ($weatherResponse !== null && !empty($weatherResponse['hourly']['time'])) {
        $hourlyTimes = $weatherResponse['hourly']['time'] ?? [];
        $hourlyTemperatures = $weatherResponse['hourly']['temperature_2m'] ?? [];
        $hourlyHumidity = $weatherResponse['hourly']['relative_humidity_2m'] ?? [];
        $hourlyPrecip = $weatherResponse['hourly']['precipitation_probability'] ?? [];
        $hourlyWeatherCodes = $weatherResponse['hourly']['weathercode'] ?? [];
        $hourlyWind = $weatherResponse['hourly']['wind_speed_10m'] ?? [];

        $hourlyData = [];
        foreach ($hourlyTimes as $index => $timestamp) {
            $hourlyData[] = [
                'time' => $timestamp,
                'temperature' => $hourlyTemperatures[$index] ?? null,
                'humidity' => $hourlyHumidity[$index] ?? null,
                'precipitationProbability' => $hourlyPrecip[$index] ?? null,
                'weathercode' => $hourlyWeatherCodes[$index] ?? null,
                'windSpeed' => $hourlyWind[$index] ?? null,
            ];
        }

        $dailyData = [];
        $dailyTimes = $weatherResponse['daily']['time'] ?? [];
        $dailyMax = $weatherResponse['daily']['temperature_2m_max'] ?? [];
        $dailyMin = $weatherResponse['daily']['temperature_2m_min'] ?? [];
        $dailyPrecip = $weatherResponse['daily']['precipitation_probability_max'] ?? [];
        $dailyCodes = $weatherResponse['daily']['weathercode'] ?? [];

        foreach ($dailyTimes as $index => $date) {
            $dailyData[] = [
                'date' => $date,
                'tempMax' => $dailyMax[$index] ?? null,
                'tempMin' => $dailyMin[$index] ?? null,
                'precipitationProbability' => $dailyPrecip[$index] ?? null,
                'weathercode' => $dailyCodes[$index] ?? null,
            ];
        }

        $response['weather'] = [
            'timezone' => $weatherResponse['timezone'] ?? null,
            'hourly' => $hourlyData,
            'daily' => $dailyData,
            'units' => [
                'temperature' => $weatherResponse['hourly_units']['temperature_2m'] ?? '°C',
                'humidity' => $weatherResponse['hourly_units']['relative_humidity_2m'] ?? '%',
                'precipitationProbability' => $weatherResponse['hourly_units']['precipitation_probability'] ?? '%',
                'windSpeed' => $weatherResponse['hourly_units']['wind_speed_10m'] ?? 'km/h',
            ],
        ];
    }
}

// Currency exchange rate relative to USD and EUR
$baseExchangeUrl = $config['exchange']['base_url'] ?? 'https://open.er-api.com/v6/latest/';
if ($currencyKey !== null) {
    $rates = getJson($baseExchangeUrl . $currencyKey);
    if ($rates !== null && isset($rates['rates'])) {
        $response['exchangeRates'] = [
            'base' => $rates['base_code'] ?? $currencyKey,
            'against' => [
                'USD' => $rates['rates']['USD'] ?? null,
                'EUR' => $rates['rates']['EUR'] ?? null,
                'GBP' => $rates['rates']['GBP'] ?? null,
            ],
            'lastUpdated' => $rates['time_last_update_utc'] ?? null,
        ];
    }
}

// Wikipedia / points of interest
$geonamesUser = $config['geonames']['username'] ?? '';
if ($geonamesUser !== '' && !str_starts_with($geonamesUser, 'YOUR_')) {
    $wiki = getJson(
        'https://secure.geonames.org/wikipediaSearchJSON',
        [
            'q' => $response['name'],
            'maxRows' => 5,
            'country' => $code,
            'username' => $geonamesUser,
        ]
    );

    if ($wiki !== null) {
        $response['wikipedia'] = $wiki['geonames'] ?? [];
    }

    $poiCategories = [
        'airports' => ['featureClass' => 'S', 'featureCode' => 'AIRP', 'maxRows' => 20],
        'cities' => ['featureClass' => 'P', 'maxRows' => 20],
        'universities' => ['featureClass' => 'S', 'featureCode' => 'UNIV', 'maxRows' => 20],
        'stadiums' => ['featureClass' => 'S', 'featureCode' => 'STDM', 'maxRows' => 20],
    ];

    $pointsOfInterest = [];
    foreach ($poiCategories as $label => $params) {
        $poi = getJson(
            'https://secure.geonames.org/searchJSON',
            array_merge(
                [
                    'country' => $code,
                    'username' => $geonamesUser,
                ],
                $params
            )
        );

        $pointsOfInterest[$label] = [];

        if ($poi !== null && !empty($poi['geonames'])) {
            foreach ($poi['geonames'] as $item) {
                $pointsOfInterest[$label][] = [
                    'name' => $item['name'] ?? null,
                    'lat' => $item['lat'] ?? null,
                    'lng' => $item['lng'] ?? null,
                    'summary' => $item['summary'] ?? null,
                    'wikipedia' => isset($item['wikipediaURL'])
                        ? 'https://' . $item['wikipediaURL']
                        : null,
                ];
            }
        }
    }

    $response['pointsOfInterest'] = $pointsOfInterest;
}

respond($response);

