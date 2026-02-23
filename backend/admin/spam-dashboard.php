<?php
/**
 * Simple Spam Protection Dashboard
 * Working version with proper authentication
 */

// Set timezone for Uganda (East Africa Time)
date_default_timezone_set('Africa/Kampala');

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/SpamProtection.php';
require_once __DIR__ . '/../middleware/Security.php';
require_once __DIR__ . '/includes/password-handler.php';
require_once __DIR__ . '/includes/role-manager.php';

// Start session
session_start();

// Set security headers
Security::setSecurityHeaders();

// Initialize password handler and role manager
$passwordHandler = new PasswordHandler($pdo);
$roleManager = new RoleManager($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

// Check if admin is logged in and session hasn't timed out
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Check if user has permission to access spam protection
$roleManager->requirePermission('spam_protection', 'index.php');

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

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: spam-dashboard.php');
    exit;
}

// Initialize spam protection
$spamProtection = new SpamProtection($pdo);

// Get spam statistics
$spamStats = $spamProtection->getSpamStats();

// Get recent spam logs
$recentSpamLogs = [];
try {
    $stmt = $pdo->query("
        SELECT * FROM spam_logs 
        WHERE is_spam = 1 
        ORDER BY created_at DESC 
        LIMIT 20
    ");
    $recentSpamLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Failed to get recent spam logs: " . $e->getMessage());
}

// Get top spam IPs
$topSpamIPs = [];
try {
    $stmt = $pdo->query("
        SELECT ip_address, COUNT(*) as count, MAX(created_at) as last_attempt
        FROM spam_logs 
        WHERE is_spam = 1 
        GROUP BY ip_address 
        ORDER BY count DESC 
        LIMIT 10
    ");
    $topSpamIPs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Failed to get top spam IPs: " . $e->getMessage());
}

// Get spam protection settings
$spamSettings = [];
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value, description FROM spam_protection_settings ORDER BY setting_key");
    $spamSettings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Failed to get spam settings: " . $e->getMessage());
}

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings'])) {
    try {
        foreach ($_POST['settings'] as $key => $value) {
            $stmt = $pdo->prepare("UPDATE spam_protection_settings SET setting_value = ? WHERE setting_key = ?");
            $stmt->execute([$value, $key]);
        }
        $successMessage = "Spam protection settings updated successfully!";
        
        // Refresh settings
        $stmt = $pdo->query("SELECT setting_key, setting_value, description FROM spam_protection_settings ORDER BY setting_key");
        $spamSettings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $errorMessage = "Failed to update settings: " . $e->getMessage();
    }
}

// Handle IP blocking/unblocking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['block_ip'])) {
    $ip = $_POST['ip_address'];
    try {
        $stmt = $pdo->prepare("INSERT INTO ip_reputation (ip_address, spam_count, reputation_score) VALUES (?, 999, -100) ON DUPLICATE KEY UPDATE spam_count = 999, reputation_score = -100");
        $stmt->execute([$ip]);
        $successMessage = "IP address $ip has been blocked.";
    } catch (Exception $e) {
        $errorMessage = "Failed to block IP: " . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unblock_ip'])) {
    $ip = $_POST['ip_address'];
    try {
        $stmt = $pdo->prepare("DELETE FROM ip_reputation WHERE ip_address = ?");
        $stmt->execute([$ip]);
        $successMessage = "IP address $ip has been unblocked.";
    } catch (Exception $e) {
        $errorMessage = "Failed to unblock IP: " . $e->getMessage();
    }
}

// Get blocked IPs
$blockedIPs = [];
try {
    $stmt = $pdo->query("SELECT * FROM ip_reputation WHERE spam_count >= 5 ORDER BY last_spam_time DESC");
    $blockedIPs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Failed to get blocked IPs: " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Spam Protection - CHANSE CLINIC Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .gradient-text {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .card-hover:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .status-high {
            background-color: #fef2f2;
            color: #dc2626;
        }
        .status-medium {
            background-color: #fffbeb;
            color: #d97706;
        }
        .status-low {
            background-color: #f0fdf4;
            color: #16a34a;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #5a67d8 0%, #6b46c1 100%);
        }
    </style>
    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('-translate-x-full');
        }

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
</head>
<body class="bg-gray-50 font-poppins">
    <div class="min-h-screen flex">
        <!-- Sidebar -->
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
                        <a href="spam-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-700 bg-blue-50 rounded-xl border-l-4 border-blue-500">
                            <i class="fas fa-shield-alt mr-3 w-5"></i>
                            <span>Spam Protection</span>
                        </a>
                        
                        <!-- Settings -->
                        <a href="settings-enhanced.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-cog mr-3 w-5"></i>
                            <span>Settings</span>
                        </a>

                        <!-- System Section -->
                        <div class="mt-8">
                            <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-4 px-4">System</h3>
                            
                            <!-- Change Password - Admin Only -->
                            <?php if ($roleManager->shouldShowFeature('change_password')): ?>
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
                        </div>

                        <!-- Logout -->
                        <a href="logout.php" class="sidebar-link flex items-center px-4 py-3 text-red-600 rounded-xl hover:bg-red-50">
                            <i class="fas fa-sign-out-alt mr-3 w-5"></i>
                            <span>Logout</span>
                        </a>
                    </div>
                </div>
            </nav>
        </div>

        <!-- Main Content -->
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
                            <h2 class="text-2xl font-bold gradient-text">Spam Protection</h2>
                            <p class="text-gray-600">Welcome back, Administrator</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-gray-600">
                            <i class="fas fa-clock mr-2"></i>
                            <?php echo date('M j, Y H:i'); ?>
                        </span>
                        <span class="bg-orange-100 text-orange-700 px-3 py-1 rounded-full text-sm font-medium">
                            <i class="fas fa-shield-alt mr-2"></i>
                            <?php echo $spamStats['total_spam'] ?? 0; ?> blocked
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
                <?php if (isset($successMessage)): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle mr-2"></i>
                        <p class="text-sm text-green-700 font-medium"><?php echo htmlspecialchars($successMessage); ?></p>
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

                <?php if (isset($errorMessage)): ?>
                    <div class="mb-8 bg-red-50 border-l-4 border-red-400 p-4 rounded-lg shadow-sm">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="fas fa-exclamation-circle text-red-400"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-sm text-red-700 font-medium"><?php echo htmlspecialchars($errorMessage); ?></p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Enhanced Statistics Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="bg-white rounded-xl shadow-lg p-6 card-hover border-l-4 border-red-500">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-red-100 text-red-600">
                                <i class="fas fa-ban text-2xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Total Spam Attempts</p>
                                <p class="text-3xl font-bold text-gray-900"><?php echo $spamStats['total_spam'] ?? 0; ?></p>
                                <p class="text-xs text-gray-500 mt-1">All time</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl shadow-lg p-6 card-hover border-l-4 border-yellow-500">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-yellow-100 text-yellow-600">
                                <i class="fas fa-clock text-2xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Recent (24h)</p>
                                <p class="text-3xl font-bold text-gray-900"><?php echo $spamStats['recent_spam'] ?? 0; ?></p>
                                <p class="text-xs text-gray-500 mt-1">Last 24 hours</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl shadow-lg p-6 card-hover border-l-4 border-blue-500">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                                <i class="fas fa-users text-2xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Blocked IPs</p>
                                <p class="text-3xl font-bold text-gray-900"><?php echo count($blockedIPs); ?></p>
                                <p class="text-xs text-gray-500 mt-1">Currently blocked</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl shadow-lg p-6 card-hover border-l-4 border-green-500">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-green-100 text-green-600">
                                <i class="fas fa-shield-check text-2xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Protection Active</p>
                                <p class="text-3xl font-bold text-gray-900">100%</p>
                                <p class="text-xs text-gray-500 mt-1">All systems operational</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Main Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Recent Spam Logs -->
                    <div class="lg:col-span-2">
                        <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                            <div class="px-6 py-4 bg-gradient-to-r from-gray-50 to-gray-100 border-b border-gray-200">
                                <h3 class="text-xl font-semibold text-gray-900">
                                    <i class="fas fa-list mr-3 text-blue-600"></i>
                                    Recent Spam Attempts
                                </h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">IP Address</th>
                                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Score</th>
                                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Warnings</th>
                                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Time</th>
                                            <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php if (!empty($recentSpamLogs)): ?>
                                            <?php foreach ($recentSpamLogs as $log): ?>
                                                <tr class="hover:bg-gray-50 transition duration-150">
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="flex items-center">
                                                            <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center mr-3">
                                                                <i class="fas fa-globe text-gray-600 text-sm"></i>
                                                            </div>
                                                            <span class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($log['ip_address']); ?></span>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <?php 
                                                        $score = $log['spam_score'] ?? 0;
                                                        $scoreClass = $score >= 10 ? 'status-high' : ($score >= 5 ? 'status-medium' : 'status-low');
                                                        ?>
                                                        <span class="status-badge <?php echo $scoreClass; ?>">
                                                            <?php echo $score; ?>
                                                        </span>
                                                    </td>
                                                    <td class="px-6 py-4 text-sm text-gray-600">
                                                        <?php 
                                                        $warnings = json_decode($log['warnings'], true);
                                                        if ($warnings && count($warnings) > 0) {
                                                            echo htmlspecialchars(implode(', ', array_slice($warnings, 0, 2)));
                                                            if (count($warnings) > 2) {
                                                                echo ' (+' . (count($warnings) - 2) . ' more)';
                                                            }
                                                        } else {
                                                            echo 'None';
                                                        }
                                                        ?>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                                        <div class="flex items-center">
                                                            <i class="fas fa-clock text-gray-400 mr-2"></i>
                                                            <?php echo date('M j, Y H:i', strtotime($log['created_at'])); ?>
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="ip_address" value="<?php echo htmlspecialchars($log['ip_address']); ?>">
                                                            <button type="submit" name="block_ip" class="bg-red-100 hover:bg-red-200 text-red-800 px-3 py-1 rounded-lg text-sm transition duration-200">
                                                                <i class="fas fa-ban mr-1"></i> Block
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" class="px-6 py-12 text-center">
                                                    <div class="text-gray-400">
                                                        <i class="fas fa-shield-check text-4xl mb-4"></i>
                                                        <p class="text-lg font-medium">No spam attempts recorded yet</p>
                                                        <p class="text-sm">Your protection is working perfectly!</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Enhanced Sidebar -->
                    <div class="space-y-6">
                        <!-- Top Spam IPs -->
                        <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                            <div class="px-6 py-4 bg-gradient-to-r from-red-50 to-red-100 border-b border-gray-200">
                                <h3 class="text-lg font-semibold text-gray-900">
                                    <i class="fas fa-chart-bar mr-2 text-red-600"></i>
                                    Top Spam IPs
                                </h3>
                            </div>
                            <div class="p-6">
                                <?php if (!empty($topSpamIPs)): ?>
                                    <div class="space-y-4">
                                        <?php foreach ($topSpamIPs as $ip): ?>
                                            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                                                <div class="flex items-center">
                                                    <div class="w-8 h-8 bg-red-100 rounded-full flex items-center justify-center mr-3">
                                                        <i class="fas fa-globe text-red-600 text-sm"></i>
                                                    </div>
                                                    <div>
                                                        <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($ip['ip_address']); ?></p>
                                                        <p class="text-xs text-gray-500"><?php echo $ip['count']; ?> attempts</p>
                                                    </div>
                                                </div>
                                                <span class="status-badge status-high">
                                                    <?php echo $ip['count']; ?>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-8">
                                        <i class="fas fa-shield-check text-3xl text-green-500 mb-3"></i>
                                        <p class="text-sm text-gray-500">No spam IPs recorded yet.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Blocked IPs -->
                        <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                            <div class="px-6 py-4 bg-gradient-to-r from-orange-50 to-orange-100 border-b border-gray-200">
                                <h3 class="text-lg font-semibold text-gray-900">
                                    <i class="fas fa-lock mr-2 text-orange-600"></i>
                                    Blocked IPs
                                </h3>
                            </div>
                            <div class="p-6">
                                <?php if (!empty($blockedIPs)): ?>
                                    <div class="space-y-4">
                                        <?php foreach ($blockedIPs as $ip): ?>
                                            <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                                                <div class="flex items-center">
                                                    <div class="w-8 h-8 bg-orange-100 rounded-full flex items-center justify-center mr-3">
                                                        <i class="fas fa-ban text-orange-600 text-sm"></i>
                                                    </div>
                                                    <div>
                                                        <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($ip['ip_address']); ?></p>
                                                        <p class="text-xs text-gray-500"><?php echo $ip['spam_count']; ?> violations</p>
                                                    </div>
                                                </div>
                                                <form method="POST" class="inline">
                                                    <input type="hidden" name="ip_address" value="<?php echo htmlspecialchars($ip['ip_address']); ?>">
                                                    <button type="submit" name="unblock_ip" class="bg-green-100 hover:bg-green-200 text-green-800 p-2 rounded-lg transition duration-200">
                                                        <i class="fas fa-unlock"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-8">
                                        <i class="fas fa-lock-open text-3xl text-green-500 mb-3"></i>
                                        <p class="text-sm text-gray-500">No IPs currently blocked.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Spam Protection Settings -->
                        <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                            <div class="px-6 py-4 bg-gradient-to-r from-purple-50 to-purple-100 border-b border-gray-200">
                                <h3 class="text-lg font-semibold text-gray-900">
                                    <i class="fas fa-cog mr-2 text-purple-600"></i>
                                    Protection Settings
                                </h3>
                            </div>
                            <form method="POST">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <?php foreach ($spamSettings as $setting): ?>
                                        <div class="bg-gray-50 p-4 rounded-lg">
                                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $setting['setting_key']))); ?>
                                            </label>
                                            <div class="flex items-center">
                                                <?php if (in_array($setting['setting_key'], ['block_suspicious', 'log_spam', 'honeypot_enabled', 'time_protection_enabled', 'content_analysis_enabled', 'pattern_matching_enabled', 'user_agent_analysis_enabled', 'ip_reputation_enabled'])): ?>
                                                    <select name="settings[<?php echo htmlspecialchars($setting['setting_key']); ?>]" class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500">
                                                        <option value="1" <?php echo $setting['setting_value'] == '1' ? 'selected' : ''; ?>>Enabled</option>
                                                        <option value="0" <?php echo $setting['setting_value'] == '0' ? 'selected' : ''; ?>>Disabled</option>
                                                    </select>
                                                <?php else: ?>
                                                    <input type="number" name="settings[<?php echo htmlspecialchars($setting['setting_key']); ?>]" value="<?php echo htmlspecialchars($setting['setting_value']); ?>" class="block w-full px-3 py-2 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500">
                                                <?php endif; ?>
                                            </div>
                                            <p class="mt-2 text-xs text-gray-600"><?php echo htmlspecialchars($setting['description']); ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="mt-8 flex justify-center">
                                    <button type="submit" name="update_settings" class="btn-primary text-white px-6 py-3 rounded-lg font-semibold transition duration-300">
                                        <i class="fas fa-save mr-2"></i>Update Settings
                                    </button>
                                </div>
                            </form>
                        </div>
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
                            <input type="password" name="current_password" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                            <input type="password" name="new_password" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                            <input type="password" name="confirm_password" required 
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end space-x-3">
                        <button type="button" onclick="hidePasswordModal()" 
                                class="px-4 py-2 text-gray-600 hover:text-gray-800 transition duration-200">
                            Cancel
                        </button>
                        <button type="submit" name="change_password" 
                                class="btn-primary text-white px-4 py-2 rounded-lg transition duration-200">
                            Change Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html> 
