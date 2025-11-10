<?php
/**
 * Location Logging API
 * Logs user location data for analytics (optional feature)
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

// Simple logging - in production, you might want to use a database
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    if ($input && isset($input['lat']) && isset($input['lng'])) {
        $logData = [
            'timestamp' => $input['timestamp'] ?? date('Y-m-d H:i:s'),
            'lat' => floatval($input['lat']),
            'lng' => floatval($input['lng']),
            'user_agent' => $input['user_agent'] ?? $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
        ];

        // Log to file (in production, use a database)
        $logFile = '../../logs/location_logs.txt';
        $logDir = dirname($logFile);

        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        file_put_contents($logFile, json_encode($logData) . "\n", FILE_APPEND | LOCK_EX);

        echo json_encode([
            'success' => true,
            'message' => 'Location logged successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Invalid location data'
        ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'error' => 'Method not allowed'
    ]);
}
?>