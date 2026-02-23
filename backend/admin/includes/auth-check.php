<?php
/**
 * Authentication Check Middleware - Simplified Version
 * Handles basic authentication for admin pages
 */

// Include required files if not already included
if (!class_exists('PasswordHandler')) {
    require_once __DIR__ . '/password-handler.php';
}

// Initialize password handler
$passwordHandler = new PasswordHandler($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

// Check if admin is logged in
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Update last activity time
$_SESSION['last_activity'] = time();

// Get current user info
$currentUser = [
    'username' => $_SESSION['admin_username'] ?? 'admin',
    'role' => $_SESSION['admin_role'] ?? 'admin',
    'id' => $_SESSION['admin_id'] ?? 1
];

// Default values for session timeout and login stats
$timeoutMinutes = 60; // Default 1 hour
$loginStats = [
    'total_attempts' => 0,
    'successful_logins' => 0,
    'failed_attempts' => 0,
    'blocked_ips' => 0
];
?> 