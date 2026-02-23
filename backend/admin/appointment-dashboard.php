<?php
session_start();

// Set timezone for Uganda (East Africa Time)
date_default_timezone_set('Africa/Kampala');
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}
/**
 * Appointment Admin Dashboard
 * Manage appointments, view statistics, and send notifications
 */

require_once __DIR__ . '/../models/Appointment.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/password-handler.php';
require_once __DIR__ . '/includes/role-manager.php';

try {
    // Create PDO connection
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Initialize password handler and role manager
    $passwordHandler = new PasswordHandler($pdo);
    $roleManager = new RoleManager($pdo);

    // Create default admin user if not exists
    $passwordHandler->createDefaultAdmin();

    // Initialize appointment model
    $appointment = new Appointment($pdo);

    // Handle actions
    $action = $_POST['action'] ?? '';
    $message = '';
    $messageType = '';

    if ($action === 'update_status') {
        $appointmentId = $_POST['appointment_id'] ?? '';
        $status = $_POST['status'] ?? '';
        $notes = $_POST['notes'] ?? '';

        if ($appointmentId && $status) {
            $result = $appointment->updateAppointmentStatus($appointmentId, $status, $notes);
            
            // Send email notification if status update was successful
            if ($result['success']) {
                $emailResult = sendAppointmentNotification($appointmentId, $status, $notes);
                if (!$emailResult['success']) {
                    $message = $result['message'] . ' (Status updated, but email notification failed: ' . $emailResult['message'] . ')';
                    $messageType = 'warning';
                } else {
                    $message = $result['message'] . ' Email notification sent successfully.';
                    $messageType = 'success';
                }
            } else {
                $message = $result['message'];
                $messageType = 'error';
            }
        }
    }
    
    // Handle AJAX request for appointment details
    if (isset($_GET['get_appointment_details']) && isset($_GET['id'])) {
        $appointmentId = (int)$_GET['id'];
        try {
            $stmt = $pdo->prepare("SELECT * FROM appointments WHERE id = ?");
            $stmt->execute([$appointmentId]);
            $appointmentDetails = $stmt->fetch();
            
            if ($appointmentDetails) {
                header('Content-Type: application/json');
                echo json_encode($appointmentDetails);
                exit;
            } else {
                header('Content-Type: application/json');
                echo json_encode(['error' => 'Appointment not found']);
                exit;
            }
        } catch (Exception $e) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Failed to fetch appointment details']);
            exit;
        }
    }

    // Get statistics
    $stats = $appointment->getStatistics();

    // Get appointments
    $page = (int)($_GET['page'] ?? 1);
    $status = $_GET['status'] ?? '';
    $appointments = $appointment->getAppointments($page, 20, $status);

    // Create email_logs table if it doesn't exist
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS email_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                appointment_id INT,
                recipient_email VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                status ENUM('sent', 'failed') DEFAULT 'sent',
                error_message TEXT,
                sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_appointment_id (appointment_id),
                INDEX idx_status (status),
                INDEX idx_sent_at (sent_at)
            )
        ");
    } catch (Exception $e) {
        error_log("Failed to create email_logs table: " . $e->getMessage());
    }

} catch (Exception $e) {
    die('Error: ' . $e->getMessage());
}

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

/**
 * Send email notification for appointment status updates
 */
function sendAppointmentNotification($appointmentId, $status, $notes = '') {
    global $pdo;
    
    try {
        // Get appointment details
        $stmt = $pdo->prepare("SELECT * FROM appointments WHERE id = ?");
        $stmt->execute([$appointmentId]);
        $appointment = $stmt->fetch();
        
        if (!$appointment) {
            return ['success' => false, 'message' => 'Appointment not found'];
        }
        
        // Email configuration
        $fromEmail = SENDGRID_FROM_EMAIL;
        $fromName = SENDGRID_FROM_NAME;
        $toEmail = $appointment['email'];
        $toName = $appointment['name'];
        
        // Status-specific email content
        $emailContent = getStatusEmailContent($status, $appointment, $notes);
        
        // Use SendGrid for sending emails
        require_once __DIR__ . '/../config/email-sendgrid.php';
        
        try {
            // Send email via SendGrid
            $result = sendEmailViaSendGrid($toEmail, $emailContent['subject'], $emailContent['body'], $emailContent['altBody']);
            
            if ($result['success']) {
                // Log the email
                $stmt = $pdo->prepare("
                    INSERT INTO email_logs (appointment_id, recipient_email, subject, status, sent_at) 
                    VALUES (?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$appointmentId, $toEmail, $emailContent['subject'], 'sent']);
                
                return ['success' => true, 'message' => 'Email notification sent successfully'];
            } else {
                // Log the error
                error_log("Email sending failed: " . $result['message']);
                
                $stmt = $pdo->prepare("
                    INSERT INTO email_logs (appointment_id, recipient_email, subject, status, error_message, sent_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$appointmentId, $toEmail, $emailContent['subject'], 'failed', $result['message']]);
                
                return ['success' => false, 'message' => 'Email sending failed: ' . $result['message']];
            }
            
        } catch (Exception $e) {
            // Log the error
            error_log("Email sending failed: " . $e->getMessage());
            
            $stmt = $pdo->prepare("
                INSERT INTO email_logs (appointment_id, recipient_email, subject, status, error_message, sent_at) 
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$appointmentId, $toEmail, $emailContent['subject'], 'failed', $e->getMessage()]);
            
            return ['success' => false, 'message' => 'Email sending failed: ' . $e->getMessage()];
        }
        
    } catch (Exception $e) {
        error_log("Appointment notification error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to process notification'];
    }
}

/**
 * Get email content based on appointment status
 */
function getStatusEmailContent($status, $appointment, $notes = '') {
    $clinicInfo = getClinicInfo();
    $clinicName = $clinicInfo['name'];
    $clinicPhone = $clinicInfo['phone'];
    $clinicEmail = $clinicInfo['email'];
    $clinicAddress = $clinicInfo['address'];
    
    $appointmentDate = $appointment['preferred_date'] ? date('l, F j, Y', strtotime($appointment['preferred_date'])) : 'TBD';
    $appointmentTime = $appointment['preferred_time'] ? date('g:i A', strtotime($appointment['preferred_time'])) : 'TBD';
    
    switch ($status) {
        case 'confirmed':
            $subject = "Appointment Confirmed - $clinicName";
            $body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center;'>
                    <h1 style='margin: 0; font-size: 28px;'>Appointment Confirmed</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px;'>$clinicName</p>
                </div>
                
                <div style='padding: 30px; background: #f8f9fa;'>
                    <p>Dear <strong>{$appointment['name']}</strong>,</p>
                    
                    <p>Great news! Your appointment has been confirmed. Here are the details:</p>
                    
                    <div style='background: white; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #28a745;'>
                        <h3 style='margin: 0 0 15px 0; color: #28a745;'>Appointment Details</h3>
                        <p><strong>Date:</strong> $appointmentDate</p>
                        <p><strong>Time:</strong> $appointmentTime</p>
                        <p><strong>Service:</strong> {$appointment['service_type']}</p>
                        <p><strong>Appointment ID:</strong> {$appointment['appointment_id']}</p>
                    </div>
                    
                    " . ($notes ? "<div style='background: #fff3cd; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #ffc107;'>
                        <h4 style='margin: 0 0 10px 0; color: #856404;'>Additional Notes</h4>
                        <p style='margin: 0; color: #856404;'>$notes</p>
                    </div>" : "") . "
                    
                    <h3>What to Bring:</h3>
                    <ul>
                        <li>Valid ID or driver's license</li>
                        <li>Insurance card (if applicable)</li>
                        <li>List of current medications</li>
                        <li>Any relevant medical records</li>
                    </ul>
                    
                    <h3>Important Reminders:</h3>
                    <ul>
                        <li>Please arrive 10-15 minutes before your scheduled time</li>
                        <li>If you need to reschedule, please call us at least 24 hours in advance</li>
                        <li>Wear comfortable clothing</li>
                    </ul>
                    
                    <div style='background: #e7f3ff; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #007bff;'>
                        <h4 style='margin: 0 0 10px 0; color: #004085;'>Need to Reschedule?</h4>
                        <p style='margin: 0; color: #004085;'>Please call us at <strong>$clinicPhone</strong> or email us at <strong>$clinicEmail</strong></p>
                    </div>
                    
                    <p>We look forward to seeing you!</p>
                    
                    <p>Best regards,<br>
                    <strong>The $clinicName Team</strong></p>
                </div>
                
                <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                    <p style='margin: 0 0 10px 0;'><strong>$clinicName</strong></p>
                    <p style='margin: 0 0 5px 0;'>$clinicAddress</p>
                    <p style='margin: 0 0 5px 0;'>Phone: $clinicPhone</p>
                    <p style='margin: 0;'>Email: $clinicEmail</p>
                </div>
            </div>";
            break;
            
        case 'cancelled':
            $subject = "Appointment Cancelled - $clinicName";
            $body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                <div style='background: linear-gradient(135deg, #dc3545 0%, #c82333 100%); color: white; padding: 30px; text-align: center;'>
                    <h1 style='margin: 0; font-size: 28px;'>Appointment Cancelled</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px;'>$clinicName</p>
                </div>
                
                <div style='padding: 30px; background: #f8f9fa;'>
                    <p>Dear <strong>{$appointment['name']}</strong>,</p>
                    
                    <p>We regret to inform you that your appointment has been cancelled.</p>
                    
                    <div style='background: white; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #dc3545;'>
                        <h3 style='margin: 0 0 15px 0; color: #dc3545;'>Cancelled Appointment</h3>
                        <p><strong>Date:</strong> $appointmentDate</p>
                        <p><strong>Time:</strong> $appointmentTime</p>
                        <p><strong>Service:</strong> {$appointment['service_type']}</p>
                        <p><strong>Appointment ID:</strong> {$appointment['appointment_id']}</p>
                    </div>
                    
                    " . ($notes ? "<div style='background: #f8d7da; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #dc3545;'>
                        <h4 style='margin: 0 0 10px 0; color: #721c24;'>Cancellation Reason</h4>
                        <p style='margin: 0; color: #721c24;'>$notes</p>
                    </div>" : "") . "
                    
                    <p>We apologize for any inconvenience this may cause. Please contact us to reschedule your appointment at a more convenient time.</p>
                    
                    <div style='background: #e7f3ff; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #007bff;'>
                        <h4 style='margin: 0 0 10px 0; color: #004085;'>Reschedule Your Appointment</h4>
                        <p style='margin: 0; color: #004085;'>Please call us at <strong>$clinicPhone</strong> or email us at <strong>$clinicEmail</strong> to reschedule</p>
                    </div>
                    
                    <p>Thank you for your understanding.</p>
                    
                    <p>Best regards,<br>
                    <strong>The $clinicName Team</strong></p>
                </div>
                
                <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                    <p style='margin: 0 0 10px 0;'><strong>$clinicName</strong></p>
                    <p style='margin: 0 0 5px 0;'>$clinicAddress</p>
                    <p style='margin: 0 0 5px 0;'>Phone: $clinicPhone</p>
                    <p style='margin: 0;'>Email: $clinicEmail</p>
                </div>
            </div>";
            break;
            
        case 'completed':
            $subject = "Appointment Completed - $clinicName";
            $body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                <div style='background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: white; padding: 30px; text-align: center;'>
                    <h1 style='margin: 0; font-size: 28px;'>Appointment Completed</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px;'>$clinicName</p>
                </div>
                
                <div style='padding: 30px; background: #f8f9fa;'>
                    <p>Dear <strong>{$appointment['name']}</strong>,</p>
                    
                    <p>Thank you for visiting us today! Your appointment has been completed.</p>
                    
                    <div style='background: white; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #28a745;'>
                        <h3 style='margin: 0 0 15px 0; color: #28a745;'>Completed Appointment</h3>
                        <p><strong>Date:</strong> $appointmentDate</p>
                        <p><strong>Time:</strong> $appointmentTime</p>
                        <p><strong>Service:</strong> {$appointment['service_type']}</p>
                        <p><strong>Appointment ID:</strong> {$appointment['appointment_id']}</p>
                    </div>
                    
                    " . ($notes ? "<div style='background: #d4edda; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #28a745;'>
                        <h4 style='margin: 0 0 10px 0; color: #155724;'>Follow-up Notes</h4>
                        <p style='margin: 0; color: #155724;'>$notes</p>
                    </div>" : "") . "
                    
                    <h3>Next Steps:</h3>
                    <ul>
                        <li>Follow any instructions provided by your healthcare provider</li>
                        <li>Take any prescribed medications as directed</li>
                        <li>Schedule any follow-up appointments if needed</li>
                        <li>Contact us if you have any questions or concerns</li>
                    </ul>
                    
                    <div style='background: #e7f3ff; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #007bff;'>
                        <h4 style='margin: 0 0 10px 0; color: #004085;'>Need to Schedule a Follow-up?</h4>
                        <p style='margin: 0; color: #004085;'>Please call us at <strong>$clinicPhone</strong> or email us at <strong>$clinicEmail</strong></p>
                    </div>
                    
                    <p>Thank you for choosing $clinicName for your healthcare needs!</p>
                    
                    <p>Best regards,<br>
                    <strong>The $clinicName Team</strong></p>
                </div>
                
                <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                    <p style='margin: 0 0 10px 0;'><strong>$clinicName</strong></p>
                    <p style='margin: 0 0 5px 0;'>$clinicAddress</p>
                    <p style='margin: 0 0 5px 0;'>Phone: $clinicPhone</p>
                    <p style='margin: 0;'>Email: $clinicEmail</p>
                </div>
            </div>";
            break;
            
        default: // pending or other statuses
            $subject = "Appointment Status Updated - $clinicName";
            $body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                <div style='background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%); color: white; padding: 30px; text-align: center;'>
                    <h1 style='margin: 0; font-size: 28px;'>Appointment Status Updated</h1>
                    <p style='margin: 10px 0 0 0; font-size: 16px;'>$clinicName</p>
                </div>
                
                <div style='padding: 30px; background: #f8f9fa;'>
                    <p>Dear <strong>{$appointment['name']}</strong>,</p>
                    
                    <p>Your appointment status has been updated.</p>
                    
                    <div style='background: white; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #ffc107;'>
                        <h3 style='margin: 0 0 15px 0; color: #856404;'>Appointment Details</h3>
                        <p><strong>Date:</strong> $appointmentDate</p>
                        <p><strong>Time:</strong> $appointmentTime</p>
                        <p><strong>Service:</strong> {$appointment['service_type']}</p>
                        <p><strong>Status:</strong> " . ucfirst($status) . "</p>
                        <p><strong>Appointment ID:</strong> {$appointment['appointment_id']}</p>
                    </div>
                    
                    " . ($notes ? "<div style='background: #fff3cd; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #ffc107;'>
                        <h4 style='margin: 0 0 10px 0; color: #856404;'>Additional Information</h4>
                        <p style='margin: 0; color: #856404;'>$notes</p>
                    </div>" : "") . "
                    
                    <p>If you have any questions, please don't hesitate to contact us.</p>
                    
                    <div style='background: #e7f3ff; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #007bff;'>
                        <h4 style='margin: 0 0 10px 0; color: #004085;'>Contact Us</h4>
                        <p style='margin: 0; color: #004085;'>Phone: <strong>$clinicPhone</strong><br>Email: <strong>$clinicEmail</strong></p>
                    </div>
                    
                    <p>Best regards,<br>
                    <strong>The $clinicName Team</strong></p>
                </div>
                
                <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                    <p style='margin: 0 0 10px 0;'><strong>$clinicName</strong></p>
                    <p style='margin: 0 0 5px 0;'>$clinicAddress</p>
                    <p style='margin: 0 0 5px 0;'>Phone: $clinicPhone</p>
                    <p style='margin: 0;'>Email: $clinicEmail</p>
                </div>
            </div>";
            break;
    }
    
    // Create plain text version
    $altBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $body));
    
    return [
        'subject' => $subject,
        'body' => $body,
        'altBody' => $altBody
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment Dashboard - CHANSE CLINIC</title>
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
        .appointments-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .appointments-table th,
        .appointments-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .appointments-table th {
            background: #f8f9fa;
            font-weight: bold;
            color: #333;
        }
        .appointments-table tr:hover {
            background: #f8f9fa;
        }
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-pending {
            background: #FEF3C7;
            color: #92400E;
        }
        .status-confirmed {
            background: #D1FAE5;
            color: #065F46;
        }
        .status-cancelled {
            background: #FEE2E2;
            color: #991B1B;
        }
        .status-completed {
            background: #DBEAFE;
            color: #1E40AF;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
        }
        .modal-content {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 500px;
            width: 90%;
        }
        .close {
            position: absolute;
            top: 10px;
            right: 15px;
            font-size: 24px;
            cursor: pointer;
            color: #666;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 20px;
            gap: 10px;
        }
        .pagination a {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-decoration: none;
            color: #333;
        }
        .pagination a.active {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            color: white;
            border-color: #22C55E;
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
                        <a href="appointment-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-700 bg-blue-50 rounded-xl border-l-4 border-blue-500">
                            <i class="fas fa-calendar-check mr-3 w-5"></i>
                            <span>Appointments</span>
                        </a>
                        
                        <!-- Newsletter -->
                        <a href="newsletter-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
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
                            <h2 class="text-2xl font-bold gradient-text">Appointment Management</h2>
                            <p class="text-gray-600">Welcome back, <?php echo htmlspecialchars($roleManager->getCurrentUserDisplayName()); ?> (<?php echo htmlspecialchars($roleManager->getRoleDisplayName($roleManager->getCurrentUserRole())); ?>)</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-gray-600">
                            <i class="fas fa-clock mr-2"></i>
                            <?php echo date('M j, Y H:i'); ?>
                        </span>
                        <span class="bg-green-100 text-green-700 px-3 py-1 rounded-full text-sm font-medium">
                            <i class="fas fa-calendar-check mr-2"></i>
                            <?php echo $stats['total'] ?? 0; ?> total appointments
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
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-6 mb-8">
                    <div class="stat-card p-6 rounded-xl">
                        <h3 class="text-3xl font-bold text-blue-600 mb-2"><?php echo $stats['total'] ?? 0; ?></h3>
                        <p class="text-gray-600">Total Appointments</p>
                    </div>
                    <div class="stat-card p-6 rounded-xl">
                        <h3 class="text-3xl font-bold text-yellow-600 mb-2"><?php echo $stats['pending'] ?? 0; ?></h3>
                        <p class="text-gray-600">Pending</p>
                    </div>
                    <div class="stat-card p-6 rounded-xl">
                        <h3 class="text-3xl font-bold text-green-600 mb-2"><?php echo $stats['confirmed'] ?? 0; ?></h3>
                        <p class="text-gray-600">Confirmed</p>
                    </div>
                    <div class="stat-card p-6 rounded-xl">
                        <h3 class="text-3xl font-bold text-blue-600 mb-2"><?php echo $stats['today'] ?? 0; ?></h3>
                        <p class="text-gray-600">Today</p>
                    </div>
                    <div class="stat-card p-6 rounded-xl">
                        <h3 class="text-3xl font-bold text-purple-600 mb-2"><?php echo $stats['this_week'] ?? 0; ?></h3>
                        <p class="text-gray-600">This Week</p>
                    </div>
                </div>
                
                <!-- Filters -->
                <div class="bg-white p-6 rounded-xl shadow-sm mb-6">
                    <form method="GET" class="flex items-center space-x-4">
                        <select name="status" onchange="this.form.submit()" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            <option value="">All Statuses</option>
                            <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="confirmed" <?php echo $status === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            <option value="completed" <?php echo $status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                        </select>
                    </form>
                </div>
                
                <!-- Appointments Table -->
                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <table class="appointments-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Date & Time</th>
                                <th>Service</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($appointments)): ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; padding: 40px; color: #666;">
                                        No appointments found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($appointments as $apt): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($apt['appointment_id']); ?></td>
                                        <td><?php echo htmlspecialchars($apt['name']); ?></td>
                                        <td><?php echo htmlspecialchars($apt['email']); ?></td>
                                        <td><?php echo htmlspecialchars($apt['phone']); ?></td>
                                        <td>
                                            <?php echo date('M j, Y', strtotime($apt['preferred_date'])); ?><br>
                                            <small><?php echo date('g:i A', strtotime($apt['preferred_time'])); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($apt['service_type']); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $apt['status']; ?>">
                                                <?php echo ucfirst($apt['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y H:i', strtotime($apt['created_at'])); ?></td>
                                        <td>
                                            <button class="btn-primary text-white px-3 py-1 rounded text-sm" onclick="openStatusModal(<?php echo $apt['id']; ?>, '<?php echo $apt['status']; ?>', '<?php echo htmlspecialchars($apt['name']); ?>')">
                                                Update Status
                                            </button>
                                            <button class="bg-green-500 text-white px-3 py-1 rounded text-sm" onclick="viewDetails(<?php echo $apt['id']; ?>)">
                                                View Details
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <div class="pagination mt-6">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>&status=<?php echo urlencode($status); ?>">Previous</a>
                    <?php endif; ?>
                    
                    <a href="#" class="active">Page <?php echo $page; ?></a>
                    
                    <a href="?page=<?php echo $page + 1; ?>&status=<?php echo urlencode($status); ?>">Next</a>
                </div>
            </main>
        </div>
    </div>
    
    <!-- Status Update Modal -->
    <div id="statusModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeStatusModal()">&times;</span>
            <h3>Update Appointment Status</h3>
            <form method="POST">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="appointment_id" id="modalAppointmentId">
                
                <div class="form-group">
                    <label for="status">Status:</label>
                    <select name="status" id="modalStatus" required>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="notes">Notes (optional):</label>
                    <textarea name="notes" id="modalNotes" rows="3" placeholder="Add any notes about this appointment..."></textarea>
                </div>
                
                <button type="submit" class="btn">Update Status</button>
                <button type="button" class="btn btn-danger" onclick="closeStatusModal()">Cancel</button>
            </form>
        </div>
    </div>
    
    <!-- Appointment Details Modal -->
    <div id="detailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-2xl max-h-screen overflow-y-auto">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-gray-900">Appointment Details</h3>
                        <button onclick="closeDetailsModal()" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <div class="p-6" id="appointmentDetailsContent">
                    <!-- Details will be loaded here -->
                </div>
            </div>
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
    
    <script>
        function openStatusModal(appointmentId, currentStatus, patientName) {
            document.getElementById('modalAppointmentId').value = appointmentId;
            document.getElementById('modalStatus').value = currentStatus;
            document.getElementById('statusModal').style.display = 'block';
        }
        
        function closeStatusModal() {
            document.getElementById('statusModal').style.display = 'none';
        }
        
        function viewDetails(appointmentId) {
            // Show loading state
            document.getElementById('appointmentDetailsContent').innerHTML = '<div class="text-center py-8"><i class="fas fa-spinner fa-spin text-2xl text-blue-600"></i><p class="mt-2 text-gray-600">Loading appointment details...</p></div>';
            document.getElementById('detailsModal').classList.remove('hidden');
            
            // Fetch appointment details via AJAX
            fetch(`?get_appointment_details=1&id=${appointmentId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        document.getElementById('appointmentDetailsContent').innerHTML = `
                            <div class="text-center py-8">
                                <i class="fas fa-exclamation-triangle text-2xl text-red-600"></i>
                                <p class="mt-2 text-gray-600">${data.error}</p>
                            </div>
                        `;
                    } else {
                        // Format the appointment details
                        const appointment = data;
                        const statusColors = {
                            'pending': 'bg-yellow-100 text-yellow-800',
                            'confirmed': 'bg-green-100 text-green-800',
                            'cancelled': 'bg-red-100 text-red-800',
                            'completed': 'bg-blue-100 text-blue-800'
                        };
                        
                        document.getElementById('appointmentDetailsContent').innerHTML = `
                            <div class="space-y-6">
                                <!-- Basic Information -->
                                <div class="bg-gray-50 p-4 rounded-lg">
                                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Basic Information</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Appointment ID</p>
                                            <p class="text-gray-900">${appointment.appointment_id || 'N/A'}</p>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Status</p>
                                            <span class="inline-block px-2 py-1 text-xs font-semibold rounded-full ${statusColors[appointment.status] || 'bg-gray-100 text-gray-800'}">
                                                ${appointment.status ? appointment.status.charAt(0).toUpperCase() + appointment.status.slice(1) : 'N/A'}
                                            </span>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Created</p>
                                            <p class="text-gray-900">${appointment.created_at ? new Date(appointment.created_at).toLocaleString() : 'N/A'}</p>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Last Updated</p>
                                            <p class="text-gray-900">${appointment.updated_at ? new Date(appointment.updated_at).toLocaleString() : 'N/A'}</p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Patient Information -->
                                <div class="bg-gray-50 p-4 rounded-lg">
                                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Patient Information</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Full Name</p>
                                            <p class="text-gray-900">${appointment.name || 'N/A'}</p>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Email Address</p>
                                            <p class="text-gray-900">${appointment.email || 'N/A'}</p>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Phone Number</p>
                                            <p class="text-gray-900">${appointment.phone || 'N/A'}</p>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Service Type</p>
                                            <p class="text-gray-900">${appointment.service_type || 'N/A'}</p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Appointment Details -->
                                <div class="bg-gray-50 p-4 rounded-lg">
                                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Appointment Details</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Preferred Date</p>
                                            <p class="text-gray-900">${appointment.preferred_date ? new Date(appointment.preferred_date).toLocaleDateString() : 'N/A'}</p>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">Preferred Time</p>
                                            <p class="text-gray-900">${appointment.preferred_time ? new Date('2000-01-01T' + appointment.preferred_time).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'}) : 'N/A'}</p>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Notes -->
                                ${appointment.notes ? `
                                <div class="bg-gray-50 p-4 rounded-lg">
                                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Notes</h4>
                                    <p class="text-gray-900 whitespace-pre-wrap">${appointment.notes}</p>
                                </div>
                                ` : ''}
                                
                                <!-- System Information -->
                                <div class="bg-gray-50 p-4 rounded-lg">
                                    <h4 class="text-lg font-semibold text-gray-900 mb-4">System Information</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">IP Address</p>
                                            <p class="text-gray-900">${appointment.ip_address || 'N/A'}</p>
                                        </div>
                                        <div>
                                            <p class="text-sm font-medium text-gray-600">User Agent</p>
                                            <p class="text-gray-900 text-xs break-all">${appointment.user_agent || 'N/A'}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error fetching appointment details:', error);
                    document.getElementById('appointmentDetailsContent').innerHTML = `
                        <div class="text-center py-8">
                            <i class="fas fa-exclamation-triangle text-2xl text-red-600"></i>
                            <p class="mt-2 text-gray-600">Failed to load appointment details. Please try again.</p>
                        </div>
                    `;
                });
        }
        
        function closeDetailsModal() {
            document.getElementById('detailsModal').classList.add('hidden');
        }
        
        function toggleSidebar() {
            const sidebar = document.getElementById("sidebar");
            sidebar.classList.toggle("-translate-x-full");
        }
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            const statusModal = document.getElementById('statusModal');
            const detailsModal = document.getElementById('detailsModal');
            
            if (event.target == statusModal) {
                closeStatusModal();
            }
            if (event.target == detailsModal) {
                closeDetailsModal();
            }
        }
        
        // Password modal functions
        function showPasswordModal() {
            document.getElementById('passwordModal').classList.remove('hidden');
        }
        
        function hidePasswordModal() {
            document.getElementById('passwordModal').classList.add('hidden');
        }
        
        // Auto-hide messages after 5 seconds
        setTimeout(function() {
            const messages = document.querySelectorAll('.message');
            messages.forEach(function(message) {
                message.style.opacity = '0';
                setTimeout(function() { message.remove(); }, 300);
            });
        }, 5000);
    </script>
    
    <div style="text-align: center; margin-top: 30px;">
        <a href="dashboard.php" class="btn">← Back to Admin</a>
        <a href="newsletter-dashboard.php" class="btn">📧 Newsletter Dashboard</a>
    </div>
</body>
</html> 
