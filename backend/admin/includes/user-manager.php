<?php
/**
 * User Management System
 * Professional user management for CHANSE CLINIC admin system
 */

class UserManager {
    private $pdo;
    private $passwordHandler;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->passwordHandler = new PasswordHandler($pdo);
    }
    
    /**
     * Create a new moderator account
     */
    public function createModerator($data) {
        try {
            // Validate required fields
            if (empty($data['username']) || empty($data['email']) || empty($data['full_name'])) {
                return ['success' => false, 'message' => 'Username, email, and full name are required.'];
            }
            
            // Check if username or email already exists
            $stmt = $this->pdo->prepare("SELECT id FROM admin_users WHERE username = ? OR email = ?");
            $stmt->execute([$data['username'], $data['email']]);
            if ($stmt->rowCount() > 0) {
                return ['success' => false, 'message' => 'Username or email already exists.'];
            }
            
            // Generate secure password
            $password = $this->generateSecurePassword();
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert new moderator
            $stmt = $this->pdo->prepare("
                INSERT INTO admin_users (
                    username, email, password_hash, full_name, role, 
                    phone, department, notes, created_by, force_password_change
                ) VALUES (?, ?, ?, ?, 'moderator', ?, ?, ?, ?, TRUE)
            ");
            
            $stmt->execute([
                $data['username'],
                $data['email'],
                $passwordHash,
                $data['full_name'],
                $data['phone'] ?? '',
                $data['department'] ?? '',
                $data['notes'] ?? '',
                $_SESSION['admin_id'] ?? 1
            ]);
            
            $userId = $this->pdo->lastInsertId();
            
            // Log the action
            $this->logUserAction('create', $userId, $data['username'], $_SESSION['admin_username'] ?? 'system');
            
            return [
                'success' => true, 
                'message' => 'Moderator account created successfully.',
                'user_id' => $userId,
                'password' => $password
            ];
            
        } catch (Exception $e) {
            error_log("User creation error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create moderator account: ' . $e->getMessage()];
        }
    }
    
    /**
     * Update moderator account
     */
    public function updateModerator($userId, $data) {
        try {
            // Validate user exists and is a moderator
            $stmt = $this->pdo->prepare("SELECT id, username FROM admin_users WHERE id = ? AND role = 'moderator'");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
            
            if (!$user) {
                return ['success' => false, 'message' => 'Moderator account not found.'];
            }
            
            // Check if email is already taken by another user
            if (!empty($data['email'])) {
                $stmt = $this->pdo->prepare("SELECT id FROM admin_users WHERE email = ? AND id != ?");
                $stmt->execute([$data['email'], $userId]);
                if ($stmt->rowCount() > 0) {
                    return ['success' => false, 'message' => 'Email address is already in use by another account.'];
                }
            }
            
            // Update user
            $stmt = $this->pdo->prepare("
                UPDATE admin_users 
                SET full_name = ?, email = ?, phone = ?, department = ?, 
                    notes = ?, is_active = ?, updated_at = NOW()
                WHERE id = ? AND role = 'moderator'
            ");
            
            $stmt->execute([
                $data['full_name'],
                $data['email'],
                $data['phone'] ?? '',
                $data['department'] ?? '',
                $data['notes'] ?? '',
                isset($data['is_active']) ? 1 : 0,
                $userId
            ]);
            
            // Log the action
            $this->logUserAction('update', $userId, $user['username'], $_SESSION['admin_username'] ?? 'system');
            
            return ['success' => true, 'message' => 'Moderator account updated successfully.'];
            
        } catch (Exception $e) {
            error_log("User update error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update moderator account: ' . $e->getMessage()];
        }
    }
    
    /**
     * Delete moderator account
     */
    public function deleteModerator($userId) {
        try {
            // Get user info before deletion
            $stmt = $this->pdo->prepare("SELECT username, full_name FROM admin_users WHERE id = ? AND role = 'moderator'");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
            
            if (!$user) {
                return ['success' => false, 'message' => 'Moderator account not found.'];
            }
            
            // Delete the user
            $stmt = $this->pdo->prepare("DELETE FROM admin_users WHERE id = ? AND role = 'moderator'");
            $stmt->execute([$userId]);
            
            // Log the action
            $this->logUserAction('delete', $userId, $user['username'], $_SESSION['admin_username'] ?? 'system');
            
            return [
                'success' => true, 
                'message' => "Moderator account for {$user['full_name']} ({$user['username']}) deleted successfully."
            ];
            
        } catch (Exception $e) {
            error_log("User deletion error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to delete moderator account: ' . $e->getMessage()];
        }
    }
    
    /**
     * Reset user password
     */
    public function resetPassword($userId) {
        try {
            // Validate user exists and is a moderator
            $stmt = $this->pdo->prepare("SELECT username, email, full_name FROM admin_users WHERE id = ? AND role = 'moderator'");
            $stmt->execute([$userId]);
            $user = $stmt->fetch();
            
            if (!$user) {
                return ['success' => false, 'message' => 'Moderator account not found.'];
            }
            
            // Generate new password
            $newPassword = $this->generateSecurePassword();
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            
            // Update password
            $stmt = $this->pdo->prepare("
                UPDATE admin_users 
                SET password_hash = ?, force_password_change = TRUE, 
                    password_changed_at = NOW(), updated_at = NOW(),
                    login_attempts = 0, locked_until = NULL
                WHERE id = ? AND role = 'moderator'
            ");
            $stmt->execute([$passwordHash, $userId]);
            
            // Log the action
            $this->logUserAction('password_reset', $userId, $user['username'], $_SESSION['admin_username'] ?? 'system');
            
            return [
                'success' => true, 
                'message' => 'Password reset successfully.',
                'password' => $newPassword,
                'user' => $user
            ];
            
        } catch (Exception $e) {
            error_log("Password reset error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to reset password: ' . $e->getMessage()];
        }
    }
    
    /**
     * Get all moderators
     */
    public function getAllModerators() {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, username, email, full_name, phone, department, notes, 
                       is_active, last_login, created_at, created_by, 
                       login_attempts, force_password_change, locked_until
                FROM admin_users 
                WHERE role = 'moderator' 
                ORDER BY created_at DESC
            ");
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (Exception $e) {
            error_log("Get moderators error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get moderator by ID
     */
    public function getModeratorById($userId) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT * FROM admin_users 
                WHERE id = ? AND role = 'moderator'
            ");
            $stmt->execute([$userId]);
            return $stmt->fetch();
        } catch (Exception $e) {
            error_log("Get moderator error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Get user statistics
     */
    public function getUserStatistics() {
        try {
            $stats = [];
            
            // Total moderators
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role = 'moderator'");
            $stmt->execute();
            $stats['total'] = $stmt->fetchColumn();
            
            // Active moderators
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role = 'moderator' AND is_active = 1");
            $stmt->execute();
            $stats['active'] = $stmt->fetchColumn();
            
            // Pending password change
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role = 'moderator' AND force_password_change = 1");
            $stmt->execute();
            $stats['pending_password'] = $stmt->fetchColumn();
            
            // Locked accounts
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role = 'moderator' AND login_attempts > 3");
            $stmt->execute();
            $stats['locked'] = $stmt->fetchColumn();
            
            // Recent logins (last 7 days)
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM admin_users 
                WHERE role = 'moderator' AND last_login >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ");
            $stmt->execute();
            $stats['recent_logins'] = $stmt->fetchColumn();
            
            return $stats;
            
        } catch (Exception $e) {
            error_log("User statistics error: " . $e->getMessage());
            return [
                'total' => 0,
                'active' => 0,
                'pending_password' => 0,
                'locked' => 0,
                'recent_logins' => 0
            ];
        }
    }
    
    /**
     * Unlock user account
     */
    public function unlockAccount($userId) {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE admin_users 
                SET login_attempts = 0, locked_until = NULL, updated_at = NOW()
                WHERE id = ? AND role = 'moderator'
            ");
            $stmt->execute([$userId]);
            
            // Log the action
            $this->logUserAction('unlock', $userId, '', $_SESSION['admin_username'] ?? 'system');
            
            return ['success' => true, 'message' => 'Account unlocked successfully.'];
            
        } catch (Exception $e) {
            error_log("Account unlock error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to unlock account: ' . $e->getMessage()];
        }
    }
    
    /**
     * Generate secure password
     */
    private function generateSecurePassword($length = 12) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }
    
    /**
     * Log user management actions
     */
    private function logUserAction($action, $userId, $username, $performedBy) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_management_logs (action, user_id, username, performed_by, ip_address, timestamp)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $action,
                $userId,
                $username,
                $performedBy,
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ]);
        } catch (Exception $e) {
            error_log("User action logging error: " . $e->getMessage());
        }
    }
    
    /**
     * Validate email format
     */
    public function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    /**
     * Validate username format
     */
    public function validateUsername($username) {
        // Username should be 3-20 characters, alphanumeric and underscores only
        return preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username);
    }
    
    /**
     * Check if username is available
     */
    public function isUsernameAvailable($username, $excludeUserId = null) {
        try {
            $sql = "SELECT id FROM admin_users WHERE username = ?";
            $params = [$username];
            
            if ($excludeUserId) {
                $sql .= " AND id != ?";
                $params[] = $excludeUserId;
            }
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount() === 0;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Check if email is available
     */
    public function isEmailAvailable($email, $excludeUserId = null) {
        try {
            $sql = "SELECT id FROM admin_users WHERE email = ?";
            $params = [$email];
            
            if ($excludeUserId) {
                $sql .= " AND id != ?";
                $params[] = $excludeUserId;
            }
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount() === 0;
        } catch (Exception $e) {
            return false;
        }
    }
}
?>
