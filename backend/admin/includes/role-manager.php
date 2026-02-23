<?php
/**
 * Role-Based Access Control Manager
 * Handles permissions and access control for different admin user roles
 */

class RoleManager {
    private $pdo;
    
    // Define role permissions
    private $rolePermissions = [
        'admin' => [
            'dashboard' => true,
            'contact_forms' => true,
            'appointments' => true,
            'newsletter' => true,
            'spam_protection' => true,
            'change_password' => true,
            'system_settings' => true,
            'user_management' => true,
            'logs' => true,
            'security' => true
        ],
        'moderator' => [
            'dashboard' => true,
            'contact_forms' => true,
            'appointments' => true,
            'newsletter' => true,
            'spam_protection' => false,
            'change_password' => false,
            'system_settings' => false,
            'user_management' => false,
            'logs' => false,
            'security' => false
        ]
    ];
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Check if current user has permission for a specific feature
     */
    public function hasPermission($feature) {
        if (!isset($_SESSION['admin_role'])) {
            return false;
        }
        
        $role = $_SESSION['admin_role'];
        
        if (!isset($this->rolePermissions[$role])) {
            return false;
        }
        
        return $this->rolePermissions[$role][$feature] ?? false;
    }
    
    /**
     * Get current user's role
     */
    public function getCurrentUserRole() {
        return $_SESSION['admin_role'] ?? 'moderator';
    }
    
    /**
     * Get current user's display name
     */
    public function getCurrentUserDisplayName() {
        return $_SESSION['admin_username'] ?? 'Unknown User';
    }
    
    /**
     * Check if current user is admin
     */
    public function isAdmin() {
        return $this->getCurrentUserRole() === 'admin';
    }
    
    /**
     * Check if current user is moderator
     */
    public function isModerator() {
        return $this->getCurrentUserRole() === 'moderator';
    }
    
    /**
     * Require specific permission or redirect
     */
    public function requirePermission($feature, $redirectUrl = 'index.php') {
        if (!$this->hasPermission($feature)) {
            $_SESSION['access_denied'] = "You don't have permission to access this feature.";
            header("Location: $redirectUrl");
            exit();
        }
    }
    
    /**
     * Get role display name
     */
    public function getRoleDisplayName($role) {
        $displayNames = [
            'admin' => 'System Administrator',
            'moderator' => 'Content Moderator'
        ];
        
        return $displayNames[$role] ?? ucfirst($role);
    }
    
    /**
     * Get available roles for user management
     */
    public function getAvailableRoles() {
        return array_keys($this->rolePermissions);
    }
    
    /**
     * Get permissions for a specific role
     */
    public function getRolePermissions($role) {
        return $this->rolePermissions[$role] ?? [];
    }
    
    /**
     * Check if feature should be visible in navigation
     */
    public function shouldShowFeature($feature) {
        return $this->hasPermission($feature);
    }
    
    /**
     * Get user's role description
     */
    public function getRoleDescription($role) {
        $descriptions = [
            'admin' => 'Full system access including security settings, user management, and system configuration.',
            'moderator' => 'Limited access for managing contact forms, appointments, and newsletter subscriptions.'
        ];
        
        return $descriptions[$role] ?? 'No description available.';
    }
}
?> 