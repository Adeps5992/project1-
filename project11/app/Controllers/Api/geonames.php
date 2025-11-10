<?php
/**
 * GeoNames API Controller
 * Handles GeoNames API operations for country data
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../../Config/config.php';

class GeoNamesController
{
    private $username;
    private $baseUrl;

    public function __construct()
    {
        $this->username = Config::getApiKey('geonames');
        $this->baseUrl = Config::GEONAMES_BASE_URL;
    }

    /**
     * Get country information from GeoNames
     */
    public function getCountryInfo($countryCode)
    {
        try {
            if (!Config::isApiKeyConfigured('geonames')) {
                return [
                    'success' => false,
                    'error' => 'Geonames API key not configured'
                ];
            }

            $url = $this->baseUrl . "countryInfoJSON?username=" . $this->username . "&country=" . $countryCode;

            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'method' => 'GET'
                ]
            ]);

            $response = file_get_contents($url, false, $context);

            if ($response === false) {
                return [
                    'success' => false,
                    'error' => 'Failed to fetch data from Geonames'
                ];
            }

            $data = json_decode($response, true);

            if (isset($data['geonames'][0])) {
                $country = $data['geonames'][0];
                return [
                    'success' => true,
                    'countryName' => $country['countryName'],
                    'countryCode' => $country['countryCode'],
                    'isoAlpha3' => $country['isoAlpha3'],
                    'continent' => $country['continent'],
                    'capital' => $country['capital'],
                    'population' => number_format($country['population']),
                    'population_raw' => intval($country['population']),
                    'area' => number_format($country['areaInSqKm']) . ' km²',
                    'area_raw' => floatval($country['areaInSqKm']),
                    'currencyCode' => $country['currencyCode'],
                    'languages' => $country['languages'],
                    'phone' => '+' . $country['postalCode'],
                    'neighbours' => $country['neighbours'] ?? '',
                    'postalCodeFormat' => $country['postalCodeFormat'] ?? '',
                    'data_source' => 'Geonames.org'
                ];
            }

            return [
                'success' => false,
                'error' => 'Country not found'
            ];

        } catch (Exception $e) {
            error_log("Geonames API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'API request failed'
            ];
        }
    }

    /**
     * Search for places using GeoNames
     */
    public function searchPlaces($query, $countryCode = '', $maxRows = 10)
    {
        try {
            if (!Config::isApiKeyConfigured('geonames')) {
                return [
                    'success' => false,
                    'error' => 'Geonames API key not configured'
                ];
            }

            $url = $this->baseUrl . "searchJSON?username=" . $this->username .
                "&q=" . urlencode($query) .
                "&maxRows=" . $maxRows .
                "&featureClass=P&featureClass=A";

            if ($countryCode) {
                $url .= "&country=" . $countryCode;
            }

            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'method' => 'GET'
                ]
            ]);

            $response = file_get_contents($url, false, $context);

            if ($response === false) {
                return [
                    'success' => false,
                    'error' => 'Failed to fetch data from Geonames'
                ];
            }

            $data = json_decode($response, true);

            if (isset($data['geonames'])) {
                $places = [];
                foreach ($data['geonames'] as $place) {
                    $places[] = [
                        'name' => $place['name'],
                        'country' => $place['countryName'],
                        'countryCode' => $place['countryCode'],
                        'lat' => floatval($place['lat']),
                        'lng' => floatval($place['lng']),
                        'featureClass' => $place['fcl'],
                        'featureCode' => $place['fcode'],
                        'adminName1' => $place['adminName1'] ?? '',
                        'adminName2' => $place['adminName2'] ?? ''
                    ];
                }

                return [
                    'success' => true,
                    'places' => $places,
                    'count' => count($places),
                    'data_source' => 'Geonames.org'
                ];
            }

            return [
                'success' => false,
                'error' => 'No places found'
            ];

        } catch (Exception $e) {
            error_log("Geonames Search API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Search request failed'
            ];
        }
    }

    /**
     * Get weather stations for a country
     */
    public function getWeatherStations($countryCode, $maxRows = 20)
    {
        try {
            if (!Config::isApiKeyConfigured('geonames')) {
                return [
                    'success' => false,
                    'error' => 'Geonames API key not configured'
                ];
            }

            $url = $this->baseUrl . "weatherJSON?username=" . $this->username .
                "&north=90&south=-90&east=180&west=-180&maxRows=" . $maxRows;

            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'method' => 'GET'
                ]
            ]);

            $response = file_get_contents($url, false, $context);

            if ($response === false) {
                return [
                    'success' => false,
                    'error' => 'Failed to fetch weather stations from Geonames'
                ];
            }

            $data = json_decode($response, true);

            if (isset($data['weatherObservations'])) {
                $stations = [];
                foreach ($data['weatherObservations'] as $station) {
                    if ($station['countryCode'] === $countryCode) {
                        $stations[] = [
                            'stationName' => $station['stationName'],
                            'country' => $station['countryCode'],
                            'lat' => floatval($station['lat']),
                            'lng' => floatval($station['lng']),
                            'temperature' => $station['temperature'],
                            'humidity' => $station['humidity'],
                            'windSpeed' => $station['windSpeed'],
                            'clouds' => $station['clouds'],
                            'datetime' => $station['datetime']
                        ];
                    }
                }

                return [
                    'success' => true,
                    'stations' => $stations,
                    'count' => count($stations),
                    'data_source' => 'Geonames.org'
                ];
            }

            return [
                'success' => false,
                'error' => 'No weather stations found'
            ];

        } catch (Exception $e) {
            error_log("Geonames Weather API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Weather stations request failed'
            ];
        }
    }
}

// Handle the request
$controller = new GeoNamesController();
$action = $_GET['action'] ?? 'country_info';

switch ($action) {
    case 'country_info':
        $code = $_GET['code'] ?? '';
        if ($code) {
            echo json_encode($controller->getCountryInfo($code));
        } else {
            echo json_encode(['success' => false, 'error' => 'Country code required']);
        }
        break;

    case 'search':
        $query = $_GET['q'] ?? '';
        $country = $_GET['country'] ?? '';
        $maxRows = intval($_GET['maxRows'] ?? 10);

        if ($query) {
            echo json_encode($controller->searchPlaces($query, $country, $maxRows));
        } else {
            echo json_encode(['success' => false, 'error' => 'Search query required']);
        }
        break;

    case 'weather_stations':
        $country = $_GET['country'] ?? '';
        $maxRows = intval($_GET['maxRows'] ?? 20);

        if ($country) {
            echo json_encode($controller->getWeatherStations($country, $maxRows));
        } else {
            echo json_encode(['success' => false, 'error' => 'Country code required']);
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}
?>