<?php

/**
 * Advanced Spam Protection Class
 * 
 * Provides multiple layers of spam detection:
 * - Honeypot field detection
 * - Time-based protection
 * - Content analysis
 * - Pattern matching
 * - IP reputation checking
 * - User agent analysis
 */

class SpamProtection {
    private $db;
    private $config;
    private $suspiciousPatterns;
    private $spamWords;
    private $logFile;
    
    public function __construct($db) {
        $this->db = $db;
        $this->config = [
            'min_form_time' => 3, // Minimum seconds to fill form
            'max_form_time' => 3600, // Maximum seconds to fill form (1 hour)
            'suspicious_threshold' => 2, // Number of suspicious indicators before blocking
            'log_spam' => true,
            'block_suspicious' => true
        ];
        
        $this->suspiciousPatterns = [
            'email' => [
                '/test@/i',
                '/spam@/i',
                '/bot@/i',
                '/admin@/i',
                '/info@/i',
                '/noreply@/i'
            ],
            'phone' => [
                '/^1234567890$/',
                '/^0000000000$/',
                '/^1111111111$/'
            ],
            'name' => [
                '/(.)\1{3,}/', // Repeated characters
                '/^[A-Za-z]{1,2}$/', // Too short names
                '/^[0-9]+$/', // Numbers only
                '/^[A-Za-z0-9]{20,}$/' // Too long random strings
            ],
            'message' => [
                '/(.)\1{5,}/', // Repeated characters
                '/[A-Z]{10,}/', // ALL CAPS
                '/[0-9]{10,}/', // Too many numbers
                '/http[s]?:\/\/[^\s]+/', // URLs
                '/[^\w\s]{10,}/' // Too many special characters
            ]
        ];
        
        $this->spamWords = [
            'viagra', 'casino', 'loan', 'credit', 'debt', 'weight loss', 'make money',
            'earn money', 'work from home', 'get rich', 'free money', 'lottery',
            'pharmacy', 'medication', 'prescription', 'buy now', 'limited time',
            'act now', 'click here', 'subscribe', 'unsubscribe', 'opt out',
            'cheap', 'discount', 'offer', 'deal', 'sale', 'free trial'
        ];
        
        $this->logFile = __DIR__ . '/../../logs/spam_detection.log';
    }
    
    /**
     * Main spam detection method
     */
    public function detectSpam($data) {
        $warnings = [];
        $score = 0;
        
        // 1. Honeypot Detection
        $honeypotResult = $this->checkHoneypot($data);
        if ($honeypotResult['is_spam']) {
            $warnings[] = 'Honeypot field filled: ' . $honeypotResult['field'];
            $score += 10; // High score for honeypot
        }
        
        // 2. Time-based Protection
        $timeResult = $this->checkTiming($data);
        if ($timeResult['is_suspicious']) {
            $warnings[] = $timeResult['reason'];
            $score += $timeResult['score'];
        }
        
        // 3. Content Analysis
        $contentResult = $this->analyzeContent($data);
        $warnings = array_merge($warnings, $contentResult['warnings']);
        $score += $contentResult['score'];
        
        // 4. Pattern Matching
        $patternResult = $this->checkPatterns($data);
        $warnings = array_merge($warnings, $patternResult['warnings']);
        $score += $patternResult['score'];
        
        // 5. User Agent Analysis
        $uaResult = $this->analyzeUserAgent();
        if ($uaResult['is_suspicious']) {
            $warnings[] = $uaResult['reason'];
            $score += $uaResult['score'];
        }
        
        // 6. IP Analysis
        $ipResult = $this->analyzeIP();
        if ($ipResult['is_suspicious']) {
            $warnings[] = $ipResult['reason'];
            $score += $ipResult['score'];
        }
        
        // Determine if submission is spam
        $isSpam = $score >= 5 || count($warnings) >= $this->config['suspicious_threshold'];
        
        // Log spam detection
        if ($this->config['log_spam'] && ($isSpam || count($warnings) > 0)) {
            $this->logSpamDetection($data, $warnings, $score, $isSpam);
        }
        
        return [
            'is_spam' => $isSpam,
            'score' => $score,
            'warnings' => $warnings,
            'threshold' => $this->config['suspicious_threshold'],
            'block' => $isSpam && $this->config['block_suspicious']
        ];
    }
    
    /**
     * Check honeypot fields
     */
    private function checkHoneypot($data) {
        $honeypotFields = ['website', 'email_confirm', 'phone_confirm'];
        
        foreach ($honeypotFields as $field) {
            if (isset($data[$field]) && !empty(trim($data[$field]))) {
                return [
                    'is_spam' => true,
                    'field' => $field,
                    'value' => $data[$field]
                ];
            }
        }
        
        return ['is_spam' => false];
    }
    
    /**
     * Check form submission timing
     */
    private function checkTiming($data) {
        $currentTime = time();
        $formLoadTime = isset($data['form_load_time']) ? (int)($data['form_load_time'] / 1000) : 0;
        $submitTime = isset($data['submit_time']) ? (int)($data['submit_time'] / 1000) : $currentTime;
        
        if ($formLoadTime == 0) {
            return [
                'is_suspicious' => true,
                'reason' => 'No form load time detected',
                'score' => 3
            ];
        }
        
        $timeDiff = $submitTime - $formLoadTime;
        
        // Too fast submission
        if ($timeDiff < $this->config['min_form_time']) {
            return [
                'is_suspicious' => true,
                'reason' => "Form submitted too quickly ({$timeDiff}s)",
                'score' => 5
            ];
        }
        
        // Too slow submission (potential session timeout)
        if ($timeDiff > $this->config['max_form_time']) {
            return [
                'is_suspicious' => true,
                'reason' => "Form submitted too slowly ({$timeDiff}s)",
                'score' => 2
            ];
        }
        
        return ['is_suspicious' => false];
    }
    
    /**
     * Analyze content for spam indicators
     */
    private function analyzeContent($data) {
        $warnings = [];
        $score = 0;
        
        // Check for spam words in message
        if (isset($data['message'])) {
            $message = strtolower($data['message']);
            $foundSpamWords = [];
            
            foreach ($this->spamWords as $word) {
                if (strpos($message, $word) !== false) {
                    $foundSpamWords[] = $word;
                }
            }
            
            if (!empty($foundSpamWords)) {
                $warnings[] = 'Spam words detected: ' . implode(', ', $foundSpamWords);
                $score += count($foundSpamWords) * 2;
            }
        }
        
        // Check for suspicious email patterns
        if (isset($data['email'])) {
            $email = strtolower($data['email']);
            if (preg_match('/test|spam|bot|admin|info|noreply/', $email)) {
                $warnings[] = 'Suspicious email pattern detected';
                $score += 3;
            }
        }
        
        // Check for repeated characters
        if (isset($data['firstName']) && preg_match('/(.)\1{3,}/', $data['firstName'])) {
            $warnings[] = 'Repeated characters in first name';
            $score += 2;
        }
        
        if (isset($data['message']) && preg_match('/(.)\1{5,}/', $data['message'])) {
            $warnings[] = 'Repeated characters in message';
            $score += 3;
        }
        
        return ['warnings' => $warnings, 'score' => $score];
    }
    
    /**
     * Check for suspicious patterns
     */
    private function checkPatterns($data) {
        $warnings = [];
        $score = 0;
        
        foreach ($this->suspiciousPatterns as $field => $patterns) {
            if (isset($data[$field])) {
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $data[$field])) {
                        $warnings[] = "Suspicious pattern in {$field}";
                        $score += 2;
                        break; // Only count once per field
                    }
                }
            }
        }
        
        return ['warnings' => $warnings, 'score' => $score];
    }
    
    /**
     * Analyze user agent
     */
    private function analyzeUserAgent() {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        // Check for common bot user agents
        $botPatterns = [
            '/bot/i', '/crawler/i', '/spider/i', '/scraper/i',
            '/curl/i', '/wget/i', '/python/i', '/java/i'
        ];
        
        foreach ($botPatterns as $pattern) {
            if (preg_match($pattern, $userAgent)) {
                return [
                    'is_suspicious' => true,
                    'reason' => 'Bot user agent detected: ' . $userAgent,
                    'score' => 8
                ];
            }
        }
        
        // Check for missing user agent
        if (empty($userAgent)) {
            return [
                'is_suspicious' => true,
                'reason' => 'Missing user agent',
                'score' => 5
            ];
        }
        
        return ['is_suspicious' => false];
    }
    
    /**
     * Analyze IP address
     */
    private function analyzeIP() {
        $ip = $this->getClientIP();
        
        // Check if IP is in spam database (simplified check)
        $suspiciousIPs = [
            '127.0.0.1', // Localhost
            '0.0.0.0',   // Invalid IP
            '255.255.255.255' // Broadcast
        ];
        
        if (in_array($ip, $suspiciousIPs)) {
            return [
                'is_suspicious' => true,
                'reason' => 'Suspicious IP address: ' . $ip,
                'score' => 5
            ];
        }
        
        // Check IP reputation in database
        $stmt = $this->db->prepare("SELECT spam_count, last_spam_time FROM ip_reputation WHERE ip_address = ?");
        $stmt->execute([$ip]);
        $reputation = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($reputation && $reputation['spam_count'] > 5) {
            return [
                'is_suspicious' => true,
                'reason' => 'IP has spam history: ' . $reputation['spam_count'] . ' previous attempts',
                'score' => $reputation['spam_count'] * 2
            ];
        }
        
        return ['is_suspicious' => false];
    }
    
    /**
     * Get client IP address
     */
    private function getClientIP() {
        $ipKeys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR'];
        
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
     * Log spam detection
     */
    private function logSpamDetection($data, $warnings, $score, $isSpam) {
        $logDir = dirname($this->logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'ip' => $this->getClientIP(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            'is_spam' => $isSpam,
            'score' => $score,
            'warnings' => $warnings,
            'data' => array_diff_key($data, array_flip(['csrf_token', 'website', 'email_confirm', 'phone_confirm', 'timestamp', 'form_load_time', 'submit_time']))
        ];
        
        $logLine = json_encode($logEntry) . "\n";
        file_put_contents($this->logFile, $logLine, FILE_APPEND | LOCK_EX);
        
        // Also log to database for admin panel
        $this->logToDatabase($logEntry);
    }
    
    /**
     * Log to database for admin panel
     */
    private function logToDatabase($logEntry) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO spam_logs (ip_address, user_agent, is_spam, score, warnings, form_data, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $logEntry['ip'],
                $logEntry['user_agent'],
                $logEntry['is_spam'] ? 1 : 0,
                $logEntry['score'],
                json_encode($logEntry['warnings']),
                json_encode($logEntry['data'])
            ]);
            
            // Update IP reputation
            $this->updateIPReputation($logEntry['ip'], $logEntry['is_spam']);
            
        } catch (Exception $e) {
            error_log("Failed to log spam detection to database: " . $e->getMessage());
        }
    }
    
    /**
     * Update IP reputation
     */
    private function updateIPReputation($ip, $isSpam) {
        try {
            if ($isSpam) {
                $stmt = $this->db->prepare("
                    INSERT INTO ip_reputation (ip_address, spam_count, last_spam_time)
                    VALUES (?, 1, NOW())
                    ON DUPLICATE KEY UPDATE
                    spam_count = spam_count + 1,
                    last_spam_time = NOW()
                ");
                $stmt->execute([$ip]);
            }
        } catch (Exception $e) {
            error_log("Failed to update IP reputation: " . $e->getMessage());
        }
    }
    
    /**
     * Get spam statistics
     */
    public function getSpamStats() {
        try {
            $stats = [];
            
            // Total spam attempts
            $stmt = $this->db->query("SELECT COUNT(*) as total FROM spam_logs WHERE is_spam = 1");
            $stats['total_spam'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            // Recent spam attempts (last 24 hours)
            $stmt = $this->db->query("SELECT COUNT(*) as recent FROM spam_logs WHERE is_spam = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
            $stats['recent_spam'] = $stmt->fetch(PDO::FETCH_ASSOC)['recent'];
            
            // Top spam IPs
            $stmt = $this->db->query("
                SELECT ip_address, COUNT(*) as count 
                FROM spam_logs 
                WHERE is_spam = 1 
                GROUP BY ip_address 
                ORDER BY count DESC 
                LIMIT 10
            ");
            $stats['top_spam_ips'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Common warnings
            $stmt = $this->db->query("
                SELECT warnings, COUNT(*) as count 
                FROM spam_logs 
                WHERE is_spam = 1 
                GROUP BY warnings 
                ORDER BY count DESC 
                LIMIT 10
            ");
            $stats['common_warnings'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return $stats;
            
        } catch (Exception $e) {
            error_log("Failed to get spam stats: " . $e->getMessage());
            return [];
        }
    }
} 