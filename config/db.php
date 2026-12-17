<?php
require_once __DIR__ . '/../vendor/autoload.php';

$mongoUri = getenv('MONGODB_URI');
$dbName   = getenv('DB_NAME') ?: 'playspot';

if (!$mongoUri) {
    // Local XAMPP fallback — DO NOT commit your real password to a public GitHub repo
    $dbUser  = rawurlencode('YOUR_LOCAL_ATLAS_USERNAME');
    $dbPass  = rawurlencode('YOUR_LOCAL_ATLAS_PASSWORD');
    $cluster = 'cluster0.xfrdaab.mongodb.net';
    $mongoUri = "mongodb+srv://{$dbUser}:{$dbPass}@{$cluster}/?retryWrites=true&w=majority";
}

try {
    $client = new MongoDB\Client($mongoUri);
    $db = $client->selectDatabase($dbName);
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'error',
        'message' => 'Database connection failed: ' . $e->getMessage()
    ]);
    exit;
}