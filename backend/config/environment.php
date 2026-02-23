<?php
/**
 * Environment Configuration
 * CHANSE CLINIC - Frontend/Backend Separation
 */

// Environment Detection
$isLocalhost = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', '::1']);
$isClinicServer = ($_SERVER['HTTP_HOST'] ?? '') === 'your-clinic-server.com'; // CHANGE THIS
$isProduction = !$isLocalhost && !$isClinicServer;

// Environment Configuration
if ($isLocalhost) {
    // LOCAL DEVELOPMENT (XAMPP)
    define('ENVIRONMENT', 'local');
    define('FRONTEND_URL', 'http://localhost/chanse-clinic/');
    define('BACKEND_URL', 'http://localhost/chanse-clinic/backend/');
    define('ALLOWED_ORIGINS', ['http://localhost:3000', 'http://localhost/chanse-clinic']);
    
} elseif ($isClinicServer) {
    // CLINIC SERVER (Backend/Dashboard)
    define('ENVIRONMENT', 'clinic');
    define('FRONTEND_URL', 'https://chanseclinic.com/'); // CHANGE TO YOUR DOMAIN
    define('BACKEND_URL', 'https://your-clinic-server.com/backend/'); // CHANGE THIS
    define('ALLOWED_ORIGINS', ['https://chanseclinic.com', 'https://www.chanseclinic.com']);
    
} else {
    // PRODUCTION (Hostinger Frontend)
    define('ENVIRONMENT', 'production');
    define('FRONTEND_URL', 'https://chanseclinic.com/'); // CHANGE TO YOUR DOMAIN
    define('BACKEND_URL', 'https://your-clinic-server.com/backend/'); // CHANGE THIS
    define('ALLOWED_ORIGINS', ['https://chanseclinic.com', 'https://www.chanseclinic.com']);
}

// Security Settings
define('CORS_ENABLED', true);
define('API_RATE_LIMIT', $isProduction ? 100 : 1000); // Requests per hour
define('SESSION_TIMEOUT', $isProduction ? 3600 : 7200); // 1 hour in production, 2 hours in development

// Debug Settings
define('DEBUG_MODE', !$isProduction);
define('LOG_LEVEL', $isProduction ? 'error' : 'debug');
define('SHOW_ERRORS', !$isProduction);

// Database Settings (will be overridden by database.php)
define('DB_HOST', $isClinicServer ? 'localhost' : 'your-clinic-server.com'); // CHANGE THIS
define('DB_NAME', 'chanse_clinic');
define('DB_USER', 'root');
define('DB_PASS', 'alitrici'); // CHANGE THIS

// Email Settings
define('EMAIL_FROM', 'noreply@chanseclinic.com'); // CHANGE TO YOUR DOMAIN
define('EMAIL_REPLY_TO', 'info@chanseclinic.com'); // CHANGE TO YOUR DOMAIN

// API Settings
define('API_VERSION', 'v1');
define('API_TIMEOUT', 30);
define('API_MAX_PAYLOAD_SIZE', 10485760); // 10MB

// Logging
define('LOG_DIR', __DIR__ . '/../logs/');
define('ACCESS_LOG', LOG_DIR . 'access.log');
define('ERROR_LOG', LOG_DIR . 'error.log');
define('SECURITY_LOG', LOG_DIR . 'security.log');

// Create log directory if it doesn't exist
if (!is_dir(LOG_DIR)) {
    mkdir(LOG_DIR, 0755, true);
}

// Set error reporting based on environment
if (SHOW_ERRORS) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

ini_set('log_errors', 1);
ini_set('error_log', ERROR_LOG);

// Timezone
date_default_timezone_set('Africa/Kampala');

// Security Headers
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    if ($isProduction) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}
?>
