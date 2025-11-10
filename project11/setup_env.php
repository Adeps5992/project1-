<?php
/**
 * Environment Setup Script
 * Helps set up environment variables for the Gazetteer Portfolio Website
 */

echo "🔧 Gazetteer Portfolio Website - Environment Setup\n";
echo "================================================\n\n";

// Check if .env file exists
$envFile = '.env';
$envExampleFile = 'env.example';

if (file_exists($envFile)) {
    echo "✅ .env file already exists\n";
    echo "📝 Current environment variables:\n";

    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0)
            continue;
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Mask sensitive values
            if (strpos($key, 'KEY') !== false || strpos($key, 'SECRET') !== false || strpos($key, 'PASS') !== false) {
                $value = str_repeat('*', min(strlen($value), 8));
            }

            echo "   $key = $value\n";
        }
    }
} else {
    echo "❌ .env file not found\n";

    if (file_exists($envExampleFile)) {
        echo "📋 Creating .env file from template...\n";
        if (copy($envExampleFile, $envFile)) {
            echo "✅ .env file created successfully\n";
            echo "📝 Please edit .env file with your actual API keys\n";
        } else {
            echo "❌ Failed to create .env file\n";
        }
    } else {
        echo "❌ env.example file not found\n";
    }
}

echo "\n🔍 Checking configuration...\n";

// Load environment variables
require_once 'config/env_loader.php';
EnvLoader::load();

// Check API keys
$apiKeys = [
     OPENMETEO_API_KEY = 'no_api_key_required';
     OPENWEATHER_API_KEY = 'openweather_api_key_here';
     OPENCAGE_API_KEY = 'opencage_api_key_here';
     NEWSAPI_KEY = 'newsapi_key_here';
     WORLDNEWS_API_KEY = '3f5ef5d0aa244d74b6c025ea91152ad9';
     GEONAMES_USERNAME = 'eshun5992';
     EXCHANGERATE_API_KEY = '5e8d70221693a58cdcab213d';
     OPENEXCHANGERATES_API_KEY = 'openexchangerates_api_key_here';
];

$configuredKeys = 0;
$totalKeys = count($apiKeys);

foreach ($apiKeys as $key => $service) {
    $value = EnvLoader::get($key);
    if ($value && $value !== 'your_' . strtolower($key) . '_here') {
        echo "✅ $service: Configured\n";
        $configuredKeys++;
    } else {
        echo "❌ $service: Not configured\n";
    }
}

echo "\n📊 Configuration Status: $configuredKeys/$totalKeys services configured\n";

if ($configuredKeys === 0) {
    echo "\n⚠️  No API keys configured. The application will work with mock data.\n";
    echo "📝 To enable real data, edit the .env file with your API keys.\n";
} elseif ($configuredKeys < $totalKeys) {
    echo "\n⚠️  Some API keys are missing. Some features may not work.\n";
    echo "📝 Edit the .env file to add missing API keys.\n";
} else {
    echo "\n🎉 All API keys are configured! The application should work with real data.\n";
}

echo "\n🔒 Security Reminders:\n";
echo "   • Never commit .env files to version control\n";
echo "   • Use different keys for different environments\n";
echo "   • Rotate API keys regularly\n";
echo "   • Monitor API usage for unusual activity\n";

echo "\n📚 For more information, see API_KEY_MIGRATION_REPORT.md\n";
?>