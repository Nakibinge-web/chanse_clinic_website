<?php
// Set timezone for Uganda (East Africa Time)
date_default_timezone_set('Africa/Kampala');

session_start();

// Set timezone for Uganda (East Africa Time)
date_default_timezone_set('Africa/Kampala');
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/password-handler.php';
require_once __DIR__ . '/includes/role-manager.php';

// Initialize password handler and role manager
$passwordHandler = new PasswordHandler($pdo);
$roleManager = new RoleManager($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

// Handle password change
$passwordMessage = '';
$passwordMessageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $passwordMessage = 'All fields are required.';
        $passwordMessageType = 'error';
    } elseif ($newPassword !== $confirmPassword) {
        $passwordMessage = 'New passwords do not match.';
        $passwordMessageType = 'error';
    } else {
        // Validate password strength
        $strengthValidation = $passwordHandler->validatePasswordStrength($newPassword);
        if (!empty($strengthValidation['errors'])) {
            $passwordMessage = 'Password requirements not met:<br>' . implode('<br>', $strengthValidation['errors']);
            $passwordMessageType = 'error';
        } else {
            // Verify current password
            $adminUsername = $_SESSION['admin_username'] ?? 'admin';
            if ($passwordHandler->verifyCurrentPassword($adminUsername, $currentPassword)) {
                // Change password
                if ($passwordHandler->changePassword($adminUsername, $newPassword)) {
                    $passwordMessage = 'Password changed successfully! Your new password is now active.';
                    $passwordMessageType = 'success';
                } else {
                    $passwordMessage = 'Failed to update password. Please try again.';
                    $passwordMessageType = 'error';
                }
            } else {
                $passwordMessage = 'Current password is incorrect.';
                $passwordMessageType = 'error';
            }
        }
    }
}

// Real statistics from the database
// Contacts
$contactStats = [
    'total' => 0,
    'unread' => 0,
    'today' => 0
];
try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM contact_submissions");
    $contactStats['total'] = $stmt->fetch()['count'] ?? 0;
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM contact_submissions WHERE is_read = 0");
    $contactStats['unread'] = $stmt->fetch()['count'] ?? 0;
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM contact_submissions WHERE DATE(created_at) = CURDATE()");
    $contactStats['today'] = $stmt->fetch()['count'] ?? 0;
} catch (Exception $e) {}

// Appointments
$appointmentStats = [
    'total' => 0,
    'pending' => 0,
    'confirmed' => 0,
    'cancelled' => 0
];
try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM appointments");
    $appointmentStats['total'] = $stmt->fetch()['count'] ?? 0;
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM appointments WHERE status = 'pending'");
    $appointmentStats['pending'] = $stmt->fetch()['count'] ?? 0;
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM appointments WHERE status = 'confirmed'");
    $appointmentStats['confirmed'] = $stmt->fetch()['count'] ?? 0;
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM appointments WHERE status = 'cancelled'");
    $appointmentStats['cancelled'] = $stmt->fetch()['count'] ?? 0;
} catch (Exception $e) {}

// Newsletter
$newsletterStats = [
    'total' => 0,
    'confirmed' => 0,
    'pending' => 0
];
try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM newsletter_subscriptions");
    $newsletterStats['total'] = $stmt->fetch()['count'] ?? 0;
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM newsletter_subscriptions WHERE is_confirmed = 1");
    $newsletterStats['confirmed'] = $stmt->fetch()['count'] ?? 0;
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM newsletter_subscriptions WHERE is_confirmed = 0");
    $newsletterStats['pending'] = $stmt->fetch()['count'] ?? 0;
} catch (Exception $e) {}

// Get real data for charts
$contactTrends = [];
$appointmentDistribution = [];
$recentActivity = [];

try {
    // Get contact form trends for the last 7 days
    $stmt = $pdo->query("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as count
        FROM contact_submissions 
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date
    ");
    $contactTrends = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get appointment distribution by status
    $stmt = $pdo->query("
        SELECT 
            status,
            COUNT(*) as count
        FROM appointments 
        GROUP BY status
    ");
    $appointmentDistribution = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get recent activity
    $stmt = $pdo->query("
        (SELECT 
            'contact' as type,
            'New contact form submission' as message,
            created_at as time,
            'blue' as color
        FROM contact_submissions 
        ORDER BY created_at DESC 
        LIMIT 3)
        UNION ALL
        (SELECT 
            'appointment' as type,
            CONCAT('Appointment ', status, ' for ', name) as message,
            created_at as time,
            CASE 
                WHEN status = 'confirmed' THEN 'green'
                WHEN status = 'pending' THEN 'yellow'
                ELSE 'red'
            END as color
        FROM appointments 
        ORDER BY created_at DESC 
        LIMIT 3)
        UNION ALL
        (SELECT 
            'newsletter' as type,
            CONCAT('Newsletter subscription from ', email) as message,
            created_at as time,
            'purple' as color
        FROM newsletter_subscriptions 
        ORDER BY created_at DESC 
        LIMIT 3)
        ORDER BY time DESC 
        LIMIT 5
    ");
    $recentActivity = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Error fetching chart data: " . $e->getMessage());
}

// Check real system status
$systemStatus = [
    'database' => 'Online',
    'email_service' => 'Active',
    'spam_protection' => 'Enabled',
    'backup_system' => 'Last: Unknown'
];

// Check database connection
try {
    $pdo->query("SELECT 1");
    $systemStatus['database'] = 'Online';
} catch (Exception $e) {
    $systemStatus['database'] = 'Offline';
}

// Check email service (basic check)
try {
    // Check if email configuration exists
    if (defined('SMTP_HOST') && defined('SMTP_USERNAME')) {
        $systemStatus['email_service'] = 'Active';
    } else {
        $systemStatus['email_service'] = 'Not Configured';
    }
} catch (Exception $e) {
    $systemStatus['email_service'] = 'Error';
}

// Check spam protection (basic check)
try {
    // Check if spam protection tables exist
    $stmt = $pdo->query("SHOW TABLES LIKE 'spam_logs'");
    if ($stmt->rowCount() > 0) {
        $systemStatus['spam_protection'] = 'Enabled';
    } else {
        $systemStatus['spam_protection'] = 'Not Configured';
    }
} catch (Exception $e) {
    $systemStatus['spam_protection'] = 'Error';
}

// Check backup system (basic check)
try {
    // Check if backup directory exists and is writable
    $backupDir = __DIR__ . '/../backups';
    if (is_dir($backupDir) && is_writable($backupDir)) {
        // Check for recent backup files
        $backupFiles = glob($backupDir . '/*.sql');
        if (!empty($backupFiles)) {
            $latestBackup = max(array_map('filemtime', $backupFiles));
            $hoursAgo = round((time() - $latestBackup) / 3600);
            if ($hoursAgo < 24) {
                $systemStatus['backup_system'] = "Last: {$hoursAgo} hours ago";
            } else {
                $systemStatus['backup_system'] = "Last: " . round($hoursAgo / 24) . " days ago";
            }
        } else {
            $systemStatus['backup_system'] = 'No backups found';
        }
    } else {
        $systemStatus['backup_system'] = 'Not configured';
    }
} catch (Exception $e) {
    $systemStatus['backup_system'] = 'Error';
}

// Calculate overall system health
$healthScore = 100;
$healthIssues = [];

if ($systemStatus['database'] !== 'Online') {
    $healthScore -= 40;
    $healthIssues[] = 'Database offline';
}

if ($systemStatus['email_service'] !== 'Active') {
    $healthScore -= 20;
    $healthIssues[] = 'Email service issues';
}

if ($systemStatus['spam_protection'] !== 'Enabled') {
    $healthScore -= 15;
    $healthIssues[] = 'Spam protection disabled';
}

if (strpos($systemStatus['backup_system'], 'Error') !== false || strpos($systemStatus['backup_system'], 'Not configured') !== false) {
    $healthScore -= 10;
    $healthIssues[] = 'Backup system issues';
}

$healthScore = max(0, $healthScore);
$healthStatus = $healthScore >= 90 ? 'All systems operational' : 
                ($healthScore >= 70 ? 'Minor issues detected' : 
                ($healthScore >= 50 ? 'Some systems offline' : 'Critical issues detected'));

// Prepare chart data
$contactChartLabels = [];
$contactChartData = [];
$appointmentChartLabels = [];
$appointmentChartData = [];
$appointmentChartColors = [];

// Process contact trends data
if (!empty($contactTrends)) {
    foreach ($contactTrends as $trend) {
        $contactChartLabels[] = date('D', strtotime($trend['date']));
        $contactChartData[] = (int)$trend['count'];
    }
} else {
    // Default data if no records
    $contactChartLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $contactChartData = [0, 0, 0, 0, 0, 0, 0];
}

// Process appointment distribution data
if (!empty($appointmentDistribution)) {
    foreach ($appointmentDistribution as $dist) {
        $appointmentChartLabels[] = ucfirst($dist['status']);
        $appointmentChartData[] = (int)$dist['count'];
        
        // Assign colors based on status
        switch (strtolower($dist['status'])) {
            case 'confirmed':
                $appointmentChartColors[] = '#22C55E';
                break;
            case 'pending':
                $appointmentChartColors[] = '#F59E0B';
                break;
            case 'cancelled':
                $appointmentChartColors[] = '#EF4444';
                break;
            default:
                $appointmentChartColors[] = '#6B7280';
        }
    }
} else {
    // Default data if no records
    $appointmentChartLabels = ['Confirmed', 'Pending', 'Cancelled'];
    $appointmentChartData = [0, 0, 0];
    $appointmentChartColors = ['#22C55E', '#F59E0B', '#EF4444'];
}

// Get current page for navigation highlighting
$current_page = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - CHANSE CLINIC</title>
    <!-- Favicon -->
    <link href="../../img/logo2.png" rel="icon">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        .pulse-animation {
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.8; }
        }
        .floating-card {
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        .floating-card:hover {
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
    </style>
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
                    <a href="dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-700 bg-blue-50 rounded-xl border-l-4 border-blue-500">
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
                            <h2 class="text-2xl font-bold gradient-text">Dashboard Overview</h2>
                            <p class="text-gray-600">Welcome back, <?php echo htmlspecialchars($roleManager->getCurrentUserDisplayName()); ?> (<?php echo htmlspecialchars($roleManager->getRoleDisplayName($roleManager->getCurrentUserRole())); ?>)</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-gray-600">
                            <i class="fas fa-clock mr-2"></i>
                            <?php echo date('M j, Y H:i'); ?>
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
                <?php if ($passwordMessage): ?>
                    <div class="mb-6 p-4 rounded-lg <?php echo $passwordMessageType === 'success' ? 'bg-green-100 border border-green-400 text-green-700' : 'bg-red-100 border border-red-400 text-red-700'; ?>">
                        <div class="flex items-center">
                            <i class="fas <?php echo $passwordMessageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mr-2"></i>
                            <?php echo htmlspecialchars($passwordMessage); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Statistics Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <!-- Contact Form Stats -->
                    <div class="stat-card rounded-xl shadow-sm p-6 border-l-4 border-blue-500 card-hover">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-gradient-to-r from-blue-500 to-blue-600 text-white shadow-lg">
                                <i class="fas fa-envelope text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Contact Forms</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $contactStats['total']; ?></p>
                                <p class="text-xs text-blue-600 font-medium"><?php echo $contactStats['unread']; ?> unread</p>
                            </div>
                        </div>
                    </div>

                    <!-- Appointment Stats -->
                    <div class="stat-card rounded-xl shadow-sm p-6 border-l-4 border-green-500 card-hover">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-gradient-to-r from-green-500 to-green-600 text-white shadow-lg">
                                <i class="fas fa-calendar-check text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Appointments</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $appointmentStats['total']; ?></p>
                                <p class="text-xs text-green-600 font-medium"><?php echo $appointmentStats['pending']; ?> pending</p>
                            </div>
                        </div>
                    </div>

                    <!-- Newsletter Stats -->
                    <div class="stat-card rounded-xl shadow-sm p-6 border-l-4 border-purple-500 card-hover">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-gradient-to-r from-purple-500 to-purple-600 text-white shadow-lg">
                                <i class="fas fa-newspaper text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">Newsletter</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $newsletterStats['total']; ?></p>
                                <p class="text-xs text-purple-600 font-medium"><?php echo $newsletterStats['confirmed']; ?> confirmed</p>
                            </div>
                        </div>
                    </div>

                    <!-- System Health -->
                    <div class="stat-card rounded-xl shadow-sm p-6 border-l-4 border-orange-500 card-hover">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-gradient-to-r from-orange-500 to-orange-600 text-white shadow-lg">
                                <i class="fas fa-shield-alt text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-600">System Health</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $healthScore; ?>%</p>
                                <p class="text-xs text-orange-600 font-medium"><?php echo $healthStatus; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200 card-hover">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold gradient-text">Quick Actions</h3>
                            <i class="fas fa-bolt text-blue-600 pulse-animation"></i>
                        </div>
                        <div class="space-y-3">
                            <a href="index.php" class="flex items-center p-3 text-gray-700 bg-gradient-to-r from-blue-50 to-blue-100 rounded-lg hover:from-blue-100 hover:to-blue-200 hover:text-blue-700 transition duration-300 border border-blue-200">
                                <i class="fas fa-envelope mr-3 text-blue-600"></i>
                                <span class="font-medium">View Contact Forms</span>
                                <i class="fas fa-chevron-right ml-auto text-blue-400"></i>
                            </a>
                            <a href="appointment-dashboard.php" class="flex items-center p-3 text-gray-700 bg-gradient-to-r from-green-50 to-green-100 rounded-lg hover:from-green-100 hover:to-green-200 hover:text-green-700 transition duration-300 border border-green-200">
                                <i class="fas fa-calendar-check mr-3 text-green-600"></i>
                                <span class="font-medium">Manage Appointments</span>
                                <i class="fas fa-chevron-right ml-auto text-green-400"></i>
                            </a>
                            <a href="newsletter-dashboard.php" class="flex items-center p-3 text-gray-700 bg-gradient-to-r from-purple-50 to-purple-100 rounded-lg hover:from-purple-100 hover:to-purple-200 hover:text-purple-700 transition duration-300 border border-purple-200">
                                <i class="fas fa-newspaper mr-3 text-purple-600"></i>
                                <span class="font-medium">Newsletter Campaign</span>
                                <i class="fas fa-chevron-right ml-auto text-purple-400"></i>
                            </a>
                        </div>
                    </div>

                    <!-- Recent Activity -->
                    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold text-gray-900">Recent Activity</h3>
                            <i class="fas fa-clock text-gray-600"></i>
                        </div>
                        <div class="space-y-4">
                            <?php if (!empty($recentActivity)): ?>
                                <?php foreach ($recentActivity as $activity): ?>
                                    <div class="flex items-start">
                                        <div class="w-2 h-2 bg-<?php echo $activity['color']; ?>-500 rounded-full mt-2 mr-3"></div>
                                        <div>
                                            <p class="text-sm text-gray-900"><?php echo htmlspecialchars($activity['message']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo date('M j, Y H:i', strtotime($activity['time'])); ?></p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <p class="text-sm text-gray-500">No recent activity</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- System Status -->
                    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold text-gray-900">System Status</h3>
                            <i class="fas fa-server text-gray-600"></i>
                        </div>
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-sm text-gray-600">Database</span>
                                <span class="text-sm text-green-600 font-medium"><?php echo $systemStatus['database']; ?></span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm text-gray-600">Email Service</span>
                                <span class="text-sm text-green-600 font-medium"><?php echo $systemStatus['email_service']; ?></span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm text-gray-600">Spam Protection</span>
                                <span class="text-sm text-green-600 font-medium"><?php echo $systemStatus['spam_protection']; ?></span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm text-gray-600">Backup System</span>
                                <span class="text-sm text-green-600 font-medium"><?php echo $systemStatus['backup_system']; ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Charts Section -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Contact Form Trends -->
                    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200 card-hover">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold gradient-text">Contact Form Trends</h3>
                            <i class="fas fa-chart-line text-blue-600"></i>
                        </div>
                        <canvas id="contactChart" width="400" height="200"></canvas>
                    </div>

                    <!-- Appointment Distribution -->
                    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200 card-hover">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold gradient-text">Appointment Status</h3>
                            <i class="fas fa-chart-pie text-green-600"></i>
                        </div>
                        <canvas id="appointmentChart" width="400" height="200"></canvas>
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
                    
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="hidePasswordModal()" 
                                class="px-4 py-2 text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" name="change_password" 
                                class="btn-primary text-white px-4 py-2 rounded-lg">
                            Change Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('-translate-x-full');
        }
        
        function showPasswordModal() {
            document.getElementById('passwordModal').classList.remove('hidden');
        }
        
        function hidePasswordModal() {
            document.getElementById('passwordModal').classList.add('hidden');
        }
        
        // Close modal when clicking outside
        document.getElementById('passwordModal').addEventListener('click', function(e) {
            if (e.target === this) {
                hidePasswordModal();
            }
        });
        
        // Auto-hide messages after 5 seconds
        setTimeout(function() {
            const messages = document.querySelectorAll('.bg-green-100, .bg-red-100');
            messages.forEach(function(message) {
                message.style.opacity = '0';
                setTimeout(function() {
                    message.remove();
                }, 300);
            });
        }, 5000);

        // Contact Form Trends Chart
        const contactCtx = document.getElementById('contactChart').getContext('2d');
        new Chart(contactCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($contactChartLabels); ?>,
                datasets: [{
                    label: 'Contact Forms',
                    data: <?php echo json_encode($contactChartData); ?>,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });

        // Appointment Status Chart
        const appointmentCtx = document.getElementById('appointmentChart').getContext('2d');
        new Chart(appointmentCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($appointmentChartLabels); ?>,
                datasets: [{
                    data: <?php echo json_encode($appointmentChartData); ?>,
                    backgroundColor: <?php echo json_encode($appointmentChartColors); ?>
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    </script>
</body>
</html> 
