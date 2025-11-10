<?php
/**
 * Countries API Controller
 * Handles country data operations using GeoJSON data
 */

// Start output buffering to prevent any output before headers
ob_start();

// Suppress warnings and errors to prevent JSON corruption
error_reporting(0);
ini_set('display_errors', 0);

// Set headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Clear any output that might have been generated
ob_clean();

require_once __DIR__ . '/../../Config/config.php';

class CountriesController
{
    private $geonamesUsername;
    private $opencageApiKey;

    public function __construct()
    {
        $this->geonamesUsername = Config::getApiKey('geonames');
        $this->opencageApiKey = Config::getApiKey('opencage');
    }

    /**
     * Get list of countries
     */
    public function getCountriesList()
    {
        try {
            error_log("Loading countries from local GeoJSON file...");

            // Load ONLY from local countryBorders.geo.json file
            $geoJsonData = $this->loadFromGeoJSON();
            if ($geoJsonData && count($geoJsonData) > 0) {
                error_log("Successfully loaded " . count($geoJsonData) . " countries from local GeoJSON file");
                return $this->formatCountriesResponse($geoJsonData, 'Local GeoJSON File');
            }

            error_log("Failed to load from GeoJSON, using static data fallback...");

            // Fallback to comprehensive static data only if GeoJSON fails
            $staticData = $this->getComprehensiveCountries();
            error_log("Using comprehensive static data with " . count($staticData) . " countries");
            return $this->formatCountriesResponse($staticData, 'Static Data Fallback');

        } catch (Exception $e) {
            error_log("Countries API Error: " . $e->getMessage());
            $staticData = $this->getComprehensiveCountries();
            return $this->formatCountriesResponse($staticData, 'Static Data (Error Fallback)');
        }
    }

    /**
     * Load countries from Box.com shared link
     */
    private function loadFromBoxCom()
    {
        try {
            error_log("Attempting to load countries from Box.com...");

            // First, try to load from local Box.com file (if manually downloaded)
            $localBoxFile = $this->loadFromLocalBoxFile();
            if ($localBoxFile && count($localBoxFile) > 0) {
                error_log("Loaded " . count($localBoxFile) . " countries from local Box.com file");
                return $localBoxFile;
            }

            // Try to download from Box.com shared link
            $boxUrl = 'https://app.box.com/s/z3rc88qc295us9ec7u9ih1sllh17zir4';

            // First, try to get the direct download link
            $directUrl = $this->getBoxDirectDownloadUrl($boxUrl);

            if (!$directUrl) {
                error_log("Could not get direct download URL from Box.com");
                return null;
            }

            // Download the file
            $fileContent = $this->downloadFileFromUrl($directUrl);

            if (!$fileContent) {
                error_log("Failed to download file from Box.com");
                return null;
            }

            // Determine file type and parse accordingly
            $countries = $this->parseBoxComFile($fileContent);

            if ($countries && count($countries) > 0) {
                error_log("Successfully parsed " . count($countries) . " countries from Box.com");
                return $countries;
            }

            error_log("No countries found in Box.com file");
            return null;

        } catch (Exception $e) {
            error_log("Box.com loading error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Load countries from local Box.com file (manually downloaded)
     */
    private function loadFromLocalBoxFile()
    {
        try {
            $dataDir = __DIR__ . '/../../../data/';
            $possibleFiles = [
                'countries_box.json',
                'countries_box.csv',
                'countries_box.geojson',
                'box_countries.json',
                'box_countries.csv'
            ];

            foreach ($possibleFiles as $filename) {
                $filePath = $dataDir . $filename;
                if (file_exists($filePath)) {
                    error_log("Found local Box.com file: " . $filename);
                    $content = file_get_contents($filePath);
                    if ($content) {
                        $countries = $this->parseBoxComFile($content);
                        if ($countries && count($countries) > 0) {
                            return $countries;
                        }
                    }
                }
            }

            return null;

        } catch (Exception $e) {
            error_log("Error loading local Box.com file: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get direct download URL from Box.com shared link
     */
    private function getBoxDirectDownloadUrl($sharedUrl)
    {
        try {
            // Use cURL to get the page and extract download link
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $sharedUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language: en-US,en;q=0.5',
                'Accept-Encoding: gzip, deflate',
                'Connection: keep-alive',
                'Upgrade-Insecure-Requests: 1'
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200 || !$response) {
                error_log("Failed to access Box.com shared link. HTTP Code: " . $httpCode);
                return null;
            }

            // Check if we got HTML instead of the actual file
            if (strpos($response, '<!DOCTYPE html>') !== false || strpos($response, '<html') !== false) {
                error_log("Received HTML page instead of file content. Box.com may require authentication.");

                // Try to extract file ID from the HTML
                if (preg_match('/data-resin-file-id="([^"]+)"/', $response, $matches)) {
                    $fileId = $matches[1];
                    return "https://app.box.com/shared/static/{$fileId}.json";
                }

                // Try alternative patterns
                if (preg_match('/"file_id":"([^"]+)"/', $response, $matches)) {
                    $fileId = $matches[1];
                    return "https://app.box.com/api/2.0/files/{$fileId}/content";
                }

                // If we can't extract file ID, return null to indicate failure
                return null;
            }

            // If we got the actual file content, return the original URL
            return $sharedUrl;

        } catch (Exception $e) {
            error_log("Error getting Box.com direct URL: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Download file from URL
     */
    private function downloadFileFromUrl($url)
    {
        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Accept: */*',
                'Accept-Language: en-US,en;q=0.9',
                'Cache-Control: no-cache'
            ]);

            $content = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);

            if ($httpCode !== 200 || !$content) {
                error_log("Failed to download file. HTTP Code: " . $httpCode . ", Content-Type: " . $contentType);
                return null;
            }

            error_log("Successfully downloaded file. Size: " . strlen($content) . " bytes, Content-Type: " . $contentType);
            return $content;

        } catch (Exception $e) {
            error_log("Error downloading file: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Parse Box.com file content
     */
    private function parseBoxComFile($content)
    {
        try {
            // Try to detect file type
            $contentType = $this->detectFileType($content);
            error_log("Detected file type: " . $contentType);

            switch ($contentType) {
                case 'json':
                    return $this->parseJsonFile($content);
                case 'csv':
                    return $this->parseCsvFile($content);
                case 'geojson':
                    return $this->parseGeoJsonFile($content);
                case 'html':
                    error_log("Received HTML content from Box.com - file may require authentication");
                    return null;
                default:
                    error_log("Unsupported file type: " . $contentType);
                    return null;
            }

        } catch (Exception $e) {
            error_log("Error parsing Box.com file: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Detect file type from content
     */
    private function detectFileType($content)
    {
        // Check if it's HTML content
        if (strpos($content, '<!DOCTYPE html>') !== false || strpos($content, '<html') !== false) {
            error_log("Detected HTML content instead of data file");
            return 'html';
        }

        // Check for JSON
        if (strpos(trim($content), '{') === 0 || strpos(trim($content), '[') === 0) {
            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                // Check if it's GeoJSON
                if (isset($decoded['type']) && $decoded['type'] === 'FeatureCollection') {
                    return 'geojson';
                }
                return 'json';
            }
        }

        // Check for CSV (look for comma-separated values)
        if (strpos($content, ',') !== false && strpos($content, "\n") !== false) {
            return 'csv';
        }

        return 'unknown';
    }

    /**
     * Parse JSON file
     */
    private function parseJsonFile($content)
    {
        $data = json_decode($content, true);

        if (!$data) {
            error_log("Failed to parse JSON: " . json_last_error_msg());
            return null;
        }

        $countries = [];

        // Handle different JSON structures
        if (isset($data['countries']) && is_array($data['countries'])) {
            // Structure: {"countries": [...]}
            $countries = $data['countries'];
        } elseif (is_array($data)) {
            // Structure: [...]
            $countries = $data;
        } else {
            error_log("Unexpected JSON structure");
            return null;
        }

        return $this->normalizeCountryData($countries);
    }

    /**
     * Parse CSV file
     */
    private function parseCsvFile($content)
    {
        $lines = explode("\n", $content);
        $countries = [];

        // Skip header row if it exists
        $startIndex = 0;
        if (count($lines) > 0 && (stripos($lines[0], 'country') !== false || stripos($lines[0], 'name') !== false)) {
            $startIndex = 1;
        }

        for ($i = $startIndex; $i < count($lines); $i++) {
            $line = trim($lines[$i]);
            if (empty($line))
                continue;

            $fields = str_getcsv($line);
            if (count($fields) >= 2) {
                $countries[] = [
                    'code' => $fields[0],
                    'name' => $fields[1],
                    'iso_a3' => $fields[2] ?? $fields[0],
                    'continent' => $fields[3] ?? 'Unknown',
                    'lat' => floatval($fields[4] ?? 0),
                    'lng' => floatval($fields[5] ?? 0)
                ];
            }
        }

        return $countries;
    }

    /**
     * Parse GeoJSON file
     */
    private function parseGeoJsonFile($content)
    {
        $data = json_decode($content, true);

        if (!$data || !isset($data['features'])) {
            error_log("Invalid GeoJSON structure");
            return null;
        }

        $countries = [];

        foreach ($data['features'] as $feature) {
            if (!isset($feature['properties']))
                continue;

            $props = $feature['properties'];
            $countryCode = $props['ISO_A2'] ?? $props['iso_a2'] ?? $props['code'] ?? '';
            $countryName = $props['ADMIN'] ?? $props['name'] ?? $props['NAME'] ?? '';

            if (empty($countryCode) || empty($countryName))
                continue;

            // Calculate center coordinates
            $lat = $this->calculateCenterLat($props);
            $lng = $this->calculateCenterLng($props);

            $countries[] = [
                'code' => $countryCode,
                'name' => $countryName,
                'iso_a3' => $props['ISO_A3'] ?? $props['iso_a3'] ?? $countryCode,
                'continent' => $props['CONTINENT'] ?? $props['continent'] ?? 'Unknown',
                'lat' => $lat,
                'lng' => $lng
            ];
        }

        return $countries;
    }

    /**
     * Normalize country data to standard format
     */
    private function normalizeCountryData($countries)
    {
        $normalized = [];

        foreach ($countries as $country) {
            if (!is_array($country))
                continue;

            $normalized[] = [
                'code' => $country['code'] ?? $country['iso_a2'] ?? $country['countryCode'] ?? '',
                'name' => $country['name'] ?? $country['countryName'] ?? $country['NAME'] ?? '',
                'iso_a3' => $country['iso_a3'] ?? $country['isoAlpha3'] ?? $country['ISO_A3'] ?? '',
                'continent' => $country['continent'] ?? $country['CONTINENT'] ?? 'Unknown',
                'lat' => floatval($country['lat'] ?? $country['latitude'] ?? $country['LAT'] ?? 0),
                'lng' => floatval($country['lng'] ?? $country['longitude'] ?? $country['LNG'] ?? 0)
            ];
        }

        return $normalized;
    }

    /**
     * Load countries from local GeoJSON file
     */
    private function loadFromGeoJSON()
    {
        try {
            error_log("Loading countries from local GeoJSON file...");

            // Use local GeoJSON file as primary source
            $geoJsonPath = __DIR__ . '/../../../data/countryBorders.geo.json';

            if (file_exists($geoJsonPath)) {
                error_log("GeoJSON file found at: " . $geoJsonPath);
                $geoJsonData = json_decode(file_get_contents($geoJsonPath), true);

                if ($geoJsonData && isset($geoJsonData['features'])) {
                    error_log("GeoJSON parsed successfully, found " . count($geoJsonData['features']) . " features");
                    return $this->parseCountriesFromGeoJSON($geoJsonData);
                } else {
                    error_log("Failed to parse GeoJSON or no features found");
                }
            } else {
                error_log("GeoJSON file not found at: " . $geoJsonPath);
            }

            return null;

        } catch (Exception $e) {
            error_log("GeoJSON loading error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Parse countries from GeoJSON data
     */
    private function parseCountriesFromGeoJSON($geoJsonData)
    {
        $countries = [];

        if (!isset($geoJsonData['features']) || !is_array($geoJsonData['features'])) {
            error_log("Invalid GeoJSON format - no features array found");
            return $countries;
        }

        error_log("Parsing " . count($geoJsonData['features']) . " GeoJSON features...");

        foreach ($geoJsonData['features'] as $index => $feature) {
            if (!isset($feature['properties'])) {
                error_log("Feature $index has no properties, skipping");
                continue;
            }

            $props = $feature['properties'];

            // Extract country information from GeoJSON properties
            $countryCode = $props['ISO_A2'] ?? '';
            $countryName = $props['ADMIN'] ?? '';
            $isoA3 = $props['ISO_A3'] ?? '';
            $continent = $props['CONTINENT'] ?? '';

            // Skip if essential data is missing
            if (empty($countryCode) || empty($countryName)) {
                error_log("Feature $index missing essential data (code: '$countryCode', name: '$countryName'), skipping");
                continue;
            }

            // Calculate centroid coordinates
            $lat = $this->calculateCenterLat($props);
            $lng = $this->calculateCenterLng($props);

            $countries[] = [
                'code' => $countryCode,
                'name' => $countryName,
                'iso_a3' => $isoA3,
                'continent' => $continent,
                'lat' => $lat,
                'lng' => $lng
            ];
        }

        error_log("Successfully parsed " . count($countries) . " countries from GeoJSON");
        return $countries;
    }

    /**
     * Load countries from GeoNames API
     */
    private function loadFromGeonames()
    {
        if (!$this->geonamesUsername) {
            return null;
        }

        $url = "http://api.geonames.org/countryInfoJSON?username=" . $this->geonamesUsername;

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

        if (isset($data['geonames'])) {
            $countries = [];
            foreach ($data['geonames'] as $country) {
                $north = floatval($country['north']);
                $south = floatval($country['south']);
                $east = floatval($country['east']);
                $west = floatval($country['west']);

                $countries[] = [
                    'code' => $country['countryCode'],
                    'name' => $country['countryName'],
                    'iso_a3' => $country['isoAlpha3'],
                    'continent' => $country['continent'],
                    'lat' => $north - (($north - $south) / 2),
                    'lng' => $east - (($east - $west) / 2)
                ];
            }
            return $countries;
        }

        return null;
    }

    /**
     * Get static countries as final fallback
     */
    private function getStaticCountries()
    {
        // Return a minimal set of countries as absolute fallback
        $countries = [
            ['code' => 'US', 'name' => 'United States', 'iso_a3' => 'USA', 'continent' => 'North America', 'lat' => 39.8283, 'lng' => -98.5795],
            ['code' => 'CA', 'name' => 'Canada', 'iso_a3' => 'CAN', 'continent' => 'North America', 'lat' => 56.1304, 'lng' => -106.3468],
            ['code' => 'GB', 'name' => 'United Kingdom', 'iso_a3' => 'GBR', 'continent' => 'Europe', 'lat' => 55.3781, 'lng' => -3.4360],
            ['code' => 'DE', 'name' => 'Germany', 'iso_a3' => 'DEU', 'continent' => 'Europe', 'lat' => 51.1657, 'lng' => 10.4515],
            ['code' => 'FR', 'name' => 'France', 'iso_a3' => 'FRA', 'continent' => 'Europe', 'lat' => 46.2276, 'lng' => 2.2137],
            ['code' => 'IT', 'name' => 'Italy', 'iso_a3' => 'ITA', 'continent' => 'Europe', 'lat' => 41.8719, 'lng' => 12.5674],
            ['code' => 'ES', 'name' => 'Spain', 'iso_a3' => 'ESP', 'continent' => 'Europe', 'lat' => 40.4637, 'lng' => -3.7492],
            ['code' => 'AU', 'name' => 'Australia', 'iso_a3' => 'AUS', 'continent' => 'Oceania', 'lat' => -25.2744, 'lng' => 133.7751],
            ['code' => 'JP', 'name' => 'Japan', 'iso_a3' => 'JPN', 'continent' => 'Asia', 'lat' => 36.2048, 'lng' => 138.2529],
            ['code' => 'CN', 'name' => 'China', 'iso_a3' => 'CHN', 'continent' => 'Asia', 'lat' => 35.8617, 'lng' => 104.1954],
            ['code' => 'IN', 'name' => 'India', 'iso_a3' => 'IND', 'continent' => 'Asia', 'lat' => 20.5937, 'lng' => 78.9629],
            ['code' => 'BR', 'name' => 'Brazil', 'iso_a3' => 'BRA', 'continent' => 'South America', 'lat' => -14.2350, 'lng' => -51.9253],
            ['code' => 'AR', 'name' => 'Argentina', 'iso_a3' => 'ARG', 'continent' => 'South America', 'lat' => -38.4161, 'lng' => -63.6167],
            ['code' => 'MX', 'name' => 'Mexico', 'iso_a3' => 'MEX', 'continent' => 'North America', 'lat' => 23.6345, 'lng' => -102.5528],
            ['code' => 'RU', 'name' => 'Russia', 'iso_a3' => 'RUS', 'continent' => 'Europe', 'lat' => 61.5240, 'lng' => 105.3188]
        ];
        error_log("Returning " . count($countries) . " static countries as fallback");
        return $countries;
    }

    /**
     * Get comprehensive list of countries
     */
    private function getComprehensiveCountries()
    {
        // Return a comprehensive set of countries
        $countries = [
            // North America
            ['code' => 'US', 'name' => 'United States', 'iso_a3' => 'USA', 'continent' => 'North America', 'lat' => 39.8283, 'lng' => -98.5795],
            ['code' => 'CA', 'name' => 'Canada', 'iso_a3' => 'CAN', 'continent' => 'North America', 'lat' => 56.1304, 'lng' => -106.3468],
            ['code' => 'MX', 'name' => 'Mexico', 'iso_a3' => 'MEX', 'continent' => 'North America', 'lat' => 23.6345, 'lng' => -102.5528],
            ['code' => 'GT', 'name' => 'Guatemala', 'iso_a3' => 'GTM', 'continent' => 'North America', 'lat' => 15.7835, 'lng' => -90.2308],
            ['code' => 'CU', 'name' => 'Cuba', 'iso_a3' => 'CUB', 'continent' => 'North America', 'lat' => 21.5218, 'lng' => -77.7812],
            ['code' => 'JM', 'name' => 'Jamaica', 'iso_a3' => 'JAM', 'continent' => 'North America', 'lat' => 18.1096, 'lng' => -77.2975],
            ['code' => 'HT', 'name' => 'Haiti', 'iso_a3' => 'HTI', 'continent' => 'North America', 'lat' => 18.9712, 'lng' => -72.2852],
            ['code' => 'DO', 'name' => 'Dominican Republic', 'iso_a3' => 'DOM', 'continent' => 'North America', 'lat' => 18.7357, 'lng' => -70.1627],
            ['code' => 'CR', 'name' => 'Costa Rica', 'iso_a3' => 'CRI', 'continent' => 'North America', 'lat' => 9.7489, 'lng' => -83.7534],
            ['code' => 'PA', 'name' => 'Panama', 'iso_a3' => 'PAN', 'continent' => 'North America', 'lat' => 8.5380, 'lng' => -80.7821],

            // South America
            ['code' => 'BR', 'name' => 'Brazil', 'iso_a3' => 'BRA', 'continent' => 'South America', 'lat' => -14.2350, 'lng' => -51.9253],
            ['code' => 'AR', 'name' => 'Argentina', 'iso_a3' => 'ARG', 'continent' => 'South America', 'lat' => -38.4161, 'lng' => -63.6167],
            ['code' => 'CL', 'name' => 'Chile', 'iso_a3' => 'CHL', 'continent' => 'South America', 'lat' => -35.6751, 'lng' => -71.5430],
            ['code' => 'CO', 'name' => 'Colombia', 'iso_a3' => 'COL', 'continent' => 'South America', 'lat' => 4.5709, 'lng' => -74.2973],
            ['code' => 'PE', 'name' => 'Peru', 'iso_a3' => 'PER', 'continent' => 'South America', 'lat' => -9.1900, 'lng' => -75.0152],
            ['code' => 'VE', 'name' => 'Venezuela', 'iso_a3' => 'VEN', 'continent' => 'South America', 'lat' => 6.4238, 'lng' => -66.5897],
            ['code' => 'EC', 'name' => 'Ecuador', 'iso_a3' => 'ECU', 'continent' => 'South America', 'lat' => -1.8312, 'lng' => -78.1834],
            ['code' => 'BO', 'name' => 'Bolivia', 'iso_a3' => 'BOL', 'continent' => 'South America', 'lat' => -16.2902, 'lng' => -63.5887],
            ['code' => 'PY', 'name' => 'Paraguay', 'iso_a3' => 'PRY', 'continent' => 'South America', 'lat' => -23.4425, 'lng' => -58.4438],
            ['code' => 'UY', 'name' => 'Uruguay', 'iso_a3' => 'URY', 'continent' => 'South America', 'lat' => -32.5228, 'lng' => -55.7658],
            ['code' => 'GY', 'name' => 'Guyana', 'iso_a3' => 'GUY', 'continent' => 'South America', 'lat' => 4.8604, 'lng' => -58.9302],
            ['code' => 'SR', 'name' => 'Suriname', 'iso_a3' => 'SUR', 'continent' => 'South America', 'lat' => 3.9193, 'lng' => -56.0278],

            // Europe
            ['code' => 'GB', 'name' => 'United Kingdom', 'iso_a3' => 'GBR', 'continent' => 'Europe', 'lat' => 55.3781, 'lng' => -3.4360],
            ['code' => 'DE', 'name' => 'Germany', 'iso_a3' => 'DEU', 'continent' => 'Europe', 'lat' => 51.1657, 'lng' => 10.4515],
            ['code' => 'FR', 'name' => 'France', 'iso_a3' => 'FRA', 'continent' => 'Europe', 'lat' => 46.2276, 'lng' => 2.2137],
            ['code' => 'IT', 'name' => 'Italy', 'iso_a3' => 'ITA', 'continent' => 'Europe', 'lat' => 41.8719, 'lng' => 12.5674],
            ['code' => 'ES', 'name' => 'Spain', 'iso_a3' => 'ESP', 'continent' => 'Europe', 'lat' => 40.4637, 'lng' => -3.7492],
            ['code' => 'RU', 'name' => 'Russia', 'iso_a3' => 'RUS', 'continent' => 'Europe', 'lat' => 61.5240, 'lng' => 105.3188],
            ['code' => 'PL', 'name' => 'Poland', 'iso_a3' => 'POL', 'continent' => 'Europe', 'lat' => 51.9194, 'lng' => 19.1451],
            ['code' => 'NL', 'name' => 'Netherlands', 'iso_a3' => 'NLD', 'continent' => 'Europe', 'lat' => 52.1326, 'lng' => 5.2913],
            ['code' => 'BE', 'name' => 'Belgium', 'iso_a3' => 'BEL', 'continent' => 'Europe', 'lat' => 50.5039, 'lng' => 4.4699],
            ['code' => 'CH', 'name' => 'Switzerland', 'iso_a3' => 'CHE', 'continent' => 'Europe', 'lat' => 46.8182, 'lng' => 8.2275],
            ['code' => 'AT', 'name' => 'Austria', 'iso_a3' => 'AUT', 'continent' => 'Europe', 'lat' => 47.5162, 'lng' => 14.5501],
            ['code' => 'SE', 'name' => 'Sweden', 'iso_a3' => 'SWE', 'continent' => 'Europe', 'lat' => 60.1282, 'lng' => 18.6435],
            ['code' => 'NO', 'name' => 'Norway', 'iso_a3' => 'NOR', 'continent' => 'Europe', 'lat' => 60.4720, 'lng' => 8.4689],
            ['code' => 'DK', 'name' => 'Denmark', 'iso_a3' => 'DNK', 'continent' => 'Europe', 'lat' => 56.2639, 'lng' => 9.5018],
            ['code' => 'FI', 'name' => 'Finland', 'iso_a3' => 'FIN', 'continent' => 'Europe', 'lat' => 61.9241, 'lng' => 25.7482],
            ['code' => 'IE', 'name' => 'Ireland', 'iso_a3' => 'IRL', 'continent' => 'Europe', 'lat' => 53.4129, 'lng' => -8.2439],
            ['code' => 'PT', 'name' => 'Portugal', 'iso_a3' => 'PRT', 'continent' => 'Europe', 'lat' => 39.3999, 'lng' => -8.2245],
            ['code' => 'GR', 'name' => 'Greece', 'iso_a3' => 'GRC', 'continent' => 'Europe', 'lat' => 39.0742, 'lng' => 21.8243],
            ['code' => 'TR', 'name' => 'Turkey', 'iso_a3' => 'TUR', 'continent' => 'Europe', 'lat' => 38.9637, 'lng' => 35.2433],
            ['code' => 'UA', 'name' => 'Ukraine', 'iso_a3' => 'UKR', 'continent' => 'Europe', 'lat' => 48.3794, 'lng' => 31.1656],
            ['code' => 'RO', 'name' => 'Romania', 'iso_a3' => 'ROU', 'continent' => 'Europe', 'lat' => 45.9432, 'lng' => 24.9668],
            ['code' => 'BG', 'name' => 'Bulgaria', 'iso_a3' => 'BGR', 'continent' => 'Europe', 'lat' => 42.7339, 'lng' => 25.4858],
            ['code' => 'HR', 'name' => 'Croatia', 'iso_a3' => 'HRV', 'continent' => 'Europe', 'lat' => 45.1000, 'lng' => 15.2000],
            ['code' => 'RS', 'name' => 'Serbia', 'iso_a3' => 'SRB', 'continent' => 'Europe', 'lat' => 44.0165, 'lng' => 21.0059],
            ['code' => 'HU', 'name' => 'Hungary', 'iso_a3' => 'HUN', 'continent' => 'Europe', 'lat' => 47.1625, 'lng' => 19.5033],
            ['code' => 'CZ', 'name' => 'Czech Republic', 'iso_a3' => 'CZE', 'continent' => 'Europe', 'lat' => 49.8175, 'lng' => 15.4730],
            ['code' => 'SK', 'name' => 'Slovakia', 'iso_a3' => 'SVK', 'continent' => 'Europe', 'lat' => 48.6690, 'lng' => 19.6990],
            ['code' => 'SI', 'name' => 'Slovenia', 'iso_a3' => 'SVN', 'continent' => 'Europe', 'lat' => 46.1512, 'lng' => 14.9955],
            ['code' => 'LT', 'name' => 'Lithuania', 'iso_a3' => 'LTU', 'continent' => 'Europe', 'lat' => 55.1694, 'lng' => 23.8813],
            ['code' => 'LV', 'name' => 'Latvia', 'iso_a3' => 'LVA', 'continent' => 'Europe', 'lat' => 56.8796, 'lng' => 24.6032],
            ['code' => 'EE', 'name' => 'Estonia', 'iso_a3' => 'EST', 'continent' => 'Europe', 'lat' => 58.5953, 'lng' => 25.0136],
            ['code' => 'BY', 'name' => 'Belarus', 'iso_a3' => 'BLR', 'continent' => 'Europe', 'lat' => 53.7098, 'lng' => 27.9534],
            ['code' => 'MD', 'name' => 'Moldova', 'iso_a3' => 'MDA', 'continent' => 'Europe', 'lat' => 47.4116, 'lng' => 28.3699],

            // Asia
            ['code' => 'CN', 'name' => 'China', 'iso_a3' => 'CHN', 'continent' => 'Asia', 'lat' => 35.8617, 'lng' => 104.1954],
            ['code' => 'IN', 'name' => 'India', 'iso_a3' => 'IND', 'continent' => 'Asia', 'lat' => 20.5937, 'lng' => 78.9629],
            ['code' => 'JP', 'name' => 'Japan', 'iso_a3' => 'JPN', 'continent' => 'Asia', 'lat' => 36.2048, 'lng' => 138.2529],
            ['code' => 'KR', 'name' => 'South Korea', 'iso_a3' => 'KOR', 'continent' => 'Asia', 'lat' => 35.9078, 'lng' => 127.7669],
            ['code' => 'KP', 'name' => 'North Korea', 'iso_a3' => 'PRK', 'continent' => 'Asia', 'lat' => 40.3399, 'lng' => 127.5101],
            ['code' => 'TH', 'name' => 'Thailand', 'iso_a3' => 'THA', 'continent' => 'Asia', 'lat' => 15.8700, 'lng' => 100.9925],
            ['code' => 'VN', 'name' => 'Vietnam', 'iso_a3' => 'VNM', 'continent' => 'Asia', 'lat' => 14.0583, 'lng' => 108.2772],
            ['code' => 'ID', 'name' => 'Indonesia', 'iso_a3' => 'IDN', 'continent' => 'Asia', 'lat' => -0.7893, 'lng' => 113.9213],
            ['code' => 'MY', 'name' => 'Malaysia', 'iso_a3' => 'MYS', 'continent' => 'Asia', 'lat' => 4.2105, 'lng' => 101.9758],
            ['code' => 'SG', 'name' => 'Singapore', 'iso_a3' => 'SGP', 'continent' => 'Asia', 'lat' => 1.3521, 'lng' => 103.8198],
            ['code' => 'PH', 'name' => 'Philippines', 'iso_a3' => 'PHL', 'continent' => 'Asia', 'lat' => 12.8797, 'lng' => 121.7740],
            ['code' => 'MM', 'name' => 'Myanmar', 'iso_a3' => 'MMR', 'continent' => 'Asia', 'lat' => 21.9162, 'lng' => 95.9560],
            ['code' => 'KH', 'name' => 'Cambodia', 'iso_a3' => 'KHM', 'continent' => 'Asia', 'lat' => 12.5657, 'lng' => 104.9910],
            ['code' => 'LA', 'name' => 'Laos', 'iso_a3' => 'LAO', 'continent' => 'Asia', 'lat' => 19.8563, 'lng' => 102.4955],
            ['code' => 'BD', 'name' => 'Bangladesh', 'iso_a3' => 'BGD', 'continent' => 'Asia', 'lat' => 23.6850, 'lng' => 90.3563],
            ['code' => 'PK', 'name' => 'Pakistan', 'iso_a3' => 'PAK', 'continent' => 'Asia', 'lat' => 30.3753, 'lng' => 69.3451],
            ['code' => 'AF', 'name' => 'Afghanistan', 'iso_a3' => 'AFG', 'continent' => 'Asia', 'lat' => 33.9391, 'lng' => 67.7100],
            ['code' => 'IR', 'name' => 'Iran', 'iso_a3' => 'IRN', 'continent' => 'Asia', 'lat' => 32.4279, 'lng' => 53.6880],
            ['code' => 'IQ', 'name' => 'Iraq', 'iso_a3' => 'IRQ', 'continent' => 'Asia', 'lat' => 33.2232, 'lng' => 43.6793],
            ['code' => 'SA', 'name' => 'Saudi Arabia', 'iso_a3' => 'SAU', 'continent' => 'Asia', 'lat' => 23.8859, 'lng' => 45.0792],
            ['code' => 'AE', 'name' => 'United Arab Emirates', 'iso_a3' => 'ARE', 'continent' => 'Asia', 'lat' => 23.4241, 'lng' => 53.8478],
            ['code' => 'IL', 'name' => 'Israel', 'iso_a3' => 'ISR', 'continent' => 'Asia', 'lat' => 31.0461, 'lng' => 34.8516],
            ['code' => 'JO', 'name' => 'Jordan', 'iso_a3' => 'JOR', 'continent' => 'Asia', 'lat' => 30.5852, 'lng' => 36.2384],
            ['code' => 'LB', 'name' => 'Lebanon', 'iso_a3' => 'LBN', 'continent' => 'Asia', 'lat' => 33.8547, 'lng' => 35.8623],
            ['code' => 'SY', 'name' => 'Syria', 'iso_a3' => 'SYR', 'continent' => 'Asia', 'lat' => 34.8021, 'lng' => 38.9968],
            ['code' => 'KZ', 'name' => 'Kazakhstan', 'iso_a3' => 'KAZ', 'continent' => 'Asia', 'lat' => 48.0196, 'lng' => 66.9237],
            ['code' => 'UZ', 'name' => 'Uzbekistan', 'iso_a3' => 'UZB', 'continent' => 'Asia', 'lat' => 41.3775, 'lng' => 64.5853],
            ['code' => 'KG', 'name' => 'Kyrgyzstan', 'iso_a3' => 'KGZ', 'continent' => 'Asia', 'lat' => 41.2044, 'lng' => 74.7661],
            ['code' => 'TJ', 'name' => 'Tajikistan', 'iso_a3' => 'TJK', 'continent' => 'Asia', 'lat' => 38.8610, 'lng' => 71.2761],
            ['code' => 'TM', 'name' => 'Turkmenistan', 'iso_a3' => 'TKM', 'continent' => 'Asia', 'lat' => 38.9697, 'lng' => 59.5563],
            ['code' => 'MN', 'name' => 'Mongolia', 'iso_a3' => 'MNG', 'continent' => 'Asia', 'lat' => 46.8625, 'lng' => 103.8467],

            // Africa
            ['code' => 'ZA', 'name' => 'South Africa', 'iso_a3' => 'ZAF', 'continent' => 'Africa', 'lat' => -30.5595, 'lng' => 22.9375],
            ['code' => 'NG', 'name' => 'Nigeria', 'iso_a3' => 'NGA', 'continent' => 'Africa', 'lat' => 9.0820, 'lng' => 8.6753],
            ['code' => 'EG', 'name' => 'Egypt', 'iso_a3' => 'EGY', 'continent' => 'Africa', 'lat' => 26.0975, 'lng' => 30.0444],
            ['code' => 'KE', 'name' => 'Kenya', 'iso_a3' => 'KEN', 'continent' => 'Africa', 'lat' => -0.0236, 'lng' => 37.9062],
            ['code' => 'ET', 'name' => 'Ethiopia', 'iso_a3' => 'ETH', 'continent' => 'Africa', 'lat' => 9.1450, 'lng' => 40.4897],
            ['code' => 'GH', 'name' => 'Ghana', 'iso_a3' => 'GHA', 'continent' => 'Africa', 'lat' => 7.9465, 'lng' => -1.0232],
            ['code' => 'MA', 'name' => 'Morocco', 'iso_a3' => 'MAR', 'continent' => 'Africa', 'lat' => 31.6295, 'lng' => -7.9811],
            ['code' => 'TN', 'name' => 'Tunisia', 'iso_a3' => 'TUN', 'continent' => 'Africa', 'lat' => 33.8869, 'lng' => 9.5375],
            ['code' => 'DZ', 'name' => 'Algeria', 'iso_a3' => 'DZA', 'continent' => 'Africa', 'lat' => 28.0339, 'lng' => 1.6596],
            ['code' => 'LY', 'name' => 'Libya', 'iso_a3' => 'LBY', 'continent' => 'Africa', 'lat' => 26.3351, 'lng' => 17.2283],
            ['code' => 'SD', 'name' => 'Sudan', 'iso_a3' => 'SDN', 'continent' => 'Africa', 'lat' => 12.8628, 'lng' => 30.2176],
            ['code' => 'UG', 'name' => 'Uganda', 'iso_a3' => 'UGA', 'continent' => 'Africa', 'lat' => 1.3733, 'lng' => 32.2903],
            ['code' => 'TZ', 'name' => 'Tanzania', 'iso_a3' => 'TZA', 'continent' => 'Africa', 'lat' => -6.3690, 'lng' => 34.8888],
            ['code' => 'ZW', 'name' => 'Zimbabwe', 'iso_a3' => 'ZWE', 'continent' => 'Africa', 'lat' => -19.0154, 'lng' => 29.1549],
            ['code' => 'ZM', 'name' => 'Zambia', 'iso_a3' => 'ZMB', 'continent' => 'Africa', 'lat' => -13.1339, 'lng' => 27.8493],
            ['code' => 'BW', 'name' => 'Botswana', 'iso_a3' => 'BWA', 'continent' => 'Africa', 'lat' => -22.3285, 'lng' => 24.6849],
            ['code' => 'NA', 'name' => 'Namibia', 'iso_a3' => 'NAM', 'continent' => 'Africa', 'lat' => -22.9576, 'lng' => 18.4904],
            ['code' => 'AO', 'name' => 'Angola', 'iso_a3' => 'AGO', 'continent' => 'Africa', 'lat' => -11.2027, 'lng' => 17.8739],
            ['code' => 'MZ', 'name' => 'Mozambique', 'iso_a3' => 'MOZ', 'continent' => 'Africa', 'lat' => -18.6657, 'lng' => 35.5296],
            ['code' => 'MG', 'name' => 'Madagascar', 'iso_a3' => 'MDG', 'continent' => 'Africa', 'lat' => -18.7669, 'lng' => 46.8691],
            ['code' => 'CM', 'name' => 'Cameroon', 'iso_a3' => 'CMR', 'continent' => 'Africa', 'lat' => 7.3697, 'lng' => 12.3547],
            ['code' => 'CI', 'name' => 'Côte d\'Ivoire', 'iso_a3' => 'CIV', 'continent' => 'Africa', 'lat' => 7.5400, 'lng' => -5.5471],
            ['code' => 'SN', 'name' => 'Senegal', 'iso_a3' => 'SEN', 'continent' => 'Africa', 'lat' => 14.4974, 'lng' => -14.4524],
            ['code' => 'ML', 'name' => 'Mali', 'iso_a3' => 'MLI', 'continent' => 'Africa', 'lat' => 17.5707, 'lng' => -3.9962],
            ['code' => 'BF', 'name' => 'Burkina Faso', 'iso_a3' => 'BFA', 'continent' => 'Africa', 'lat' => 12.2383, 'lng' => -1.5616],
            ['code' => 'NE', 'name' => 'Niger', 'iso_a3' => 'NER', 'continent' => 'Africa', 'lat' => 17.6078, 'lng' => 8.0817],
            ['code' => 'TD', 'name' => 'Chad', 'iso_a3' => 'TCD', 'continent' => 'Africa', 'lat' => 15.4542, 'lng' => 18.7322],
            ['code' => 'CF', 'name' => 'Central African Republic', 'iso_a3' => 'CAF', 'continent' => 'Africa', 'lat' => 6.6111, 'lng' => 20.9394],
            ['code' => 'CD', 'name' => 'Democratic Republic of the Congo', 'iso_a3' => 'COD', 'continent' => 'Africa', 'lat' => -4.0383, 'lng' => 21.7587],
            ['code' => 'CG', 'name' => 'Republic of the Congo', 'iso_a3' => 'COG', 'continent' => 'Africa', 'lat' => -0.2280, 'lng' => 15.8277],
            ['code' => 'GA', 'name' => 'Gabon', 'iso_a3' => 'GAB', 'continent' => 'Africa', 'lat' => -0.8037, 'lng' => 11.6094],
            ['code' => 'GQ', 'name' => 'Equatorial Guinea', 'iso_a3' => 'GNQ', 'continent' => 'Africa', 'lat' => 1.6508, 'lng' => 10.2679],
            ['code' => 'ST', 'name' => 'São Tomé and Príncipe', 'iso_a3' => 'STP', 'continent' => 'Africa', 'lat' => 0.1864, 'lng' => 6.6131],
            ['code' => 'RW', 'name' => 'Rwanda', 'iso_a3' => 'RWA', 'continent' => 'Africa', 'lat' => -1.9403, 'lng' => 29.8739],
            ['code' => 'BI', 'name' => 'Burundi', 'iso_a3' => 'BDI', 'continent' => 'Africa', 'lat' => -3.3731, 'lng' => 29.9189],
            ['code' => 'DJ', 'name' => 'Djibouti', 'iso_a3' => 'DJI', 'continent' => 'Africa', 'lat' => 11.8251, 'lng' => 42.5903],
            ['code' => 'SO', 'name' => 'Somalia', 'iso_a3' => 'SOM', 'continent' => 'Africa', 'lat' => 5.1521, 'lng' => 46.1996],
            ['code' => 'ER', 'name' => 'Eritrea', 'iso_a3' => 'ERI', 'continent' => 'Africa', 'lat' => 15.1794, 'lng' => 39.7823],

            // Oceania
            ['code' => 'AU', 'name' => 'Australia', 'iso_a3' => 'AUS', 'continent' => 'Oceania', 'lat' => -25.2744, 'lng' => 133.7751],
            ['code' => 'NZ', 'name' => 'New Zealand', 'iso_a3' => 'NZL', 'continent' => 'Oceania', 'lat' => -40.9006, 'lng' => 174.8860],
            ['code' => 'FJ', 'name' => 'Fiji', 'iso_a3' => 'FJI', 'continent' => 'Oceania', 'lat' => -16.5788, 'lng' => 179.4144],
            ['code' => 'PG', 'name' => 'Papua New Guinea', 'iso_a3' => 'PNG', 'continent' => 'Oceania', 'lat' => -6.3150, 'lng' => 143.9555],
            ['code' => 'SB', 'name' => 'Solomon Islands', 'iso_a3' => 'SLB', 'continent' => 'Oceania', 'lat' => -9.6457, 'lng' => 160.1562],
            ['code' => 'VU', 'name' => 'Vanuatu', 'iso_a3' => 'VUT', 'continent' => 'Oceania', 'lat' => -15.3767, 'lng' => 166.9592],
            ['code' => 'NC', 'name' => 'New Caledonia', 'iso_a3' => 'NCL', 'continent' => 'Oceania', 'lat' => -20.9043, 'lng' => 165.6180],
            ['code' => 'PF', 'name' => 'French Polynesia', 'iso_a3' => 'PYF', 'continent' => 'Oceania', 'lat' => -17.6797, 'lng' => -149.4068],
            ['code' => 'WS', 'name' => 'Samoa', 'iso_a3' => 'WSM', 'continent' => 'Oceania', 'lat' => -13.7590, 'lng' => -172.1046],
            ['code' => 'TO', 'name' => 'Tonga', 'iso_a3' => 'TON', 'continent' => 'Oceania', 'lat' => -21.1789, 'lng' => -175.1982],
            ['code' => 'KI', 'name' => 'Kiribati', 'iso_a3' => 'KIR', 'continent' => 'Oceania', 'lat' => -3.3704, 'lng' => -168.7340],
            ['code' => 'TV', 'name' => 'Tuvalu', 'iso_a3' => 'TUV', 'continent' => 'Oceania', 'lat' => -7.1095, 'lng' => 177.6493],
            ['code' => 'NR', 'name' => 'Nauru', 'iso_a3' => 'NRU', 'continent' => 'Oceania', 'lat' => -0.5228, 'lng' => 166.9315],
            ['code' => 'PW', 'name' => 'Palau', 'iso_a3' => 'PLW', 'continent' => 'Oceania', 'lat' => 7.5150, 'lng' => 134.5825],
            ['code' => 'FM', 'name' => 'Micronesia', 'iso_a3' => 'FSM', 'continent' => 'Oceania', 'lat' => 7.4256, 'lng' => 150.5508],
            ['code' => 'MH', 'name' => 'Marshall Islands', 'iso_a3' => 'MHL', 'continent' => 'Oceania', 'lat' => 7.1315, 'lng' => 171.1845]
        ];
        error_log("Returning " . count($countries) . " comprehensive countries");
        return $countries;
    }

    /**
     * Calculate center latitude from bounding box
     */
    private function calculateCenterLat($props)
    {
        $north = floatval($props['north'] ?? $props['NORTH'] ?? 0);
        $south = floatval($props['south'] ?? $props['SOUTH'] ?? 0);
        return $north - (($north - $south) / 2);
    }

    /**
     * Calculate center longitude from bounding box
     */
    private function calculateCenterLng($props)
    {
        $east = floatval($props['east'] ?? $props['EAST'] ?? 0);
        $west = floatval($props['west'] ?? $props['WEST'] ?? 0);
        return $east - (($east - $west) / 2);
    }

    /**
     * Format countries response
     */
    private function formatCountriesResponse($countries, $source)
    {
        if (!is_array($countries)) {
            $countries = [];
        }
        return [
            'success' => true,
            'countries' => $countries,
            'count' => count($countries),
            'source' => $source,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Get country info
     */
    public function getCountryInfo($countryCode)
    {
        try {
            // Try GeoNames first
            if (Config::isApiKeyConfigured('geonames')) {
                $geonamesData = $this->getCountryInfoFromGeonames($countryCode);
                if ($geonamesData) {
                    return $this->formatCountryInfoResponse($geonamesData, 'GeoNames.org');
                }
            }

            // Fallback to static data
            $staticData = $this->getStaticCountryInfo($countryCode);
            if ($staticData) {
                return $this->formatCountryInfoResponse($staticData, 'Static Data');
            }

            return [
                'success' => false,
                'error' => 'Country not found',
                'source' => 'None'
            ];

        } catch (Exception $e) {
            error_log("Country Info API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Failed to load country info',
                'source' => 'Error'
            ];
        }
    }

    /**
     * Get country info from GeoNames
     */
    private function getCountryInfoFromGeonames($countryCode)
    {
        if (!$this->geonamesUsername) {
            return null;
        }

        $url = "http://api.geonames.org/countryInfoJSON?username=" . $this->geonamesUsername . "&country=" . $countryCode;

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
            $country = $data['geonames'][0];
            return [
                'name' => $country['countryName'],
                'iso_a2' => $country['countryCode'],
                'iso_a3' => $country['isoAlpha3'],
                'continent' => $country['continent'],
                'capital' => $country['capital'],
                'population' => number_format($country['population']),
                'population_raw' => intval($country['population']),
                'area' => number_format($country['areaInSqKm']) . ' km²',
                'area_raw' => floatval($country['areaInSqKm']),
                'currency' => $country['currencyCode'],
                'language' => $country['languages'],
                'phone' => $this->getPhoneCodeForCountry($country['countryCode']),
                'neighbours' => $country['neighbours'] ?? '',
                'postal_code_format' => $country['postalCodeFormat'] ?? '',
                'data_source' => 'GeoNames.org'
            ];
        }

        return null;
    }

    /**
     * Get static country info as fallback
     */
    private function getStaticCountryInfo($countryCode)
    {
        $staticData = [
            'US' => [
                'name' => 'United States',
                'iso_a2' => 'US',
                'iso_a3' => 'USA',
                'continent' => 'North America',
                'capital' => 'Washington, D.C.',
                'population' => '331,002,651',
                'population_raw' => 331002651,
                'area' => '9,833,517 km²',
                'area_raw' => 9833517,
                'currency' => 'USD',
                'language' => 'English',
                'phone' => $this->getPhoneCodeForCountry('US'),
                'neighbours' => 'Canada, Mexico',
                'postal_code_format' => '#####-####',
                'data_source' => 'Static Data'
            ],
            'GB' => [
                'name' => 'United Kingdom',
                'iso_a2' => 'GB',
                'iso_a3' => 'GBR',
                'continent' => 'Europe',
                'capital' => 'London',
                'population' => '67,886,011',
                'population_raw' => 67886011,
                'area' => '242,495 km²',
                'area_raw' => 242495,
                'currency' => 'GBP',
                'language' => 'English',
                'phone' => $this->getPhoneCodeForCountry('GB'),
                'neighbours' => 'Ireland',
                'postal_code_format' => 'SW1A 1AA',
                'data_source' => 'Static Data'
            ],
            'CA' => [
                'name' => 'Canada',
                'iso_a2' => 'CA',
                'iso_a3' => 'CAN',
                'continent' => 'North America',
                'capital' => 'Ottawa',
                'population' => '37,742,154',
                'population_raw' => 37742154,
                'area' => '9,984,670 km²',
                'area_raw' => 9984670,
                'currency' => 'CAD',
                'language' => 'English, French',
                'phone' => $this->getPhoneCodeForCountry('CA'),
                'neighbours' => 'United States',
                'postal_code_format' => 'K1A 0A6',
                'data_source' => 'Static Data'
            ],
            'AU' => [
                'name' => 'Australia',
                'iso_a2' => 'AU',
                'iso_a3' => 'AUS',
                'continent' => 'Oceania',
                'capital' => 'Canberra',
                'population' => '25,499,884',
                'population_raw' => 25499884,
                'area' => '7,692,024 km²',
                'area_raw' => 7692024,
                'currency' => 'AUD',
                'language' => 'English',
                'phone' => $this->getPhoneCodeForCountry('AU'),
                'neighbours' => '',
                'postal_code_format' => '2000',
                'data_source' => 'Static Data'
            ],
            'DE' => [
                'name' => 'Germany',
                'iso_a2' => 'DE',
                'iso_a3' => 'DEU',
                'continent' => 'Europe',
                'capital' => 'Berlin',
                'population' => '83,783,942',
                'population_raw' => 83783942,
                'area' => '357,114 km²',
                'area_raw' => 357114,
                'currency' => 'EUR',
                'language' => 'German',
                'phone' => $this->getPhoneCodeForCountry('DE'),
                'neighbours' => 'Austria, Belgium, Czech Republic, Denmark, France, Luxembourg, Netherlands, Poland, Switzerland',
                'postal_code_format' => '10115',
                'data_source' => 'Static Data'
            ],
            'FR' => [
                'name' => 'France',
                'iso_a2' => 'FR',
                'iso_a3' => 'FRA',
                'continent' => 'Europe',
                'capital' => 'Paris',
                'population' => '65,273,511',
                'population_raw' => 65273511,
                'area' => '551,695 km²',
                'area_raw' => 551695,
                'currency' => 'EUR',
                'language' => 'French',
                'phone' => $this->getPhoneCodeForCountry('FR'),
                'neighbours' => 'Andorra, Belgium, Germany, Italy, Luxembourg, Monaco, Spain, Switzerland',
                'postal_code_format' => '75001',
                'data_source' => 'Static Data'
            ],
            'JP' => [
                'name' => 'Japan',
                'iso_a2' => 'JP',
                'iso_a3' => 'JPN',
                'continent' => 'Asia',
                'capital' => 'Tokyo',
                'population' => '126,476,461',
                'population_raw' => 126476461,
                'area' => '377,975 km²',
                'area_raw' => 377975,
                'currency' => 'JPY',
                'language' => 'Japanese',
                'phone' => $this->getPhoneCodeForCountry('JP'),
                'neighbours' => '',
                'postal_code_format' => '100-0001',
                'data_source' => 'Static Data'
            ],
            'CN' => [
                'name' => 'China',
                'iso_a2' => 'CN',
                'iso_a3' => 'CHN',
                'continent' => 'Asia',
                'capital' => 'Beijing',
                'population' => '1,439,323,776',
                'population_raw' => 1439323776,
                'area' => '9,596,961 km²',
                'area_raw' => 9596961,
                'currency' => 'CNY',
                'language' => 'Chinese',
                'phone' => $this->getPhoneCodeForCountry('CN'),
                'neighbours' => 'Afghanistan, Bhutan, India, Kazakhstan, North Korea, Kyrgyzstan, Laos, Mongolia, Myanmar, Nepal, Pakistan, Russia, Tajikistan, Vietnam',
                'postal_code_format' => '100000',
                'data_source' => 'Static Data'
            ],
            'IN' => [
                'name' => 'India',
                'iso_a2' => 'IN',
                'iso_a3' => 'IND',
                'continent' => 'Asia',
                'capital' => 'New Delhi',
                'population' => '1,380,004,385',
                'population_raw' => 1380004385,
                'area' => '3,287,263 km²',
                'area_raw' => 3287263,
                'currency' => 'INR',
                'language' => 'Hindi, English',
                'phone' => $this->getPhoneCodeForCountry('IN'),
                'neighbours' => 'Bangladesh, Bhutan, China, Myanmar, Nepal, Pakistan, Sri Lanka',
                'postal_code_format' => '110001',
                'data_source' => 'Static Data'
            ],
            'BR' => [
                'name' => 'Brazil',
                'iso_a2' => 'BR',
                'iso_a3' => 'BRA',
                'continent' => 'South America',
                'capital' => 'Brasília',
                'population' => '212,559,417',
                'population_raw' => 212559417,
                'area' => '8,515,767 km²',
                'area_raw' => 8515767,
                'currency' => 'BRL',
                'language' => 'Portuguese',
                'phone' => $this->getPhoneCodeForCountry('BR'),
                'neighbours' => 'Argentina, Bolivia, Colombia, French Guiana, Guyana, Paraguay, Peru, Suriname, Uruguay, Venezuela',
                'postal_code_format' => '70000-000',
                'data_source' => 'Static Data'
            ]
        ];

        return $staticData[$countryCode] ?? null;
    }

    /**
     * Format country info response
     */
    private function formatCountryInfoResponse($countryData, $source)
    {
        return [
            'success' => true,
            'data_source' => $source,
            'timestamp' => date('Y-m-d H:i:s'),
            ...$countryData
        ];
    }

    /**
     * Get country borders
     */
    public function getCountryBorders($countryCode)
    {
        try {
            $geoJsonPath = __DIR__ . '/../../../data/countryBorders.geo.json';

            if (file_exists($geoJsonPath)) {
                $geoJsonData = json_decode(file_get_contents($geoJsonPath), true);

                if ($geoJsonData && isset($geoJsonData['features'])) {
                    foreach ($geoJsonData['features'] as $feature) {
                        $props = $feature['properties'];
                        if (($props['ISO_A2'] ?? $props['iso_a2'] ?? '') === $countryCode) {
                            return [
                                'success' => true,
                                'geometry' => $feature['geometry'],
                                'properties' => $props,
                                'source' => 'Local GeoJSON'
                            ];
                        }
                    }
                }
            }

            return [
                'success' => false,
                'error' => 'Country borders not found',
                'source' => 'Local GeoJSON'
            ];

        } catch (Exception $e) {
            error_log("Country Borders API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Failed to load country borders',
                'source' => 'Local GeoJSON'
            ];
        }
    }

    /**
     * Test Box.com connection
     */
    public function testBoxComConnection()
    {
        try {
            error_log("Testing Box.com connection...");

            $boxUrl = 'https://app.box.com/s/z3rc88qc295us9ec7u9ih1sllh17zir4';

            // Test getting direct download URL
            $directUrl = $this->getBoxDirectDownloadUrl($boxUrl);

            if (!$directUrl) {
                return [
                    'success' => false,
                    'error' => 'Could not get direct download URL from Box.com',
                    'download_result' => 'Failed',
                    'url_tests' => [
                        'shared_link' => $boxUrl,
                        'direct_url' => null,
                        'status' => 'Failed to extract download URL'
                    ]
                ];
            }

            // Test downloading the file
            $fileContent = $this->downloadFileFromUrl($directUrl);

            if (!$fileContent) {
                return [
                    'success' => false,
                    'error' => 'Could not download file from Box.com',
                    'download_result' => 'Failed',
                    'url_tests' => [
                        'shared_link' => $boxUrl,
                        'direct_url' => $directUrl,
                        'status' => 'Failed to download file'
                    ]
                ];
            }

            // Test parsing the file
            $countries = $this->parseBoxComFile($fileContent);

            return [
                'success' => true,
                'download_result' => 'Success',
                'file_size' => strlen($fileContent),
                'countries_found' => $countries ? count($countries) : 0,
                'url_tests' => [
                    'shared_link' => $boxUrl,
                    'direct_url' => $directUrl,
                    'status' => 'Success'
                ],
                'sample_countries' => $countries ? array_slice($countries, 0, 5) : []
            ];

        } catch (Exception $e) {
            error_log("Box.com test error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'download_result' => 'Error',
                'url_tests' => [
                    'shared_link' => $boxUrl,
                    'direct_url' => null,
                    'status' => 'Exception: ' . $e->getMessage()
                ]
            ];
        }
    }

    /**
     * Get phone code for country
     */
    private function getPhoneCodeForCountry($countryCode)
    {
        $phoneCodes = [
            'AD' => '+376',
            'AE' => '+971',
            'AF' => '+93',
            'AG' => '+1-268',
            'AI' => '+1-264',
            'AL' => '+355',
            'AM' => '+374',
            'AO' => '+244',
            'AQ' => '+672',
            'AR' => '+54',
            'AS' => '+1-684',
            'AT' => '+43',
            'AU' => '+61',
            'AW' => '+297',
            'AX' => '+358-18',
            'AZ' => '+994',
            'BA' => '+387',
            'BB' => '+1-246',
            'BD' => '+880',
            'BE' => '+32',
            'BF' => '+226',
            'BG' => '+359',
            'BH' => '+973',
            'BI' => '+257',
            'BJ' => '+229',
            'BL' => '+590',
            'BM' => '+1-441',
            'BN' => '+673',
            'BO' => '+591',
            'BQ' => '+599',
            'BR' => '+55',
            'BS' => '+1-242',
            'BT' => '+975',
            'BV' => '+47',
            'BW' => '+267',
            'BY' => '+375',
            'BZ' => '+501',
            'CA' => '+1',
            'CC' => '+61',
            'CD' => '+243',
            'CF' => '+236',
            'CG' => '+242',
            'CH' => '+41',
            'CI' => '+225',
            'CK' => '+682',
            'CL' => '+56',
            'CM' => '+237',
            'CN' => '+86',
            'CO' => '+57',
            'CR' => '+506',
            'CU' => '+53',
            'CV' => '+238',
            'CW' => '+599',
            'CX' => '+61',
            'CY' => '+357',
            'CZ' => '+420',
            'DE' => '+49',
            'DJ' => '+253',
            'DK' => '+45',
            'DM' => '+1-767',
            'DO' => '+1-809',
            'DZ' => '+213',
            'EC' => '+593',
            'EE' => '+372',
            'EG' => '+20',
            'EH' => '+212',
            'ER' => '+291',
            'ES' => '+34',
            'ET' => '+251',
            'FI' => '+358',
            'FJ' => '+679',
            'FK' => '+500',
            'FM' => '+691',
            'FO' => '+298',
            'FR' => '+33',
            'GA' => '+241',
            'GB' => '+44',
            'GD' => '+1-473',
            'GE' => '+995',
            'GF' => '+594',
            'GG' => '+44-1481',
            'GH' => '+233',
            'GI' => '+350',
            'GL' => '+299',
            'GM' => '+220',
            'GN' => '+224',
            'GP' => '+590',
            'GQ' => '+240',
            'GR' => '+30',
            'GS' => '+500',
            'GT' => '+502',
            'GU' => '+1-671',
            'GW' => '+245',
            'GY' => '+592',
            'HK' => '+852',
            'HM' => '+672',
            'HN' => '+504',
            'HR' => '+385',
            'HT' => '+509',
            'HU' => '+36',
            'ID' => '+62',
            'IE' => '+353',
            'IL' => '+972',
            'IM' => '+44-1624',
            'IN' => '+91',
            'IO' => '+246',
            'IQ' => '+964',
            'IR' => '+98',
            'IS' => '+354',
            'IT' => '+39',
            'JE' => '+44-1534',
            'JM' => '+1-876',
            'JO' => '+962',
            'JP' => '+81',
            'KE' => '+254',
            'KG' => '+996',
            'KH' => '+855',
            'KI' => '+686',
            'KM' => '+269',
            'KN' => '+1-869',
            'KP' => '+850',
            'KR' => '+82',
            'KW' => '+965',
            'KY' => '+1-345',
            'KZ' => '+7',
            'LA' => '+856',
            'LB' => '+961',
            'LC' => '+1-758',
            'LI' => '+423',
            'LK' => '+94',
            'LR' => '+231',
            'LS' => '+266',
            'LT' => '+370',
            'LU' => '+352',
            'LV' => '+371',
            'LY' => '+218',
            'MA' => '+212',
            'MC' => '+377',
            'MD' => '+373',
            'ME' => '+382',
            'MF' => '+590',
            'MG' => '+261',
            'MH' => '+692',
            'MK' => '+389',
            'ML' => '+223',
            'MM' => '+95',
            'MN' => '+976',
            'MO' => '+853',
            'MP' => '+1-670',
            'MQ' => '+596',
            'MR' => '+222',
            'MS' => '+1-664',
            'MT' => '+356',
            'MU' => '+230',
            'MV' => '+960',
            'MW' => '+265',
            'MX' => '+52',
            'MY' => '+60',
            'MZ' => '+258',
            'NA' => '+264',
            'NC' => '+687',
            'NE' => '+227',
            'NF' => '+672',
            'NG' => '+234',
            'NI' => '+505',
            'NL' => '+31',
            'NO' => '+47',
            'NP' => '+977',
            'NR' => '+674',
            'NU' => '+683',
            'NZ' => '+64',
            'OM' => '+968',
            'PA' => '+507',
            'PE' => '+51',
            'PF' => '+689',
            'PG' => '+675',
            'PH' => '+63',
            'PK' => '+92',
            'PL' => '+48',
            'PM' => '+508',
            'PN' => '+64',
            'PR' => '+1-787',
            'PS' => '+970',
            'PT' => '+351',
            'PW' => '+680',
            'PY' => '+595',
            'QA' => '+974',
            'RE' => '+262',
            'RO' => '+40',
            'RS' => '+381',
            'RU' => '+7',
            'RW' => '+250',
            'SA' => '+966',
            'SB' => '+677',
            'SC' => '+248',
            'SD' => '+249',
            'SE' => '+46',
            'SG' => '+65',
            'SH' => '+290',
            'SI' => '+386',
            'SJ' => '+47',
            'SK' => '+421',
            'SL' => '+232',
            'SM' => '+378',
            'SN' => '+221',
            'SO' => '+252',
            'SR' => '+597',
            'SS' => '+211',
            'ST' => '+239',
            'SV' => '+503',
            'SX' => '+1-721',
            'SY' => '+963',
            'SZ' => '+268',
            'TC' => '+1-649',
            'TD' => '+235',
            'TF' => '+262',
            'TG' => '+228',
            'TH' => '+66',
            'TJ' => '+992',
            'TK' => '+690',
            'TL' => '+670',
            'TM' => '+993',
            'TN' => '+216',
            'TO' => '+676',
            'TR' => '+90',
            'TT' => '+1-868',
            'TV' => '+688',
            'TW' => '+886',
            'TZ' => '+255',
            'UA' => '+380',
            'UG' => '+256',
            'UM' => '+1',
            'US' => '+1',
            'UY' => '+598',
            'UZ' => '+998',
            'VA' => '+379',
            'VC' => '+1-784',
            'VE' => '+58',
            'VG' => '+1-284',
            'VI' => '+1-340',
            'VN' => '+84',
            'VU' => '+678',
            'WF' => '+681',
            'WS' => '+685',
            'YE' => '+967',
            'YT' => '+262',
            'ZA' => '+27',
            'ZM' => '+260',
            'ZW' => '+263'
        ];

        return $phoneCodes[$countryCode] ?? '';
    }
}

// Handle the request
$controller = new CountriesController();
$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        echo json_encode($controller->getCountriesList());
        break;

    case 'info':
        $code = $_GET['code'] ?? '';
        if ($code) {
            echo json_encode($controller->getCountryInfo($code));
        } else {
            echo json_encode(['success' => false, 'error' => 'Country code required']);
        }
        break;

    case 'borders':
        $code = $_GET['code'] ?? '';
        if ($code) {
            echo json_encode($controller->getCountryBorders($code));
        } else {
            echo json_encode(['success' => false, 'error' => 'Country code required']);
        }
        break;

    case 'test-box':
        echo json_encode($controller->testBoxComConnection());
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}
?>