<?php
/**
 * Database Configuration
 * CHANSE CLINIC Contact Form Backend
 */

// Set timezone for Uganda (East Africa Time)
date_default_timezone_set('Africa/Kampala');

// Database configuration
if (!defined('DB_HOST')) define('DB_HOST', 'localhost');
if (!defined('DB_NAME')) define('DB_NAME', 'chanse_clinic');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', 'alitrici'); // CHANGE THIS TO YOUR ACTUAL MYSQL PASSWORD

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]
    );
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}

// Email configuration
if (!defined('ADMIN_EMAIL')) define('ADMIN_EMAIL', 'donalihimself@gmail.com'); // CHANGE TO YOUR REAL EMAIL
if (!defined('CLINIC_NAME')) define('CLINIC_NAME', 'CHANSE PHYSICIAN & CHILDREN\'S CLINIC');

// Security configuration
if (!defined('CSRF_TOKEN_SECRET')) define('CSRF_TOKEN_SECRET', 'your-secret-key-here-change-this-in-production');
if (!defined('MAX_MESSAGE_LENGTH')) define('MAX_MESSAGE_LENGTH', 1000);
if (!defined('RATE_LIMIT_PER_HOUR')) define('RATE_LIMIT_PER_HOUR', 5);

// SendGrid Configuration (PRODUCTION SETTINGS)
if (!defined('SENDGRID_API_KEY')) define('SENDGRID_API_KEY', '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'); // ⚠️ CHANGE THIS!
if (!defined('SENDGRID_FROM_EMAIL')) define('SENDGRID_FROM_EMAIL', 'donalihimself@gmail.com'); // ⚠️ CHANGE THIS!
if (!defined('SENDGRID_FROM_NAME')) define('SENDGRID_FROM_NAME', 'CHANSE CLINIC');

// Clinic Information
if (!defined('CLINIC_PHONE')) define('CLINIC_PHONE', '+1 (555) 123-4567');
if (!defined('CLINIC_EMAIL')) define('CLINIC_EMAIL', 'donalihimself@gmail.com'); // ⚠️ CHANGE THIS!
if (!defined('CLINIC_ADDRESS')) define('CLINIC_ADDRESS', 'Entebbe Rd, Namulanda-Kisubi, Uganda');

// Production security settings
if (!defined('PRODUCTION_MODE')) define('PRODUCTION_MODE', true);
if (!defined('DEBUG_MODE')) define('DEBUG_MODE', false);
if (!defined('LOG_LEVEL')) define('LOG_LEVEL', 'error');
?> 