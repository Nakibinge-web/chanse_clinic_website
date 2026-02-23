<?php
/**
 * Database Configuration
 * CHANSE CLINIC Contact Form Backend
 */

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
if (!defined('ADMIN_EMAIL')) define('ADMIN_EMAIL', 'alidonalihimself2003@gmail.com'); // CHANGE TO YOUR REAL EMAIL
if (!defined('CLINIC_NAME')) define('CLINIC_NAME', 'CHANSE PHYSICIAN & CHILDREN\'S CLINIC');

// Security configuration
if (!defined('CSRF_TOKEN_SECRET')) define('CSRF_TOKEN_SECRET', 'your-secret-key-here-change-this-in-production');
if (!defined('MAX_MESSAGE_LENGTH')) define('MAX_MESSAGE_LENGTH', 1000);
if (!defined('RATE_LIMIT_PER_HOUR')) define('RATE_LIMIT_PER_HOUR', 5);

// SMTP Configuration (if using SMTP instead of mail())
if (!defined('SMTP_HOST')) define('SMTP_HOST', 'smtp.gmail.com');
if (!defined('SMTP_PORT')) define('SMTP_PORT', 587);
if (!defined('SMTP_USERNAME')) define('SMTP_USERNAME', 'alidonalihimself2003@gmail.com'); // CHANGE TO YOUR REAL EMAIL
if (!defined('SMTP_PASSWORD')) define('SMTP_PASSWORD', 'nylh nskp rblt zwcj'); // 🔑 REPLACE WITH YOUR 16-CHARACTER GMAIL APP PASSWORD
if (!defined('SMTP_SECURE')) define('SMTP_SECURE', 'tls');
?> 