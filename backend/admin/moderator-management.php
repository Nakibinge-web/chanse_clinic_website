<?php
/**
 * Moderator Management Dashboard
 * Professional system for managing moderator accounts
 * Only accessible by administrators
 */

session_start();

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/role-manager.php';
require_once __DIR__ . '/includes/auth-check.php';
require_once __DIR__ . '/includes/password-handler.php';

// Initialize role manager and check permissions
$roleManager = new RoleManager($pdo);
$roleManager->requirePermission('user_management', 'index.php');

// Initialize password handler
$passwordHandler = new PasswordHandler($pdo);

// Handle form submissions
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create_moderator':
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $fullName = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $department = trim($_POST['department'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            
            // Validate input
            if (empty($username) || empty($email) || empty($fullName)) {
                $message = 'Username, email, and full name are required.';
                $messageType = 'error';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Please enter a valid email address.';
                $messageType = 'error';
            } else {
                // Generate secure password
                $password = generateSecurePassword();
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO admin_users (username, email, password_hash, full_name, role, phone, department, notes, created_by, force_password_change) 
                        VALUES (?, ?, ?, ?, 'moderator', ?, ?, ?, ?, TRUE)
                    ");
                    $stmt->execute([
                        $username,
                        $email,
                        $passwordHash,
                        $fullName,
                        $phone,
                        $department,
                        $notes,
                        $_SESSION['admin_id'] ?? 1
                    ]);
                    
                    // Send welcome email with credentials
                    $emailResult = sendWelcomeEmail($email, $username, $password, $fullName);
                    
                    if ($emailResult['success']) {
                        $message = "Moderator account created successfully! Welcome email sent to $email";
                    } else {
                        $message = "Moderator account created successfully! Password: $password (Email failed to send)";
                    }
                    $messageType = 'success';
                    
                } catch (Exception $e) {
                    if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        $message = 'Username or email already exists.';
                    } else {
                        $message = 'Failed to create moderator account: ' . $e->getMessage();
                    }
                    $messageType = 'error';
                }
            }
            break;
            
        case 'update_moderator':
            $userId = (int)($_POST['user_id'] ?? 0);
            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $department = trim($_POST['department'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            
            if ($userId && !empty($fullName)) {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE admin_users 
                        SET full_name = ?, email = ?, phone = ?, department = ?, notes = ?, is_active = ?, updated_at = NOW()
                        WHERE id = ? AND role = 'moderator'
                    ");
                    $stmt->execute([$fullName, $email, $phone, $department, $notes, $isActive, $userId]);
                    
                    $message = 'Moderator account updated successfully.';
                    $messageType = 'success';
                } catch (Exception $e) {
                    $message = 'Failed to update moderator account: ' . $e->getMessage();
                    $messageType = 'error';
                }
            }
            break;
            
        case 'delete_moderator':
            $userId = (int)($_POST['user_id'] ?? 0);
            
            if ($userId) {
                try {
                    // Get user info before deletion
                    $stmt = $pdo->prepare("SELECT username, email, full_name FROM admin_users WHERE id = ? AND role = 'moderator'");
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch();
                    
                    if ($user) {
                        $stmt = $pdo->prepare("DELETE FROM admin_users WHERE id = ? AND role = 'moderator'");
                        $stmt->execute([$userId]);
                        
                        $message = "Moderator account for {$user['full_name']} ({$user['username']}) deleted successfully.";
                        $messageType = 'success';
                    } else {
                        $message = 'Moderator account not found.';
                        $messageType = 'error';
                    }
                } catch (Exception $e) {
                    $message = 'Failed to delete moderator account: ' . $e->getMessage();
                    $messageType = 'error';
                }
            }
            break;
            
        case 'reset_password':
            $userId = (int)($_POST['user_id'] ?? 0);
            
            if ($userId) {
                $newPassword = generateSecurePassword();
                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                
                try {
                    $stmt = $pdo->prepare("
                        UPDATE admin_users 
                        SET password_hash = ?, force_password_change = TRUE, password_changed_at = NOW(), updated_at = NOW()
                        WHERE id = ? AND role = 'moderator'
                    ");
                    $stmt->execute([$passwordHash, $userId]);
                    
                    // Get user info for email
                    $stmt = $pdo->prepare("SELECT username, email, full_name FROM admin_users WHERE id = ?");
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch();
                    
                    if ($user) {
                        $emailResult = sendPasswordResetEmail($user['email'], $user['username'], $newPassword, $user['full_name']);
                        
                        if ($emailResult['success']) {
                            $message = "Password reset successfully! New password sent to {$user['email']}";
                        } else {
                            $message = "Password reset successfully! New password: $newPassword (Email failed to send)";
                        }
                        $messageType = 'success';
                    }
                } catch (Exception $e) {
                    $message = 'Failed to reset password: ' . $e->getMessage();
                    $messageType = 'error';
                }
            }
            break;
    }
}

// Get all moderators
$moderators = [];
try {
    $stmt = $pdo->prepare("
        SELECT id, username, email, full_name, phone, department, notes, is_active, 
               last_login, created_at, created_by, login_attempts, force_password_change,
               password_changed_at
        FROM admin_users 
        WHERE role = 'moderator' 
        ORDER BY created_at DESC
    ");
    $stmt->execute();
    $moderators = $stmt->fetchAll();
} catch (Exception $e) {
    $message = 'Failed to load moderators: ' . $e->getMessage();
    $messageType = 'error';
}

// Get creator names
$creatorNames = [];
if (!empty($moderators)) {
    $creatorIds = array_filter(array_column($moderators, 'created_by'));
    if (!empty($creatorIds)) {
        $placeholders = str_repeat('?,', count($creatorIds) - 1) . '?';
        $stmt = $pdo->prepare("SELECT id, username, full_name FROM admin_users WHERE id IN ($placeholders)");
        $stmt->execute($creatorIds);
        $creators = $stmt->fetchAll();
        foreach ($creators as $creator) {
            $creatorNames[$creator['id']] = $creator['full_name'] ?: $creator['username'];
        }
    }
}

/**
 * Generate secure password
 */
function generateSecurePassword($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $password;
}

/**
 * Send welcome email to new moderator
 */
function sendWelcomeEmail($email, $username, $password, $fullName) {
    global $pdo;
    
    try {
        require_once __DIR__ . '/../config/email-sendgrid.php';
        
        $subject = "Welcome to CHANSE CLINIC - Your Moderator Account";
        $body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 30px; text-align: center;'>
                <h1 style='margin: 0; font-size: 28px;'>Welcome to CHANSE CLINIC</h1>
                <p style='margin: 10px 0 0 0; font-size: 16px;'>Your Moderator Account is Ready</p>
            </div>
            
            <div style='padding: 30px; background: #f8f9fa;'>
                <p>Dear <strong>$fullName</strong>,</p>
                
                <p>Welcome to the CHANSE CLINIC team! Your moderator account has been created successfully.</p>
                
                <div style='background: white; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #28a745;'>
                    <h3 style='margin: 0 0 15px 0; color: #28a745;'>Your Login Credentials</h3>
                    <p><strong>Username:</strong> $username</p>
                    <p><strong>Password:</strong> $password</p>
                    <p><strong>Login URL:</strong> <a href='http://localhost/chanse-clinic/backend/admin/login.php'>Admin Dashboard</a></p>
                </div>
                
                <div style='background: #fff3cd; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #ffc107;'>
                    <h4 style='margin: 0 0 10px 0; color: #856404;'>Important Security Notice</h4>
                    <p style='margin: 0; color: #856404;'>For security reasons, you will be required to change your password on your first login.</p>
                </div>
                
                <h3>Your Moderator Permissions:</h3>
                <ul>
                    <li>View and manage contact form submissions</li>
                    <li>View and manage appointment bookings</li>
                    <li>Manage newsletter subscriptions</li>
                    <li>Access dashboard statistics</li>
                </ul>
                
                <h3>Security Guidelines:</h3>
                <ul>
                    <li>Never share your login credentials</li>
                    <li>Use a strong, unique password</li>
                    <li>Log out when finished</li>
                    <li>Report any suspicious activity immediately</li>
                </ul>
                
                <div style='background: #e7f3ff; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #007bff;'>
                    <h4 style='margin: 0 0 10px 0; color: #004085;'>Need Help?</h4>
                    <p style='margin: 0; color: #004085;'>Contact the system administrator if you have any questions or need assistance.</p>
                </div>
                
                <p>We're excited to have you on the team!</p>
                
                <p>Best regards,<br>
                <strong>The CHANSE CLINIC Team</strong></p>
            </div>
            
            <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                <p style='margin: 0;'>CHANSE PHYSICIAN & CHILDREN'S CLINIC</p>
            </div>
        </div>";
        
        $result = sendEmailViaSendGrid($email, $subject, $body, '', $pdo);
        
        // Log the email
        $stmt = $pdo->prepare("
            INSERT INTO email_logs (recipient_email, subject, status, sent_at) 
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$email, $subject, $result['success'] ? 'sent' : 'failed']);
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Welcome email error: " . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Send password reset email
 */
function sendPasswordResetEmail($email, $username, $newPassword, $fullName) {
    global $pdo;
    
    try {
        require_once __DIR__ . '/../config/email-sendgrid.php';
        
        $subject = "Password Reset - CHANSE CLINIC Moderator Account";
        $body = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: linear-gradient(135deg, #dc3545 0%, #c82333 100%); color: white; padding: 30px; text-align: center;'>
                <h1 style='margin: 0; font-size: 28px;'>Password Reset</h1>
                <p style='margin: 10px 0 0 0; font-size: 16px;'>CHANSE CLINIC Moderator Account</p>
            </div>
            
            <div style='padding: 30px; background: #f8f9fa;'>
                <p>Dear <strong>$fullName</strong>,</p>
                
                <p>Your password has been reset by the system administrator.</p>
                
                <div style='background: white; padding: 20px; border-radius: 10px; margin: 20px 0; border-left: 4px solid #dc3545;'>
                    <h3 style='margin: 0 0 15px 0; color: #dc3545;'>New Login Credentials</h3>
                    <p><strong>Username:</strong> $username</p>
                    <p><strong>New Password:</strong> $newPassword</p>
                    <p><strong>Login URL:</strong> <a href='http://localhost/chanse-clinic/backend/admin/login.php'>Admin Dashboard</a></p>
                </div>
                
                <div style='background: #fff3cd; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #ffc107;'>
                    <h4 style='margin: 0 0 10px 0; color: #856404;'>Security Notice</h4>
                    <p style='margin: 0; color: #856404;'>You will be required to change this password on your next login for security purposes.</p>
                </div>
                
                <p>If you did not request this password reset, please contact the system administrator immediately.</p>
                
                <p>Best regards,<br>
                <strong>The CHANSE CLINIC Team</strong></p>
            </div>
            
            <div style='background: #343a40; color: white; padding: 20px; text-align: center; font-size: 14px;'>
                <p style='margin: 0;'>CHANSE PHYSICIAN & CHILDREN'S CLINIC</p>
            </div>
        </div>";
        
        $result = sendEmailViaSendGrid($email, $subject, $body, '', $pdo);
        
        // Log the email
        $stmt = $pdo->prepare("
            INSERT INTO email_logs (recipient_email, subject, status, sent_at) 
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->execute([$email, $subject, $result['success'] ? 'sent' : 'failed']);
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Password reset email error: " . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Moderator Management - CHANSE CLINIC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .main-content {
            background-color: #f8f9fa;
            min-height: 100vh;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
        }
        .table th {
            background-color: #f8f9fa;
            border-top: none;
            font-weight: 600;
        }
        .status-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
        }
        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 sidebar p-0">
                <div class="p-3">
                    <h4 class="text-white mb-4">
                        <i class="fas fa-hospital me-2"></i>
                        CHANSE CLINIC
                    </h4>
                    <div class="text-white-50 mb-3">
                        <i class="fas fa-user-shield me-2"></i>
                        <?php echo $roleManager->getCurrentUserDisplayName(); ?>
                        <br>
                        <small><?php echo $roleManager->getRoleDisplayName($roleManager->getCurrentUserRole()); ?></small>
                    </div>
                    <hr class="text-white-50">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link text-white-50" href="index.php">
                                <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white-50" href="dashboard.php">
                                <i class="fas fa-envelope me-2"></i> Contact Forms
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white-50" href="appointment-dashboard.php">
                                <i class="fas fa-calendar-check me-2"></i> Appointments
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white-50" href="newsletter-dashboard.php">
                                <i class="fas fa-newspaper me-2"></i> Newsletter
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white active" href="moderator-management.php">
                                <i class="fas fa-users-cog me-2"></i> User Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white-50" href="logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="mb-1">
                            <i class="fas fa-users-cog me-2"></i>
                            Moderator Management
                        </h2>
                        <p class="text-muted mb-0">Manage moderator accounts and permissions</p>
                    </div>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModeratorModal">
                        <i class="fas fa-plus me-2"></i>Create New Moderator
                    </button>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $messageType === 'error' ? 'danger' : $messageType; ?> alert-dismissible fade show" role="alert">
                        <?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card">
                            <div class="card-body text-center">
                                <i class="fas fa-users fa-2x text-primary mb-2"></i>
                                <h4 class="mb-1"><?php echo count($moderators); ?></h4>
                                <p class="text-muted mb-0">Total Moderators</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card">
                            <div class="card-body text-center">
                                <i class="fas fa-user-check fa-2x text-success mb-2"></i>
                                <h4 class="mb-1"><?php echo count(array_filter($moderators, fn($m) => $m['is_active'])); ?></h4>
                                <p class="text-muted mb-0">Active Moderators</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card">
                            <div class="card-body text-center">
                                <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                                <h4 class="mb-1"><?php echo count(array_filter($moderators, fn($m) => $m['force_password_change'])); ?></h4>
                                <p class="text-muted mb-0">Pending Password Change</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card">
                            <div class="card-body text-center">
                                <i class="fas fa-user-lock fa-2x text-danger mb-2"></i>
                                <h4 class="mb-1"><?php echo count(array_filter($moderators, fn($m) => $m['login_attempts'] > 3)); ?></h4>
                                <p class="text-muted mb-0">Locked Accounts</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Moderators Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>
                            Moderator Accounts
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($moderators)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No moderators found</h5>
                                <p class="text-muted">Create your first moderator account to get started.</p>
                                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModeratorModal">
                                    <i class="fas fa-plus me-2"></i>Create Moderator
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>User</th>
                                            <th>Contact</th>
                                            <th>Department</th>
                                            <th>Status</th>
                                            <th>Last Login</th>
                                            <th>Last Password Change</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($moderators as $moderator): ?>
                                            <tr>
                                                <td>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($moderator['full_name']); ?></strong>
                                                        <br>
                                                        <small class="text-muted">@<?php echo htmlspecialchars($moderator['username']); ?></small>
                                                        <?php if ($moderator['force_password_change']): ?>
                                                            <br>
                                                            <span class="badge bg-warning status-badge">
                                                                <i class="fas fa-key me-1"></i>Password Reset Required
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div>
                                                        <i class="fas fa-envelope me-1 text-muted"></i>
                                                        <?php echo htmlspecialchars($moderator['email']); ?>
                                                        <?php if ($moderator['phone']): ?>
                                                            <br>
                                                            <i class="fas fa-phone me-1 text-muted"></i>
                                                            <?php echo htmlspecialchars($moderator['phone']); ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php if ($moderator['department']): ?>
                                                        <span class="badge bg-info"><?php echo htmlspecialchars($moderator['department']); ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted">Not assigned</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($moderator['is_active']): ?>
                                                        <span class="badge bg-success status-badge">
                                                            <i class="fas fa-check me-1"></i>Active
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger status-badge">
                                                            <i class="fas fa-ban me-1"></i>Inactive
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ($moderator['login_attempts'] > 3): ?>
                                                        <br>
                                                        <span class="badge bg-warning status-badge">
                                                            <i class="fas fa-lock me-1"></i>Locked
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($moderator['last_login']): ?>
                                                        <small><?php echo date('M j, Y H:i', strtotime($moderator['last_login'])); ?></small>
                                                    <?php else: ?>
                                                        <span class="text-muted">Never</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($moderator['password_changed_at']): ?>
                                                        <small><?php echo date('M j, Y H:i', strtotime($moderator['password_changed_at'])); ?></small>
                                                    <?php else: ?>
                                                        <span class="text-muted">Never</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <small><?php echo date('M j, Y', strtotime($moderator['created_at'])); ?></small>
                                                    <br>
                                                    <small class="text-muted">
                                                        by <?php echo $creatorNames[$moderator['created_by']] ?? 'System'; ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <button class="btn btn-sm btn-outline-primary" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#editModeratorModal" 
                                                                data-user='<?php echo json_encode($moderator); ?>'>
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-warning" 
                                                                onclick="resetPassword(<?php echo $moderator['id']; ?>, '<?php echo htmlspecialchars($moderator['full_name']); ?>')">
                                                            <i class="fas fa-key"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger" 
                                                                onclick="deleteModerator(<?php echo $moderator['id']; ?>, '<?php echo htmlspecialchars($moderator['full_name']); ?>')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Moderator Modal -->
    <div class="modal fade" id="createModeratorModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus me-2"></i>
                        Create New Moderator
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="create_moderator">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="username" class="form-label">Username *</label>
                                    <input type="text" class="form-control" id="username" name="username" required>
                                    <div class="form-text">Unique username for login</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email Address *</label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                    <div class="form-text">Welcome email will be sent to this address</div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <input type="tel" class="form-control" id="phone" name="phone">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="department" class="form-label">Department</label>
                                    <select class="form-select" id="department" name="department">
                                        <option value="">Select Department</option>
                                        <option value="Administration">Administration</option>
                                        <option value="Patient Care">Patient Care</option>
                                        <option value="Reception">Reception</option>
                                        <option value="Support">Support</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="notes" class="form-label">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Additional notes about this moderator..."></textarea>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Automatic Setup:</strong> A secure password will be generated and sent to the moderator's email address.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-user-plus me-2"></i>Create Moderator
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Moderator Modal -->
    <div class="modal fade" id="editModeratorModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-edit me-2"></i>
                        Edit Moderator
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="update_moderator">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_username" class="form-label">Username</label>
                                    <input type="text" class="form-control" id="edit_username" readonly>
                                    <div class="form-text">Username cannot be changed</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_email" class="form-label">Email Address *</label>
                                    <input type="email" class="form-control" id="edit_email" name="email" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_full_name" class="form-label">Full Name *</label>
                                    <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_phone" class="form-label">Phone Number</label>
                                    <input type="tel" class="form-control" id="edit_phone" name="phone">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="edit_department" class="form-label">Department</label>
                                    <select class="form-select" id="edit_department" name="department">
                                        <option value="">Select Department</option>
                                        <option value="Administration">Administration</option>
                                        <option value="Patient Care">Patient Care</option>
                                        <option value="Reception">Reception</option>
                                        <option value="Support">Support</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                                        <label class="form-check-label" for="edit_is_active">
                                            Account Active
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="edit_notes" class="form-label">Notes</label>
                            <textarea class="form-control" id="edit_notes" name="notes" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Update Moderator
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div class="modal fade" id="confirmModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="confirmModalTitle">Confirm Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="confirmModalBody">
                    Are you sure you want to perform this action?
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <form method="POST" id="confirmForm" style="display: inline;">
                        <button type="submit" class="btn btn-danger" id="confirmButton">Confirm</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Edit moderator modal
        document.getElementById('editModeratorModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const userData = JSON.parse(button.getAttribute('data-user'));
            
            document.getElementById('edit_user_id').value = userData.id;
            document.getElementById('edit_username').value = userData.username;
            document.getElementById('edit_email').value = userData.email;
            document.getElementById('edit_full_name').value = userData.full_name;
            document.getElementById('edit_phone').value = userData.phone || '';
            document.getElementById('edit_department').value = userData.department || '';
            document.getElementById('edit_notes').value = userData.notes || '';
            document.getElementById('edit_is_active').checked = userData.is_active == 1;
        });

        // Reset password function
        function resetPassword(userId, userName) {
            document.getElementById('confirmModalTitle').textContent = 'Reset Password';
            document.getElementById('confirmModalBody').innerHTML = 
                `Are you sure you want to reset the password for <strong>${userName}</strong>?<br><br>
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    A new secure password will be generated and sent to the user's email address.
                </div>`;
            
            const form = document.getElementById('confirmForm');
            form.innerHTML = `
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" value="${userId}">
                <button type="submit" class="btn btn-warning">
                    <i class="fas fa-key me-2"></i>Reset Password
                </button>
            `;
            
            new bootstrap.Modal(document.getElementById('confirmModal')).show();
        }

        // Delete moderator function
        function deleteModerator(userId, userName) {
            document.getElementById('confirmModalTitle').textContent = 'Delete Moderator';
            document.getElementById('confirmModalBody').innerHTML = 
                `Are you sure you want to delete the moderator account for <strong>${userName}</strong>?<br><br>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    This action cannot be undone. All data associated with this account will be permanently deleted.
                </div>`;
            
            const form = document.getElementById('confirmForm');
            form.innerHTML = `
                <input type="hidden" name="action" value="delete_moderator">
                <input type="hidden" name="user_id" value="${userId}">
                <button type="submit" class="btn btn-danger">
                    <i class="fas fa-trash me-2"></i>Delete Moderator
                </button>
            `;
            
            new bootstrap.Modal(document.getElementById('confirmModal')).show();
        }
    </script>
</body>
</html> 