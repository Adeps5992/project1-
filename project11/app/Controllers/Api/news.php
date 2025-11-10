<?php
/**
 * News API Controller
 * Handles news data operations using multiple news APIs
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

class NewsController
{
    private $newsapiKey;
    private $worldnewsKey;

    public function __construct()
    {
        $this->newsapiKey = Config::getApiKey('newsapi');
        $this->worldnewsKey = Config::getApiKey('worldnews');
    }

    /**
     * Get news for a country
     */
    public function getCountryNews($countryCode, $pageSize = 5)
    {
        try {
            // Get country name for better search results
            $countryName = $this->getCountryName($countryCode);

            // Try multiple news sources in order of preference
            $newsData = null;
            $source = '';

            // 1. Try World News API first (primary source)
            if (Config::isApiKeyConfigured('worldnews')) {
                $newsData = $this->fetchFromWorldNewsAPI($countryName, $countryCode, $pageSize);
                if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                    $source = 'World News API';
                }
            }

            // 2. Try NewsAPI if World News API fails
            if (!$newsData && Config::isApiKeyConfigured('newsapi')) {
                $newsData = $this->fetchFromNewsAPI($countryName, $countryCode, $pageSize);
                if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                    $source = 'NewsAPI';
                }
            }

            // 3. Try free news sources if both fail
            if (!$newsData) {
                $newsData = $this->fetchFromFreeNewsSources($countryName, $countryCode, $pageSize);
                if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                    $source = 'Free News Sources';
                }
            }

            // 4. Try RSS feeds as final fallback
            if (!$newsData) {
                $newsData = $this->fetchFromRSSFeeds($countryName, $countryCode, $pageSize);
                if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                    $source = 'RSS Feeds';
                }
            }

            if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                return $this->formatNewsResponse($newsData, $countryName, $countryCode, $source);
            }

            // Final fallback to sample data
            return $this->getSampleNewsData($countryCode, $pageSize);

        } catch (Exception $e) {
            error_log("News API Error: " . $e->getMessage());
            return $this->getSampleNewsData($countryCode, $pageSize);
        }
    }

    /**
     * Fetch from World News API
     */
    private function fetchFromWorldNewsAPI($countryName, $countryCode, $pageSize)
    {
        // Map country codes to World News API source countries (ISO 3166-1 alpha-2)
        $sourceCountry = strtolower($countryCode);

        // Build the API URL for country-specific news
        $url = Config::WORLDNEWS_BASE_URL . "search-news?" .
            "source-countries=" . $sourceCountry .
            "&number=" . $pageSize .
            "&language=en" .
            "&sort=publish-time" .
            "&sort-direction=DESC" .
            "&api-key=" . $this->worldnewsKey;

        $context = stream_context_create([
            'http' => [
                'timeout' => 15,
                'method' => 'GET',
                'header' => 'User-Agent: Gazetteer/1.0'
            ]
        ]);

        $response = file_get_contents($url, false, $context);

        if ($response !== false) {
            $data = json_decode($response, true);

            // World News API returns news in 'news' array, convert to 'articles' format
            if (isset($data['news']) && count($data['news']) > 0) {
                $articles = [];
                foreach ($data['news'] as $newsItem) {
                    $articles[] = [
                        'title' => $newsItem['title'] ?? '',
                        'description' => $newsItem['text'] ?? $newsItem['summary'] ?? '',
                        'url' => $newsItem['url'] ?? '',
                        'urlToImage' => $newsItem['image'] ?? 'https://via.placeholder.com/400x200?text=News',
                        'publishedAt' => $newsItem['publish_date'] ?? date('c'),
                        'source' => [
                            'name' => $newsItem['source_country'] ?? 'World News API'
                        ],
                        'author' => $newsItem['author'] ?? null
                    ];
                }
                return ['articles' => $articles];
            }
        }

        return null;
    }

    /**
     * Fetch from NewsAPI
     */
    private function fetchFromNewsAPI($countryName, $countryCode, $pageSize)
    {
        // Try different search queries
        $queries = [
            $countryName,
            $countryCode,
            $this->getCountryCapital($countryCode)
        ];

        foreach ($queries as $query) {
            if (empty($query))
                continue;

            $url = "https://newsapi.org/v2/everything?q=" . urlencode($query) .
                "&pageSize=" . $pageSize .
                "&sortBy=publishedAt&language=en&apiKey=" . $this->newsapiKey;

            $context = stream_context_create([
                'http' => [
                    'timeout' => 10,
                    'method' => 'GET'
                ]
            ]);

            $response = file_get_contents($url, false, $context);

            if ($response !== false) {
                $data = json_decode($response, true);

                if (isset($data['articles']) && count($data['articles']) > 0) {
                    return $data;
                }
            }
        }

        return null;
    }

    /**
     * Fetch from free news sources
     */
    private function fetchFromFreeNewsSources($countryName, $countryCode, $pageSize)
    {
        // Try multiple free news APIs with better endpoints
        $freeApis = [
            // NewsAPI free tier (limited but reliable)
            'https://newsapi.org/v2/top-headlines?country=' . strtolower($countryCode) . '&pageSize=' . $pageSize . '&apiKey=free',

            // Alternative search approach
            'https://newsapi.org/v2/everything?q=' . urlencode($countryName) . '&pageSize=' . $pageSize . '&sortBy=publishedAt&language=en&apiKey=free',

            // GNews.io free tier
            'https://gnews.io/api/v4/search?q=' . urlencode($countryName) . '&lang=en&country=' . strtolower($countryCode) . '&max=' . $pageSize . '&apikey=free',

            // GNews.io headlines
            'https://gnews.io/api/v4/top-headlines?country=' . strtolower($countryCode) . '&lang=en&max=' . $pageSize . '&apikey=free',

            // NewsData.io free tier
            'https://newsdata.io/api/1/news?apikey=free&country=' . strtolower($countryCode) . '&language=en&size=' . $pageSize,

            // MediaStack free tier
            'https://api.mediastack.com/v1/news?access_key=free&countries=' . strtolower($countryCode) . '&limit=' . $pageSize . '&languages=en'
        ];

        foreach ($freeApis as $url) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 12,
                    'method' => 'GET',
                    'header' => 'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
                ]
            ]);

            $response = file_get_contents($url, false, $context);

            if ($response !== false) {
                $data = json_decode($response, true);

                // Handle different API response formats
                if (isset($data['articles']) && count($data['articles']) > 0) {
                    return $data;
                } elseif (isset($data['data']) && count($data['data']) > 0) {
                    // NewsData.io format
                    return ['articles' => $data['data']];
                } elseif (isset($data['results']) && count($data['results']) > 0) {
                    // MediaStack format
                    return ['articles' => $data['results']];
                }
            }
        }

        return null;
    }

    /**
     * Fetch from RSS feeds
     */
    private function fetchFromRSSFeeds($countryName, $countryCode, $pageSize)
    {
        // Get country-specific RSS feeds first, then general ones
        $rssFeeds = $this->getCountrySpecificRSSFeeds($countryCode);

        // Add general international feeds
        $rssFeeds = array_merge($rssFeeds, [
            'https://feeds.bbci.co.uk/news/world/rss.xml',
            'https://rss.cnn.com/rss/edition.rss',
            'https://feeds.reuters.com/reuters/topNews',
            'https://feeds.npr.org/1001/rss.xml'
        ]);

        $articles = [];
        $articlesPerFeed = ceil($pageSize / count($rssFeeds));

        foreach ($rssFeeds as $feedUrl) {
            if (count($articles) >= $pageSize)
                break;

            $context = stream_context_create([
                'http' => [
                    'timeout' => 8,
                    'method' => 'GET',
                    'header' => 'User-Agent: Gazetteer/1.0'
                ]
            ]);

            $response = file_get_contents($feedUrl, false, $context);

            if ($response !== false) {
                $rss = simplexml_load_string($response);

                if ($rss && isset($rss->channel->item)) {
                    $count = 0;
                    foreach ($rss->channel->item as $item) {
                        if ($count >= $articlesPerFeed || count($articles) >= $pageSize)
                            break;

                        $title = (string) $item->title;
                        $description = (string) $item->description;
                        $link = (string) $item->link;

                        // Enhanced relevance checking
                        $isRelevant = $this->isArticleRelevant($title, $description, $countryName, $countryCode);

                        if ($isRelevant) {
                            // Try to extract image from content
                            $imageUrl = $this->extractImageFromRSS($item);

                            $articles[] = [
                                'title' => $title,
                                'description' => $description,
                                'url' => $link,
                                'urlToImage' => $imageUrl ?: 'https://via.placeholder.com/400x200?text=RSS+News',
                                'publishedAt' => date('c', strtotime((string) $item->pubDate)),
                                'source' => ['name' => (string) $rss->channel->title]
                            ];
                            $count++;
                        }
                    }
                }
            }
        }

        if (count($articles) > 0) {
            return ['articles' => array_slice($articles, 0, $pageSize)];
        }

        return null;
    }

    /**
     * Format news response
     */
    private function formatNewsResponse($data, $countryName, $countryCode, $source = 'Unknown')
    {
        $articles = [];

        foreach ($data['articles'] as $article) {
            $articles[] = [
                'title' => $article['title'] ?? 'No title',
                'description' => $article['description'] ?? '',
                'url' => $article['url'] ?? '#',
                'urlToImage' => $article['urlToImage'] ?? 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => $article['publishedAt'] ?? date('c'),
                'source' => [
                    'name' => $article['source']['name'] ?? 'Unknown Source'
                ]
            ];
        }

        return [
            'success' => true,
            'articles' => $articles,
            'country' => $countryName,
            'country_code' => $countryCode,
            'source' => $source,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Get general news (not country-specific)
     */
    public function getGeneralNews($pageSize = 10)
    {
        try {
            $newsData = null;
            $source = '';

            // 1. Try World News API first
            if (Config::isApiKeyConfigured('worldnews')) {
                $newsData = $this->fetchGeneralNewsFromWorldAPI($pageSize);
                if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                    $source = 'World News API';
                }
            }

            // 2. Try free news sources
            if (!$newsData) {
                $newsData = $this->fetchGeneralNewsFromFreeSources($pageSize);
                if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                    $source = 'Free News Sources';
                }
            }

            // 3. Try RSS feeds as fallback
            if (!$newsData) {
                $newsData = $this->fetchGeneralNewsFromRSS($pageSize);
                if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                    $source = 'RSS Feeds';
                }
            }

            if ($newsData && isset($newsData['articles']) && count($newsData['articles']) > 0) {
                return $this->formatGeneralNewsResponse($newsData, $source);
            }

            // Fallback to sample data
            return $this->getSampleGeneralNewsData($pageSize);

        } catch (Exception $e) {
            error_log("General News API Error: " . $e->getMessage());
            return $this->getSampleGeneralNewsData($pageSize);
        }
    }

    /**
     * Fetch general news from World News API
     */
    private function fetchGeneralNewsFromWorldAPI($pageSize)
    {
        // Get top headlines from multiple major countries
        $url = Config::WORLDNEWS_BASE_URL . "search-news?" .
            "number=" . $pageSize .
            "&language=en" .
            "&sort=publish-time" .
            "&sort-direction=DESC" .
            "&api-key=" . $this->worldnewsKey;

        $context = stream_context_create([
            'http' => [
                'timeout' => 15,
                'method' => 'GET',
                'header' => 'User-Agent: Gazetteer/1.0'
            ]
        ]);

        $response = file_get_contents($url, false, $context);

        if ($response !== false) {
            $data = json_decode($response, true);

            // World News API returns news in 'news' array
            if (isset($data['news']) && count($data['news']) > 0) {
                $articles = [];
                foreach ($data['news'] as $newsItem) {
                    $articles[] = [
                        'title' => $newsItem['title'] ?? '',
                        'description' => $newsItem['text'] ?? $newsItem['summary'] ?? '',
                        'url' => $newsItem['url'] ?? '',
                        'urlToImage' => $newsItem['image'] ?? 'https://via.placeholder.com/400x200?text=News',
                        'publishedAt' => $newsItem['publish_date'] ?? date('c'),
                        'source' => [
                            'name' => $newsItem['source_country'] ?? 'World News API'
                        ],
                        'author' => $newsItem['author'] ?? null
                    ];
                }
                return ['articles' => $articles];
            }
        }

        return null;
    }

    /**
     * Fetch general news from free sources
     */
    private function fetchGeneralNewsFromFreeSources($pageSize)
    {
        $freeApis = [
            // NewsAPI top headlines
            'https://newsapi.org/v2/top-headlines?country=us&pageSize=' . $pageSize . '&apiKey=free',
            'https://newsapi.org/v2/top-headlines?language=en&pageSize=' . $pageSize . '&apiKey=free',

            // GNews.io headlines
            'https://gnews.io/api/v4/top-headlines?lang=en&max=' . $pageSize . '&apikey=free',
            'https://gnews.io/api/v4/top-headlines?country=us&lang=en&max=' . $pageSize . '&apikey=free',

            // NewsData.io
            'https://newsdata.io/api/1/news?apikey=free&language=en&size=' . $pageSize,

            // MediaStack
            'https://api.mediastack.com/v1/news?access_key=free&limit=' . $pageSize . '&languages=en'
        ];

        foreach ($freeApis as $url) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 12,
                    'method' => 'GET',
                    'header' => 'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
                ]
            ]);

            $response = file_get_contents($url, false, $context);

            if ($response !== false) {
                $data = json_decode($response, true);

                // Handle different API response formats
                if (isset($data['articles']) && count($data['articles']) > 0) {
                    return $data;
                } elseif (isset($data['data']) && count($data['data']) > 0) {
                    // NewsData.io format
                    return ['articles' => $data['data']];
                } elseif (isset($data['results']) && count($data['results']) > 0) {
                    // MediaStack format
                    return ['articles' => $data['results']];
                }
            }
        }

        return null;
    }

    /**
     * Fetch general news from RSS feeds
     */
    private function fetchGeneralNewsFromRSS($pageSize)
    {
        $rssFeeds = [
            'https://feeds.bbci.co.uk/news/rss.xml',
            'https://rss.cnn.com/rss/edition.rss',
            'https://feeds.reuters.com/reuters/topNews',
            'https://feeds.npr.org/1001/rss.xml'
        ];

        $articles = [];
        $articlesPerFeed = ceil($pageSize / count($rssFeeds));

        foreach ($rssFeeds as $feedUrl) {
            if (count($articles) >= $pageSize)
                break;

            $context = stream_context_create([
                'http' => [
                    'timeout' => 8,
                    'method' => 'GET',
                    'header' => 'User-Agent: Gazetteer/1.0'
                ]
            ]);

            $response = file_get_contents($feedUrl, false, $context);

            if ($response !== false) {
                $rss = simplexml_load_string($response);

                if ($rss && isset($rss->channel->item)) {
                    $count = 0;
                    foreach ($rss->channel->item as $item) {
                        if ($count >= $articlesPerFeed || count($articles) >= $pageSize)
                            break;

                        $articles[] = [
                            'title' => (string) $item->title,
                            'description' => (string) $item->description,
                            'url' => (string) $item->link,
                            'urlToImage' => 'https://via.placeholder.com/400x200?text=RSS+News',
                            'publishedAt' => date('c', strtotime((string) $item->pubDate)),
                            'source' => ['name' => (string) $rss->channel->title]
                        ];
                        $count++;
                    }
                }
            }
        }

        if (count($articles) > 0) {
            return ['articles' => array_slice($articles, 0, $pageSize)];
        }

        return null;
    }

    /**
     * Format general news response
     */
    private function formatGeneralNewsResponse($data, $source)
    {
        $articles = [];

        foreach ($data['articles'] as $article) {
            $articles[] = [
                'title' => $article['title'] ?? 'No title',
                'description' => $article['description'] ?? '',
                'url' => $article['url'] ?? '#',
                'urlToImage' => $article['urlToImage'] ?? 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => $article['publishedAt'] ?? date('c'),
                'source' => [
                    'name' => $article['source']['name'] ?? 'Unknown Source'
                ]
            ];
        }

        return [
            'success' => true,
            'articles' => $articles,
            'source' => $source,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Get sample general news data
     */
    private function getSampleGeneralNewsData($pageSize)
    {
        $sampleArticles = [
            [
                'title' => "Breaking: Major global developments",
                'description' => "Recent updates and important news from around the world that you should know about.",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-1 hour')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Technology trends shaping the future",
                'description' => "Latest technological advancements and their impact on society.",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-2 hours')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Economic updates worldwide",
                'description' => "Latest economic indicators and financial news from global markets.",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-3 hours')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Environmental initiatives globally",
                'description' => "How countries around the world are working towards a sustainable future.",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-4 hours')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Cultural highlights from around the world",
                'description' => "Discover the rich cultures and traditions from different countries.",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-5 hours')),
                'source' => ['name' => 'Sample News']
            ]
        ];

        // Limit to requested page size
        $articles = array_slice($sampleArticles, 0, $pageSize);

        return [
            'success' => true,
            'articles' => $articles,
            'source' => 'Sample Data',
            'timestamp' => date('Y-m-d H:i:s'),
            'note' => 'This is sample data. Configure NewsAPI key for real news.'
        ];
    }

    /**
     * Get sample news data as fallback
     */
    private function getSampleNewsData($countryCode, $pageSize)
    {
        $countryName = $this->getCountryName($countryCode);

        $sampleArticles = [
            [
                'title' => "Breaking: Major developments in " . $countryName,
                'description' => "Recent updates and important news from " . $countryName . " that you should know about.",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-1 hour')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Economic update for " . $countryName,
                'description' => "Latest economic indicators and financial news from " . $countryName . ".",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-2 hours')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Technology trends in " . $countryName,
                'description' => "How technology is shaping the future of " . $countryName . ".",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-3 hours')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Cultural highlights from " . $countryName,
                'description' => "Discover the rich culture and traditions of " . $countryName . ".",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-4 hours')),
                'source' => ['name' => 'Sample News']
            ],
            [
                'title' => "Environmental initiatives in " . $countryName,
                'description' => "How " . $countryName . " is working towards a sustainable future.",
                'url' => '#',
                'urlToImage' => 'https://via.placeholder.com/400x200?text=News+Image',
                'publishedAt' => date('c', strtotime('-5 hours')),
                'source' => ['name' => 'Sample News']
            ]
        ];

        // Limit to requested page size
        $articles = array_slice($sampleArticles, 0, $pageSize);

        return [
            'success' => true,
            'articles' => $articles,
            'country' => $countryName,
            'country_code' => $countryCode,
            'source' => 'Sample Data',
            'timestamp' => date('Y-m-d H:i:s'),
            'note' => 'This is sample data. Configure NewsAPI key for real news.'
        ];
    }

    /**
     * Get country name from code
     */
    private function getCountryName($countryCode)
    {
        $countries = [
            'US' => 'United States',
            'GB' => 'United Kingdom',
            'CA' => 'Canada',
            'AU' => 'Australia',
            'DE' => 'Germany',
            'FR' => 'France',
            'IT' => 'Italy',
            'ES' => 'Spain',
            'JP' => 'Japan',
            'CN' => 'China',
            'IN' => 'India',
            'BR' => 'Brazil',
            'RU' => 'Russia',
            'ZA' => 'South Africa',
            'MX' => 'Mexico',
            'KR' => 'South Korea',
            'SG' => 'Singapore',
            'NZ' => 'New Zealand',
            'NO' => 'Norway',
            'SE' => 'Sweden',
            'DK' => 'Denmark',
            'PL' => 'Poland',
            'CZ' => 'Czech Republic',
            'HU' => 'Hungary',
            'RO' => 'Romania',
            'BG' => 'Bulgaria',
            'HR' => 'Croatia',
            'RS' => 'Serbia',
            'UA' => 'Ukraine',
            'TR' => 'Turkey',
            'IL' => 'Israel',
            'AE' => 'United Arab Emirates',
            'SA' => 'Saudi Arabia',
            'QA' => 'Qatar',
            'KW' => 'Kuwait',
            'BH' => 'Bahrain',
            'OM' => 'Oman',
            'JO' => 'Jordan',
            'LB' => 'Lebanon',
            'EG' => 'Egypt',
            'MA' => 'Morocco',
            'TN' => 'Tunisia',
            'DZ' => 'Algeria',
            'LY' => 'Libya',
            'ET' => 'Ethiopia',
            'NG' => 'Nigeria',
            'GH' => 'Ghana',
            'UG' => 'Uganda',
            'TZ' => 'Tanzania',
            'KE' => 'Kenya',
            'ZM' => 'Zambia',
            'BW' => 'Botswana',
            'NA' => 'Namibia',
            'SZ' => 'Eswatini',
            'LS' => 'Lesotho',
            'MW' => 'Malawi',
            'ZW' => 'Zimbabwe',
            'AO' => 'Angola',
            'MZ' => 'Mozambique',
            'ST' => 'São Tomé and Príncipe',
            'CV' => 'Cape Verde',
            'SC' => 'Seychelles',
            'MU' => 'Mauritius'
        ];

        return $countries[$countryCode] ?? $countryCode;
    }

    /**
     * Get country capital
     */
    private function getCountryCapital($countryCode)
    {
        $capitals = [
            'US' => 'Washington',
            'GB' => 'London',
            'CA' => 'Ottawa',
            'AU' => 'Canberra',
            'DE' => 'Berlin',
            'FR' => 'Paris',
            'IT' => 'Rome',
            'ES' => 'Madrid',
            'JP' => 'Tokyo',
            'CN' => 'Beijing',
            'IN' => 'New Delhi',
            'BR' => 'Brasília',
            'RU' => 'Moscow',
            'ZA' => 'Cape Town',
            'MX' => 'Mexico City',
            'KR' => 'Seoul',
            'SG' => 'Singapore',
            'NZ' => 'Wellington',
            'NO' => 'Oslo',
            'SE' => 'Stockholm',
            'DK' => 'Copenhagen',
            'PL' => 'Warsaw',
            'CZ' => 'Prague',
            'HU' => 'Budapest',
            'RO' => 'Bucharest',
            'BG' => 'Sofia',
            'HR' => 'Zagreb',
            'RS' => 'Belgrade',
            'UA' => 'Kyiv',
            'TR' => 'Ankara',
            'IL' => 'Jerusalem',
            'AE' => 'Abu Dhabi',
            'SA' => 'Riyadh',
            'QA' => 'Doha',
            'KW' => 'Kuwait City',
            'BH' => 'Manama',
            'OM' => 'Muscat',
            'JO' => 'Amman',
            'LB' => 'Beirut',
            'EG' => 'Cairo',
            'MA' => 'Rabat',
            'TN' => 'Tunis',
            'DZ' => 'Algiers',
            'LY' => 'Tripoli',
            'ET' => 'Addis Ababa',
            'NG' => 'Abuja',
            'GH' => 'Accra',
            'UG' => 'Kampala',
            'TZ' => 'Dodoma',
            'KE' => 'Nairobi',
            'ZM' => 'Lusaka',
            'BW' => 'Gaborone',
            'NA' => 'Windhoek',
            'SZ' => 'Mbabane',
            'LS' => 'Maseru',
            'MW' => 'Lilongwe',
            'ZW' => 'Harare',
            'AO' => 'Luanda',
            'MZ' => 'Maputo',
            'ST' => 'São Tomé',
            'CV' => 'Praia',
            'SC' => 'Victoria',
            'MU' => 'Port Louis'
        ];

        return $capitals[$countryCode] ?? '';
    }

    /**
     * Get country-specific RSS feeds
     */
    private function getCountrySpecificRSSFeeds($countryCode)
    {
        $countryFeeds = [
            'US' => [
                'https://feeds.npr.org/1001/rss.xml',
                'https://feeds.feedburner.com/oreilly/radar',
                'https://feeds.feedburner.com/techcrunch/startups'
            ],
            'GB' => [
                'https://feeds.bbci.co.uk/news/uk/rss.xml',
                'https://feeds.bbci.co.uk/news/england/rss.xml'
            ],
            'CA' => [
                'https://feeds.bbci.co.uk/news/world/canada/rss.xml'
            ],
            'AU' => [
                'https://feeds.bbci.co.uk/news/world/australia/rss.xml'
            ],
            'DE' => [
                'https://feeds.bbci.co.uk/news/world/europe/rss.xml'
            ],
            'FR' => [
                'https://feeds.bbci.co.uk/news/world/europe/rss.xml'
            ],
            'IT' => [
                'https://feeds.bbci.co.uk/news/world/europe/rss.xml'
            ],
            'ES' => [
                'https://feeds.bbci.co.uk/news/world/europe/rss.xml'
            ],
            'JP' => [
                'https://feeds.bbci.co.uk/news/world/asia/rss.xml'
            ],
            'CN' => [
                'https://feeds.bbci.co.uk/news/world/asia/rss.xml'
            ],
            'IN' => [
                'https://feeds.bbci.co.uk/news/world/asia/india/rss.xml'
            ],
            'BR' => [
                'https://feeds.bbci.co.uk/news/world/latin_america/rss.xml'
            ],
            'RU' => [
                'https://feeds.bbci.co.uk/news/world/europe/rss.xml'
            ],
            'ZA' => [
                'https://feeds.bbci.co.uk/news/world/africa/rss.xml'
            ],
            'MX' => [
                'https://feeds.bbci.co.uk/news/world/latin_america/rss.xml'
            ]
        ];

        return $countryFeeds[$countryCode] ?? [];
    }

    /**
     * Check if article is relevant to country
     */
    private function isArticleRelevant($title, $description, $countryName, $countryCode)
    {
        $searchTerms = [
            $countryName,
            $countryCode,
            $this->getCountryCapital($countryCode)
        ];

        $text = strtolower($title . ' ' . $description);

        foreach ($searchTerms as $term) {
            if (!empty($term) && stripos($text, strtolower($term)) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract image from RSS item
     */
    private function extractImageFromRSS($item)
    {
        // Try different image sources in RSS
        if (
            isset($item->enclosure) && isset($item->enclosure['type']) &&
            strpos($item->enclosure['type'], 'image') !== false
        ) {
            return (string) $item->enclosure['url'];
        }

        if (isset($item->image)) {
            return (string) $item->image;
        }

        // Try to extract from description
        $description = (string) $item->description;
        if (preg_match('/<img[^>]+src="([^"]+)"/', $description, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Test news sources
     */
    public function testNewsSources()
    {
        $results = [
            'success' => true,
            'tests' => [],
            'timestamp' => date('Y-m-d H:i:s')
        ];

        // Test NewsAPI if configured
        if (Config::isApiKeyConfigured('newsapi')) {
            $results['tests']['newsapi'] = [
                'configured' => true,
                'status' => 'Available'
            ];
        } else {
            $results['tests']['newsapi'] = [
                'configured' => false,
                'status' => 'Not configured'
            ];
        }

        // Test free news sources
        $freeApis = [
            'NewsAPI Free' => 'https://newsapi.org/v2/top-headlines?country=us&pageSize=1&apiKey=free',
            'MediaStack' => 'https://api.mediastack.com/v1/news?access_key=free&limit=1',
            'GNews' => 'https://gnews.io/api/v4/top-headlines?lang=en&max=1&apikey=free'
        ];

        foreach ($freeApis as $name => $url) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'method' => 'GET',
                    'header' => 'User-Agent: Gazetteer/1.0'
                ]
            ]);

            $response = file_get_contents($url, false, $context);
            $results['tests'][strtolower(str_replace(' ', '_', $name))] = [
                'url' => $url,
                'status' => $response !== false ? 'Working' : 'Failed',
                'response_length' => $response ? strlen($response) : 0
            ];
        }

        // Test RSS feeds
        $rssFeeds = [
            'BBC News' => 'https://feeds.bbci.co.uk/news/rss.xml',
            'CNN' => 'https://rss.cnn.com/rss/edition.rss',
            'Reuters' => 'https://feeds.reuters.com/reuters/topNews',
            'NPR' => 'https://feeds.npr.org/1001/rss.xml'
        ];

        foreach ($rssFeeds as $name => $url) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'method' => 'GET',
                    'header' => 'User-Agent: Gazetteer/1.0'
                ]
            ]);

            $response = file_get_contents($url, false, $context);
            $results['tests']['rss_' . strtolower(str_replace(' ', '_', $name))] = [
                'url' => $url,
                'status' => $response !== false ? 'Working' : 'Failed',
                'response_length' => $response ? strlen($response) : 0
            ];
        }

        return $results;
    }
}

// Handle the request
$controller = new NewsController();
$action = $_GET['action'] ?? 'country';

switch ($action) {
    case 'country':
        $country = $_GET['country'] ?? '';
        $pageSize = intval($_GET['pageSize'] ?? 5);

        if ($country) {
            echo json_encode($controller->getCountryNews($country, $pageSize));
        } else {
            echo json_encode(['success' => false, 'error' => 'Country parameter required']);
        }
        break;

    case 'general':
        $pageSize = intval($_GET['pageSize'] ?? 10);
        echo json_encode($controller->getGeneralNews($pageSize));
        break;

    case 'test':
        echo json_encode($controller->testNewsSources());
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}
?>