<?php
/**
 * Professional Password Handler
 * Secure password management with proper validation and security features
 */

class PasswordHandler {
    private $pdo;
    private $minLength = 8;
    private $maxLength = 128;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Verify current password against database
     */
    public function verifyCurrentPassword($username, $currentPassword) {
        try {
            $stmt = $this->pdo->prepare("SELECT password_hash FROM admin_users WHERE username = ? AND is_active = 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($currentPassword, $user['password_hash'])) {
                return true;
            }
            return false;
        } catch (Exception $e) {
            error_log("Password verification error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Change password in database with security checks
     */
    public function changePassword($username, $newPassword, $currentPassword = null) {
        try {
            // Verify current password if provided
            if ($currentPassword && !$this->verifyCurrentPassword($username, $currentPassword)) {
                return ['success' => false, 'message' => 'Current password is incorrect.'];
            }
            
            // Validate new password strength
            $validation = $this->validatePasswordStrength($newPassword);
            if (!empty($validation['errors'])) {
                return ['success' => false, 'message' => 'Password requirements not met:<br>' . implode('<br>', $validation['errors'])];
            }
            
            // Check if new password is same as current
            if ($currentPassword && $newPassword === $currentPassword) {
                return ['success' => false, 'message' => 'New password must be different from current password.'];
            }
            
            // Hash the new password
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            
            // Update password in database
            $stmt = $this->pdo->prepare("UPDATE admin_users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE username = ? AND is_active = 1");
            $result = $stmt->execute([$passwordHash, $username]);
            
            if ($result && $stmt->rowCount() > 0) {
                // Log password change for security
                $this->logPasswordChange($username);
                
                // Clear any existing sessions for security
                $this->clearUserSessions($username);
                
                return ['success' => true, 'message' => 'Password changed successfully! Please login again with your new password.'];
            }
            
            return ['success' => false, 'message' => 'Failed to update password. Please try again.'];
            
        } catch (Exception $e) {
            error_log("Password change error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred while changing password. Please try again.'];
        }
    }
    
    /**
     * Professional password strength validation
     */
    public function validatePasswordStrength($password) {
        $errors = [];
        $warnings = [];
        $score = 0;
        
        // Basic length requirements
        if (strlen($password) < $this->minLength) {
            $errors[] = "Password must be at least {$this->minLength} characters long";
        } elseif (strlen($password) > $this->maxLength) {
            $errors[] = "Password must be no more than {$this->maxLength} characters long";
        } else {
            $score += 1;
        }
        
        // Character type requirements
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter";
        } else {
            $score += 1;
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $warnings[] = "Consider adding uppercase letters for better security";
        } else {
            $score += 1;
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number";
        } else {
            $score += 1;
        }
        
        if (!preg_match('/[^A-Za-z0-9]/', $password)) {
            $warnings[] = "Consider adding special characters for better security";
        } else {
            $score += 1;
        }
        
        // Additional security checks
        if (preg_match('/(.)\1{2,}/', $password)) {
            $warnings[] = "Avoid repeating characters (e.g., 'aaa', '111')";
        }
        
        if (preg_match('/(123|abc|qwe|password|admin)/i', $password)) {
            $warnings[] = "Avoid common patterns and words";
        }
        
        // Password strength rating
        $strength = 'weak';
        if ($score >= 4) {
            $strength = 'strong';
        } elseif ($score >= 3) {
            $strength = 'medium';
        }
        
        return [
            'errors' => $errors,
            'warnings' => $warnings,
            'score' => $score,
            'strength' => $strength,
            'valid' => empty($errors)
        ];
    }
    
    /**
     * Create default admin user if not exists
     */
    public function createDefaultAdmin() {
        try {
            // Check if admin user exists
            $stmt = $this->pdo->prepare("SELECT id FROM admin_users WHERE username = 'admin'");
            $stmt->execute();
            
            if ($stmt->rowCount() == 0) {
                // Create default admin user with secure password
                $defaultPassword = 'Admin@2024';
                $passwordHash = password_hash($defaultPassword, PASSWORD_DEFAULT);
                
                $stmt = $this->pdo->prepare("
                    INSERT INTO admin_users (username, email, password_hash, full_name, role, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    'admin',
                    'admin@chanseclinic.com',
                    $passwordHash,
                    'System Administrator',
                    'admin',
                    1
                ]);
                
                return ['success' => true, 'password' => $defaultPassword];
            }
            return ['success' => true, 'password' => null];
        } catch (Exception $e) {
            error_log("Create default admin error: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Get admin user by username
     */
    public function getAdminUser($username) {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM admin_users WHERE username = ? AND is_active = 1");
            $stmt->execute([$username]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Get admin user error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Authenticate admin user
     */
    public function authenticate($username, $password) {
        try {
            $user = $this->getAdminUser($username);
            
            if ($user && password_verify($password, $user['password_hash'])) {
                // Update last login
                $stmt = $this->pdo->prepare("UPDATE admin_users SET last_login = CURRENT_TIMESTAMP WHERE id = ?");
                $stmt->execute([$user['id']]);
                
                return $user;
            }
            return null;
        } catch (Exception $e) {
            error_log("Authentication error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Log password change for security audit
     */
    private function logPasswordChange($username) {
        try {
            $logEntry = [
                'timestamp' => date('Y-m-d H:i:s'),
                'username' => $username,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                'action' => 'password_change'
            ];
            
            $logFile = __DIR__ . '/../../logs/security.log';
            
            // Ensure logs directory exists
            $logsDir = dirname($logFile);
            if (!is_dir($logsDir)) {
                mkdir($logsDir, 0755, true);
            }
            
            file_put_contents($logFile, json_encode($logEntry) . "\n", FILE_APPEND | LOCK_EX);
        } catch (Exception $e) {
            error_log("Password change logging error: " . $e->getMessage());
        }
    }
    
    /**
     * Clear user sessions for security
     */
    private function clearUserSessions($username) {
        try {
            // This would clear any existing sessions for the user
            // Implementation depends on your session management system
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
        } catch (Exception $e) {
            error_log("Session clear error: " . $e->getMessage());
        }
    }
    
    /**
     * Generate secure random password
     */
    public function generateSecurePassword($length = 12) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+-=[]{}|;:,.<>?';
        $password = '';
        
        // Ensure at least one character from each category
        $password .= chr(rand(97, 122)); // lowercase
        $password .= chr(rand(65, 90));  // uppercase
        $password .= chr(rand(48, 57));  // number
        $password .= '!@#$%^&*'[rand(0, 7)]; // special
        
        // Fill the rest randomly
        for ($i = 4; $i < $length; $i++) {
            $password .= $chars[rand(0, strlen($chars) - 1)];
        }
        
        // Shuffle the password
        return str_shuffle($password);
    }
}
?> 