<?php
session_start();

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/Security.php';
require_once __DIR__ . '/includes/password-handler.php';
require_once __DIR__ . '/includes/session-manager.php';

// Set security headers
Security::setSecurityHeaders();

// Initialize session manager and password handler
$sessionManager = new SessionManager($pdo);
$passwordHandler = new PasswordHandler($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

// Clear any existing session data to force fresh login
if (isset($_SESSION['admin_logged_in'])) {
    $sessionManager->logout();
    session_start();
}

$error_message = '';
$timeout_message = '';
$blocked_message = '';

// Check for timeout parameter
if (isset($_GET['timeout'])) {
    $timeout_message = 'Your session has expired due to inactivity. Please login again.';
}

// Get client IP
$clientIP = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    // Check if IP is blocked
    $ipBlocked = $sessionManager->isIPBlocked($clientIP);
    if ($ipBlocked['blocked']) {
        $blocked_message = 'Access temporarily blocked due to too many failed attempts. Please try again later.';
    } else {
        // Check if user can attempt login
        $loginCheck = $sessionManager->canAttemptLogin($username, $clientIP);
        
        if (!$loginCheck['allowed']) {
            $error_message = $loginCheck['message'];
        } else {
            // Try database authentication first
            $user = $passwordHandler->authenticate($username, $password);
            
            if ($user) {
                // Successful login
                $sessionManager->recordLoginAttempt($username, $clientIP, true, $userAgent);
                
                // Start fresh session
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_username'] = $user['username'];
                $_SESSION['admin_role'] = $user['role'];
                $_SESSION['admin_id'] = $user['id'];
                $_SESSION['login_time'] = time();
                $_SESSION['last_activity'] = time();
                
                // Log successful login
                $log_entry = date('Y-m-d H:i:s') . " - Successful login for user: $username from IP: $clientIP\n";
                file_put_contents('../logs/admin_access.log', $log_entry, FILE_APPEND | LOCK_EX);
                
                header('Location: settings-enhanced.php');
                exit();
            } else {
                // Fallback to hardcoded credentials for backward compatibility
                $admin_username = 'admin';
                $admin_password = 'alitrici';
                
                if ($username === $admin_username && $password === $admin_password) {
                    // Successful login with fallback credentials
                    $sessionManager->recordLoginAttempt($username, $clientIP, true, $userAgent);
                    
                    // Start fresh session
                    session_regenerate_id(true);
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_username'] = $admin_username;
                    $_SESSION['admin_role'] = 'admin';
                    $_SESSION['admin_id'] = 1;
                    $_SESSION['login_time'] = time();
                    $_SESSION['last_activity'] = time();
                    
                    // Log successful login
                    $log_entry = date('Y-m-d H:i:s') . " - Successful login for user: $username from IP: $clientIP\n";
                    file_put_contents('../logs/admin_access.log', $log_entry, FILE_APPEND | LOCK_EX);
                    
                    header('Location: settings-enhanced.php');
                    exit();
                } else {
                    // Failed login attempt
                    $sessionManager->recordLoginAttempt($username, $clientIP, false, $userAgent);
                    
                    $remainingAttempts = $loginCheck['remaining_attempts'] - 1;
                    if ($remainingAttempts > 0) {
                        $error_message = "Invalid username or password. {$remainingAttempts} attempts remaining.";
                    } else {
                        $error_message = "Too many failed login attempts. Please try again later.";
                    }
                    
                    // Log failed login attempt
                    $log_entry = date('Y-m-d H:i:s') . " - Failed login attempt for user: $username from IP: $clientIP\n";
                    file_put_contents('../logs/admin_access.log', $log_entry, FILE_APPEND | LOCK_EX);
                }
            }
        }
    }
}

// Clean up old records periodically
if (rand(1, 100) <= 5) { // 5% chance to run cleanup
    $sessionManager->cleanup();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - CHANSE CLINIC</title>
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
        .login-bg {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            position: relative;
            overflow: hidden;
        }
        .login-bg::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="25" cy="25" r="1" fill="white" opacity="0.1"/><circle cx="75" cy="75" r="1" fill="white" opacity="0.1"/><circle cx="50" cy="10" r="0.5" fill="white" opacity="0.1"/><circle cx="10" cy="60" r="0.5" fill="white" opacity="0.1"/><circle cx="90" cy="40" r="0.5" fill="white" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>');
            pointer-events: none;
        }
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        .btn-login {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            transition: all 0.3s ease;
            border: none;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(34, 197, 94, 0.4);
        }
        .input-field {
            transition: all 0.3s ease;
            border: 2px solid #e5e7eb;
        }
        .input-field:focus {
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(34, 197, 94, 0.2);
            border-color: #22C55E;
        }
        .logo-container {
            box-shadow: 0 10px 30px rgba(34, 197, 94, 0.3);
        }
        .gradient-text {
            background: linear-gradient(135deg, #22C55E 0%, #2563EB 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .floating-animation {
            animation: float 6s ease-in-out infinite;
        }
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }
        .pulse-animation {
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.8; }
        }
    </style>
</head>
<body class="login-bg min-h-screen flex items-center justify-center p-4 relative">
    <div class="w-full max-w-md relative z-10">
        <!-- Login Card -->
        <div class="login-card rounded-2xl p-8 floating-animation">
            <!-- Header -->
            <div class="text-center mb-8">
                <div class="logo-container w-20 h-20 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <img src="../../img/logo2.png" alt="CHANSE CLINIC" class="w-12 h-12 object-contain">
                </div>
                <h1 class="text-3xl font-bold gradient-text mb-2">CHANSE CLINIC</h1>
                <p class="text-gray-600 font-medium">Admin Panel Access</p>
                <div class="flex items-center justify-center mt-2">
                    <i class="fas fa-shield-alt text-blue-600 mr-2"></i>
                    <span class="text-sm text-gray-500">Secure Login</span>
                </div>
            </div>

            <!-- Timeout Message -->
            <?php if ($timeout_message): ?>
                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-clock text-yellow-500 mr-3"></i>
                        <p class="text-yellow-700 text-sm"><?php echo htmlspecialchars($timeout_message); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Blocked Message -->
            <?php if ($blocked_message): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-ban text-red-500 mr-3"></i>
                        <p class="text-red-700 text-sm"><?php echo htmlspecialchars($blocked_message); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Error Message -->
            <?php if ($error_message): ?>
                <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle text-red-500 mr-3"></i>
                        <p class="text-red-700 text-sm"><?php echo htmlspecialchars($error_message); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form method="POST" class="space-y-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-user mr-2"></i>Username
                    </label>
                    <input type="text" name="username" required 
                           class="input-field w-full px-4 py-3 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                           placeholder="Enter your username"
                           value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-lock mr-2"></i>Password
                    </label>
                    <div class="relative">
                        <input type="password" name="password" id="password" required 
                               class="input-field w-full px-4 py-3 pr-12 border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="Enter your password">
                        <button type="button" id="togglePassword" 
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600 transition-colors duration-200">
                            <i class="fas fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between">
                    <label class="flex items-center">
                        <input type="checkbox" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        <span class="ml-2 text-sm text-gray-600">Remember me</span>
                    </label>
                    <a href="forgot-password.php" class="text-sm text-blue-600 hover:text-blue-800">Forgot password?</a>
                </div>

                <button type="submit" name="login" 
                        class="btn-login w-full text-white font-semibold py-3 px-4 rounded-xl">
                    <i class="fas fa-sign-in-alt mr-2"></i>Sign In
                </button>
            </form>

            <!-- Footer -->
            <div class="mt-8 text-center">
                <p class="text-sm text-gray-500">
                    <i class="fas fa-shield-alt mr-1"></i>
                    Secure admin access
                </p>
                <p class="text-xs text-gray-400 mt-2">
                    © 2025 CHANSE CLINIC. All rights reserved.
                </p>
            </div>
        </div>
    </div>

    <script>
        // Add some interactive effects
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.input-field');
            
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.classList.add('scale-105');
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.classList.remove('scale-105');
                });
            });

            // Show/Hide Password Toggle
            const togglePassword = document.getElementById("togglePassword");
            const password = document.getElementById("password");
            const eyeIcon = document.getElementById("eyeIcon");

            if (togglePassword && password && eyeIcon) {
                togglePassword.addEventListener("click", function() {
                    // Toggle the type attribute
                    const type = password.getAttribute("type") === "password" ? "text" : "password";
                    password.setAttribute("type", type);
                    
                    // Toggle the eye icon
                    if (type === "text") {
                        eyeIcon.classList.remove("fa-eye");
                        eyeIcon.classList.add("fa-eye-slash");
                        eyeIcon.style.color = "#2563EB"; // Blue color when password is visible
                    } else {
                        eyeIcon.classList.remove("fa-eye-slash");
                        eyeIcon.classList.add("fa-eye");
                        eyeIcon.style.color = ""; // Reset to default color
                    }
                });

                // Add hover effect for the toggle button
                togglePassword.addEventListener("mouseenter", function() {
                    this.style.transform = "scale(1.1)";
                });

                togglePassword.addEventListener("mouseleave", function() {
                    this.style.transform = "scale(1)";
                });
            }
        });
    </script>
</body>
</html> 


