<?php
/**
 * Relaxed Password Handler
 * More reasonable password requirements - no uppercase or special characters required
 */

class RelaxedPasswordHandler {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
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
    
    public function changePassword($username, $newPassword) {
        try {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $this->pdo->prepare("UPDATE admin_users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE username = ? AND is_active = 1");
            $result = $stmt->execute([$passwordHash, $username]);
            
            if ($result && $stmt->rowCount() > 0) {
                return true;
            }
            return false;
        } catch (Exception $e) {
            error_log("Password change error: " . $e->getMessage());
            return false;
        }
    }
    
    public function validatePasswordStrength($password) {
        $errors = [];
        
        if (strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters long";
        }
        
        // Only require basic requirements - no uppercase or special characters required
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter";
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number";
        }
        
        return $errors;
    }
}
?> 