<?php
/**
 * Currency API Controller
 * Handles currency exchange operations using multiple APIs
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

class CurrencyController
{
    private $exchangerateApiKey;
    private $openexchangeratesApiKey;

    public function __construct()
    {
        $this->exchangerateApiKey = Config::getApiKey('exchangerate');
        $this->openexchangeratesApiKey = Config::getApiKey('openexchangerates');
    }

    /**
     * Get exchange rates
     */
    public function getExchangeRates($baseCurrency = 'USD')
    {
        try {
            // Try free ExchangeRate-API first (no API key required)
            $data = $this->fetchFromExchangeRateAPI($baseCurrency);
            if ($data) {
                return $this->formatExchangeRatesResponse($data, 'ExchangeRate-API (Free)');
            }

            // Try ExchangeRate-API with key if configured
            if (Config::isApiKeyConfigured('exchangerate')) {
                $data = $this->fetchFromExchangeRateAPI($baseCurrency, true);
                if ($data) {
                    return $this->formatExchangeRatesResponse($data, 'ExchangeRate-API (Pro)');
                }
            }

            // Try OpenExchangeRates
            if (Config::isApiKeyConfigured('openexchangerates')) {
                $data = $this->fetchFromOpenExchangeRates($baseCurrency);
                if ($data) {
                    return $this->formatExchangeRatesResponse($data, 'OpenExchangeRates');
                }
            }

            // Try alternative free API
            $data = $this->fetchFromFreeExchangeAPI($baseCurrency);
            if ($data) {
                return $this->formatExchangeRatesResponse($data, 'Free Exchange API');
            }

            // Fallback to static data only as last resort
            error_log("All exchange rate APIs failed, using static data");
            return $this->getStaticExchangeRates($baseCurrency);

        } catch (Exception $e) {
            error_log("Currency API Error: " . $e->getMessage());
            return $this->getStaticExchangeRates($baseCurrency);
        }
    }

    /**
     * Get currency list
     */
    public function getCurrencies()
    {
        try {
            // Try OpenExchangeRates for currency list
            if (Config::isApiKeyConfigured('openexchangerates')) {
                $data = $this->fetchCurrenciesFromOpenExchangeRates();
                if ($data) {
                    return [
                        'success' => true,
                        'currencies' => $data,
                        'source' => 'OpenExchangeRates',
                        'timestamp' => date('Y-m-d H:i:s')
                    ];
                }
            }

            // Fallback to static currency list
            return $this->getStaticCurrencies();

        } catch (Exception $e) {
            error_log("Currency List API Error: " . $e->getMessage());
            return $this->getStaticCurrencies();
        }
    }

    /**
     * Get country currency information
     */
    public function getCountryCurrency($countryCode)
    {
        try {
            // Get currency code for country (try GeoNames first, then fallback)
            $currencyCode = $this->getCurrencyCodeForCountryFromGeonames($countryCode);

            if (!$currencyCode) {
                $currencyCode = $this->getCurrencyCodeForCountry($countryCode);
            }

            if (!$currencyCode) {
                return [
                    'success' => false,
                    'error' => 'Currency not found for country'
                ];
            }

            // Get live exchange rate
            $exchangeData = $this->getExchangeRates('USD');

            if ($exchangeData['success'] && isset($exchangeData['rates'][$currencyCode])) {
                $rate = $exchangeData['rates'][$currencyCode];
                $currencyInfo = $this->getCurrencyInfo($currencyCode);

                return [
                    'success' => true,
                    'currency_code' => $currencyCode,
                    'currency_name' => $currencyInfo['name'],
                    'currency_symbol' => $currencyInfo['symbol'],
                    'exchange_rate_to_usd' => $rate,
                    'last_updated' => $exchangeData['date'] ?? date('Y-m-d'),
                    'source' => $exchangeData['source'] ?? 'Live API',
                    'geonames_integration' => true
                ];
            }

            return [
                'success' => false,
                'error' => 'Exchange rate not available from live APIs'
            ];

        } catch (Exception $e) {
            error_log("Country Currency API Error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Failed to get currency information'
            ];
        }
    }

    /**
     * Fetch from ExchangeRate-API
     */
    private function fetchFromExchangeRateAPI($baseCurrency, $usePro = false)
    {
        if ($usePro && $this->exchangerateApiKey) {
            $url = "https://v6.exchangerate-api.com/v6/" . $this->exchangerateApiKey . "/latest/" . $baseCurrency;
        } else {
            $url = "https://api.exchangerate-api.com/v4/latest/" . $baseCurrency;
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => 10,
                'method' => 'GET',
                'header' => 'User-Agent: Gazetteer/1.0'
            ]
        ]);

        $response = file_get_contents($url, false, $context);

        if ($response === false) {
            error_log("ExchangeRate-API request failed for: " . $url);
            return null;
        }

        $data = json_decode($response, true);

        if (!$data || isset($data['error'])) {
            error_log("ExchangeRate-API error: " . ($data['error'] ?? 'Invalid response'));
            return null;
        }

        return $data;
    }

    /**
     * Fetch from OpenExchangeRates
     */
    private function fetchFromOpenExchangeRates($baseCurrency)
    {
        $url = "https://openexchangerates.org/api/latest.json?app_id=" . $this->openexchangeratesApiKey . "&base=" . $baseCurrency;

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

        return json_decode($response, true);
    }

    /**
     * Fetch currencies from OpenExchangeRates
     */
    private function fetchCurrenciesFromOpenExchangeRates()
    {
        $url = "https://openexchangerates.org/api/currencies.json?app_id=" . $this->openexchangeratesApiKey;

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

        return json_decode($response, true);
    }

    /**
     * Fetch from free exchange rate API
     */
    private function fetchFromFreeExchangeAPI($baseCurrency)
    {
        // Try multiple free APIs
        $apis = [
            "https://api.fxratesapi.com/latest?base=" . $baseCurrency,
            "https://api.exchangerate.host/latest?base=" . $baseCurrency,
            "https://api.currencyapi.com/v3/latest?apikey=free&base_currency=" . $baseCurrency
        ];

        foreach ($apis as $url) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 8,
                    'method' => 'GET',
                    'header' => 'User-Agent: Gazetteer/1.0'
                ]
            ]);

            $response = file_get_contents($url, false, $context);

            if ($response !== false) {
                $data = json_decode($response, true);

                if ($data && isset($data['rates'])) {
                    error_log("Successfully fetched from free API: " . $url);
                    return $data;
                }
            }
        }

        return null;
    }

    /**
     * Format exchange rates response
     */
    private function formatExchangeRatesResponse($data, $source)
    {
        return [
            'success' => true,
            'base' => $data['base'] ?? 'USD',
            'date' => $data['date'] ?? date('Y-m-d'),
            'rates' => $data['rates'] ?? [],
            'source' => $source,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Get static exchange rates as fallback
     */
    private function getStaticExchangeRates($baseCurrency)
    {
        $staticRates = [
            'USD' => 1.0,
            'EUR' => 0.85,
            'GBP' => 0.79,
            'JPY' => 110.0,
            'CAD' => 1.35,
            'AUD' => 1.52,
            'CHF' => 0.92,
            'CNY' => 6.45,
            'INR' => 74.5,
            'BRL' => 5.2,
            'MXN' => 20.1,
            'ZAR' => 14.7,
            'KRW' => 1180.0,
            'SGD' => 1.35,
            'NZD' => 1.42,
            'NOK' => 8.5,
            'SEK' => 8.7,
            'DKK' => 6.3,
            'PLN' => 3.9,
            'CZK' => 21.5,
            'HUF' => 300.0,
            'RON' => 4.2,
            'BGN' => 1.66,
            'HRK' => 6.4,
            'RSD' => 100.0,
            'UAH' => 27.0,
            'TRY' => 8.5,
            'RUB' => 73.8,
            'ILS' => 3.2,
            'AED' => 3.67,
            'SAR' => 3.75,
            'QAR' => 3.64,
            'KWD' => 0.30,
            'BHD' => 0.38,
            'OMR' => 0.38,
            'JOD' => 0.71,
            'LBP' => 1500.0,
            'EGP' => 15.7,
            'MAD' => 9.0,
            'TND' => 2.8,
            'DZD' => 135.0,
            'LYD' => 4.5,
            'ETB' => 43.5,
            'NGN' => 410.0,
            'GHS' => 5.8,
            'UGX' => 3500.0,
            'TZS' => 2300.0,
            'KES' => 110.0,
            'ZMW' => 18.5,
            'BWP' => 11.0,
            'NAD' => 14.7,
            'SZL' => 14.7,
            'LSL' => 14.7,
            'MWK' => 820.0,
            'ZWL' => 361.0,
            'AOA' => 650.0,
            'MZN' => 63.0,
            'STN' => 21.0,
            'CVE' => 101.0,
            'XOF' => 550.0,
            'XAF' => 550.0,
            'XPF' => 100.0,
            'SCR' => 13.5,
            'MUR' => 40.0
        ];

        return [
            'success' => true,
            'base' => $baseCurrency,
            'date' => date('Y-m-d'),
            'rates' => $staticRates,
            'source' => 'Static Data',
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Get static currencies list
     */
    private function getStaticCurrencies()
    {
        $currencies = [
            'USD' => 'United States Dollar',
            'EUR' => 'Euro',
            'GBP' => 'British Pound Sterling',
            'JPY' => 'Japanese Yen',
            'CAD' => 'Canadian Dollar',
            'AUD' => 'Australian Dollar',
            'CHF' => 'Swiss Franc',
            'CNY' => 'Chinese Yuan',
            'INR' => 'Indian Rupee',
            'BRL' => 'Brazilian Real',
            'MXN' => 'Mexican Peso',
            'ZAR' => 'South African Rand',
            'KRW' => 'South Korean Won',
            'SGD' => 'Singapore Dollar',
            'NZD' => 'New Zealand Dollar',
            'NOK' => 'Norwegian Krone',
            'SEK' => 'Swedish Krona',
            'DKK' => 'Danish Krone',
            'PLN' => 'Polish Zloty',
            'CZK' => 'Czech Republic Koruna',
            'HUF' => 'Hungarian Forint',
            'RON' => 'Romanian Leu',
            'BGN' => 'Bulgarian Lev',
            'HRK' => 'Croatian Kuna',
            'RSD' => 'Serbian Dinar',
            'UAH' => 'Ukrainian Hryvnia',
            'TRY' => 'Turkish Lira',
            'RUB' => 'Russian Ruble',
            'ILS' => 'Israeli New Sheqel',
            'AED' => 'United Arab Emirates Dirham',
            'SAR' => 'Saudi Riyal',
            'QAR' => 'Qatari Rial',
            'KWD' => 'Kuwaiti Dinar',
            'BHD' => 'Bahraini Dinar',
            'OMR' => 'Omani Rial',
            'JOD' => 'Jordanian Dinar',
            'LBP' => 'Lebanese Pound',
            'EGP' => 'Egyptian Pound',
            'MAD' => 'Moroccan Dirham',
            'TND' => 'Tunisian Dinar',
            'DZD' => 'Algerian Dinar',
            'LYD' => 'Libyan Dinar',
            'ETB' => 'Ethiopian Birr',
            'NGN' => 'Nigerian Naira',
            'GHS' => 'Ghanaian Cedi',
            'UGX' => 'Ugandan Shilling',
            'TZS' => 'Tanzanian Shilling',
            'KES' => 'Kenyan Shilling',
            'ZMW' => 'Zambian Kwacha',
            'BWP' => 'Botswanan Pula',
            'NAD' => 'Namibian Dollar',
            'SZL' => 'Swazi Lilangeni',
            'LSL' => 'Lesotho Loti',
            'MWK' => 'Malawian Kwacha',
            'ZWL' => 'Zimbabwean Dollar',
            'AOA' => 'Angolan Kwanza',
            'MZN' => 'Mozambican Metical',
            'STN' => 'São Tomé and Príncipe Dobra',
            'CVE' => 'Cape Verdean Escudo',
            'XOF' => 'CFA Franc BCEAO',
            'XAF' => 'CFA Franc BEAC',
            'XPF' => 'CFP Franc',
            'SCR' => 'Seychellois Rupee',
            'MUR' => 'Mauritian Rupee'
        ];

        return [
            'success' => true,
            'currencies' => $currencies,
            'source' => 'Static Data',
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Get currency code for country from GeoNames
     */
    private function getCurrencyCodeForCountryFromGeonames($countryCode)
    {
        try {
            $geonamesUsername = Config::getApiKey('geonames');
            if (!$geonamesUsername) {
                return null;
            }

            $url = "http://api.geonames.org/countryInfoJSON?username=" . $geonamesUsername . "&country=" . $countryCode;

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

            if (isset($data['geonames'][0]['currencyCode'])) {
                $currencyCode = $data['geonames'][0]['currencyCode'];
                error_log("GeoNames currency for {$countryCode}: {$currencyCode}");
                return $currencyCode;
            }

            return null;

        } catch (Exception $e) {
            error_log("GeoNames currency lookup error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get currency code for country
     */
    private function getCurrencyCodeForCountry($countryCode)
    {
        $countryCurrencies = [
            'US' => 'USD',
            'GB' => 'GBP',
            'CA' => 'CAD',
            'AU' => 'AUD',
            'DE' => 'EUR',
            'FR' => 'EUR',
            'IT' => 'EUR',
            'ES' => 'EUR',
            'JP' => 'JPY',
            'CN' => 'CNY',
            'IN' => 'INR',
            'BR' => 'BRL',
            'RU' => 'RUB',
            'ZA' => 'ZAR',
            'MX' => 'MXN',
            'KR' => 'KRW',
            'SG' => 'SGD',
            'NZ' => 'NZD',
            'NO' => 'NOK',
            'SE' => 'SEK',
            'DK' => 'DKK',
            'PL' => 'PLN',
            'CZ' => 'CZK',
            'HU' => 'HUF',
            'RO' => 'RON',
            'BG' => 'BGN',
            'HR' => 'HRK',
            'RS' => 'RSD',
            'UA' => 'UAH',
            'TR' => 'TRY',
            'IL' => 'ILS',
            'AE' => 'AED',
            'SA' => 'SAR',
            'QA' => 'QAR',
            'KW' => 'KWD',
            'BH' => 'BHD',
            'OM' => 'OMR',
            'JO' => 'JOD',
            'LB' => 'LBP',
            'EG' => 'EGP',
            'MA' => 'MAD',
            'TN' => 'TND',
            'DZ' => 'DZD',
            'LY' => 'LYD',
            'ET' => 'ETB',
            'NG' => 'NGN',
            'GH' => 'GHS',
            'UG' => 'UGX',
            'TZ' => 'TZS',
            'KE' => 'KES',
            'ZM' => 'ZMW',
            'BW' => 'BWP',
            'NA' => 'NAD',
            'SZ' => 'SZL',
            'LS' => 'LSL',
            'MW' => 'MWK',
            'ZW' => 'ZWL',
            'AO' => 'AOA',
            'MZ' => 'MZN',
            'ST' => 'STN',
            'CV' => 'CVE',
            'SC' => 'SCR',
            'MU' => 'MUR'
        ];

        return $countryCurrencies[$countryCode] ?? 'USD';
    }

    /**
     * Get currency information
     */
    private function getCurrencyInfo($currencyCode)
    {
        $currencyInfo = [
            'USD' => ['name' => 'United States Dollar', 'symbol' => '$'],
            'EUR' => ['name' => 'Euro', 'symbol' => '€'],
            'GBP' => ['name' => 'British Pound Sterling', 'symbol' => '£'],
            'JPY' => ['name' => 'Japanese Yen', 'symbol' => '¥'],
            'CAD' => ['name' => 'Canadian Dollar', 'symbol' => 'C$'],
            'AUD' => ['name' => 'Australian Dollar', 'symbol' => 'A$'],
            'CHF' => ['name' => 'Swiss Franc', 'symbol' => 'CHF'],
            'CNY' => ['name' => 'Chinese Yuan', 'symbol' => '¥'],
            'INR' => ['name' => 'Indian Rupee', 'symbol' => '₹'],
            'BRL' => ['name' => 'Brazilian Real', 'symbol' => 'R$'],
            'MXN' => ['name' => 'Mexican Peso', 'symbol' => '$'],
            'ZAR' => ['name' => 'South African Rand', 'symbol' => 'R'],
            'KRW' => ['name' => 'South Korean Won', 'symbol' => '₩'],
            'SGD' => ['name' => 'Singapore Dollar', 'symbol' => 'S$'],
            'NZD' => ['name' => 'New Zealand Dollar', 'symbol' => 'NZ$'],
            'NOK' => ['name' => 'Norwegian Krone', 'symbol' => 'kr'],
            'SEK' => ['name' => 'Swedish Krona', 'symbol' => 'kr'],
            'DKK' => ['name' => 'Danish Krone', 'symbol' => 'kr'],
            'PLN' => ['name' => 'Polish Zloty', 'symbol' => 'zł'],
            'CZK' => ['name' => 'Czech Republic Koruna', 'symbol' => 'Kč'],
            'HUF' => ['name' => 'Hungarian Forint', 'symbol' => 'Ft'],
            'RON' => ['name' => 'Romanian Leu', 'symbol' => 'lei'],
            'BGN' => ['name' => 'Bulgarian Lev', 'symbol' => 'лв'],
            'HRK' => ['name' => 'Croatian Kuna', 'symbol' => 'kn'],
            'RSD' => ['name' => 'Serbian Dinar', 'symbol' => 'дин'],
            'UAH' => ['name' => 'Ukrainian Hryvnia', 'symbol' => '₴'],
            'TRY' => ['name' => 'Turkish Lira', 'symbol' => '₺'],
            'RUB' => ['name' => 'Russian Ruble', 'symbol' => '₽'],
            'ILS' => ['name' => 'Israeli New Sheqel', 'symbol' => '₪'],
            'AED' => ['name' => 'United Arab Emirates Dirham', 'symbol' => 'د.إ'],
            'SAR' => ['name' => 'Saudi Riyal', 'symbol' => 'ر.س'],
            'QAR' => ['name' => 'Qatari Rial', 'symbol' => 'ر.ق'],
            'KWD' => ['name' => 'Kuwaiti Dinar', 'symbol' => 'د.ك'],
            'BHD' => ['name' => 'Bahraini Dinar', 'symbol' => 'د.ب'],
            'OMR' => ['name' => 'Omani Rial', 'symbol' => 'ر.ع.'],
            'JOD' => ['name' => 'Jordanian Dinar', 'symbol' => 'د.ا'],
            'LBP' => ['name' => 'Lebanese Pound', 'symbol' => 'ل.ل'],
            'EGP' => ['name' => 'Egyptian Pound', 'symbol' => '£'],
            'MAD' => ['name' => 'Moroccan Dirham', 'symbol' => 'د.م.'],
            'TND' => ['name' => 'Tunisian Dinar', 'symbol' => 'د.ت'],
            'DZD' => ['name' => 'Algerian Dinar', 'symbol' => 'د.ج'],
            'LYD' => ['name' => 'Libyan Dinar', 'symbol' => 'ل.د'],
            'ETB' => ['name' => 'Ethiopian Birr', 'symbol' => 'Br'],
            'NGN' => ['name' => 'Nigerian Naira', 'symbol' => '₦'],
            'GHS' => ['name' => 'Ghanaian Cedi', 'symbol' => '₵'],
            'UGX' => ['name' => 'Ugandan Shilling', 'symbol' => 'USh'],
            'TZS' => ['name' => 'Tanzanian Shilling', 'symbol' => 'TSh'],
            'KES' => ['name' => 'Kenyan Shilling', 'symbol' => 'KSh'],
            'ZMW' => ['name' => 'Zambian Kwacha', 'symbol' => 'ZK'],
            'BWP' => ['name' => 'Botswanan Pula', 'symbol' => 'P'],
            'NAD' => ['name' => 'Namibian Dollar', 'symbol' => 'N$'],
            'SZL' => ['name' => 'Swazi Lilangeni', 'symbol' => 'L'],
            'LSL' => ['name' => 'Lesotho Loti', 'symbol' => 'L'],
            'MWK' => ['name' => 'Malawian Kwacha', 'symbol' => 'MK'],
            'ZWL' => ['name' => 'Zimbabwean Dollar', 'symbol' => 'Z$'],
            'AOA' => ['name' => 'Angolan Kwanza', 'symbol' => 'Kz'],
            'MZN' => ['name' => 'Mozambican Metical', 'symbol' => 'MT'],
            'STN' => ['name' => 'São Tomé and Príncipe Dobra', 'symbol' => 'Db'],
            'CVE' => ['name' => 'Cape Verdean Escudo', 'symbol' => '$'],
            'XOF' => ['name' => 'CFA Franc BCEAO', 'symbol' => 'Fr'],
            'XAF' => ['name' => 'CFA Franc BEAC', 'symbol' => 'Fr'],
            'XPF' => ['name' => 'CFP Franc', 'symbol' => '₣'],
            'SCR' => ['name' => 'Seychellois Rupee', 'symbol' => '₨'],
            'MUR' => ['name' => 'Mauritian Rupee', 'symbol' => '₨']
        ];

        return $currencyInfo[$currencyCode] ?? ['name' => $currencyCode, 'symbol' => ''];
    }
}

// Handle the request
$controller = new CurrencyController();
$action = $_GET['action'] ?? 'rates';

switch ($action) {
    case 'rates':
        $base = $_GET['base'] ?? 'USD';
        echo json_encode($controller->getExchangeRates($base));
        break;

    case 'currencies':
        echo json_encode($controller->getCurrencies());
        break;

    case 'country-currency':
        $country = $_GET['country'] ?? '';
        if ($country) {
            echo json_encode($controller->getCountryCurrency($country));
        } else {
            echo json_encode(['success' => false, 'error' => 'Country parameter required']);
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}
?>