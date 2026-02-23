<?php
/**
 * Advanced Rate Limit Model
 * Handles database-backed rate limiting with multiple protection layers
 */

class AdvancedRateLimit {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->createTable();
    }
    
    /**
     * Create rate limit table if it doesn't exist
     */
    private function createTable() {
        $sql = "CREATE TABLE IF NOT EXISTS rate_limits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            identifier VARCHAR(255) NOT NULL,
            type ENUM('ip', 'email', 'ip_email', 'global') NOT NULL,
            count INT DEFAULT 1,
            first_request TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_request TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            blocked BOOLEAN DEFAULT FALSE,
            block_reason VARCHAR(255),
            INDEX idx_identifier_type (identifier, type),
            INDEX idx_last_request (last_request),
            INDEX idx_blocked (blocked)
        )";
        
        try {
            $this->pdo->exec($sql);
        } catch (PDOException $e) {
            error_log("Failed to create rate_limits table: " . $e->getMessage());
        }
    }
    
    /**
     * Check rate limit for multiple identifiers
     */
    public function checkRateLimit($identifiers, $limits) {
        $results = [];
        
        foreach ($identifiers as $type => $identifier) {
            $results[$type] = $this->checkSingleRateLimit($identifier, $type, $limits[$type] ?? 5);
        }
        
        return $results;
    }
    
    /**
     * Check rate limit for a single identifier
     */
    private function checkSingleRateLimit($identifier, $type, $limit) {
        $now = time();
        $window = 3600; // 1 hour window
        
        try {
            // Get current rate limit record
            $stmt = $this->pdo->prepare("
                SELECT * FROM rate_limits 
                WHERE identifier = ? AND type = ? 
                ORDER BY last_request DESC 
                LIMIT 1
            ");
            $stmt->execute([$identifier, $type]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$record) {
                // First request from this identifier
                $this->createRateLimitRecord($identifier, $type);
                return [
                    'allowed' => true,
                    'remaining' => $limit - 1,
                    'reset_time' => $now + $window,
                    'reason' => 'first_request'
                ];
            }
            
            // Check if blocked
            if ($record['blocked']) {
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'reset_time' => strtotime($record['last_request']) + $window,
                    'reason' => $record['block_reason'] ?? 'blocked'
                ];
            }
            
            $lastRequest = strtotime($record['last_request']);
            $timeDiff = $now - $lastRequest;
            
            // Reset if window has passed
            if ($timeDiff > $window) {
                $this->resetRateLimit($identifier, $type);
                return [
                    'allowed' => true,
                    'remaining' => $limit - 1,
                    'reset_time' => $now + $window,
                    'reason' => 'window_reset'
                ];
            }
            
            // Check if limit exceeded
            if ($record['count'] >= $limit) {
                // Block this identifier
                $this->blockIdentifier($identifier, $type, 'rate_limit_exceeded');
                
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'reset_time' => $lastRequest + $window,
                    'reason' => 'rate_limit_exceeded'
                ];
            }
            
            // Increment count
            $this->incrementRateLimit($identifier, $type);
            
            return [
                'allowed' => true,
                'remaining' => $limit - $record['count'] - 1,
                'reset_time' => $lastRequest + $window,
                'reason' => 'within_limit'
            ];
            
        } catch (PDOException $e) {
            error_log("Rate limit check error: " . $e->getMessage());
            // Fallback to session-based rate limiting
            return $this->fallbackRateLimit($identifier, $type, $limit);
        }
    }
    
    /**
     * Create new rate limit record
     */
    private function createRateLimitRecord($identifier, $type) {
        $stmt = $this->pdo->prepare("
            INSERT INTO rate_limits (identifier, type, count, first_request, last_request)
            VALUES (?, ?, 1, NOW(), NOW())
        ");
        $stmt->execute([$identifier, $type]);
    }
    
    /**
     * Reset rate limit for identifier
     */
    private function resetRateLimit($identifier, $type) {
        $stmt = $this->pdo->prepare("
            UPDATE rate_limits 
            SET count = 1, first_request = NOW(), last_request = NOW(), blocked = FALSE, block_reason = NULL
            WHERE identifier = ? AND type = ?
        ");
        $stmt->execute([$identifier, $type]);
    }
    
    /**
     * Increment rate limit count
     */
    private function incrementRateLimit($identifier, $type) {
        $stmt = $this->pdo->prepare("
            UPDATE rate_limits 
            SET count = count + 1, last_request = NOW()
            WHERE identifier = ? AND type = ?
        ");
        $stmt->execute([$identifier, $type]);
    }
    
    /**
     * Block identifier
     */
    private function blockIdentifier($identifier, $type, $reason) {
        $stmt = $this->pdo->prepare("
            UPDATE rate_limits 
            SET blocked = TRUE, block_reason = ?
            WHERE identifier = ? AND type = ?
        ");
        $stmt->execute([$reason, $identifier, $type]);
    }
    
    /**
     * Fallback to session-based rate limiting
     */
    private function fallbackRateLimit($identifier, $type, $limit) {
        $key = "rate_limit_{$type}_{$identifier}";
        
        if (isset($_SESSION[$key])) {
            $lastSubmission = $_SESSION[$key]['time'];
            $count = $_SESSION[$key]['count'];
            
            if (time() - $lastSubmission > 3600) {
                $_SESSION[$key] = ['time' => time(), 'count' => 1];
                return ['allowed' => true, 'remaining' => $limit - 1, 'reason' => 'fallback_reset'];
            }
            
            if ($count >= $limit) {
                return ['allowed' => false, 'remaining' => 0, 'reason' => 'fallback_limit_exceeded'];
            }
            
            $_SESSION[$key]['count']++;
            return ['allowed' => true, 'remaining' => $limit - $count - 1, 'reason' => 'fallback_within_limit'];
        } else {
            $_SESSION[$key] = ['time' => time(), 'count' => 1];
            return ['allowed' => true, 'remaining' => $limit - 1, 'reason' => 'fallback_first'];
        }
    }
    
    /**
     * Get rate limit statistics
     */
    public function getStats() {
        try {
            $stmt = $this->pdo->query("
                SELECT 
                    type,
                    COUNT(*) as total_records,
                    SUM(CASE WHEN blocked = 1 THEN 1 ELSE 0 END) as blocked_count,
                    AVG(count) as avg_count,
                    MAX(count) as max_count
                FROM rate_limits 
                GROUP BY type
            ");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Failed to get rate limit stats: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Clean old rate limit records
     */
    public function cleanup($days = 7) {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM rate_limits 
                WHERE last_request < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$days]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log("Failed to cleanup rate limits: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Unblock identifier
     */
    public function unblock($identifier, $type) {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE rate_limits 
                SET blocked = FALSE, block_reason = NULL
                WHERE identifier = ? AND type = ?
            ");
            $stmt->execute([$identifier, $type]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Failed to unblock identifier: " . $e->getMessage());
            return false;
        }
    }
}
?> 