<?php
/**
 * Weather API Controller
 * Handles weather data operations using OpenWeatherMap API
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

require_once __DIR__ . '/../../Config/config.php';

class WeatherController
{
    private $apiKey;
    private $baseUrl;

    public function __construct()
    {
        $this->apiKey = Config::getApiKey('openweather');
        $this->baseUrl = Config::OPENWEATHER_BASE_URL;
    }

    /**
     * Get weather forecast for a city/country
     */
    public function getForecast($city, $countryCode = '', $days = 4)
    {
        try {
            // Get coordinates first using GeoNames or geocoding
            $coordinates = $this->getCoordinatesFromGeoNames($city, $countryCode);

            if (!$coordinates) {
                // Fallback to OpenWeatherMap geocoding if available
                if (Config::isApiKeyConfigured('openweather')) {
                    $coordinates = $this->getCoordinates($city, $countryCode);
                }
            }

            if (!$coordinates) {
                return [
                    'success' => false,
                    'error' => 'Could not find coordinates for location',
                    'city' => $city,
                    'country' => $countryCode
                ];
            }

            // Try Open-Meteo first (free, no API key required)
            $weatherData = $this->fetchFromOpenMeteo($coordinates['lat'], $coordinates['lng'], $days);

            if ($weatherData) {
                return $this->formatOpenMeteoResponse($weatherData, $city, $countryCode, $coordinates);
            }

            // Fallback to OpenWeatherMap if configured
            if (Config::isApiKeyConfigured('openweather')) {
                $weatherData = $this->fetchWeatherData($coordinates['lat'], $coordinates['lng'], $days);
                if ($weatherData) {
                    return $this->formatWeatherResponse($weatherData, $city, $countryCode, $coordinates);
                }
            }

            return [
                'success' => false,
                'error' => 'Could not fetch weather data',
                'city' => $city,
                'country' => $countryCode
            ];

        } catch (Exception $e) {
            error_log("Weather API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Weather API error: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get coordinates for a city/country
     */
    private function getCoordinates($city, $countryCode)
    {
        $query = $city;
        if ($countryCode) {
            $query .= ',' . $countryCode;
        }

        $url = $this->baseUrl . "weather?q=" . urlencode($query) . "&appid=" . $this->apiKey . "&units=metric";

        $context = stream_context_create([
            'http' => [
                'timeout' => 10,
                'method' => 'GET'
            ]
        ]);

        $response = file_get_contents($url, false, $context);

        if ($response === false) {
            return null;
        }

        $data = json_decode($response, true);

        if (isset($data['coord'])) {
            return [
                'lat' => $data['coord']['lat'],
                'lng' => $data['coord']['lon'],
                'city' => $data['name'],
                'country' => $data['sys']['country']
            ];
        }

        return null;
    }

    /**
     * Get coordinates from GeoNames
     */
    private function getCoordinatesFromGeoNames($city, $countryCode)
    {
        if (!Config::isApiKeyConfigured('geonames')) {
            return null;
        }

        $username = Config::getApiKey('geonames');
        $query = $city;

        $url = "http://api.geonames.org/searchJSON?q=" . urlencode($query) .
            "&maxRows=1&username=" . $username;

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
            return null;
        }

        $data = json_decode($response, true);

        if (isset($data['geonames'][0])) {
            $location = $data['geonames'][0];
            return [
                'lat' => floatval($location['lat']),
                'lng' => floatval($location['lng']),
                'city' => $location['name'],
                'country' => $location['countryCode'],
                'admin1' => $location['adminName1'] ?? ''
            ];
        }

        return null;
    }

    /**
     * Fetch weather data from Open-Meteo (free, no API key required)
     */
    private function fetchFromOpenMeteo($lat, $lng, $days)
    {
        // Open-Meteo API - completely free, no API key needed
        $url = "https://api.open-meteo.com/v1/forecast?" .
            "latitude=" . $lat .
            "&longitude=" . $lng .
            "&daily=temperature_2m_max,temperature_2m_min,weathercode,precipitation_probability_max,windspeed_10m_max,relative_humidity_2m_max" .
            "&hourly=temperature_2m,weathercode,relative_humidity_2m,windspeed_10m" .
            "&forecast_days=" . $days .
            "&timezone=auto";

        $context = stream_context_create([
            'http' => [
                'timeout' => 15,
                'method' => 'GET',
                'header' => 'User-Agent: Gazetteer/1.0'
            ]
        ]);

        $response = file_get_contents($url, false, $context);

        if ($response === false) {
            return null;
        }

        return json_decode($response, true);
    }

    /**
     * Format Open-Meteo response
     */
    private function formatOpenMeteoResponse($data, $city, $countryCode, $coordinates)
    {
        if (!isset($data['daily']) || !isset($data['hourly'])) {
            return null;
        }

        $forecast = [];
        $daily = $data['daily'];
        $hourly = $data['hourly'];

        // Process each day
        for ($i = 0; $i < count($daily['time']); $i++) {
            $date = $daily['time'][$i];
            $isToday = ($i === 0);

            // Get weather code and convert to condition
            $weatherCode = $daily['weathercode'][$i];
            $condition = $this->getConditionFromWMOCode($weatherCode);
            $icon = $this->getIconFromWMOCode($weatherCode);

            $forecast[] = [
                'is_today' => $isToday,
                'day_name' => $isToday ? 'Today' : date('l', strtotime($date)),
                'date' => $date,
                'summary' => [
                    'high' => round($daily['temperature_2m_max'][$i]),
                    'low' => round($daily['temperature_2m_min'][$i]),
                    'condition' => $condition,
                    'icon' => $icon,
                    'humidity' => round($daily['relative_humidity_2m_max'][$i]),
                    'wind_speed' => round($daily['windspeed_10m_max'][$i], 1),
                    'precipitation' => round($daily['precipitation_probability_max'][$i])
                ],
                'periods' => $this->generatePeriodsFromHourly($hourly, $i, $weatherCode)
            ];
        }

        return [
            'success' => true,
            'location' => [
                'city' => $coordinates['city'] ?? $city,
                'country' => $coordinates['country'] ?? $countryCode,
                'admin1' => $coordinates['admin1'] ?? ''
            ],
            'forecast' => $forecast,
            'data_source' => 'Open-Meteo API',
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Generate periods from hourly data
     */
    private function generatePeriodsFromHourly($hourly, $dayIndex, $weatherCode)
    {
        $periods = [];
        $hoursPerDay = 24;
        $startHour = $dayIndex * $hoursPerDay;

        // Morning (6AM)
        $morningIndex = $startHour + 6;
        if ($morningIndex < count($hourly['time'])) {
            $periods[] = [
                'time' => '6AM',
                'period' => 'Morning',
                'temperature' => round($hourly['temperature_2m'][$morningIndex]),
                'icon' => $this->getIconFromWMOCode($hourly['weathercode'][$morningIndex]),
                'description' => $this->getConditionFromWMOCode($hourly['weathercode'][$morningIndex])
            ];
        }

        // Afternoon (12PM)
        $afternoonIndex = $startHour + 12;
        if ($afternoonIndex < count($hourly['time'])) {
            $periods[] = [
                'time' => '12PM',
                'period' => 'Afternoon',
                'temperature' => round($hourly['temperature_2m'][$afternoonIndex]),
                'icon' => $this->getIconFromWMOCode($hourly['weathercode'][$afternoonIndex]),
                'description' => $this->getConditionFromWMOCode($hourly['weathercode'][$afternoonIndex])
            ];
        }

        // Evening (6PM)
        $eveningIndex = $startHour + 18;
        if ($eveningIndex < count($hourly['time'])) {
            $periods[] = [
                'time' => '6PM',
                'period' => 'Evening',
                'temperature' => round($hourly['temperature_2m'][$eveningIndex]),
                'icon' => $this->getIconFromWMOCode($hourly['weathercode'][$eveningIndex]),
                'description' => $this->getConditionFromWMOCode($hourly['weathercode'][$eveningIndex])
            ];
        }

        // Night (12AM next day)
        $nightIndex = $startHour + 24;
        if ($nightIndex < count($hourly['time'])) {
            $periods[] = [
                'time' => '12AM',
                'period' => 'Night',
                'temperature' => round($hourly['temperature_2m'][$nightIndex]),
                'icon' => $this->getIconFromWMOCode($hourly['weathercode'][$nightIndex]),
                'description' => $this->getConditionFromWMOCode($hourly['weathercode'][$nightIndex])
            ];
        }

        return $periods;
    }

    /**
     * Convert WMO weather code to condition text
     */
    private function getConditionFromWMOCode($code)
    {
        $conditions = [
            0 => 'Clear sky',
            1 => 'Mainly clear',
            2 => 'Partly cloudy',
            3 => 'Overcast',
            45 => 'Foggy',
            48 => 'Depositing rime fog',
            51 => 'Light drizzle',
            53 => 'Moderate drizzle',
            55 => 'Dense drizzle',
            61 => 'Slight rain',
            63 => 'Moderate rain',
            65 => 'Heavy rain',
            71 => 'Slight snow',
            73 => 'Moderate snow',
            75 => 'Heavy snow',
            77 => 'Snow grains',
            80 => 'Slight rain showers',
            81 => 'Moderate rain showers',
            82 => 'Violent rain showers',
            85 => 'Slight snow showers',
            86 => 'Heavy snow showers',
            95 => 'Thunderstorm',
            96 => 'Thunderstorm with slight hail',
            99 => 'Thunderstorm with heavy hail'
        ];

        return $conditions[$code] ?? 'Unknown';
    }

    /**
     * Convert WMO weather code to OpenWeatherMap icon code
     */
    private function getIconFromWMOCode($code)
    {
        $icons = [
            0 => '01d',  // Clear sky
            1 => '01d',  // Mainly clear
            2 => '02d',  // Partly cloudy
            3 => '03d',  // Overcast
            45 => '50d', // Fog
            48 => '50d', // Rime fog
            51 => '09d', // Drizzle
            53 => '09d',
            55 => '09d',
            61 => '10d', // Rain
            63 => '10d',
            65 => '10d',
            71 => '13d', // Snow
            73 => '13d',
            75 => '13d',
            77 => '13d',
            80 => '09d', // Rain showers
            81 => '09d',
            82 => '09d',
            85 => '13d', // Snow showers
            86 => '13d',
            95 => '11d', // Thunderstorm
            96 => '11d',
            99 => '11d'
        ];

        return $icons[$code] ?? '01d';
    }

    /**
     * Fetch weather data from OpenWeatherMap
     */
    private function fetchWeatherData($lat, $lng, $days)
    {
        $url = $this->baseUrl . "onecall?lat=" . $lat . "&lon=" . $lng . "&exclude=minutely,alerts&appid=" . $this->apiKey . "&units=metric";

        $context = stream_context_create([
            'http' => [
                'timeout' => 15,
                'method' => 'GET'
            ]
        ]);

        $response = file_get_contents($url, false, $context);

        if ($response === false) {
            return null;
        }

        return json_decode($response, true);
    }

    /**
     * Format weather response
     */
    private function formatWeatherResponse($data, $city, $countryCode, $coordinates)
    {
        $forecast = [];
        $today = date('Y-m-d');

        // Current weather
        if (isset($data['current'])) {
            $current = $data['current'];
            $forecast[] = [
                'is_today' => true,
                'day_name' => 'Today',
                'date' => $today,
                'summary' => [
                    'high' => round($current['temp']),
                    'low' => round($current['temp']),
                    'condition' => ucfirst($current['weather'][0]['description']),
                    'icon' => $current['weather'][0]['icon'],
                    'humidity' => $current['humidity'],
                    'wind_speed' => round($current['wind_speed'], 1),
                    'precipitation' => isset($current['rain']) ? $current['rain']['1h'] * 10 : 0
                ],
                'periods' => $this->generatePeriods($current)
            ];
        }

        // Daily forecast
        if (isset($data['daily'])) {
            $dailyCount = min($days - 1, count($data['daily']) - 1);
            for ($i = 1; $i <= $dailyCount; $i++) {
                $day = $data['daily'][$i];
                $date = date('Y-m-d', $day['dt']);

                $forecast[] = [
                    'is_today' => false,
                    'day_name' => date('l', $day['dt']),
                    'date' => $date,
                    'summary' => [
                        'high' => round($day['temp']['max']),
                        'low' => round($day['temp']['min']),
                        'condition' => ucfirst($day['weather'][0]['description']),
                        'icon' => $day['weather'][0]['icon'],
                        'humidity' => $day['humidity'],
                        'wind_speed' => round($day['wind_speed'], 1),
                        'precipitation' => isset($day['pop']) ? round($day['pop'] * 100) : 0
                    ],
                    'periods' => $this->generateDailyPeriods($day)
                ];
            }
        }

        return [
            'success' => true,
            'location' => [
                'city' => $coordinates['city'] ?? $city,
                'country' => $coordinates['country'] ?? $countryCode,
                'admin1' => $coordinates['admin1'] ?? ''
            ],
            'forecast' => $forecast,
            'data_source' => 'OpenWeatherMap API',
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Generate periods for current weather
     */
    private function generatePeriods($current)
    {
        $periods = [];
        $hour = date('H');

        // Morning (6-12)
        $periods[] = [
            'time' => '6AM',
            'period' => 'Morning',
            'temperature' => round($current['temp']),
            'icon' => $current['weather'][0]['icon'],
            'description' => ucfirst($current['weather'][0]['description'])
        ];

        // Afternoon (12-18)
        $periods[] = [
            'time' => '12PM',
            'period' => 'Afternoon',
            'temperature' => round($current['temp']),
            'icon' => $current['weather'][0]['icon'],
            'description' => ucfirst($current['weather'][0]['description'])
        ];

        // Evening (18-24)
        $periods[] = [
            'time' => '6PM',
            'period' => 'Evening',
            'temperature' => round($current['temp']),
            'icon' => $current['weather'][0]['icon'],
            'description' => ucfirst($current['weather'][0]['description'])
        ];

        // Night (0-6)
        $periods[] = [
            'time' => '12AM',
            'period' => 'Night',
            'temperature' => round($current['temp']),
            'icon' => $current['weather'][0]['icon'],
            'description' => ucfirst($current['weather'][0]['description'])
        ];

        return $periods;
    }

    /**
     * Generate periods for daily forecast
     */
    private function generateDailyPeriods($day)
    {
        $periods = [];

        // Morning
        $periods[] = [
            'time' => '6AM',
            'period' => 'Morning',
            'temperature' => round($day['temp']['morn']),
            'icon' => $day['weather'][0]['icon'],
            'description' => ucfirst($day['weather'][0]['description'])
        ];

        // Afternoon
        $periods[] = [
            'time' => '12PM',
            'period' => 'Afternoon',
            'temperature' => round($day['temp']['day']),
            'icon' => $day['weather'][0]['icon'],
            'description' => ucfirst($day['weather'][0]['description'])
        ];

        // Evening
        $periods[] = [
            'time' => '6PM',
            'period' => 'Evening',
            'temperature' => round($day['temp']['eve']),
            'icon' => $day['weather'][0]['icon'],
            'description' => ucfirst($day['weather'][0]['description'])
        ];

        // Night
        $periods[] = [
            'time' => '12AM',
            'period' => 'Night',
            'temperature' => round($day['temp']['night']),
            'icon' => $day['weather'][0]['icon'],
            'description' => ucfirst($day['weather'][0]['description'])
        ];

        return $periods;
    }

    /**
     * Get sample weather data as fallback
     */
    private function getSampleWeatherData($city, $countryCode, $days)
    {
        $forecast = [];
        $today = date('Y-m-d');

        // Generate sample data for the requested number of days
        for ($i = 0; $i < $days; $i++) {
            $date = date('Y-m-d', strtotime("+$i days"));
            $isToday = ($i === 0);

            $temp = rand(5, 30);
            $conditions = ['Sunny', 'Partly Cloudy', 'Cloudy', 'Rainy', 'Clear'];
            $condition = $conditions[array_rand($conditions)];

            $forecast[] = [
                'is_today' => $isToday,
                'day_name' => $isToday ? 'Today' : date('l', strtotime($date)),
                'date' => $date,
                'summary' => [
                    'high' => $temp + rand(2, 8),
                    'low' => $temp - rand(2, 8),
                    'condition' => $condition,
                    'icon' => $this->getIconForCondition($condition),
                    'humidity' => rand(40, 80),
                    'wind_speed' => round(rand(50, 200) / 10, 1),
                    'precipitation' => $condition === 'Rainy' ? rand(20, 80) : rand(0, 20)
                ],
                'periods' => $this->generateSamplePeriods($condition, $temp)
            ];
        }

        return [
            'success' => true,
            'location' => [
                'city' => $city,
                'country' => $countryCode,
                'admin1' => ''
            ],
            'forecast' => $forecast,
            'data_source' => 'Sample Data',
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Generate sample periods
     */
    private function generateSamplePeriods($condition, $baseTemp)
    {
        $periods = [];
        $times = ['6AM', '12PM', '6PM', '12AM'];
        $periodNames = ['Morning', 'Afternoon', 'Evening', 'Night'];

        for ($i = 0; $i < 4; $i++) {
            $temp = $baseTemp + rand(-3, 3);
            $periods[] = [
                'time' => $times[$i],
                'period' => $periodNames[$i],
                'temperature' => $temp,
                'icon' => $this->getIconForCondition($condition),
                'description' => $condition
            ];
        }

        return $periods;
    }

    /**
     * Get icon for weather condition
     */
    private function getIconForCondition($condition)
    {
        $icons = [
            'Sunny' => '01d',
            'Partly Cloudy' => '02d',
            'Cloudy' => '03d',
            'Rainy' => '10d',
            'Clear' => '01n'
        ];

        return $icons[$condition] ?? '01d';
    }
}

// Handle the request
$controller = new WeatherController();
$action = $_GET['action'] ?? 'forecast';

switch ($action) {
    case 'forecast':
        $city = $_GET['city'] ?? '';
        $country = $_GET['country'] ?? '';
        $days = intval($_GET['days'] ?? 4);

        if ($city) {
            echo json_encode($controller->getForecast($city, $country, $days));
        } else {
            echo json_encode(['success' => false, 'error' => 'City parameter required']);
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}
?>