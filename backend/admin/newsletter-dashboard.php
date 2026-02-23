<?php
session_start();

// Set timezone for Uganda (East Africa Time)
date_default_timezone_set('Africa/Kampala');
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}
/**
 * Newsletter Admin Dashboard
 * Manage newsletter subscriptions, campaigns, and templates
 */

require_once __DIR__ . '/../models/Newsletter.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/password-handler.php';
require_once __DIR__ . '/includes/role-manager.php';

// Create PDO connection
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// --- AUTO-FIX: Ensure 'failed_count' column exists in newsletter_campaigns table ---
try {
    $result = $pdo->query("SHOW COLUMNS FROM newsletter_campaigns LIKE 'failed_count'");
    if ($result->rowCount() === 0) {
        $pdo->exec("ALTER TABLE newsletter_campaigns ADD COLUMN failed_count INT DEFAULT 0");
    }
} catch (Exception $e) {
    // Ignore errors if table doesn't exist yet
}

// Initialize password handler and role manager
$passwordHandler = new PasswordHandler($pdo);
$roleManager = new RoleManager($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

$newsletter = new Newsletter($pdo);
$stats = $newsletter->getStatistics();
$subscribers = $newsletter->getConfirmedSubscribers();

// Handle actions
$action = $_POST['action'] ?? '';
$message = '';
$messageType = '';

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

// Create email templates table if it doesn't exist
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS email_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            content TEXT NOT NULL,
            template_type ENUM('welcome', 'newsletter', 'notification', 'custom') DEFAULT 'custom',
            is_active BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
    
    // Create newsletter_campaigns table if it doesn't exist
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS newsletter_campaigns (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            content TEXT NOT NULL,
            status ENUM('draft', 'scheduled', 'sending', 'sent', 'cancelled') DEFAULT 'draft',
            total_subscribers INT DEFAULT 0,
            sent_count INT DEFAULT 0,
            failed_count INT DEFAULT 0,
            opened_count INT DEFAULT 0,
            clicked_count INT DEFAULT 0,
            scheduled_at TIMESTAMP NULL,
            sent_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            bounce_reason TEXT NULL,
            error_message TEXT NULL
        )
    ");
    
    // Add missing columns if table exists but columns are missing
    try {
        $pdo->exec("ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS failed_count INT DEFAULT 0");
    } catch (Exception $e) {
        // Column might already exist, ignore error
    }
    
    try {
        $pdo->exec("ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS scheduled_at TIMESTAMP NULL");
    } catch (Exception $e) {
        // Column might already exist, ignore error
    }
    
    try {
        $pdo->exec("ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS sent_at TIMESTAMP NULL");
    } catch (Exception $e) {
        // Column might already exist, ignore error
    }
    
    // Create newsletter_email_logs table if it doesn't exist
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS newsletter_email_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            campaign_id INT,
            subscriber_id INT,
            email VARCHAR(255) NOT NULL,
            status ENUM('sent', 'failed') DEFAULT 'sent',
            error_message TEXT,
            sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_campaign_id (campaign_id),
            INDEX idx_subscriber_id (subscriber_id),
            INDEX idx_status (status)
        )
    ");
    
    // Insert default templates if table is empty
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM email_templates");
    $templateCount = $stmt->fetch()['count'];
    
    if ($templateCount == 0) {
        // Insert default welcome template
        $pdo->exec("
            INSERT INTO email_templates (name, subject, content, template_type) VALUES 
            ('Welcome Email', 'Welcome to CHANSE CLINIC Newsletter!', 
            '<h2>Welcome to CHANSE PHYSICIAN & CHILDREN\\'S CLINIC newsletter!</h2>
            <p>Dear [Name],</p>
            <p>We\\'re excited to have you join our community. You\\'ll receive regular updates about:</p>
            <ul>
                <li>Health tips and wellness advice</li>
                <li>Clinic news and announcements</li>
                <li>Special offers and promotions</li>
                <li>Important health information</li>
            </ul>
            <p>Thank you for choosing CHANSE CLINIC for your healthcare needs.</p>
            <p>Best regards,<br>The CHANSE CLINIC Team</p>', 'welcome'),
            ('Monthly Newsletter', 'Your Monthly Health Update from CHANSE CLINIC', 
            '<h2>Monthly Health Update</h2>
            <p>Dear [Name],</p>
            <p>Here\\'s your monthly health update from CHANSE CLINIC:</p>
            <h3>This Month\\'s Highlights:</h3>
            <ul>
                <li>Latest health tips and advice</li>
                <li>Clinic updates and news</li>
                <li>Upcoming events and promotions</li>
            </ul>
            <p>Stay healthy and take care!</p>
            <p>Best regards,<br>The CHANSE CLINIC Team</p>', 'newsletter'),
            ('Appointment Reminder', 'Appointment Reminder - CHANSE CLINIC', 
            '<h2>Appointment Reminder</h2>
            <p>Dear [Name],</p>
            <p>This is a friendly reminder about your upcoming appointment:</p>
            <p><strong>Date:</strong> [AppointmentDate]<br>
            <strong>Time:</strong> [AppointmentTime]<br>
            <strong>Service:</strong> [ServiceType]</p>
            <p>Please arrive 10 minutes before your scheduled time.</p>
            <p>If you need to reschedule, please contact us at least 24 hours in advance.</p>
            <p>Best regards,<br>The CHANSE CLINIC Team</p>', 'notification')
        ");
    }
} catch (Exception $e) {
    error_log("Failed to create email templates table: " . $e->getMessage());
}

// Handle template actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($action) {
        case 'save_template':
            $templateId = $_POST['template_id'] ?? null;
            $templateName = $_POST['template_name'] ?? '';
            $templateSubject = $_POST['template_subject'] ?? '';
            $templateContent = $_POST['template_content'] ?? '';
            $templateType = $_POST['template_type'] ?? 'custom';
            
            if (empty($templateName) || empty($templateSubject) || empty($templateContent)) {
                $message = 'All template fields are required.';
                $messageType = 'error';
            } else {
                try {
                    if ($templateId) {
                        // Update existing template
                        $stmt = $pdo->prepare("
                            UPDATE email_templates 
                            SET name = ?, subject = ?, content = ?, template_type = ?, updated_at = CURRENT_TIMESTAMP 
                            WHERE id = ?
                        ");
                        $stmt->execute([$templateName, $templateSubject, $templateContent, $templateType, $templateId]);
                    } else {
                        // Create new template
                        $stmt = $pdo->prepare("
                            INSERT INTO email_templates (name, subject, content, template_type) 
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmt->execute([$templateName, $templateSubject, $templateContent, $templateType]);
                    }
                    $message = 'Template saved successfully!';
                    $messageType = 'success';
                } catch (Exception $e) {
                    $message = 'Failed to save template: ' . $e->getMessage();
                    $messageType = 'error';
                }
            }
            break;
            
        case 'delete_template':
            $templateId = $_POST['template_id'] ?? null;
            if ($templateId) {
                try {
                    $stmt = $pdo->prepare("DELETE FROM email_templates WHERE id = ?");
                    $stmt->execute([$templateId]);
                    $message = 'Template deleted successfully!';
                    $messageType = 'success';
                } catch (Exception $e) {
                    $message = 'Failed to delete template: ' . $e->getMessage();
                    $messageType = 'error';
                }
            }
            break;
            
        case 'send_campaign':
            $title = $_POST['campaign_title'] ?? '';
            $subject = $_POST['campaign_subject'] ?? '';
            $content = $_POST['campaign_content'] ?? '';
            
            if (!empty($title) && !empty($subject) && !empty($content)) {
                $result = sendNewsletterCampaign($title, $subject, $content);
                if ($result['success']) {
                    $message = $result['message'];
                    $messageType = 'success';
                } else {
                    $message = $result['message'];
                    $messageType = 'error';
                }
            } else {
                $message = 'Please fill in all campaign fields.';
                $messageType = 'error';
            }
            break;
            
        case 'test_campaign':
            $title = 'Test Campaign - ' . date('Y-m-d H:i:s');
            $subject = 'Test Newsletter - ' . date('Y-m-d H:i:s');
            $content = '<h1>Test Newsletter</h1><p>This is a test newsletter sent at ' . date('Y-m-d H:i:s') . '</p>';
            
            $result = sendTestNewsletterCampaign($title, $subject, $content);
            if ($result['success']) {
                $message = $result['message'];
                $messageType = 'success';
            } else {
                $message = $result['message'];
                $messageType = 'error';
            }
            break;
    }
}

// Get all email templates
$emailTemplates = [];
try {
    $stmt = $pdo->query("SELECT * FROM email_templates ORDER BY created_at DESC");
    $emailTemplates = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Failed to get email templates: " . $e->getMessage());
}

/**
 * Send newsletter campaign to all confirmed subscribers using SendGrid
 */
function sendNewsletterCampaign($title, $subject, $content) {
    global $pdo;
    
    try {
        // Get confirmed subscribers
        $stmt = $pdo->prepare("
            SELECT id, email 
            FROM newsletter_subscriptions 
            WHERE status = 'confirmed' 
            ORDER BY confirmed_at DESC
        ");
        $stmt->execute();
        $subscribers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($subscribers)) {
            return ['success' => false, 'message' => 'No confirmed subscribers found.'];
        }
        
        // Create campaign record
        $stmt = $pdo->prepare("
            INSERT INTO newsletter_campaigns (title, subject, content, status, total_subscribers) 
            VALUES (?, ?, ?, 'sending', ?)
        ");
        $stmt->execute([$title, $subject, $content, count($subscribers)]);
        $campaignId = $pdo->lastInsertId();
        
        // Use SendGrid for sending emails
        require_once __DIR__ . '/../config/email-sendgrid.php';
        
        $clinicInfo = getClinicInfo();
        
        // Create email body with clinic branding
        $emailBody = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center;'>
                <h1 style='margin: 0; font-size: 28px;'>" . $clinicInfo['name'] . "</h1>
                <p style='margin: 10px 0 0 0; font-size: 16px;'>Newsletter</p>
            </div>
            
            <div style='padding: 30px; background: #f8f9fa;'>
                $content
                
                <div style='margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;'>
                    <p style='text-align: center; margin: 0; color: #666; font-size: 14px;'>
                        Best regards,<br>
                        <strong>The " . $clinicInfo['name'] . " Team</strong>
                    </p>
                </div>
            </div>
            
            <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                <p style='margin: 0 0 10px 0;'><strong>" . $clinicInfo['name'] . "</strong></p>
                <p style='margin: 0 0 5px 0;'>" . $clinicInfo['address'] . "</p>
                <p style='margin: 0 0 5px 0;'>Phone: " . $clinicInfo['phone'] . "</p>
                <p style='margin: 0;'>Email: " . $clinicInfo['email'] . "</p>
            </div>
        </div>";
        
        $textContent = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $content));
        
        $sentCount = 0;
        $failedCount = 0;
        
        foreach ($subscribers as $subscriber) {
            try {
                // Send email via SendGrid
                $result = sendEmailViaSendGrid($subscriber['email'], $subject, $emailBody, $textContent);
                
                // Log email
                $status = $result['success'] ? 'sent' : 'failed';
                $stmt = $pdo->prepare("
                    INSERT INTO newsletter_email_logs (campaign_id, subscriber_id, email, status, error_message) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$campaignId, $subscriber['id'], $subscriber['email'], $status, $result['success'] ? null : $result['message']]);
                
                if ($result['success']) {
                    $sentCount++;
                } else {
                    $failedCount++;
                }
                
            } catch (Exception $e) {
                error_log("Newsletter campaign email error: " . $e->getMessage());
                $failedCount++;
                
                // Log failed email
                $stmt = $pdo->prepare("
                    INSERT INTO newsletter_email_logs (campaign_id, subscriber_id, email, status, error_message) 
                    VALUES (?, ?, ?, 'failed', ?)
                ");
                $stmt->execute([$campaignId, $subscriber['id'], $subscriber['email'], $e->getMessage()]);
            }
        }
        
        // Update campaign status
        $stmt = $pdo->prepare("
            UPDATE newsletter_campaigns 
            SET status = 'sent', sent_at = NOW(), sent_count = ?, failed_count = ? 
            WHERE id = ?
        ");
        $stmt->execute([$sentCount, $failedCount, $campaignId]);
        
        return [
            'success' => true,
            'message' => "Campaign sent successfully! Sent: $sentCount, Failed: $failedCount"
        ];
        
    } catch (Exception $e) {
        error_log("Newsletter campaign error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to send campaign: ' . $e->getMessage()];
    }
}

/**
 * Send test newsletter campaign to just one subscriber for debugging
 */
function sendTestNewsletterCampaign($title, $subject, $content) {
    global $pdo;
    
    try {
        // Get just one confirmed subscriber for testing
        $stmt = $pdo->prepare("
            SELECT id, email 
            FROM newsletter_subscriptions 
            WHERE status = 'confirmed' 
            ORDER BY confirmed_at DESC 
            LIMIT 1
        ");
        $stmt->execute();
        $subscriber = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$subscriber) {
            return ['success' => false, 'message' => 'No confirmed subscribers found for testing.'];
        }
        
        // Create campaign record
        $stmt = $pdo->prepare("
            INSERT INTO newsletter_campaigns (title, subject, content, status, total_subscribers) 
            VALUES (?, ?, ?, 'sending', 1)
        ");
        $stmt->execute([$title, $subject, $content]);
        $campaignId = $pdo->lastInsertId();
        
        // Use SendGrid for sending emails
        require_once __DIR__ . '/../config/email-sendgrid.php';
        
        $clinicInfo = getClinicInfo();
        
        // Create email body with clinic branding
        $emailBody = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center;'>
                <h1 style='margin: 0; font-size: 28px;'>" . $clinicInfo['name'] . "</h1>
                <p style='margin: 10px 0 0 0; font-size: 16px;'>Newsletter</p>
            </div>
            
            <div style='padding: 30px; background: #f8f9fa;'>
                $content
                
                <div style='margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee;'>
                    <p style='text-align: center; margin: 0; color: #666; font-size: 14px;'>
                        Best regards,<br>
                        <strong>The " . $clinicInfo['name'] . " Team</strong>
                    </p>
                </div>
            </div>
            
            <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                <p style='margin: 0 0 10px 0;'><strong>" . $clinicInfo['name'] . "</strong></p>
                <p style='margin: 0 0 5px 0;'>" . $clinicInfo['address'] . "</p>
                <p style='margin: 0 0 5px 0;'>Phone: " . $clinicInfo['phone'] . "</p>
                <p style='margin: 0;'>Email: " . $clinicInfo['email'] . "</p>
            </div>
        </div>";
        
        $textContent = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $content));
        
        try {
            // Send email via SendGrid
            $result = sendEmailViaSendGrid($subscriber['email'], $subject, $emailBody, $textContent);
            
            // Log email
            $status = $result['success'] ? 'sent' : 'failed';
            $stmt = $pdo->prepare("
                INSERT INTO newsletter_email_logs (campaign_id, subscriber_id, email, status, error_message) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$campaignId, $subscriber['id'], $subscriber['email'], $status, $result['success'] ? null : $result['message']]);
            
            // Update campaign status
            $sentCount = $result['success'] ? 1 : 0;
            $failedCount = $result['success'] ? 0 : 1;
            
            $stmt = $pdo->prepare("
                UPDATE newsletter_campaigns 
                SET status = 'sent', sent_at = NOW(), sent_count = ?, failed_count = ? 
                WHERE id = ?
            ");
            $stmt->execute([$sentCount, $failedCount, $campaignId]);
            
            if ($result['success']) {
                return [
                    'success' => true,
                    'message' => "Test campaign sent successfully to " . $subscriber['email'] . "!"
                ];
            } else {
                return [
                    'success' => false,
                    'message' => "Test campaign failed: " . $result['message']
                ];
            }
            
        } catch (Exception $e) {
            error_log("Test newsletter campaign email error: " . $e->getMessage());
            
            // Log failed email
            $stmt = $pdo->prepare("
                INSERT INTO newsletter_email_logs (campaign_id, subscriber_id, email, status, error_message) 
                VALUES (?, ?, ?, 'failed', ?)
            ");
            $stmt->execute([$campaignId, $subscriber['id'], $subscriber['email'], $e->getMessage()]);
            
            // Update campaign status
            $stmt = $pdo->prepare("
                UPDATE newsletter_campaigns 
                SET status = 'sent', sent_at = NOW(), sent_count = 0, failed_count = 1 
                WHERE id = ?
            ");
            $stmt->execute([$campaignId]);
            
            return [
                'success' => false,
                'message' => 'Test campaign failed: ' . $e->getMessage()
            ];
        }
        
    } catch (Exception $e) {
        error_log("Test newsletter campaign error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to send test campaign: ' . $e->getMessage()];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Newsletter Dashboard - CHANSE CLINIC</title>
    <!-- Favicon -->
    <link href="../../img/logo2.png" rel="icon">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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
        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .subscribers-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .subscribers-table th,
        .subscribers-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .subscribers-table th {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            color: white;
            font-weight: bold;
        }
        .subscribers-table tr:hover {
            background: #f8f9fa;
        }
        .nav-tabs {
            display: flex;
            border-bottom: 2px solid #eee;
            margin-bottom: 20px;
        }
        .nav-tab {
            padding: 15px 25px;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 1rem;
            color: #666;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }
        .nav-tab.active {
            color: #22C55E;
            border-bottom-color: #22C55E;
            font-weight: bold;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #333;
        }
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #22C55E;
        }
        .form-group textarea {
            min-height: 200px;
            resize: vertical;
        }
        .btn {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 25px;
            font-size: 1rem;
            cursor: pointer;
            transition: transform 0.3s;
        }
        .btn:hover {
            transform: translateY(-2px);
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
                        <a href="newsletter-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-700 bg-purple-50 rounded-xl border-l-4 border-purple-500">
                            <i class="fas fa-newspaper mr-3 w-5"></i>
                            <span>Newsletter</span>
                        </a>
                        
                        <!-- Spam Protection - Admin Only -->
                        <?php if ($roleManager->shouldShowFeature('spam_protection')): ?>
                        <a href="spam-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-shield-alt mr-3 w-5"></i>
                            <span>Spam Protection</span>
                        </a>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mt-8">
                        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-4 px-4">System</h3>
                        
                        <!-- Change Password - For users with permission -->
                        <?php if ($roleManager->shouldShowFeature('change_password') || $roleManager->isModerator()): ?>
                        <a href="change-password.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-key mr-3 w-5"></i>
                            <span>Change Password</span>
                        </a>
                        <?php endif; ?>
                        
                        <!-- User Management - Admin Only -->
                        <?php if ($roleManager->shouldShowFeature('user_management')): ?>
                        <a href="moderator-management.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-users-cog mr-3 w-5"></i>
                            <span>User Management</span>
                        </a>
                        <?php endif; ?>
                        
                        <!-- Settings - Admin Only -->
                        <?php if ($roleManager->shouldShowFeature('system_settings')): ?>
                        <a href="settings-enhanced.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-cog mr-3 w-5"></i>
                            <span>Settings</span>
                        </a>
                        <?php endif; ?>
                        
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
                            <h2 class="text-2xl font-bold gradient-text">Newsletter Management</h2>
                            <p class="text-gray-600">Welcome back, <?php echo htmlspecialchars($roleManager->getCurrentUserDisplayName()); ?> (<?php echo htmlspecialchars($roleManager->getRoleDisplayName($roleManager->getCurrentUserRole())); ?>)</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-gray-600">
                            <i class="fas fa-clock mr-2"></i>
                            <?php echo date('M j, Y H:i'); ?>
                        </span>
                        <span class="bg-purple-100 text-purple-700 px-3 py-1 rounded-full text-sm font-medium">
                            <i class="fas fa-newspaper mr-2"></i>
                            <?php echo $stats['total'] ?? 0; ?> subscribers
                        </span>
                        <?php if ($roleManager->shouldShowFeature('change_password')): ?>
                        <button onclick="showPasswordModal()" class="btn-primary text-white px-4 py-2 rounded-lg">
                            <i class="fas fa-key mr-2"></i>Change Password
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
            </header>

            <!-- Main Content Area -->
            <main class="p-6">
                <?php if (!empty($message)): ?>
                    <div class="message <?php echo $messageType; ?>">
                        <?php echo htmlspecialchars($message); ?>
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
                
                <!-- Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="stat-card p-6 rounded-xl">
                        <div class="text-3xl font-bold text-blue-600 mb-2"><?php echo $stats['total'] ?? 0; ?></div>
                        <div class="text-gray-600">Total Subscribers</div>
                    </div>
                    <div class="stat-card p-6 rounded-xl">
                        <div class="text-3xl font-bold text-green-600 mb-2"><?php echo $stats['confirmed'] ?? 0; ?></div>
                        <div class="text-gray-600">Confirmed</div>
                    </div>
                    <div class="stat-card p-6 rounded-xl">
                        <div class="text-3xl font-bold text-yellow-600 mb-2"><?php echo $stats['pending'] ?? 0; ?></div>
                        <div class="text-gray-600">Pending Verification</div>
                    </div>
                    <div class="stat-card p-6 rounded-xl">
                        <div class="text-3xl font-bold text-red-600 mb-2"><?php echo $stats['unsubscribed'] ?? 0; ?></div>
                        <div class="text-gray-600">Unsubscribed</div>
                    </div>
                </div>
                
                <!-- Navigation Tabs -->
                <div class="nav-tabs">
                    <button class="nav-tab active" onclick="showTab('subscribers')">📋 Subscribers</button>
                    <button class="nav-tab" onclick="showTab('campaign')">📨 Send Campaign</button>
                    <button class="nav-tab" onclick="showTab('templates')">📝 Email Templates</button>
                </div>
                
                <!-- Subscribers Tab -->
                <div id="subscribers" class="tab-content active">
                    <div class="bg-white p-6 rounded-xl shadow-sm">
                        <h2 class="text-2xl font-bold text-gray-900 mb-6">📋 Confirmed Subscribers</h2>
                        <?php if (empty($subscribers)): ?>
                            <p class="text-gray-600">No confirmed subscribers yet.</p>
                        <?php else: ?>
                            <table class="subscribers-table">
                                <thead>
                                    <tr>
                                        <th>Email</th>
                                        <th>Subscribed Date</th>
                                        <th>Confirmed Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($subscribers as $subscriber): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($subscriber['email']); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($subscriber['created_at'])); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($subscriber['confirmed_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Campaign Tab -->
                <div id="campaign" class="tab-content">
                    <div class="bg-white p-6 rounded-xl shadow-sm">
                        <h2 class="text-2xl font-bold text-gray-900 mb-6">📨 Send Newsletter Campaign</h2>
                        
                        <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                            <h4 class="font-semibold text-blue-900 mb-2">📧 Email Configuration Required</h4>
                            <p class="text-sm text-blue-800 mb-3">
                                Before sending campaigns, please ensure your email configuration is working properly.
                            </p>
                            <div class="flex items-center space-x-4">
                                <span class="text-xs text-blue-600">Update settings in <code class="bg-blue-100 px-1 rounded">backend/config/email-sendgrid.php</code></span>
                            </div>
                        </div>
                        
                        <form method="POST">
                            <input type="hidden" name="action" value="send_campaign">
                            
                            <div class="form-group">
                                <label for="campaign_title">Campaign Title:</label>
                                <input type="text" id="campaign_title" name="campaign_title" required 
                                       placeholder="e.g., Monthly Health Tips">
                            </div>
                            
                            <div class="form-group">
                                <label for="campaign_subject">Email Subject:</label>
                                <input type="text" id="campaign_subject" name="campaign_subject" required 
                                       placeholder="e.g., Your Monthly Health Update">
                            </div>
                            
                            <div class="form-group">
                                <label for="campaign_content">Email Content (HTML):</label>
                                <textarea id="campaign_content" name="campaign_content" required 
                                          placeholder="<h1>Welcome to our newsletter!</h1><p>This is your monthly health update...</p>"></textarea>
                            </div>
                            
                            <div class="flex space-x-4">
                                <button type="submit" class="btn">📤 Send Campaign</button>
                                <button type="submit" name="action" value="test_campaign" class="bg-orange-600 text-white px-6 py-3 rounded-lg hover:bg-orange-700 transition duration-300">
                                    🧪 Test Campaign (1 Email)
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Templates Tab -->
                <div id="templates" class="tab-content">
                    <div class="bg-white p-6 rounded-xl shadow-sm">
                        <div class="flex justify-between items-center mb-6">
                            <h2 class="text-2xl font-bold text-gray-900">📝 Email Templates</h2>
                            <button onclick="showTemplateModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition duration-300">
                                <i class="fas fa-plus mr-2"></i>Create New Template
                            </button>
                        </div>
                        
                        <?php if (empty($emailTemplates)): ?>
                            <div class="text-center py-12">
                                <i class="fas fa-envelope text-4xl text-gray-400 mb-4"></i>
                                <p class="text-gray-600 text-lg">No email templates found.</p>
                                <p class="text-gray-500">Create your first template to get started.</p>
                            </div>
                        <?php else: ?>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                <?php foreach ($emailTemplates as $template): ?>
                                    <div class="border border-gray-200 rounded-lg p-6 hover:shadow-lg transition duration-300">
                                        <div class="flex justify-between items-start mb-4">
                                            <div>
                                                <h3 class="text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($template['name']); ?></h3>
                                                <span class="inline-block bg-blue-100 text-blue-800 text-xs px-2 py-1 rounded-full mt-1">
                                                    <?php echo ucfirst($template['template_type']); ?>
                                                </span>
                                            </div>
                                            <div class="flex space-x-2">
                                                <button onclick="editTemplate(<?php echo $template['id']; ?>)" 
                                                        data-template='<?php echo htmlspecialchars(json_encode($template), ENT_QUOTES, 'UTF-8'); ?>'
                                                        class="text-blue-600 hover:text-blue-800 p-1">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button onclick="deleteTemplate(<?php echo $template['id']; ?>)" 
                                                        class="text-red-600 hover:text-red-800 p-1">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <p class="text-sm text-gray-600 mb-2"><strong>Subject:</strong></p>
                                            <p class="text-gray-800 text-sm"><?php echo htmlspecialchars($template['subject']); ?></p>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <p class="text-sm text-gray-600 mb-2"><strong>Content Preview:</strong></p>
                                            <div class="text-gray-800 text-sm max-h-20 overflow-hidden">
                                                <?php 
                                                $content = $template['content'];
                                                
                                                // Clean the content for preview
                                                $cleanedContent = $content;
                                                
                                                // Remove any escaped characters
                                                $cleanedContent = str_replace(['\\r', '\\n', '\/'], ["", " ", "/"], $cleanedContent);
                                                
                                                // Decode HTML entities
                                                $cleanedContent = html_entity_decode($cleanedContent, ENT_QUOTES, 'UTF-8');
                                                
                                                // Strip HTML tags
                                                $plainText = strip_tags($cleanedContent);
                                                
                                                // Clean up whitespace
                                                $plainText = preg_replace('/\s+/', ' ', $plainText);
                                                $plainText = trim($plainText);
                                                
                                                // Create preview
                                                $preview = mb_substr($plainText, 0, 100);
                                                if (mb_strlen($plainText) > 100) {
                                                    $preview .= '...';
                                                }
                                                
                                                echo htmlspecialchars($preview);
                                                ?>
                                            </div>
                                        </div>
                                        
                                        <div class="text-xs text-gray-500">
                                            <p>Created: <?php echo date('M j, Y', strtotime($template['created_at'])); ?></p>
                                            <?php if ($template['updated_at'] !== $template['created_at']): ?>
                                                <p>Updated: <?php echo date('M j, Y', strtotime($template['updated_at'])); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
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
                        <button type="submit" name="change_password" class="btn-primary text-white px-4 py-2 rounded-lg">Change Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Template Editor Modal -->
    <div id="templateModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-4xl max-h-screen overflow-y-auto">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-gray-900" id="templateModalTitle">Create New Template</h3>
                        <button onclick="hideTemplateModal()" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <form method="POST" class="p-6">
                    <input type="hidden" name="action" value="save_template">
                    <input type="hidden" name="template_id" id="template_id">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Template Name</label>
                            <input type="text" name="template_name" id="template_name" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                                   placeholder="e.g., Welcome Email">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Template Type</label>
                            <select name="template_type" id="template_type" 
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="welcome">Welcome Email</option>
                                <option value="newsletter">Newsletter</option>
                                <option value="notification">Notification</option>
                                <option value="custom">Custom</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email Subject</label>
                        <input type="text" name="template_subject" id="template_subject" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                               placeholder="e.g., Welcome to CHANSE CLINIC Newsletter!">
                    </div>
                    
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email Content (HTML)</label>
                        <div class="mb-2">
                            <div class="flex space-x-2 mb-2">
                                <button type="button" onclick="insertVariable('[Name]')" class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded hover:bg-blue-200">[Name]</button>
                                <button type="button" onclick="insertVariable('[Email]')" class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded hover:bg-blue-200">[Email]</button>
                                <button type="button" onclick="insertVariable('[Date]')" class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded hover:bg-blue-200">[Date]</button>
                                <button type="button" onclick="insertVariable('[AppointmentDate]')" class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded hover:bg-blue-200">[AppointmentDate]</button>
                                <button type="button" onclick="insertVariable('[AppointmentTime]')" class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded hover:bg-blue-200">[AppointmentTime]</button>
                                <button type="button" onclick="insertVariable('[ServiceType]')" class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded hover:bg-blue-200">[ServiceType]</button>
                            </div>
                            <div class="flex space-x-2">
                                <button type="button" onclick="insertHTML('<h1>', '</h1>')" class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded hover:bg-green-200">H1</button>
                                <button type="button" onclick="insertHTML('<h2>', '</h2>')" class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded hover:bg-green-200">H2</button>
                                <button type="button" onclick="insertHTML('<h3>', '</h3>')" class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded hover:bg-green-200">H3</button>
                                <button type="button" onclick="insertHTML('<p>', '</p>')" class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded hover:bg-green-200">Paragraph</button>
                                <button type="button" onclick="insertHTML('<ul><li>', '</li></ul>')" class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded hover:bg-green-200">List</button>
                                <button type="button" onclick="insertHTML('<strong>', '</strong>')" class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded hover:bg-green-200">Bold</button>
                                <button type="button" onclick="insertHTML('<em>', '</em>')" class="text-xs bg-green-100 text-green-800 px-2 py-1 rounded hover:bg-green-200">Italic</button>
                            </div>
                        </div>
                        <textarea name="template_content" id="template_content" required 
                                  class="w-full h-64 px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono text-sm"
                                  placeholder="<h1>Welcome to our newsletter!</h1><p>Dear [Name],</p><p>This is your email content...</p>"></textarea>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="hideTemplateModal()" class="px-4 py-2 text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Cancel</button>
                        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">Save Template</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function showTab(tabName) {
            // Hide all tab contents
            const tabContents = document.querySelectorAll('.tab-content');
            tabContents.forEach(content => content.classList.remove('active'));
            
            // Remove active class from all tabs
            const navTabs = document.querySelectorAll('.nav-tab');
            navTabs.forEach(tab => tab.classList.remove('active'));
            
            // Show selected tab content
            document.getElementById(tabName).classList.add('active');
            
            // Add active class to clicked tab
            event.target.classList.add('active');
        }
        
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('-translate-x-full');
        }
        
        function showPasswordModal() { document.getElementById('passwordModal').classList.remove('hidden'); }
        function hidePasswordModal() { document.getElementById('passwordModal').classList.add('hidden'); }
        function showTemplateModal() { document.getElementById('templateModal').classList.remove('hidden'); }
        function hideTemplateModal() { document.getElementById('templateModal').classList.add('hidden'); }
        
        function editTemplate(templateId) {
            try {
                // Find the button with this template ID and get its data
                const button = document.querySelector(`button[onclick="editTemplate(${templateId})"]`);
                if (!button) {
                    throw new Error('Template button not found');
                }
                
                const templateData = JSON.parse(button.getAttribute('data-template'));
                
                document.getElementById('templateModalTitle').textContent = 'Edit Template: ' + templateData.name;
                document.getElementById('template_id').value = templateData.id;
                document.getElementById('template_name').value = templateData.name;
                document.getElementById('template_subject').value = templateData.subject;
                document.getElementById('template_content').value = templateData.content;
                document.getElementById('template_type').value = templateData.template_type;
                showTemplateModal();
            } catch (error) {
                console.error('Error editing template:', error);
                alert('Error loading template. Please try again.');
            }
        }
        
        function deleteTemplate(templateId) {
            if (confirm('Are you sure you want to delete this template? This action cannot be undone.')) {
                try {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="action" value="delete_template">
                        <input type="hidden" name="template_id" value="${templateId}">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                } catch (error) {
                    console.error('Error deleting template:', error);
                    alert('Error deleting template. Please try again.');
                }
            }
        }
        
        function insertVariable(variable) {
            try {
                const textarea = document.getElementById('template_content');
                if (!textarea) return;
                
                const start = textarea.selectionStart;
                const end = textarea.selectionEnd;
                const text = textarea.value;
                const before = text.substring(0, start);
                const after = text.substring(end);
                
                textarea.value = before + variable + after;
                textarea.selectionStart = textarea.selectionEnd = start + variable.length;
                textarea.focus();
            } catch (error) {
                console.error('Error inserting variable:', error);
            }
        }
        
        function insertHTML(openTag, closeTag) {
            try {
                const textarea = document.getElementById('template_content');
                if (!textarea) return;
                
                const start = textarea.selectionStart;
                const end = textarea.selectionEnd;
                const text = textarea.value;
                const selectedText = text.substring(start, end);
                const before = text.substring(0, start);
                const after = text.substring(end);
                
                let newText;
                if (selectedText) {
                    newText = before + openTag + selectedText + closeTag + after;
                } else {
                    newText = before + openTag + closeTag + after;
                }
                
                textarea.value = newText;
                
                if (selectedText) {
                    textarea.selectionStart = start;
                    textarea.selectionEnd = start + openTag.length + selectedText.length + closeTag.length;
                } else {
                    textarea.selectionStart = textarea.selectionEnd = start + openTag.length;
                }
                textarea.focus();
            } catch (error) {
                console.error('Error inserting HTML:', error);
            }
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            // Password modal functionality
            const passwordModal = document.getElementById('passwordModal');
            if (passwordModal) {
                passwordModal.addEventListener('click', function(e) { 
                    if (e.target === this) { hidePasswordModal(); } 
                });
            }
            
            // Template modal functionality
            const templateModal = document.getElementById('templateModal');
            if (templateModal) {
                templateModal.addEventListener('click', function(e) { 
                    if (e.target === this) { hideTemplateModal(); } 
                });
            }
            
            // Auto-hide messages after 5 seconds
            setTimeout(function() {
                const messages = document.querySelectorAll('.bg-green-100, .bg-red-100');
                messages.forEach(function(message) {
                    message.style.opacity = '0';
                    setTimeout(function() { message.remove(); }, 300);
                });
            }, 5000);
        });
    </script>
</body>
</html> 
