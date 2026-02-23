<?php
/**
 * Session Manager
 * Handles session timeout and login attempts tracking
 */

class SessionManager {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->createTables();
    }
    
    /**
     * Create necessary tables for session management
     */
    private function createTables() {
        // Create login attempts table
        $sql = "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(255) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            success BOOLEAN DEFAULT FALSE,
            user_agent TEXT,
            INDEX idx_username_ip (username, ip_address),
            INDEX idx_attempt_time (attempt_time),
            INDEX idx_ip_address (ip_address)
        )";
        
        try {
            $this->pdo->exec($sql);
        } catch (PDOException $e) {
            error_log("Failed to create login_attempts table: " . $e->getMessage());
        }
        
        // Create blocked IPs table
        $sql = "CREATE TABLE IF NOT EXISTS blocked_ips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            reason VARCHAR(255) NOT NULL,
            blocked_until TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_ip (ip_address),
            INDEX idx_blocked_until (blocked_until)
        )";
        
        try {
            $this->pdo->exec($sql);
        } catch (PDOException $e) {
            error_log("Failed to create blocked_ips table: " . $e->getMessage());
        }
    }
    
    /**
     * Check if current session has timed out
     */
    public function checkSessionTimeout() {
        if (!isset($_SESSION['admin_logged_in']) || !$_SESSION['admin_logged_in']) {
            return false;
        }
        
        // Get session timeout setting
        $timeout = $this->getSetting('session_timeout', 3600); // Default 1 hour
        $loginTime = $_SESSION['login_time'] ?? time();
        $currentTime = time();
        
        if (($currentTime - $loginTime) > $timeout) {
            // Session has timed out
            $this->logout();
            return true;
        }
        
        // Update last activity time
        $_SESSION['last_activity'] = $currentTime;
        return false;
    }
    
    /**
     * Check if IP is blocked due to too many login attempts
     */
    public function isIPBlocked($ipAddress) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT blocked_until, reason 
                FROM blocked_ips 
                WHERE ip_address = ? AND blocked_until > NOW()
            ");
            $stmt->execute([$ipAddress]);
            $blocked = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($blocked) {
                return [
                    'blocked' => true,
                    'blocked_until' => $blocked['blocked_until'],
                    'reason' => $blocked['reason']
                ];
            }
            
            return ['blocked' => false];
        } catch (PDOException $e) {
            error_log("Error checking IP block: " . $e->getMessage());
            return ['blocked' => false];
        }
    }
    
    /**
     * Check if user can attempt login (not blocked)
     */
    public function canAttemptLogin($username, $ipAddress) {
        // Check if IP is blocked
        $ipBlocked = $this->isIPBlocked($ipAddress);
        if ($ipBlocked['blocked']) {
            return [
                'allowed' => false,
                'reason' => 'IP blocked',
                'blocked_until' => $ipBlocked['blocked_until'],
                'message' => 'Too many failed login attempts. Please try again later.'
            ];
        }
        
        // Get max login attempts setting
        $maxAttempts = $this->getSetting('max_login_attempts', 5);
        $windowMinutes = 15; // 15 minute window
        
        // Count recent failed attempts
        $recentAttempts = $this->getRecentFailedAttempts($username, $ipAddress, $windowMinutes);
        
        if ($recentAttempts >= $maxAttempts) {
            // Block this IP
            $this->blockIP($ipAddress, 'max_login_attempts_exceeded', $windowMinutes);
            
            return [
                'allowed' => false,
                'reason' => 'max_attempts_exceeded',
                'message' => "Too many failed login attempts. Please try again in {$windowMinutes} minutes."
            ];
        }
        
        return [
            'allowed' => true,
            'remaining_attempts' => $maxAttempts - $recentAttempts
        ];
    }
    
    /**
     * Record a login attempt
     */
    public function recordLoginAttempt($username, $ipAddress, $success, $userAgent = '') {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO login_attempts (username, ip_address, success, user_agent)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$username, $ipAddress, $success ? 1 : 0, $userAgent]);
            
            // If successful login, clear failed attempts for this IP
            if ($success) {
                $this->clearFailedAttempts($ipAddress);
            }
            
            return true;
        } catch (PDOException $e) {
            error_log("Error recording login attempt: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get recent failed login attempts
     */
    private function getRecentFailedAttempts($username, $ipAddress, $windowMinutes) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) as count
                FROM login_attempts 
                WHERE (username = ? OR ip_address = ?) 
                AND success = 0 
                AND attempt_time > DATE_SUB(NOW(), INTERVAL ? MINUTE)
            ");
            $stmt->execute([$username, $ipAddress, $windowMinutes]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return (int)$result['count'];
        } catch (PDOException $e) {
            error_log("Error getting recent failed attempts: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Block an IP address
     */
    private function blockIP($ipAddress, $reason, $blockMinutes) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO blocked_ips (ip_address, reason, blocked_until) 
                VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))
                ON DUPLICATE KEY UPDATE 
                reason = VALUES(reason), 
                blocked_until = VALUES(blocked_until)
            ");
            $stmt->execute([$ipAddress, $reason, $blockMinutes]);
            
            // Log the block
            $this->logSecurityEvent('ip_blocked', [
                'ip_address' => $ipAddress,
                'reason' => $reason,
                'block_minutes' => $blockMinutes
            ]);
            
            return true;
        } catch (PDOException $e) {
            error_log("Error blocking IP: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Clear failed attempts for an IP (after successful login)
     */
    private function clearFailedAttempts($ipAddress) {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM login_attempts 
                WHERE ip_address = ? AND success = 0
            ");
            $stmt->execute([$ipAddress]);
            
            // Also unblock IP if it was blocked
            $stmt = $this->pdo->prepare("
                DELETE FROM blocked_ips 
                WHERE ip_address = ?
            ");
            $stmt->execute([$ipAddress]);
            
            return true;
        } catch (PDOException $e) {
            error_log("Error clearing failed attempts: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Clean up old records
     */
    public function cleanup() {
        try {
            // Remove old login attempts (older than 24 hours)
            $stmt = $this->pdo->prepare("
                DELETE FROM login_attempts 
                WHERE attempt_time < DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
            
            // Remove expired IP blocks
            $stmt = $this->pdo->prepare("
                DELETE FROM blocked_ips 
                WHERE blocked_until < NOW()
            ");
            $stmt->execute();
            
            return true;
        } catch (PDOException $e) {
            error_log("Error during cleanup: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get setting value from database
     */
    public function getSetting($key, $default = null) {
        try {
            // Check if system_settings table exists
            $stmt = $this->pdo->prepare("SHOW TABLES LIKE 'system_settings'");
            $stmt->execute();
            if (!$stmt->fetch()) {
                // Table doesn't exist, return default
                return $default;
            }
            
            $stmt = $this->pdo->prepare("
                SELECT setting_value FROM system_settings WHERE setting_key = ?
            ");
            $stmt->execute([$key]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $result ? $result['setting_value'] : $default;
        } catch (PDOException $e) {
            error_log("Error getting setting: " . $e->getMessage());
            return $default;
        }
    }
    
    /**
     * Log security event
     */
    private function logSecurityEvent($event, $details = []) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO security_logs (event_type, description, ip_address, user_agent)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $event,
                json_encode($details),
                $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
            ]);
        } catch (PDOException $e) {
            error_log("Error logging security event: " . $e->getMessage());
        }
    }
    
    /**
     * Logout user and clear session
     */
    public function logout() {
        // Log the logout
        if (isset($_SESSION['admin_username'])) {
            $this->logSecurityEvent('admin_logout', [
                'username' => $_SESSION['admin_username']
            ]);
        }
        
        // Clear session
        session_destroy();
        
        // Clear session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
    }
    
    /**
     * Get login statistics
     */
    public function getLoginStats() {
        try {
            // Get total attempts in last 24 hours
            $stmt = $this->pdo->prepare("
                SELECT 
                    COUNT(*) as total_attempts,
                    SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful_logins,
                    SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed_attempts
                FROM login_attempts 
                WHERE attempt_time > DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get currently blocked IPs
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) as blocked_ips
                FROM blocked_ips 
                WHERE blocked_until > NOW()
            ");
            $stmt->execute();
            $blocked = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return [
                'total_attempts' => (int)$stats['total_attempts'],
                'successful_logins' => (int)$stats['successful_logins'],
                'failed_attempts' => (int)$stats['failed_attempts'],
                'blocked_ips' => (int)$blocked['blocked_ips']
            ];
        } catch (PDOException $e) {
            error_log("Error getting login stats: " . $e->getMessage());
            return [
                'total_attempts' => 0,
                'successful_logins' => 0,
                'failed_attempts' => 0,
                'blocked_ips' => 0
            ];
        }
    }
}
?> 