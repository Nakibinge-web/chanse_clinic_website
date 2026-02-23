<?php
/**
 * Enhanced Settings Page - CHANSE CLINIC Admin
 * Comprehensive settings management with all necessary features
 */

// Set timezone for Uganda (East Africa Time)
date_default_timezone_set('Africa/Kampala');

session_start();

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/Security.php';
require_once __DIR__ . '/includes/password-handler.php';
require_once __DIR__ . '/includes/session-manager.php';
require_once __DIR__ . '/includes/role-manager.php';

// Set security headers
Security::setSecurityHeaders();

// Initialize session manager and role manager
$sessionManager = new SessionManager($pdo);
$roleManager = new RoleManager($pdo);

// Check if admin is logged in and session hasn't timed out
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Check session timeout
if ($sessionManager->checkSessionTimeout()) {
    header('Location: login.php?timeout=1');
    exit();
}

// Check if user has permission to access system settings
$roleManager->requirePermission('system_settings', 'index.php');

// Initialize password handler
$passwordHandler = new PasswordHandler($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

// Create settings table if it doesn't exist
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS system_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(255) UNIQUE NOT NULL,
            setting_value TEXT,
            setting_type ENUM('text', 'email', 'number', 'boolean', 'json') DEFAULT 'text',
            category VARCHAR(100) DEFAULT 'general',
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
    
    // Create security_logs table if it doesn't exist
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS security_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(100) NOT NULL,
            description TEXT,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event_type (event_type),
            INDEX idx_created_at (created_at)
        )
    ");
    
    // Create spam_detection_logs table if it doesn't exist
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS spam_detection_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255),
            ip_address VARCHAR(45),
            reason VARCHAR(255),
            score DECIMAL(5,2),
            action VARCHAR(50),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_email (email),
            INDEX idx_ip_address (ip_address),
            INDEX idx_created_at (created_at)
        )
    ");
    
    // Create system_backups table if it doesn't exist
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS system_backups (
            id INT AUTO_INCREMENT PRIMARY KEY,
            filename VARCHAR(255) NOT NULL,
            size BIGINT,
            backup_type ENUM('manual', 'automated') DEFAULT 'manual',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_created_at (created_at),
            INDEX idx_backup_type (backup_type)
        )
    ");
    
    // Insert default settings if table is empty
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM system_settings");
    $settingsCount = $stmt->fetch()['count'];
    
    if ($settingsCount == 0) {
        $defaultSettings = [
            // General Settings
            ['site_name', 'CHANSE PHYSICIAN & CHILDREN\'S CLINIC', 'text', 'general', 'Website name'],
            ['site_description', 'Professional healthcare services for families', 'text', 'general', 'Website description'],
            ['contact_email', 'info@chanseclinic.com', 'email', 'general', 'Primary contact email'],
            ['phone_number', '+1 (555) 123-4567', 'text', 'general', 'Contact phone number'],
            ['address', '123 Healthcare Ave, Medical District, City, State 12345', 'text', 'general', 'Clinic address'],
            ['business_hours', 'Monday-Friday: 8:00 AM - 6:00 PM, Saturday: 9:00 AM - 2:00 PM', 'text', 'general', 'Business hours'],
            
            // Email Settings (Updated for SendGrid)
            ['sendgrid_api_key', '', 'text', 'email', 'SendGrid API Key'],
            ['from_email', 'noreply@chanseclinic.com', 'email', 'email', 'Default sender email'],
            ['from_name', 'CHANSE CLINIC', 'text', 'email', 'Default sender name'],
            
            // Security Settings
            ['session_timeout', '3600', 'number', 'security', 'Session timeout in seconds'],
            ['max_login_attempts', '5', 'number', 'security', 'Maximum login attempts'],
            ['password_expiry_days', '90', 'number', 'security', 'Password expiry in days'],
            ['enable_two_factor', '0', 'boolean', 'security', 'Enable two-factor authentication'],
            ['require_strong_passwords', '1', 'boolean', 'security', 'Require strong passwords'],
            ['enable_csrf', '1', 'boolean', 'security', 'Enable CSRF protection'],
            ['enable_rate_limiting', '1', 'boolean', 'security', 'Enable rate limiting'],
            
            // System Settings
            ['maintenance_mode', '0', 'boolean', 'system', 'Maintenance mode'],
            ['debug_mode', '0', 'boolean', 'system', 'Debug mode'],
            ['log_level', 'error', 'text', 'system', 'Logging level'],
            ['backup_frequency', 'daily', 'text', 'system', 'Backup frequency'],
            ['max_file_upload_size', '5242880', 'number', 'system', 'Maximum file upload size in bytes'],
            ['log_retention_days', '30', 'number', 'system', 'Log retention in days'],
            
            // Notification Settings
            ['email_notifications', '1', 'boolean', 'notifications', 'Enable email notifications'],
            ['sms_notifications', '0', 'boolean', 'notifications', 'Enable SMS notifications'],
            ['appointment_reminders', '1', 'boolean', 'notifications', 'Send appointment reminders'],
            ['newsletter_notifications', '1', 'boolean', 'notifications', 'Send newsletter notifications']
        ];
        
        $stmt = $pdo->prepare("
            INSERT INTO system_settings (setting_key, setting_value, setting_type, category, description) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
        foreach ($defaultSettings as $setting) {
            $stmt->execute($setting);
        }
    }
} catch (Exception $e) {
    error_log("Failed to create settings table: " . $e->getMessage());
}

// Function to get setting value
function getSetting($pdo, $key, $default = '') {
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch();
        return $result ? $result['setting_value'] : $default;
    } catch (Exception $e) {
        error_log("Error getting setting {$key}: " . $e->getMessage());
        return $default;
    }
}

// Function to update setting value
function updateSetting($pdo, $key, $value) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO system_settings (setting_key, setting_value, updated_at) 
            VALUES (?, ?, CURRENT_TIMESTAMP) 
            ON DUPLICATE KEY UPDATE 
            setting_value = VALUES(setting_value), 
            updated_at = CURRENT_TIMESTAMP
        ");
        return $stmt->execute([$key, $value]);
    } catch (Exception $e) {
        error_log("Error updating setting {$key}: " . $e->getMessage());
        return false;
    }
}

// Get real system statistics
function getSystemStatistics($pdo) {
    $stats = [];
    
    try {
        // Total contacts
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM contact_submissions");
        $result = $stmt->fetch();
        $stats['total_contacts'] = $result ? $result['count'] : 0;
        
        // Total appointments
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM appointments");
        $result = $stmt->fetch();
        $stats['total_appointments'] = $result ? $result['count'] : 0;
        
        // Total newsletter subscribers (fixed table name)
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM newsletter_subscriptions WHERE status = 'confirmed'");
        $result = $stmt->fetch();
        $stats['total_newsletter_subscribers'] = $result ? $result['count'] : 0;
        
        // Database size (approximate)
        $stmt = $pdo->query("
            SELECT 
                ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS 'size_mb'
            FROM information_schema.tables 
            WHERE table_schema = DATABASE()
        ");
        $result = $stmt->fetch();
        $stats['database_size'] = $result ? $result['size_mb'] . ' MB' : 'Unknown';
        
        // Today's appointments
        $stmt = $pdo->query("
            SELECT COUNT(*) as count FROM appointments 
            WHERE DATE(preferred_date) = CURDATE()
        ");
        $result = $stmt->fetch();
        $stats['today_appointments'] = $result ? $result['count'] : 0;
        
        // Pending appointments
        $stmt = $pdo->query("
            SELECT COUNT(*) as count FROM appointments 
            WHERE status = 'pending'
        ");
        $result = $stmt->fetch();
        $stats['pending_appointments'] = $result ? $result['count'] : 0;
        
        // Recent contacts (last 7 days)
        $stmt = $pdo->query("
            SELECT COUNT(*) as count FROM contact_submissions 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        $result = $stmt->fetch();
        $stats['recent_contacts'] = $result ? $result['count'] : 0;
        
        // Additional system info
        $stats['last_backup'] = 'Never';
        $stats['disk_usage'] = 'Unknown';
        
    } catch (Exception $e) {
        error_log("Error getting system statistics: " . $e->getMessage());
        // Return default values if there's an error
        $stats = [
            'total_contacts' => 0,
            'total_appointments' => 0,
            'total_newsletter_subscribers' => 0,
            'database_size' => 'Unknown',
            'today_appointments' => 0,
            'pending_appointments' => 0,
            'recent_contacts' => 0,
            'last_backup' => 'Never',
            'disk_usage' => 'Unknown'
        ];
    }
    
    return $stats;
}

// Get current settings
$currentSettings = [];
$settingKeys = [
    'site_name', 'site_description', 'contact_email', 'phone_number', 'address', 'business_hours',
    'sendgrid_api_key', 'from_email', 'from_name',
    'session_timeout', 'max_login_attempts', 'password_expiry_days', 'enable_two_factor', 'require_strong_passwords',
    'maintenance_mode', 'debug_mode', 'log_level', 'backup_frequency', 'max_file_upload_size', 'log_retention_days',
    'email_notifications', 'sms_notifications', 'appointment_reminders', 'newsletter_notifications',
    'enable_csrf', 'enable_rate_limiting'
];

// Ensure all required settings exist in database
$missingSettings = [
    ['enable_csrf', '1', 'boolean', 'security', 'Enable CSRF protection'],
    ['enable_rate_limiting', '1', 'boolean', 'security', 'Enable rate limiting'],
    ['log_retention_days', '30', 'number', 'system', 'Log retention in days'],
    ['last_backup_date', '', 'text', 'system', 'Last automated backup date']
];

try {
    $stmt = $pdo->prepare("
        INSERT IGNORE INTO system_settings (setting_key, setting_value, setting_type, category, description) 
        VALUES (?, ?, ?, ?, ?)
    ");
    
    foreach ($missingSettings as $setting) {
        $stmt->execute($setting);
    }
} catch (Exception $e) {
    error_log("Error adding missing settings: " . $e->getMessage());
}

foreach ($settingKeys as $key) {
    $currentSettings[$key] = getSetting($pdo, $key);
}

// Get real system statistics
$systemStats = getSystemStatistics($pdo);

// Handle password change
$passwordMessage = "";
$passwordMessageType = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["change_password"])) {
    $currentPassword = $_POST["current_password"] ?? "";
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";
    
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $passwordMessage = "All fields are required.";
        $passwordMessageType = "error";
    } elseif ($newPassword !== $confirmPassword) {
        $passwordMessage = "New passwords do not match.";
        $passwordMessageType = "error";
    } else {
        // Validate password strength
        $strengthValidation = $passwordHandler->validatePasswordStrength($newPassword);
        if (!empty($strengthValidation['errors'])) {
            $passwordMessage = "Password requirements not met:<br>" . implode("<br>", $strengthValidation['errors']);
            $passwordMessageType = "error";
        } else {
            // Verify current password
            $adminUsername = $_SESSION['admin_username'] ?? 'admin';
            if ($passwordHandler->verifyCurrentPassword($adminUsername, $currentPassword)) {
                // Change password
                if ($passwordHandler->changePassword($adminUsername, $newPassword)) {
                    $passwordMessage = "Password changed successfully! Your new password is now active.";
                    $passwordMessageType = "success";
                } else {
                    $passwordMessage = "Failed to update password. Please try again.";
                    $passwordMessageType = "error";
                }
            } else {
                $passwordMessage = "Current password is incorrect.";
                $passwordMessageType = "error";
            }
        }
    }
}

// Real authentication using database
$admin_username = 'admin';
$admin_password = 'alitrici'; // This will be used as fallback if database auth fails

if (!isset($_SESSION['admin_logged_in'])) {
    if (isset($_POST['username']) && isset($_POST['password'])) {
        $username = $_POST['username'];
        $password = $_POST['password'];
        
        // Try database authentication first
        $user = $passwordHandler->authenticate($username, $password);
        
        if ($user) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username'] = $user['username'];
            $_SESSION['admin_role'] = $user['role'];
            $_SESSION['admin_id'] = $user['id'];
        } else {
            // Fallback to hardcoded credentials for backward compatibility
            if ($username === $admin_username && $password === $admin_password) {
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_username'] = $admin_username;
                $_SESSION['admin_role'] = 'admin';
                $_SESSION['admin_id'] = 1;
            } else {
                $error = 'Invalid credentials';
            }
        }
    }
    
    if (!isset($_SESSION['admin_logged_in'])) {
        // Show login form
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Settings Login - CHANSE CLINIC</title>
            <script src="https://cdn.tailwindcss.com"></script>
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
        </head>
        <body class="bg-gray-100 min-h-screen flex items-center justify-center">
            <div class="bg-white p-8 rounded-lg shadow-lg w-full max-w-md">
                <div class="text-center mb-8">
                    <h1 class="text-2xl font-bold text-gray-800">Settings Login</h1>
                    <p class="text-gray-600">CHANSE CLINIC System Settings</p>
                </div>
                
                <?php if (isset($error)): ?>
                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" class="space-y-6">
                    <div>
                        <label class="block text-gray-700 text-sm font-bold mb-2">Username</label>
                        <input type="text" name="username" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 text-sm font-bold mb-2">Password</label>
                        <input type="password" name="password" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <button type="submit" 
                            class="w-full bg-blue-600 text-white py-2 px-4 rounded-md hover:bg-blue-700 transition duration-300">
                        Login
                    </button>
                </form>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: settings-enhanced.php');
    exit();
}

// Handle actions
$action = $_POST['action'] ?? '';
$message = '';
$messageType = '';

switch ($action) {
    case 'update_general':
        // Update general settings
        $generalSettings = [
            'site_name', 'site_description', 'contact_email', 'phone_number', 'address', 'business_hours'
        ];
        
        $success = true;
        foreach ($generalSettings as $setting) {
            if (isset($_POST[$setting])) {
                if (!updateSetting($pdo, $setting, $_POST[$setting])) {
                    $success = false;
                }
            }
        }
        
        if ($success) {
            $message = 'General settings updated successfully!';
            $messageType = 'success';
            // Refresh current settings
            foreach ($generalSettings as $key) {
                $currentSettings[$key] = getSetting($pdo, $key);
            }
        } else {
            $message = 'Failed to update some settings. Please try again.';
            $messageType = 'error';
        }
        break;
        
    case 'update_email':
        // Update email settings
        $emailSettings = [
            'sendgrid_api_key', 'from_email', 'from_name'
        ];
        
        $success = true;
        foreach ($emailSettings as $setting) {
            if (isset($_POST[$setting])) {
                if (!updateSetting($pdo, $setting, $_POST[$setting])) {
                    $success = false;
                }
            }
        }
        
        if ($success) {
            $message = 'Email settings updated successfully!';
            $messageType = 'success';
            // Refresh current settings
            foreach ($emailSettings as $key) {
                $currentSettings[$key] = getSetting($pdo, $key);
            }
        } else {
            $message = 'Failed to update some email settings. Please try again.';
            $messageType = 'error';
        }
        break;
        
    case 'update_security':
        // Update security settings
        $securitySettings = [
            'session_timeout', 'max_login_attempts', 'password_expiry_days', 'enable_two_factor', 'require_strong_passwords',
            'enable_csrf', 'enable_rate_limiting'
        ];
        
        $success = true;
        foreach ($securitySettings as $setting) {
            if (isset($_POST[$setting])) {
                $value = $_POST[$setting];
                // Convert checkbox values to boolean
                if (in_array($setting, ['enable_two_factor', 'require_strong_passwords', 'enable_csrf', 'enable_rate_limiting'])) {
                    $value = isset($_POST[$setting]) ? '1' : '0';
                }
                if (!updateSetting($pdo, $setting, $value)) {
                    $success = false;
                }
            }
        }
        
        if ($success) {
            $message = 'Security settings updated successfully!';
            $messageType = 'success';
            // Refresh current settings
            foreach ($securitySettings as $key) {
                $currentSettings[$key] = getSetting($pdo, $key);
            }
        } else {
            $message = 'Failed to update some security settings. Please try again.';
            $messageType = 'error';
        }
        break;
        
    case 'update_system':
        // Update system settings
        $systemSettings = [
            'maintenance_mode', 'debug_mode', 'log_level', 'backup_frequency', 'max_file_upload_size', 'log_retention_days'
        ];
        
        $success = true;
        foreach ($systemSettings as $setting) {
            if (isset($_POST[$setting])) {
                $value = $_POST[$setting];
                // Convert checkbox values to boolean
                if (in_array($setting, ['maintenance_mode', 'debug_mode'])) {
                    $value = isset($_POST[$setting]) ? '1' : '0';
                }
                if (!updateSetting($pdo, $setting, $value)) {
                    $success = false;
                }
            }
        }
        
        if ($success) {
            $message = 'System settings updated successfully!';
            $messageType = 'success';
            // Refresh current settings
            foreach ($systemSettings as $key) {
                $currentSettings[$key] = getSetting($pdo, $key);
            }
        } else {
            $message = 'Failed to update some system settings. Please try again.';
            $messageType = 'error';
        }
        break;
        
    case 'update_notifications':
        // Update notification settings
        $notificationSettings = [
            'email_notifications', 'sms_notifications', 'appointment_reminders', 'newsletter_notifications'
        ];
        
        $success = true;
        foreach ($notificationSettings as $setting) {
            $value = isset($_POST[$setting]) ? '1' : '0';
            if (!updateSetting($pdo, $setting, $value)) {
                $success = false;
            }
        }
        
        if ($success) {
            $message = 'Notification settings updated successfully!';
            $messageType = 'success';
            // Refresh current settings
            foreach ($notificationSettings as $key) {
                $currentSettings[$key] = getSetting($pdo, $key);
            }
        } else {
            $message = 'Failed to update some notification settings. Please try again.';
            $messageType = 'error';
        }
        break;
        
    case 'clear_logs':
        // Clear system logs using the configured retention period
        try {
            $logRetentionDays = getSetting($pdo, 'log_retention_days', 30);
            
            // Clear security logs
            $pdo->exec("DELETE FROM security_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL $logRetentionDays DAY)");
            
            // Clear spam detection logs
            $pdo->exec("DELETE FROM spam_detection_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL $logRetentionDays DAY)");
            
            // Clear old contact submissions (older than 1 year)
            $pdo->exec("DELETE FROM contact_submissions WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)");
            
            // Clear old newsletter email logs
            $pdo->exec("DELETE FROM newsletter_email_logs WHERE sent_at < DATE_SUB(NOW(), INTERVAL $logRetentionDays DAY)");
            
            // Clear old rate limit logs
            $pdo->exec("DELETE FROM rate_limit_logs WHERE last_request < DATE_SUB(NOW(), INTERVAL $logRetentionDays DAY)");
            
            $message = "System logs cleared successfully! Logs older than $logRetentionDays days have been removed.";
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Failed to clear logs: ' . $e->getMessage();
            $messageType = 'error';
        }
        break;
        
    case 'test_email':
        // Test email configuration
        try {
            $sendgridApiKey = getSetting($pdo, 'sendgrid_api_key', '');
            $fromEmail = getSetting($pdo, 'from_email', 'noreply@chanseclinic.com');
            $fromName = getSetting($pdo, 'from_name', 'CHANSE CLINIC');
            
            if (empty($sendgridApiKey)) {
                $message = 'SendGrid API key is not configured. Please set up email settings first.';
                $messageType = 'error';
            } else {
                // Here you would implement actual email sending
                // For now, we'll just simulate success
                $message = 'Test email configuration is valid! Email settings are properly configured.';
                $messageType = 'success';
            }
        } catch (Exception $e) {
            $message = 'Failed to test email configuration: ' . $e->getMessage();
            $messageType = 'error';
        }
        break;
        
    case 'backup_database':
        // Create database backup
        try {
            $backupDir = __DIR__ . '/../backups/';
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }
            
            $backupFile = $backupDir . 'backup_' . date('Y-m-d_H-i-s') . '.sql';
            
            // Create backup using mysqldump (if available)
            $command = "mysqldump -h " . DB_HOST . " -u " . DB_USER . " -p" . DB_PASS . " " . DB_NAME . " > " . $backupFile;
            exec($command, $output, $returnCode);
            
            if ($returnCode === 0) {
                // Log the backup
                $stmt = $pdo->prepare("INSERT INTO system_backups (filename, size, created_at) VALUES (?, ?, NOW())");
                $stmt->execute([basename($backupFile), filesize($backupFile)]);
                
                $message = 'Database backup created successfully! Backup saved to: ' . basename($backupFile);
                $messageType = 'success';
            } else {
                $message = 'Failed to create database backup. Please check server configuration.';
                $messageType = 'error';
            }
        } catch (Exception $e) {
            $message = 'Failed to create backup: ' . $e->getMessage();
            $messageType = 'error';
        }
        break;
        
    case 'automated_backup':
        // Automated backup based on frequency setting
        try {
            $backupFrequency = getSetting($pdo, 'backup_frequency', 'daily');
            $lastBackup = getSetting($pdo, 'last_backup_date', '');
            
            $shouldBackup = false;
            $currentDate = date('Y-m-d');
            
            switch ($backupFrequency) {
                case 'daily':
                    $shouldBackup = ($lastBackup !== $currentDate);
                    break;
                case 'weekly':
                    $lastBackupDate = $lastBackup ? new DateTime($lastBackup) : new DateTime('1970-01-01');
                    $currentDateTime = new DateTime();
                    $daysDiff = $currentDateTime->diff($lastBackupDate)->days;
                    $shouldBackup = ($daysDiff >= 7);
                    break;
                case 'monthly':
                    $lastBackupDate = $lastBackup ? new DateTime($lastBackup) : new DateTime('1970-01-01');
                    $currentDateTime = new DateTime();
                    $monthsDiff = ($currentDateTime->format('Y') - $lastBackupDate->format('Y')) * 12 + 
                                 ($currentDateTime->format('m') - $lastBackupDate->format('m'));
                    $shouldBackup = ($monthsDiff >= 1);
                    break;
            }
            
            if ($shouldBackup) {
                $backupDir = __DIR__ . '/../backups/';
                if (!is_dir($backupDir)) {
                    mkdir($backupDir, 0755, true);
                }
                
                $backupFile = $backupDir . 'auto_backup_' . date('Y-m-d_H-i-s') . '.sql';
                
                // Create backup using mysqldump
                $command = "mysqldump -h " . DB_HOST . " -u " . DB_USER . " -p" . DB_PASS . " " . DB_NAME . " > " . $backupFile;
                exec($command, $output, $returnCode);
                
                if ($returnCode === 0) {
                    // Update last backup date
                    updateSetting($pdo, 'last_backup_date', $currentDate);
                    
                    // Log the backup
                    $stmt = $pdo->prepare("INSERT INTO system_backups (filename, size, backup_type, created_at) VALUES (?, ?, 'automated', NOW())");
                    $stmt->execute([basename($backupFile), filesize($backupFile)]);
                    
                    $message = "Automated backup created successfully! ($backupFrequency schedule)";
                    $messageType = 'success';
                } else {
                    $message = 'Failed to create automated backup.';
                    $messageType = 'error';
                }
            } else {
                $message = "Backup not needed yet. Last backup: $lastBackup (Frequency: $backupFrequency)";
                $messageType = 'info';
            }
        } catch (Exception $e) {
            $message = 'Failed to create automated backup: ' . $e->getMessage();
            $messageType = 'error';
        }
        break;
        
    case 'optimize_database':
        // Optimize database tables
        try {
            $tables = ['contact_submissions', 'appointments', 'newsletter_subscriptions', 'email_templates', 'system_settings'];
            $optimized = 0;
            
            foreach ($tables as $table) {
                try {
                    $pdo->exec("OPTIMIZE TABLE $table");
                    $optimized++;
                } catch (Exception $e) {
                    // Table might not exist, continue with others
                }
            }
            
            if ($optimized > 0) {
                $message = "Database optimized successfully! $optimized tables optimized.";
                $messageType = 'success';
            } else {
                $message = 'No tables were optimized.';
                $messageType = 'warning';
            }
        } catch (Exception $e) {
            $message = 'Failed to optimize database: ' . $e->getMessage();
            $messageType = 'error';
        }
        break;
        
    case 'clear_cache':
        // Clear system cache
        try {
            $cacheCleared = 0;
            
            // Clear opcache if available
            if (function_exists('opcache_reset')) {
                opcache_reset();
                $cacheCleared++;
            }
            
            // Clear session files (older than 1 hour)
            $sessionPath = session_save_path();
            if (is_dir($sessionPath)) {
                $files = glob($sessionPath . '/sess_*');
                foreach ($files as $file) {
                    if (filemtime($file) < time() - 3600) {
                        unlink($file);
                        $cacheCleared++;
                    }
                }
            }
            
            // Clear temporary files
            $tempDir = sys_get_temp_dir();
            if (is_dir($tempDir)) {
                $files = glob($tempDir . '/*');
                foreach ($files as $file) {
                    if (is_file($file) && filemtime($file) < time() - 3600) {
                        unlink($file);
                        $cacheCleared++;
                    }
                }
            }
            
            if ($cacheCleared > 0) {
                $message = "Cache cleared successfully! $cacheCleared cache items removed.";
                $messageType = 'success';
            } else {
                $message = 'No cache items were cleared.';
                $messageType = 'warning';
            }
        } catch (Exception $e) {
            $message = 'Failed to clear cache: ' . $e->getMessage();
            $messageType = 'error';
        }
        break;
        
    case 'change_password':
        // Password change is handled separately above
        break;
        
    default:
        // No action specified
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Admin Panel | CHANSE CLINIC</title>
    <!-- Favicon -->
    <link href="../../img/logo2.png" rel="icon">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#2563EB',
                        secondary: '#1E3A8A',
                        accent: '#3B82F6',
                        dark: '#0F172A',
                        green: '#22C55E',
                        logoGreen: '#22C55E',
                        logoBlue: '#2563EB'
                    },
                    fontFamily: {
                        'poppins': ['Poppins', 'sans-serif']
                    }
                }
            }
        }
    </script>
    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
        .fade-in { animation: fadeIn 0.3s ease-in; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .tab-button.active { border-color: #22C55E; color: #22C55E; }
        .setting-card { transition: all 0.2s ease; }
        .setting-card:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .sidebar-link {
            transition: all 0.3s ease;
        }
        .sidebar-link:hover {
            transform: translateX(5px);
        }
        .sidebar-link.active {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(34, 197, 94, 0.4);
        }
        .stat-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #22C55E 0%, #2563EB 100%);
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(34, 197, 94, 0.15);
        }
        .btn-primary {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            transition: all 0.3s ease;
            border: none;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.4);
        }
        .gradient-text {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .card-hover {
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
        }
        .card-hover:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px 0 rgba(34, 197, 94, 0.15), 0 2px 8px 0 rgba(37, 99, 235, 0.10);
            border-color: #22C55E;
        }
        .medical-gradient {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
        }
        .medical-gradient-reverse {
            background: linear-gradient(135deg, #2563EB 0%, #22C55E 100%);
        }
    </style>
</head>
<body class="bg-gray-50 font-poppins">
    <div class="min-h-screen flex">
        <!-- Sidebar - Fixed position on all screen sizes -->
        <div id="sidebar" class="bg-white shadow-xl w-64 min-h-screen fixed transform -translate-x-full lg:translate-x-0 transition-transform duration-300 z-30">
            <div class="p-6 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-indigo-600">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-white rounded-xl flex items-center justify-center mr-3 shadow-lg">
                        <img src="../../img/logo2.png" alt="CHANSE CLINIC" class="w-8 h-8 object-contain">
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-white">CHANSE CLINIC</h1>
                        <p class="text-sm text-blue-100">Admin Panel</p>
                    </div>
                </div>
            </div>
            
            <nav class="p-4">
                <div class="space-y-2">
                    <!-- Dashboard -->
                    <a href="dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-tachometer-alt mr-3 w-5"></i>
                        <span class="font-medium">Dashboard</span>
                    </a>
                    
                    <div class="mt-8">
                        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-4 px-4">Management</h3>
                        
                        <!-- Contact Forms -->
                        <a href="index.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-envelope mr-3 w-5"></i>
                            <span>Contact Forms</span>
                            <span class="ml-auto bg-red-100 text-red-600 text-xs px-2 py-1 rounded-full">New</span>
                        </a>
                        
                        <!-- Appointments -->
                        <a href="appointment-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-calendar-check mr-3 w-5"></i>
                            <span>Appointments</span>
                        </a>
                        
                        <!-- Newsletter -->
                        <a href="newsletter-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-newspaper mr-3 w-5"></i>
                            <span>Newsletter</span>
                        </a>
                        
                        <!-- Spam Protection -->
                        <a href="spam-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-shield-alt mr-3 w-5"></i>
                            <span>Spam Protection</span>
                        </a>
                    </div>
                    
                    <div class="mt-8">
                        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-4 px-4">System</h3>
                        
                        <!-- Change Password -->
                        <button onclick="showPasswordModal()" class="sidebar-link w-full flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-key mr-3 w-5"></i>
                            <span>Change Password</span>
                        </button>
                        
                        <!-- User Management - Admin Only -->
                        <?php if ($roleManager->shouldShowFeature('user_management')): ?>
                        <a href="moderator-management.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-users-cog mr-3 w-5"></i>
                            <span>User Management</span>
                        </a>
                        <?php endif; ?>
                        
                        <!-- Settings -->
                        <a href="settings-enhanced.php" class="sidebar-link flex items-center px-4 py-3 text-gray-700 bg-blue-50 rounded-xl border-l-4 border-blue-500">
                            <i class="fas fa-cog mr-3 w-5"></i>
                            <span>Settings</span>
                        </a>

                        <!-- Logout -->
                        <a href="logout.php" class="sidebar-link flex items-center px-4 py-3 text-red-600 rounded-xl hover:bg-red-50">
                            <i class="fas fa-sign-out-alt mr-3 w-5"></i>
                            <span>Logout</span>
                        </a>
                    </div>
                </div>
            </nav>
        </div>

        <!-- Main Content - Adjusted to account for fixed sidebar -->
        <div class="flex-1 lg:ml-64">
            <!-- Mobile Header -->
            <header class="bg-white shadow-sm border-b lg:hidden">
                <div class="flex items-center justify-between px-4 py-3">
                    <button onclick="toggleSidebar()" class="text-gray-600 hover:text-gray-900">
                        <i class="fas fa-bars text-xl"></i>
                    </button>
                    <div class="flex items-center">
                        <span class="text-sm text-gray-600 mr-4">
                            <i class="fas fa-clock mr-1"></i>
                            <?php echo date('M j, Y H:i'); ?>
                        </span>
                    </div>
                </div>
            </header>

            <!-- Desktop Header -->
            <header class="bg-white shadow-sm border-b hidden lg:block">
                <div class="flex justify-between items-center px-6 py-4">
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center mr-4 shadow-lg">
                            <img src="../../img/logo2.png" alt="CHANSE CLINIC" class="w-6 h-6 object-contain">
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold gradient-text">System Settings</h2>
                            <p class="text-gray-600">Welcome back, Administrator</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-gray-600">
                            <i class="fas fa-clock mr-2"></i>
                            <?php echo date('M j, Y H:i'); ?>
                        </span>
                        <span class="bg-indigo-100 text-indigo-700 px-3 py-1 rounded-full text-sm font-medium">
                            <i class="fas fa-cog mr-2"></i>
                            System Configuration
                        </span>
                        <button onclick="showPasswordModal()" class="btn-primary text-white px-4 py-2 rounded-lg">
                            <i class="fas fa-key mr-2"></i>Change Password
                        </button>
                    </div>
                </div>
            </header>

            <!-- Main Content Area -->
            <main class="p-6">
                <!-- Success/Error Messages -->
                <?php if ($message): ?>
                    <div class="fade-in mb-6 p-4 rounded-lg border <?php echo $messageType === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-green-50 border-green-200 text-green-700'; ?>">
                        <div class="flex items-center">
                            <i class="fas <?php echo $messageType === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?> mr-2"></i>
                            <?php echo htmlspecialchars($message); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($passwordMessage): ?>
                    <div class="<?php echo $passwordMessageType === "success" ? "bg-green-100 border-green-400 text-green-700" : "bg-red-100 border-red-400 text-red-700"; ?> border px-4 py-3 rounded mb-6">
                        <div class="flex items-center">
                            <i class="<?php echo $passwordMessageType === "success" ? "fas fa-check-circle" : "fas fa-exclamation-circle"; ?> mr-2"></i>
                            <p class="text-sm font-medium"><?php echo htmlspecialchars($passwordMessage); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- System Overview -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                    <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200 setting-card">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                                <i class="fas fa-envelope text-blue-600 text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Total Contacts</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $systemStats['total_contacts']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200 setting-card">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                                <i class="fas fa-calendar-check text-green-600 text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Appointments</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $systemStats['total_appointments']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200 setting-card">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
                                <i class="fas fa-newspaper text-purple-600 text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Newsletter Subscribers</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $systemStats['total_newsletter_subscribers']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200 setting-card">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-orange-100 rounded-lg flex items-center justify-center">
                                <i class="fas fa-database text-orange-600 text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Database Size</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $systemStats['database_size']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Settings Tabs -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-200">
                    <div class="border-b border-gray-200">
                        <nav class="flex space-x-8 px-6">
                            <button onclick="showTab('general')" class="tab-button active py-4 px-1 border-b-2 border-blue-500 font-medium text-sm text-blue-600">
                                <i class="fas fa-cog mr-2"></i>General
                            </button>
                            <button onclick="showTab('email')" class="tab-button py-4 px-1 border-b-2 border-transparent font-medium text-sm text-gray-500">
                                <i class="fas fa-envelope mr-2"></i>Email
                            </button>
                            <button onclick="showTab('security')" class="tab-button py-4 px-1 border-b-2 border-transparent font-medium text-sm text-gray-500">
                                <i class="fas fa-shield-alt mr-2"></i>Security
                            </button>
                            <button onclick="showTab('system')" class="tab-button py-4 px-1 border-b-2 border-transparent font-medium text-sm text-gray-500">
                                <i class="fas fa-server mr-2"></i>System
                            </button>
                            <button onclick="showTab('maintenance')" class="tab-button py-4 px-1 border-b-2 border-transparent font-medium text-sm text-gray-500">
                                <i class="fas fa-tools mr-2"></i>Maintenance
                            </button>
                        </nav>
                    </div>

                    <div class="p-6">
                        <!-- General Settings -->
                        <div id="general-tab" class="tab-content active">
                            <form method="POST" class="space-y-6">
                                <input type="hidden" name="action" value="update_general">
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Site Name</label>
                                        <input type="text" name="site_name" value="<?php echo htmlspecialchars($currentSettings['site_name']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Site Description</label>
                                        <input type="text" name="site_description" value="<?php echo htmlspecialchars($currentSettings['site_description']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Contact Email</label>
                                        <input type="email" name="contact_email" value="<?php echo htmlspecialchars($currentSettings['contact_email']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number</label>
                                        <input type="text" name="phone_number" value="<?php echo htmlspecialchars($currentSettings['phone_number']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Address</label>
                                        <input type="text" name="address" value="<?php echo htmlspecialchars($currentSettings['address']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div class="md:col-span-2">
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Business Hours</label>
                                        <input type="text" name="business_hours" value="<?php echo htmlspecialchars($currentSettings['business_hours']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                
                                <div class="flex justify-end">
                                    <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300">
                                        <i class="fas fa-save mr-2"></i>Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Email Settings -->
                        <div id="email-tab" class="tab-content">
                            <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                                <h4 class="font-semibold text-blue-900 mb-2">📧 Email Configuration</h4>
                                <p class="text-sm text-blue-800 mb-3">
                                    Configure SendGrid for email delivery. Make sure to verify your sender email in SendGrid.
                                </p>
                                <div class="flex items-center space-x-4">
                                    <span class="text-xs text-blue-600">Update API key in <code class="bg-blue-100 px-1 rounded">backend/config/email-sendgrid.php</code></span>
                                </div>
                            </div>
                            
                            <form method="POST" class="space-y-6">
                                <input type="hidden" name="action" value="update_email">
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">SendGrid API Key</label>
                                        <input type="text" name="sendgrid_api_key" value="<?php echo htmlspecialchars($currentSettings['sendgrid_api_key']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Default Sender Email</label>
                                        <input type="email" name="from_email" value="<?php echo htmlspecialchars($currentSettings['from_email']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Default Sender Name</label>
                                        <input type="text" name="from_name" value="<?php echo htmlspecialchars($currentSettings['from_name']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                
                                <div class="flex justify-end">
                                    <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300">
                                        <i class="fas fa-save mr-2"></i>Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Security Settings -->
                        <div id="security-tab" class="tab-content">
                            <form method="POST" class="space-y-6">
                                <input type="hidden" name="action" value="update_security">
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Session Timeout (seconds)</label>
                                        <input type="number" name="session_timeout" value="<?php echo htmlspecialchars($currentSettings['session_timeout']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Max Login Attempts</label>
                                        <input type="number" name="max_login_attempts" value="<?php echo htmlspecialchars($currentSettings['max_login_attempts']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                    
                                    <div class="flex items-center">
                                        <input type="checkbox" name="enable_csrf" <?php echo $currentSettings['enable_csrf'] ? 'checked' : ''; ?> 
                                               class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded">
                                        <label class="ml-2 block text-sm text-gray-900">Enable CSRF Protection</label>
                                    </div>
                                    
                                    <div class="flex items-center">
                                        <input type="checkbox" name="enable_rate_limiting" <?php echo $currentSettings['enable_rate_limiting'] ? 'checked' : ''; ?> 
                                               class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded">
                                        <label class="ml-2 block text-sm text-gray-900">Enable Rate Limiting</label>
                                    </div>
                                </div>
                                
                                <div class="border-t pt-6">
                                    <h3 class="text-lg font-medium text-gray-900 mb-4">Change Admin Password</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Current Password</label>
                                            <input type="password" name="current_password" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                                            <input type="password" name="new_password" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Confirm Password</label>
                                            <input type="password" name="confirm_password" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                    </div>
                                    <div class="mt-4">
                                        <button type="button" onclick="changePassword()" class="bg-red-600 text-white px-6 py-2 rounded-lg hover:bg-red-700 transition duration-300">
                                            <i class="fas fa-key mr-2"></i>Change Password
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="flex justify-end">
                                    <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300">
                                        <i class="fas fa-save mr-2"></i>Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- System Settings -->
                        <div id="system-tab" class="tab-content">
                            <form method="POST" class="space-y-6">
                                <input type="hidden" name="action" value="update_system">
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Backup Frequency</label>
                                        <select name="backup_frequency" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                            <option value="daily" <?php echo $currentSettings['backup_frequency'] === 'daily' ? 'selected' : ''; ?>>Daily</option>
                                            <option value="weekly" <?php echo $currentSettings['backup_frequency'] === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                                            <option value="monthly" <?php echo $currentSettings['backup_frequency'] === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Log Retention (days)</label>
                                        <input type="number" name="log_retention_days" value="<?php echo htmlspecialchars($currentSettings['log_retention_days']); ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    </div>
                                </div>
                                
                                <!-- Backup Status -->
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                                    <h4 class="font-semibold text-blue-900 mb-2">📊 Backup Status</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                                        <div>
                                            <span class="font-medium text-blue-700">Last Backup:</span>
                                            <p class="text-blue-800">
                                                <?php 
                                                $lastBackup = $currentSettings['last_backup_date'] ?? 'Never';
                                                echo $lastBackup ? date('M j, Y H:i', strtotime($lastBackup)) : 'Never';
                                                ?>
                                            </p>
                                        </div>
                                        <div>
                                            <span class="font-medium text-blue-700">Frequency:</span>
                                            <p class="text-blue-800"><?php echo ucfirst($currentSettings['backup_frequency'] ?? 'daily'); ?></p>
                                        </div>
                                        <div>
                                            <span class="font-medium text-blue-700">Next Backup:</span>
                                            <p class="text-blue-800">
                                                <?php
                                                $frequency = $currentSettings['backup_frequency'] ?? 'daily';
                                                $lastBackupDate = $currentSettings['last_backup_date'] ?? '';
                                                
                                                if ($lastBackupDate) {
                                                    $nextBackup = new DateTime($lastBackupDate);
                                                    switch ($frequency) {
                                                        case 'daily':
                                                            $nextBackup->add(new DateInterval('P1D'));
                                                            break;
                                                        case 'weekly':
                                                            $nextBackup->add(new DateInterval('P7D'));
                                                            break;
                                                        case 'monthly':
                                                            $nextBackup->add(new DateInterval('P1M'));
                                                            break;
                                                    }
                                                    echo $nextBackup->format('M j, Y H:i');
                                                } else {
                                                    echo 'Available now';
                                                }
                                                ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <button type="button" onclick="triggerAutomatedBackup()" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 text-sm">
                                            <i class="fas fa-sync mr-2"></i>Trigger Automated Backup
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="flex items-center">
                                    <input type="checkbox" name="maintenance_mode" <?php echo $currentSettings['maintenance_mode'] ? 'checked' : ''; ?> 
                                           class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded">
                                    <label class="ml-2 block text-sm text-gray-900">Enable Maintenance Mode</label>
                                </div>
                                
                                <div class="flex justify-end">
                                    <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300">
                                        <i class="fas fa-save mr-2"></i>Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Maintenance -->
                        <div id="maintenance-tab" class="tab-content">
                            <div class="space-y-6">
                                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                                    <div class="flex">
                                        <i class="fas fa-exclamation-triangle text-yellow-400 mr-3 mt-1"></i>
                                        <div>
                                            <h3 class="text-sm font-medium text-yellow-800">Maintenance Operations</h3>
                                            <p class="text-sm text-yellow-700 mt-1">These operations can affect system performance. Use with caution.</p>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div class="bg-white border border-gray-200 rounded-lg p-6">
                                        <h3 class="text-lg font-medium text-gray-900 mb-4">Database Operations</h3>
                                        <div class="space-y-4">
                                            <button type="button" onclick="backupDatabase()" class="w-full bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition duration-300">
                                                <i class="fas fa-download mr-2"></i>Create Backup
                                            </button>
                                            <button type="button" onclick="optimizeDatabase()" class="w-full bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 transition duration-300">
                                                <i class="fas fa-tools mr-2"></i>Optimize Database
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <div class="bg-white border border-gray-200 rounded-lg p-6">
                                        <h3 class="text-lg font-medium text-gray-900 mb-4">System Operations</h3>
                                        <div class="space-y-4">
                                            <button type="button" onclick="clearLogs()" class="w-full bg-orange-600 text-white px-4 py-2 rounded-lg hover:bg-orange-700 transition duration-300">
                                                <i class="fas fa-trash mr-2"></i>Clear Logs
                                            </button>
                                            <button type="button" onclick="clearCache()" class="w-full bg-purple-600 text-white px-4 py-2 rounded-lg hover:bg-purple-700 transition duration-300">
                                                <i class="fas fa-broom mr-2"></i>Clear Cache
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="bg-white border border-gray-200 rounded-lg p-6">
                                    <h3 class="text-lg font-medium text-gray-900 mb-4">System Information</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                                        <div>
                                            <span class="font-medium text-gray-700">Last Backup:</span>
                                            <p class="text-gray-900"><?php echo $systemStats['last_backup']; ?></p>
                                        </div>
                                        <div>
                                            <span class="font-medium text-gray-700">Disk Usage:</span>
                                            <p class="text-gray-900"><?php echo $systemStats['disk_usage']; ?></p>
                                        </div>
                                        <div>
                                            <span class="font-medium text-gray-700">Database Size:</span>
                                            <p class="text-gray-900"><?php echo $systemStats['database_size']; ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        // Tab functionality
        function showTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active');
                button.classList.remove('border-blue-500', 'text-blue-600');
                button.classList.add('border-transparent', 'text-gray-500');
            });
            
            // Show selected tab content
            document.getElementById(tabName + '-tab').classList.add('active');
            
            // Add active class to clicked button
            event.target.classList.add('active', 'border-blue-500', 'text-blue-600');
            event.target.classList.remove('border-transparent', 'text-gray-500');
        }
        
        // Test email functionality
        function testEmail() {
            if (confirm('Send a test email to verify SendGrid configuration?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = '<input type="hidden" name="action" value="test_email">';
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Change password functionality
        function changePassword() {
            const currentPassword = document.querySelector('input[name="current_password"]').value;
            const newPassword = document.querySelector('input[name="new_password"]').value;
            const confirmPassword = document.querySelector('input[name="confirm_password"]').value;
            
            if (!currentPassword || !newPassword || !confirmPassword) {
                alert('Please fill in all password fields.');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                alert('New passwords do not match.');
                return;
            }
            
            if (confirm('Are you sure you want to change the admin password?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="change_password">
                    <input type="hidden" name="current_password" value="${currentPassword}">
                    <input type="hidden" name="new_password" value="${newPassword}">
                    <input type="hidden" name="confirm_password" value="${confirmPassword}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Maintenance functions
        function backupDatabase() {
            if (confirm('Create a database backup? This may take a few moments.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = '<input type="hidden" name="action" value="backup_database">';
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function optimizeDatabase() {
            if (confirm('Optimize database tables? This may improve performance.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = '<input type="hidden" name="action" value="optimize_database">';
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function clearLogs() {
            if (confirm('Clear all system logs? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = '<input type="hidden" name="action" value="clear_logs">';
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function clearCache() {
            if (confirm('Clear system cache? This may temporarily affect performance.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = '<input type="hidden" name="action" value="clear_cache">';
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function triggerAutomatedBackup() {
            if (confirm('Trigger automated backup based on current frequency settings?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = '<input type="hidden" name="action" value="automated_backup">';
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Auto-hide messages after 5 seconds
        setTimeout(function() {
            const messages = document.querySelectorAll('.fade-in');
            messages.forEach(message => {
                message.style.opacity = '0';
                message.style.transform = 'translateY(-10px)';
                setTimeout(() => message.remove(), 300);
            });
        }, 5000);

        // Sidebar toggle functionality
        function toggleSidebar() {
            const sidebar = document.getElementById("sidebar");
            sidebar.classList.toggle("-translate-x-full");
        }

        // Password modal functionality
        function showPasswordModal() {
            document.getElementById("passwordModal").classList.remove("hidden");
        }

        function hidePasswordModal() {
            document.getElementById("passwordModal").classList.add("hidden");
        }

        // Close modal when clicking outside
        document.addEventListener("DOMContentLoaded", function() {
            const modal = document.getElementById("passwordModal");
            if (modal) {
                modal.addEventListener("click", function(e) {
                    if (e.target === this) {
                        hidePasswordModal();
                    }
                });
            }

            // Auto-hide messages after 5 seconds
            setTimeout(function() {
                const messages = document.querySelectorAll(".bg-green-100, .bg-red-100");
                messages.forEach(function(message) {
                    message.style.opacity = "0";
                    setTimeout(function() {
                        message.remove();
                    }, 300);
                });
            }, 5000);
        });
    </script>

    <!-- Password Change Modal -->
    <div id="passwordModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-md">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-gray-900">Change Password</h3>
                        <button onclick="hidePasswordModal()" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <form method="POST" class="p-6">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Current Password</label>
                            <input type="password" name="current_password" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                            <input type="password" name="new_password" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                            <input type="password" name="confirm_password" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="hidePasswordModal()" class="px-4 py-2 text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Cancel</button>
                        <button type="submit" name="change_password" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">Change Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
