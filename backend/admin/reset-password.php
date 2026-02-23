<?php
session_start();

// Include database configuration
require_once '../config/database.php';

$message = '';
$messageType = '';
$tokenValid = false;
$token = $_GET['token'] ?? '';

// Verify token if provided
if (!empty($token)) {
    try {
        $stmt = $pdo->prepare("SELECT id, username, email, reset_expiry FROM admin_users WHERE reset_token = ? AND is_active = 1");
        $stmt->execute([$token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && $user['reset_expiry'] > date('Y-m-d H:i:s')) {
            $tokenValid = true;
        } else {
            $message = 'Invalid or expired reset token. Please request a new password reset.';
            $messageType = 'error';
        }
    } catch (Exception $e) {
        $message = 'An error occurred while verifying the token.';
        $messageType = 'error';
        error_log("Reset password token verification error: " . $e->getMessage());
    }
}

// Handle password reset form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValid) {
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    if (empty($password)) {
        $message = 'Please enter a new password.';
        $messageType = 'error';
    } elseif (strlen($password) < 6) {
        $message = 'Password must be at least 6 characters long.';
        $messageType = 'error';
    } elseif ($password !== $confirmPassword) {
        $message = 'Passwords do not match.';
        $messageType = 'error';
    } else {
        try {
            // Hash the new password
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            
            // Update password and clear reset token
            $stmt = $pdo->prepare("UPDATE admin_users SET password = ?, reset_token = NULL, reset_expiry = NULL WHERE reset_token = ?");
            $stmt->execute([$hashedPassword, $token]);
            
            if ($stmt->rowCount() > 0) {
                $message = 'Password has been reset successfully. You can now login with your new password.';
                $messageType = 'success';
                $tokenValid = false; // Hide the form after successful reset
            } else {
                $message = 'Failed to reset password. Please try again.';
                $messageType = 'error';
            }
        } catch (Exception $e) {
            $message = 'An error occurred while resetting the password.';
            $messageType = 'error';
            error_log("Reset password error: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - CHANSE CLINIC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; }
        .gradient-bg {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .card-hover {
            transition: all 0.3s ease;
        }
        .card-hover:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        .password-toggle {
            cursor: pointer;
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-md card-hover">
        <div class="gradient-bg text-white p-6 rounded-t-xl text-center">
            <div class="w-16 h-16 bg-white bg-opacity-20 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-key text-2xl"></i>
            </div>
            <h1 class="text-2xl font-bold">Reset Password</h1>
            <p class="text-white text-opacity-90">CHANSE CLINIC System</p>
        </div>
        
        <div class="p-6">
            <?php if ($message): ?>
                <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-100 border border-green-400 text-green-700' : 'bg-red-100 border border-red-400 text-red-700'; ?>">
                    <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mr-2"></i>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($tokenValid): ?>
                <form method="POST" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-lock mr-2"></i>New Password
                        </label>
                        <div class="relative">
                            <input type="password" name="password" required 
                                   placeholder="Enter new password"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <button type="button" class="password-toggle absolute right-3 top-2 text-gray-500 hover:text-gray-700" onclick="togglePassword('password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            <i class="fas fa-lock mr-2"></i>Confirm Password
                        </label>
                        <div class="relative">
                            <input type="password" name="confirm_password" required 
                                   placeholder="Confirm new password"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <button type="button" class="password-toggle absolute right-3 top-2 text-gray-500 hover:text-gray-700" onclick="togglePassword('confirm_password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <button type="submit" 
                            class="w-full bg-gradient-to-r from-blue-600 to-blue-700 text-white py-3 px-4 rounded-lg hover:from-blue-700 hover:to-blue-800 transition duration-300 font-semibold">
                        <i class="fas fa-save mr-2"></i>Reset Password
                    </button>
                </form>
                
                <div class="mt-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                    <h4 class="font-semibold text-blue-800 mb-2">
                        <i class="fas fa-info-circle mr-2"></i>Password Requirements
                    </h4>
                    <ul class="text-sm text-blue-700 space-y-1">
                        <li>• Minimum 6 characters long</li>
                        <li>• Use a combination of letters and numbers</li>
                        <li>• Avoid common passwords</li>
                        <li>• Keep your password secure</li>
                    </ul>
                </div>
            <?php elseif (empty($token)): ?>
                <div class="text-center">
                    <div class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                        <i class="fas fa-exclamation-triangle text-yellow-600 text-2xl mb-2"></i>
                        <p class="text-yellow-800">No reset token provided.</p>
                    </div>
                    <p class="text-gray-600 mb-4">Please use the reset link from your email or request a new password reset.</p>
                </div>
            <?php endif; ?>
            
            <div class="mt-4 text-center space-y-2">
                <a href="login.php" class="text-blue-600 hover:text-blue-800 text-sm block">
                    <i class="fas fa-arrow-left mr-1"></i>Back to Login
                </a>
                <a href="forgot-password.php" class="text-gray-600 hover:text-gray-800 text-sm block">
                    <i class="fas fa-envelope mr-1"></i>Request New Reset
                </a>
            </div>
        </div>
    </div>
    
    <script>
        function togglePassword(fieldName) {
            const field = document.querySelector(`input[name="${fieldName}"]`);
            const icon = field.nextElementSibling.querySelector('i');
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                field.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }
    </script>
</body>
</html>