<?php
/**
 * CORS Middleware
 * Handles Cross-Origin Resource Sharing for Frontend/Backend Separation
 */

require_once __DIR__ . '/../config/environment.php';

class CORS {
    
    /**
     * Handle CORS preflight and actual requests
     */
    public static function handle() {
        // Get the origin from the request
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        // Check if origin is allowed
        if (self::isOriginAllowed($origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
        }
        
        // Handle preflight OPTIONS request
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            self::handlePreflight();
            exit;
        }
        
        // Set CORS headers for actual requests
        self::setCORSHeaders();
    }
    
    /**
     * Check if the origin is allowed
     */
    private static function isOriginAllowed($origin) {
        if (!CORS_ENABLED) {
            return false;
        }
        
        // Allow localhost for development
        if (ENVIRONMENT === 'local' && strpos($origin, 'localhost') !== false) {
            return true;
        }
        
        // Check against allowed origins
        foreach (ALLOWED_ORIGINS as $allowedOrigin) {
            if ($origin === $allowedOrigin) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Handle preflight OPTIONS request
     */
    private static function handlePreflight() {
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-CSRF-Token');
        header('Access-Control-Max-Age: 86400'); // 24 hours
        header('Access-Control-Allow-Credentials: true');
        
        // Log preflight request
        self::logAccess('PREFLIGHT', $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '');
        
        http_response_code(200);
        echo json_encode(['status' => 'preflight_ok']);
    }
    
    /**
     * Set CORS headers for actual requests
     */
    private static function setCORSHeaders() {
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-CSRF-Token');
        header('Access-Control-Allow-Credentials: true');
        
        // Log actual request
        self::logAccess('REQUEST', $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '');
    }
    
    /**
     * Log access for security monitoring
     */
    private static function logAccess($type, $method, $uri) {
        $logEntry = sprintf(
            "[%s] %s %s %s %s\n",
            date('Y-m-d H:i:s'),
            $type,
            $method,
            $uri,
            $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
        );
        
        file_put_contents(ACCESS_LOG, $logEntry, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Validate request origin for security
     */
    public static function validateOrigin() {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        
        if (!self::isOriginAllowed($origin)) {
            self::logSecurityViolation('INVALID_ORIGIN', $origin);
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Access denied: Invalid origin',
                'error_code' => 'ORIGIN_DENIED'
            ]);
            exit;
        }
        
        return true;
    }
    
    /**
     * Log security violations
     */
    private static function logSecurityViolation($type, $details) {
        $logEntry = sprintf(
            "[%s] SECURITY_VIOLATION: %s - %s - %s\n",
            date('Y-m-d H:i:s'),
            $type,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
        );
        
        file_put_contents(SECURITY_LOG, $logEntry, FILE_APPEND | LOCK_EX);
    }
}

// Auto-handle CORS for all requests
CORS::handle();
?>
