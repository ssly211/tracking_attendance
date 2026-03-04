<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'clinic');

// Application constants
define('SITE_NAME', 'Clinic Staff Tracker');
define('BASE_URL', 'http://localhost/tracking/');

// Connect to database
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// SMS Gateway Configuration (Hubtel)
define('SMS_ENABLED', false); // Set to true to enable real SMS
define('HUBTEL_CLIENT_ID', 'YOUR_CLIENT_ID');
define('HUBTEL_CLIENT_SECRET', 'YOUR_CLIENT_SECRET');
define('HUBTEL_SENDER_ID', 'StTheresa');
?>
