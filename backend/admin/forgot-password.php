<?php
session_start();

// Include database configuration
require_once '../config/database.php';

// Include SendGrid configuration
require_once '../config/email-sendgrid.php';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    
    if (empty($email)) {
        $message = 'Please enter your email address.';
        $messageType = 'error';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $messageType = 'error';
    } else {
        try {
            // Check if admin user exists with this email
            $stmt = $pdo->prepare("SELECT id, username, email FROM admin_users WHERE email = ? AND is_active = 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                // Generate reset token
                $resetToken = bin2hex(random_bytes(32));
                $resetExpiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
                
                // Store reset token in database
                $stmt = $pdo->prepare("UPDATE admin_users SET reset_token = ?, reset_expiry = ? WHERE id = ?");
                $stmt->execute([$resetToken, $resetExpiry, $user['id']]);
                
                // Send reset email using SendGrid
                $resetLink = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . "/reset-password.php?token=" . $resetToken;
                
                $to = $user['email'];
                $subject = "Password Reset Request - CHANSE CLINIC";
                $htmlContent = "
                <html>
                <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
                    <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                        <div style='background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0;'>
                            <h1 style='margin: 0; font-size: 24px;'>CHANSE CLINIC</h1>
                            <p style='margin: 5px 0 0 0; opacity: 0.9;'>Password Reset Request</p>
                        </div>
                        
                        <div style='background: white; padding: 30px; border: 1px solid #e1e5e9; border-radius: 0 0 10px 10px;'>
                            <h2 style='color: #2563EB; margin-top: 0;'>Hello {$user['username']},</h2>
                            
                            <p>You have requested to reset your password for the CHANSE CLINIC admin panel.</p>
                            
                            <p>Click the button below to reset your password:</p>
                            
                            <div style='text-align: center; margin: 30px 0;'>
                                <a href='{$resetLink}' style='background: #2563EB; color: white; padding: 15px 30px; text-decoration: none; border-radius: 8px; display: inline-block; font-weight: bold; font-size: 16px;'>Reset Password</a>
                            </div>
                            
                            <div style='background: #f8f9fa; padding: 15px; border-radius: 8px; margin: 20px 0;'>
                                <p style='margin: 0; font-size: 14px; color: #6c757d;'>
                                    <strong>Important:</strong> This link will expire in 1 hour for security reasons.
                                </p>
                            </div>
                            
                            <p style='color: #6c757d; font-size: 14px;'>
                                If you didn't request this password reset, please ignore this email. Your password will remain unchanged.
                            </p>
                            
                            <hr style='border: none; border-top: 1px solid #e1e5e9; margin: 30px 0;'>
                            
                            <p style='text-align: center; color: #6c757d; font-size: 12px;'>
                                Best regards,<br>
                                <strong>CHANSE CLINIC Team</strong><br>
                                <a href='mailto:alidonalihimself2003@gmail.com' style='color: #2563EB;'>alidonalihimself2003@gmail.com</a>
                            </p>
                        </div>
                    </div>
                </body>
                </html>
                ";
                
                $textContent = "
                Password Reset Request - CHANSE CLINIC
                
                Hello {$user['username']},
                
                You have requested to reset your password for the CHANSE CLINIC admin panel.
                
                Click the link below to reset your password:
                {$resetLink}
                
                This link will expire in 1 hour for security reasons.
                
                If you didn't request this password reset, please ignore this email.
                
                Best regards,
                CHANSE CLINIC Team
                ";
                
                // Use SendGrid to send email
                $result = sendEmailViaSendGrid($to, $subject, $htmlContent, $textContent, $pdo);
                
                if ($result['success']) {
                    $message = "Password reset instructions have been sent to your email address.";
                    $messageType = 'success';
                } else {
                    $message = "Failed to send reset email: " . $result['message'];
                    $messageType = 'error';
                }
            } else {
                // Don't reveal if email exists or not for security
                $message = "If an account with this email exists, password reset instructions have been sent.";
                $messageType = 'success';
            }
        } catch (Exception $e) {
            $message = "An error occurred. Please try again.";
            $messageType = 'error';
            error_log("Forgot password error: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - CHANSE CLINIC</title>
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
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-md card-hover">
        <div class="gradient-bg text-white p-6 rounded-t-xl text-center">
            <div class="w-16 h-16 bg-white bg-opacity-20 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-lock-open text-2xl"></i>
            </div>
            <h1 class="text-2xl font-bold">Forgot Password</h1>
            <p class="text-white text-opacity-90">CHANSE CLINIC System</p>
        </div>
        
        <div class="p-6">
            <?php if ($message): ?>
                <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-100 border border-green-400 text-green-700' : 'bg-red-100 border border-red-400 text-red-700'; ?>">
                    <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mr-2"></i>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-envelope mr-2"></i>Email Address
                    </label>
                    <input type="email" name="email" required 
                           placeholder="Enter your email address"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                
                <button type="submit" 
                        class="w-full bg-gradient-to-r from-blue-600 to-blue-700 text-white py-3 px-4 rounded-lg hover:from-blue-700 hover:to-blue-800 transition duration-300 font-semibold">
                    <i class="fas fa-paper-plane mr-2"></i>Send Reset Link
                </button>
            </form>
            
            <div class="mt-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                <h4 class="font-semibold text-blue-800 mb-2">
                    <i class="fas fa-info-circle mr-2"></i>How it works
                </h4>
                <ul class="text-sm text-blue-700 space-y-1">
                    <li>• Enter your registered email address</li>
                    <li>• Check your email for reset instructions</li>
                    <li>• Click the reset link in the email</li>
                    <li>• Set your new password</li>
                </ul>
            </div>
            
            <div class="mt-4 text-center space-y-2">
                <a href="login.php" class="text-blue-600 hover:text-blue-800 text-sm block">
                    <i class="fas fa-arrow-left mr-1"></i>Back to Login
                </a>
                <a href="reset-password.php" class="text-gray-600 hover:text-gray-800 text-sm block">
                    <i class="fas fa-key mr-1"></i>Direct Password Reset
                </a>
            </div>
        </div>
    </div>
</body>
</html> 