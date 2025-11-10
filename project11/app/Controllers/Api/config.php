<?php
/**
 * Configuration API Controller
 * Provides configuration information to the frontend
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

class ConfigController
{

    /**
     * Get configuration information
     */
    public function getConfig()
    {
        try {
            $features = Config::getConfiguredFeatures();
            $apiKeys = $this->getApiKeysStatus();

            return [
                'success' => true,
                'features' => $features,
                'apiKeys' => $apiKeys,
                'app' => [
                    'name' => 'Gazetteer Portfolio Website',
                    'version' => '1.0.0',
                    'description' => 'A comprehensive country information and mapping application',
                    'author' => 'Portfolio Project'
                ],
                'timestamp' => date('Y-m-d H:i:s')
            ];

        } catch (Exception $e) {
            error_log("Config API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Failed to load configuration'
            ];
        }
    }

    /**
     * Get API keys status (without exposing actual keys)
     */
    private function getApiKeysStatus()
    {
        $services = [
            'openweather' => 'OpenWeatherMap',
            'opencage' => 'OpenCage Geocoding',
            'newsapi' => 'NewsAPI',
            'geonames' => 'Geonames',
            'exchangerate' => 'ExchangeRate-API',
            'openexchangerates' => 'OpenExchangeRates'
        ];

        $status = [];
        foreach ($services as $service => $name) {
            $status[$service] = [
                'name' => $name,
                'configured' => Config::isApiKeyConfigured($service),
                'endpoint' => $this->getServiceEndpoint($service)
            ];
        }

        return $status;
    }

    /**
     * Get service endpoint URL
     */
    private function getServiceEndpoint($service)
    {
        switch ($service) {
            case 'openweather':
                return Config::OPENWEATHER_BASE_URL;
            case 'opencage':
                return Config::OPENCAGE_BASE_URL;
            case 'newsapi':
                return Config::NEWSAPI_BASE_URL;
            case 'geonames':
                return Config::GEONAMES_BASE_URL;
            case 'exchangerate':
                return Config::EXCHANGERATE_BASE_URL;
            case 'openexchangerates':
                return Config::OPENEXCHANGERATES_BASE_URL;
            default:
                return '';
        }
    }
}

// Handle the request
$controller = new ConfigController();
$action = $_GET['action'] ?? 'config';

switch ($action) {
    case 'config':
        echo json_encode($controller->getConfig());
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}
?>