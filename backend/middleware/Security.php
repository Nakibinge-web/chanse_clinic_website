<?php
/**
 * Security Middleware
 * Handles CSRF protection and security measures
 */

class Security {
    
    /**
     * Generate CSRF token with enhanced security
     */
    public static function generateCSRFToken($formId = 'default', $expiryMinutes = 30) {
        if (!isset($_SESSION['csrf_tokens'])) {
            $_SESSION['csrf_tokens'] = [];
        }
        
        // Clean expired tokens
        self::cleanExpiredTokens();
        
        // Generate new token
        $token = bin2hex(random_bytes(32));
        $expiry = time() + ($expiryMinutes * 60);
        
        // Store token with metadata
        $_SESSION['csrf_tokens'][$formId] = [
            'token' => $token,
            'expiry' => $expiry,
            'created' => time(),
            'used' => false
        ];
        
        // Log token generation
        self::logSecurityEvent('csrf_token_generated', [
            'form_id' => $formId,
            'expiry_minutes' => $expiryMinutes
        ]);
        
        return $token;
    }
    
    /**
     * Validate CSRF token with enhanced security
     */
    public static function validateCSRFToken($token, $formId = 'default') {
        if (!isset($_SESSION['csrf_tokens'][$formId])) {
            self::logSecurityEvent('csrf_token_missing', ['form_id' => $formId]);
            return false;
        }
        
        $tokenData = $_SESSION['csrf_tokens'][$formId];
        
        // Check if token is expired
        if (time() > $tokenData['expiry']) {
            self::logSecurityEvent('csrf_token_expired', [
                'form_id' => $formId,
                'expiry_time' => $tokenData['expiry']
            ]);
            unset($_SESSION['csrf_tokens'][$formId]);
            return false;
        }
        
        // Check if token was already used (prevent replay attacks)
        if ($tokenData['used']) {
            self::logSecurityEvent('csrf_token_reused', ['form_id' => $formId]);
            unset($_SESSION['csrf_tokens'][$formId]);
            return false;
        }
        
        // Validate token
        if (!hash_equals($tokenData['token'], $token)) {
            self::logSecurityEvent('csrf_token_invalid', ['form_id' => $formId]);
            return false;
        }
        
        // Mark token as used
        $_SESSION['csrf_tokens'][$formId]['used'] = true;
        
        // Log successful validation
        self::logSecurityEvent('csrf_token_validated', ['form_id' => $formId]);
        
        return true;
    }
    
    /**
     * Clean expired tokens
     */
    private static function cleanExpiredTokens() {
        if (!isset($_SESSION['csrf_tokens'])) {
            return;
        }
        
        $currentTime = time();
        foreach ($_SESSION['csrf_tokens'] as $formId => $tokenData) {
            if ($currentTime > $tokenData['expiry']) {
                unset($_SESSION['csrf_tokens'][$formId]);
                self::logSecurityEvent('csrf_token_cleaned', ['form_id' => $formId]);
            }
        }
    }
    
    /**
     * Rotate all CSRF tokens (for security)
     */
    public static function rotateAllTokens() {
        if (!isset($_SESSION['csrf_tokens'])) {
            return;
        }
        
        foreach ($_SESSION['csrf_tokens'] as $formId => $tokenData) {
            if (!$tokenData['used']) {
                $_SESSION['csrf_tokens'][$formId]['token'] = bin2hex(random_bytes(32));
                $_SESSION['csrf_tokens'][$formId]['created'] = time();
            }
        }
        
        self::logSecurityEvent('csrf_tokens_rotated');
    }
    
    /**
     * Get token info for debugging
     */
    public static function getTokenInfo($formId = 'default') {
        if (!isset($_SESSION['csrf_tokens'][$formId])) {
            return null;
        }
        
        $tokenData = $_SESSION['csrf_tokens'][$formId];
        return [
            'form_id' => $formId,
            'created' => date('Y-m-d H:i:s', $tokenData['created']),
            'expires' => date('Y-m-d H:i:s', $tokenData['expiry']),
            'used' => $tokenData['used'],
            'expired' => time() > $tokenData['expiry']
        ];
    }
    
    /**
     * Check if request is from same origin
     */
    public static function checkOrigin() {
        if (!isset($_SERVER['HTTP_ORIGIN']) && !isset($_SERVER['HTTP_REFERER'])) {
            return false;
        }
        
        $allowedOrigins = [
            'http://localhost',
            'https://localhost',
            'http://chanseclinic.com',
            'https://chanseclinic.com',
            'http://www.chanseclinic.com',
            'https://www.chanseclinic.com'
        ];
        
        $origin = $_SERVER['HTTP_ORIGIN'] ?? parse_url($_SERVER['HTTP_REFERER'], PHP_URL_SCHEME) . '://' . parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
        
        foreach ($allowedOrigins as $allowedOrigin) {
            if (strpos($origin, $allowedOrigin) === 0) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Check for suspicious request patterns
     */
    public static function detectSuspiciousActivity() {
        $suspicious = false;
        
        // Check for rapid submissions
        if (isset($_SESSION['last_submission_time'])) {
            $timeDiff = time() - $_SESSION['last_submission_time'];
            if ($timeDiff < 5) { // Less than 5 seconds between submissions
                $suspicious = true;
            }
        }
        
        // Check for empty user agent
        if (empty($_SERVER['HTTP_USER_AGENT'])) {
            $suspicious = true;
        }
        
        // Check for suspicious user agents
        $suspiciousUserAgents = [
            'bot', 'crawler', 'spider', 'scraper', 'curl', 'wget', 'python', 'java'
        ];
        
        $userAgent = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
        foreach ($suspiciousUserAgents as $agent) {
            if (strpos($userAgent, $agent) !== false) {
                $suspicious = true;
                break;
            }
        }
        
        // Check for excessive submissions from same IP
        if (isset($_SESSION['submission_count'])) {
            if ($_SESSION['submission_count'] > 10) { // More than 10 submissions per session
                $suspicious = true;
            }
        }
        
        return $suspicious;
    }
    
    /**
     * Rate limiting check
     */
    public static function checkRateLimit($ip, $email) {
        // This would typically check against a database or cache
        // For now, we'll use session-based rate limiting
        $key = "rate_limit_{$ip}_{$email}";
        
        if (isset($_SESSION[$key])) {
            $lastSubmission = $_SESSION[$key]['time'];
            $count = $_SESSION[$key]['count'];
            
            // Reset counter if more than 1 hour has passed
            if (time() - $lastSubmission > 3600) {
                $_SESSION[$key] = ['time' => time(), 'count' => 1];
                return true;
            }
            
            // Check if limit exceeded
            if ($count >= RATE_LIMIT_PER_HOUR) {
                return false;
            }
            
            // Increment counter
            $_SESSION[$key]['count']++;
            return true;
        } else {
            $_SESSION[$key] = ['time' => time(), 'count' => 1];
            return true;
        }
    }
    
    /**
     * Check if request is rate limited (for newsletter)
     */
    public function isRateLimited($ipAddress, $action, $limit, $window) {
        // Simple rate limiting - can be enhanced with database storage
        $key = "rate_limit_{$action}_{$ipAddress}";
        
        if (isset($_SESSION[$key])) {
            $lastSubmission = $_SESSION[$key]['time'];
            $count = $_SESSION[$key]['count'];
            
            // Reset counter if window has passed
            if (time() - $lastSubmission > $window) {
                $_SESSION[$key] = ['time' => time(), 'count' => 1];
                return false;
            }
            
            // Check if limit exceeded
            if ($count >= $limit) {
                return true;
            }
            
            // Increment counter
            $_SESSION[$key]['count']++;
            return false;
        } else {
            $_SESSION[$key] = ['time' => time(), 'count' => 1];
            return false;
        }
    }
    
    /**
     * Check if request is spam (for newsletter)
     */
    public function isSpam($input) {
        // Simple spam detection - can be enhanced
        $suspicious = false;
        
        // Check for honeypot fields
        if (!empty($input['website']) || !empty($input['email_confirm']) || !empty($input['phone_confirm'])) {
            $suspicious = true;
        }
        
        // Check for suspicious content
        $suspiciousWords = ['viagra', 'casino', 'loan', 'credit', 'free money', 'make money fast'];
        $content = strtolower(implode(' ', $input));
        
        foreach ($suspiciousWords as $word) {
            if (strpos($content, $word) !== false) {
                $suspicious = true;
                break;
            }
        }
        
        // Check for rapid submissions
        if (isset($_SESSION['last_submission_time'])) {
            $timeDiff = time() - $_SESSION['last_submission_time'];
            if ($timeDiff < 3) { // Less than 3 seconds between submissions
                $suspicious = true;
            }
        }
        
        $_SESSION['last_submission_time'] = time();
        
        return $suspicious;
    }
    
    /**
     * Get client IP address
     */
    public function getClientIP() {
        $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Sanitize and validate input
     */
    public static function sanitizeInput($data) {
        $sanitized = [];
        
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                // Remove null bytes and control characters
                $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
                
                // Trim whitespace
                $value = trim($value);
                
                // Convert special characters to HTML entities
                $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                
                // Remove potential script tags
                $value = preg_replace('/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/mi', '', $value);
                
                // Remove potential SQL injection patterns
                $value = preg_replace('/union\s+select|drop\s+table|insert\s+into|delete\s+from|update\s+set/i', '', $value);
                
                $sanitized[$key] = $value;
            } else {
                $sanitized[$key] = $value;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Log security events
     */
    public static function logSecurityEvent($event, $details = []) {
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'event' => $event,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
            'details' => $details
        ];
        
        $logFile = __DIR__ . '/../../logs/security.log';
        $logDir = dirname($logFile);
        
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        
        file_put_contents($logFile, json_encode($logEntry) . "\n", FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Set security headers
     */
    public static function setSecurityHeaders() {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\' https://cdn.tailwindcss.com https://code.jquery.com https://cdnjs.cloudflare.com; style-src \'self\' \'unsafe-inline\' https://cdn.tailwindcss.com https://cdnjs.cloudflare.com https://fonts.googleapis.com; font-src \'self\' https://fonts.gstatic.com; img-src \'self\' data: https:; connect-src \'self\';');
    }
    
    /**
     * Initialize security session
     */
    public static function initSecuritySession() {
        // Set session security before starting session
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
        ini_set('session.use_strict_mode', 1);
        
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        // Regenerate session ID periodically
        if (!isset($_SESSION['last_regeneration'])) {
            $_SESSION['last_regeneration'] = time();
        } elseif (time() - $_SESSION['last_regeneration'] > 1800) { // 30 minutes
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
}
?> 