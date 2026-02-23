<?php
/**
 * Production Database Configuration
 * CHANSE CLINIC - Clinic Server Deployment
 * 
 * IMPORTANT: Change all placeholder values before deployment!
 */

// Include environment configuration
require_once __DIR__ . '/environment.php';

// Production Database Configuration
if (!defined('PROD_DB_HOST')) define('PROD_DB_HOST', 'localhost'); // Your clinic server database host
if (!defined('PROD_DB_NAME')) define('PROD_DB_NAME', 'chanse_clinic_prod'); // Production database name
if (!defined('PROD_DB_USER')) define('PROD_DB_USER', 'chanse_clinic_user'); // Dedicated database user
if (!defined('PROD_DB_PASS')) define('PROD_DB_PASS', 'YOUR_STRONG_PASSWORD_HERE'); // CHANGE THIS!

// Database connection with production settings
try {
    $pdo = new PDO(
        "mysql:host=" . PROD_DB_HOST . ";dbname=" . PROD_DB_NAME . ";charset=utf8mb4",
        PROD_DB_USER,
        PROD_DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            PDO::ATTR_PERSISTENT => false, // Disable persistent connections for security
        ]
    );
    
    // Set session timeout
    $pdo->exec("SET SESSION wait_timeout = " . SESSION_TIMEOUT);
    $pdo->exec("SET SESSION interactive_timeout = " . SESSION_TIMEOUT);
    
} catch (PDOException $e) {
    // Log error securely (don't expose database details)
    error_log("Production database connection failed: " . $e->getMessage());
    
    // Return generic error for production
    if (ENVIRONMENT === 'production' || ENVIRONMENT === 'clinic') {
        http_response_code(500);
        die(json_encode([
            'success' => false, 
            'message' => 'Service temporarily unavailable. Please try again later.',
            'error_code' => 'DB_CONNECTION_ERROR'
        ]));
    } else {
        // Show detailed error in development
        http_response_code(500);
        die(json_encode([
            'success' => false, 
            'message' => 'Database connection failed: ' . $e->getMessage()
        ]));
    }
}

// Production security settings
if (!defined('PROD_CSRF_SECRET')) define('PROD_CSRF_SECRET', 'YOUR_PRODUCTION_CSRF_SECRET_HERE'); // CHANGE THIS!
if (!defined('PROD_SESSION_SECRET')) define('PROD_SESSION_SECRET', 'YOUR_PRODUCTION_SESSION_SECRET_HERE'); // CHANGE THIS!

// Rate limiting for production
if (!defined('PROD_RATE_LIMIT_PER_HOUR')) define('PROD_RATE_LIMIT_PER_HOUR', 50);
if (!defined('PROD_RATE_LIMIT_PER_MINUTE')) define('PROD_RATE_LIMIT_PER_MINUTE', 10);

// Production email settings
if (!defined('PROD_SENDGRID_API_KEY')) define('PROD_SENDGRID_API_KEY', 'YOUR_PRODUCTION_SENDGRID_API_KEY'); // CHANGE THIS!
if (!defined('PROD_FROM_EMAIL')) define('PROD_FROM_EMAIL', 'noreply@chanseclinic.com'); // CHANGE TO YOUR DOMAIN
if (!defined('PROD_FROM_NAME')) define('PROD_FROM_NAME', 'CHANSE CLINIC');

// Production clinic information
if (!defined('PROD_CLINIC_NAME')) define('PROD_CLINIC_NAME', 'CHANSE PHYSICIAN & CHILDREN\'S CLINIC');
if (!defined('PROD_CLINIC_PHONE')) define('PROD_CLINIC_PHONE', '+256 XXX XXX XXX'); // CHANGE TO REAL PHONE
if (!defined('PROD_CLINIC_EMAIL')) define('PROD_CLINIC_EMAIL', 'info@chanseclinic.com'); // CHANGE TO REAL EMAIL
if (!defined('PROD_CLINIC_ADDRESS')) define('PROD_CLINIC_ADDRESS', 'Namulanda, Entebbe, Uganda');

// Production logging
if (!defined('PROD_LOG_LEVEL')) define('PROD_LOG_LEVEL', 'error');
if (!defined('PROD_LOG_ROTATION')) define('PROD_LOG_ROTATION', true);
if (!defined('PROD_LOG_MAX_SIZE')) define('PROD_LOG_MAX_SIZE', 10485760); // 10MB

// Database backup settings
if (!defined('PROD_DB_BACKUP_ENABLED')) define('PROD_DB_BACKUP_ENABLED', true);
if (!defined('PROD_DB_BACKUP_FREQUENCY')) define('PROD_DB_BACKUP_FREQUENCY', 'daily'); // daily, weekly, monthly
if (!defined('PROD_DB_BACKUP_RETENTION')) define('PROD_DB_BACKUP_RETENTION', 30); // days

// SSL/TLS settings for production
if (!defined('PROD_FORCE_HTTPS')) define('PROD_FORCE_HTTPS', true);
if (!defined('PROD_SSL_VERIFY')) define('PROD_SSL_VERIFY', true);

// API security
if (!defined('PROD_API_KEY_REQUIRED')) define('PROD_API_KEY_REQUIRED', true);
if (!defined('PROD_API_KEY_HEADER')) define('PROD_API_KEY_HEADER', 'X-API-Key');

// Session security
if (!defined('PROD_SESSION_SECURE')) define('PROD_SESSION_SECURE', true);
if (!defined('PROD_SESSION_HTTPONLY')) define('PROD_SESSION_HTTPONLY', true);
if (!defined('PROD_SESSION_SAMESITE')) define('PROD_SESSION_SAMESITE', 'Strict');

// Set production session parameters
if (ENVIRONMENT === 'production' || ENVIRONMENT === 'clinic') {
    ini_set('session.cookie_secure', PROD_SESSION_SECURE);
    ini_set('session.cookie_httponly', PROD_SESSION_HTTPONLY);
    ini_set('session.cookie_samesite', PROD_SESSION_SAMESITE);
    ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
    ini_set('session.cookie_lifetime', SESSION_TIMEOUT);
}

// Production error handling
if (ENVIRONMENT === 'production' || ENVIRONMENT === 'clinic') {
    // Disable error display in production
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    
    // Enable error logging
    ini_set('log_errors', 1);
    ini_set('error_log', ERROR_LOG);
    
    // Set custom error handler for production
    set_error_handler(function($severity, $message, $file, $line) {
        if (!(error_reporting() & $severity)) {
            return;
        }
        
        $errorMessage = sprintf(
            "[%s] ERROR: %s in %s on line %d",
            date('Y-m-d H:i:s'),
            $message,
            $file,
            $line
        );
        
        error_log($errorMessage);
        
        // Don't throw exceptions for warnings/notices in production
        if ($severity === E_ERROR || $severity === E_PARSE || $severity === E_CORE_ERROR) {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }
    });
}

// Production database functions
function getProductionDatabase() {
    global $pdo;
    return $pdo;
}

function closeProductionDatabase() {
    global $pdo;
    $pdo = null;
}

// Auto-close database connection on script end
register_shutdown_function('closeProductionDatabase');
?>
