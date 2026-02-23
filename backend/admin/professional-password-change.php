<?php
/**
 * Professional Password Change Interface
 * Secure password management with modern UI and comprehensive validation
 */

session_start();
require_once '../config/database.php';
require_once 'includes/password-handler.php';

// Check if user is logged in
if (!isset($_SESSION['admin_username'])) {
    header('Location: login.php');
    exit;
}

$passwordHandler = new PasswordHandler($pdo);
$message = '';
$messageType = '';

// Handle password change request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    // Basic validation
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $message = 'All fields are required.';
        $messageType = 'error';
    } elseif ($newPassword !== $confirmPassword) {
        $message = 'New passwords do not match.';
        $messageType = 'error';
    } else {
        // Use professional password change method
        $result = $passwordHandler->changePassword($_SESSION['admin_username'], $newPassword, $currentPassword);
        
        if ($result['success']) {
            $message = $result['message'];
            $messageType = 'success';
            
            // Redirect to login after successful password change
            session_destroy();
            header('Refresh: 3; URL=login.php');
        } else {
            $message = $result['message'];
            $messageType = 'error';
        }
    }
}

// Get password strength validation for real-time feedback
$passwordStrength = null;
if (isset($_POST['new_password']) && !empty($_POST['new_password'])) {
    $passwordStrength = $passwordHandler->validatePasswordStrength($_POST['new_password']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - CHANSE CLINIC Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .password-strength-bar {
            transition: all 0.3s ease;
        }
        .strength-weak { background-color: #ef4444; }
        .strength-medium { background-color: #f59e0b; }
        .strength-strong { background-color: #10b981; }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">
    <div class="min-h-screen flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-md w-full space-y-8">
            <div>
                <div class="mx-auto h-12 w-12 flex items-center justify-center rounded-full bg-blue-100">
                    <i class="fas fa-lock text-blue-600 text-xl"></i>
                </div>
                <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
                    Change Password
                </h2>
                <p class="mt-2 text-center text-sm text-gray-600">
                    Update your admin password securely
                </p>
            </div>

            <?php if ($message): ?>
                <div class="rounded-md p-4 <?= $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' ?>">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="fas <?= $messageType === 'success' ? 'fa-check-circle text-green-400' : 'fa-exclamation-circle text-red-400' ?>"></i>
                        </div>
                        <div class="ml-3">
                            <p class="text-sm font-medium <?= $messageType === 'success' ? 'text-green-800' : 'text-red-800' ?>">
                                <?= htmlspecialchars($message) ?>
                            </p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <form class="mt-8 space-y-6" method="POST" id="passwordForm">
                <div class="space-y-4">
                    <!-- Current Password -->
                    <div>
                        <label for="current_password" class="block text-sm font-medium text-gray-700">
                            Current Password
                        </label>
                        <div class="mt-1 relative">
                            <input id="current_password" name="current_password" type="password" required
                                class="appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500 focus:z-10 sm:text-sm"
                                placeholder="Enter your current password">
                            <button type="button" class="absolute inset-y-0 right-0 pr-3 flex items-center" onclick="togglePassword('current_password')">
                                <i class="fas fa-eye text-gray-400 hover:text-gray-600"></i>
                            </button>
                        </div>
                    </div>

                    <!-- New Password -->
                    <div>
                        <label for="new_password" class="block text-sm font-medium text-gray-700">
                            New Password
                        </label>
                        <div class="mt-1 relative">
                            <input id="new_password" name="new_password" type="password" required
                                class="appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500 focus:z-10 sm:text-sm"
                                placeholder="Enter your new password"
                                oninput="validatePassword(this.value)">
                            <button type="button" class="absolute inset-y-0 right-0 pr-3 flex items-center" onclick="togglePassword('new_password')">
                                <i class="fas fa-eye text-gray-400 hover:text-gray-600"></i>
                            </button>
                        </div>
                        
                        <!-- Password Strength Indicator -->
                        <div id="passwordStrength" class="mt-2 hidden">
                            <div class="flex items-center space-x-2">
                                <div class="flex-1 bg-gray-200 rounded-full h-2">
                                    <div id="strengthBar" class="password-strength-bar h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                                </div>
                                <span id="strengthText" class="text-xs font-medium"></span>
                            </div>
                            
                            <!-- Password Requirements -->
                            <div id="requirements" class="mt-2 text-xs space-y-1">
                                <div id="req-length" class="flex items-center">
                                    <i class="fas fa-circle text-gray-300 mr-2"></i>
                                    <span>At least 8 characters</span>
                                </div>
                                <div id="req-lowercase" class="flex items-center">
                                    <i class="fas fa-circle text-gray-300 mr-2"></i>
                                    <span>One lowercase letter</span>
                                </div>
                                <div id="req-uppercase" class="flex items-center">
                                    <i class="fas fa-circle text-gray-300 mr-2"></i>
                                    <span>One uppercase letter</span>
                                </div>
                                <div id="req-number" class="flex items-center">
                                    <i class="fas fa-circle text-gray-300 mr-2"></i>
                                    <span>One number</span>
                                </div>
                                <div id="req-special" class="flex items-center">
                                    <i class="fas fa-circle text-gray-300 mr-2"></i>
                                    <span>One special character</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Confirm Password -->
                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-gray-700">
                            Confirm New Password
                        </label>
                        <div class="mt-1 relative">
                            <input id="confirm_password" name="confirm_password" type="password" required
                                class="appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500 focus:z-10 sm:text-sm"
                                placeholder="Confirm your new password"
                                oninput="checkPasswordMatch()">
                            <button type="button" class="absolute inset-y-0 right-0 pr-3 flex items-center" onclick="togglePassword('confirm_password')">
                                <i class="fas fa-eye text-gray-400 hover:text-gray-600"></i>
                            </button>
                        </div>
                        <div id="passwordMatch" class="mt-1 text-xs hidden"></div>
                    </div>
                </div>

                <div class="flex items-center justify-between">
                    <a href="dashboard.php" class="text-sm text-blue-600 hover:text-blue-500">
                        <i class="fas fa-arrow-left mr-1"></i>
                        Back to Dashboard
                    </a>
                    <button type="button" onclick="generatePassword()" class="text-sm text-gray-600 hover:text-gray-500">
                        <i class="fas fa-magic mr-1"></i>
                        Generate Password
                    </button>
                </div>

                <div>
                    <button type="submit" id="submitBtn" disabled
                        class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed">
                        <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                            <i class="fas fa-key text-blue-500 group-hover:text-blue-400"></i>
                        </span>
                        Change Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.nextElementSibling.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        function validatePassword(password) {
            const strengthDiv = document.getElementById('passwordStrength');
            const strengthBar = document.getElementById('strengthBar');
            const strengthText = document.getElementById('strengthText');
            
            if (password.length === 0) {
                strengthDiv.classList.add('hidden');
                return;
            }
            
            strengthDiv.classList.remove('hidden');
            
            let score = 0;
            const requirements = {
                length: password.length >= 8,
                lowercase: /[a-z]/.test(password),
                uppercase: /[A-Z]/.test(password),
                number: /[0-9]/.test(password),
                special: /[^A-Za-z0-9]/.test(password)
            };
            
            // Update requirement indicators
            Object.keys(requirements).forEach(req => {
                const element = document.getElementById(`req-${req}`);
                const icon = element.querySelector('i');
                if (requirements[req]) {
                    icon.className = 'fas fa-check text-green-500 mr-2';
                    score++;
                } else {
                    icon.className = 'fas fa-circle text-gray-300 mr-2';
                }
            });
            
            // Update strength bar
            const percentage = (score / 5) * 100;
            strengthBar.style.width = percentage + '%';
            
            // Update strength text and color
            let strength = 'weak';
            let color = 'strength-weak';
            
            if (score >= 4) {
                strength = 'strong';
                color = 'strength-strong';
            } else if (score >= 3) {
                strength = 'medium';
                color = 'strength-medium';
            }
            
            strengthBar.className = `password-strength-bar h-2 rounded-full transition-all duration-300 ${color}`;
            strengthText.textContent = strength.charAt(0).toUpperCase() + strength.slice(1);
            strengthText.className = `text-xs font-medium ${color === 'strength-strong' ? 'text-green-600' : color === 'strength-medium' ? 'text-yellow-600' : 'text-red-600'}`;
            
            checkPasswordMatch();
        }

        function checkPasswordMatch() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const matchDiv = document.getElementById('passwordMatch');
            const submitBtn = document.getElementById('submitBtn');
            
            if (confirmPassword.length === 0) {
                matchDiv.classList.add('hidden');
                return;
            }
            
            matchDiv.classList.remove('hidden');
            
            if (newPassword === confirmPassword) {
                matchDiv.innerHTML = '<i class="fas fa-check text-green-500 mr-1"></i>Passwords match';
                matchDiv.className = 'mt-1 text-xs text-green-600';
                submitBtn.disabled = false;
            } else {
                matchDiv.innerHTML = '<i class="fas fa-times text-red-500 mr-1"></i>Passwords do not match';
                matchDiv.className = 'mt-1 text-xs text-red-600';
                submitBtn.disabled = true;
            }
        }

        function generatePassword() {
            const chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+-=[]{}|;:,.<>?';
            let password = '';
            
            // Ensure at least one character from each category
            password += 'abcdefghijklmnopqrstuvwxyz'[Math.floor(Math.random() * 26)];
            password += 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'[Math.floor(Math.random() * 26)];
            password += '0123456789'[Math.floor(Math.random() * 10)];
            password += '!@#$%^&*()_+-=[]{}|;:,.<>?'[Math.floor(Math.random() * 32)];
            
            // Fill the rest randomly
            for (let i = 4; i < 12; i++) {
                password += chars[Math.floor(Math.random() * chars.length)];
            }
            
            // Shuffle the password
            password = password.split('').sort(() => Math.random() - 0.5).join('');
            
            document.getElementById('new_password').value = password;
            document.getElementById('confirm_password').value = password;
            validatePassword(password);
            checkPasswordMatch();
        }
    </script>
</body>
</html> 