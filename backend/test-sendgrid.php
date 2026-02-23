<?php
/**
 * SendGrid Test Script
 * Tests the SendGrid configuration and sends a test email
 */

// Enable error reporting for testing
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>SendGrid Configuration Test</h1>";

// Include the database configuration
require_once 'config/database.php';

echo "<h2>1. Configuration Check</h2>";
echo "<p><strong>SendGrid API Key:</strong> " . (defined('SENDGRID_API_KEY') ? '✅ Set' : '❌ Not Set') . "</p>";
echo "<p><strong>From Email:</strong> " . (defined('SENDGRID_FROM_EMAIL') ? SENDGRID_FROM_EMAIL : '❌ Not Set') . "</p>";
echo "<p><strong>From Name:</strong> " . (defined('SENDGRID_FROM_NAME') ? SENDGRID_FROM_NAME : '❌ Not Set') . "</p>";
echo "<p><strong>Admin Email:</strong> " . (defined('ADMIN_EMAIL') ? ADMIN_EMAIL : '❌ Not Set') . "</p>";

// Check if SendGrid API key is valid format
if (defined('SENDGRID_API_KEY') && SENDGRID_API_KEY !== 'YOUR_PRODUCTION_SENDGRID_API_KEY') {
    if (strpos(SENDGRID_API_KEY, 'SG.') === 0) {
        echo "<p><strong>API Key Format:</strong> ✅ Valid SendGrid format</p>";
    } else {
        echo "<p><strong>API Key Format:</strong> ❌ Invalid format (should start with 'SG.')</p>";
    }
} else {
    echo "<p><strong>API Key Format:</strong> ❌ Using placeholder value</p>";
}

echo "<h2>2. SendGrid API Test</h2>";

// Test SendGrid API connection
if (defined('SENDGRID_API_KEY') && SENDGRID_API_KEY !== 'YOUR_PRODUCTION_SENDGRID_API_KEY') {
    $url = 'https://api.sendgrid.com/v3/user/profile';
    $headers = [
        'Authorization: Bearer ' . SENDGRID_API_KEY,
        'Content-Type: application/json'
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        echo "<p><strong>API Connection:</strong> ❌ Error: " . htmlspecialchars($error) . "</p>";
    } elseif ($httpCode === 200) {
        $data = json_decode($response, true);
        echo "<p><strong>API Connection:</strong> ✅ Success</p>";
        echo "<p><strong>Account Email:</strong> " . htmlspecialchars($data['email'] ?? 'N/A') . "</p>";
        echo "<p><strong>Account Name:</strong> " . htmlspecialchars($data['first_name'] ?? 'N/A') . " " . htmlspecialchars($data['last_name'] ?? 'N/A') . "</p>";
    } else {
        echo "<p><strong>API Connection:</strong> ❌ HTTP Code: " . $httpCode . "</p>";
        echo "<p><strong>Response:</strong> " . htmlspecialchars($response) . "</p>";
    }
} else {
    echo "<p><strong>API Connection:</strong> ❌ Cannot test - API key not set</p>";
}

echo "<h2>3. Test Email Send</h2>";

// Test sending an email
if (defined('SENDGRID_API_KEY') && SENDGRID_API_KEY !== 'YOUR_PRODUCTION_SENDGRID_API_KEY' && defined('ADMIN_EMAIL')) {
    echo "<form method='post'>";
    echo "<p><label>Send test email to: <input type='email' name='test_email' value='" . htmlspecialchars(ADMIN_EMAIL) . "' required></label></p>";
    echo "<p><input type='submit' name='send_test' value='Send Test Email' style='background: #007cba; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;'></p>";
    echo "</form>";
    
    if (isset($_POST['send_test']) && isset($_POST['test_email'])) {
        $testEmail = filter_var($_POST['test_email'], FILTER_VALIDATE_EMAIL);
        if ($testEmail) {
            echo "<p><strong>Sending test email to:</strong> " . htmlspecialchars($testEmail) . "</p>";
            
            // Prepare email data
            $emailData = [
                'personalizations' => [
                    [
                        'to' => [
                            ['email' => $testEmail]
                        ]
                    ]
                ],
                'from' => [
                    'email' => SENDGRID_FROM_EMAIL,
                    'name' => SENDGRID_FROM_NAME
                ],
                'subject' => 'CHANSE CLINIC - SendGrid Test Email',
                'content' => [
                    [
                        'type' => 'text/html',
                        'value' => '
                        <html>
                        <body>
                            <h2>SendGrid Test Email</h2>
                            <p>This is a test email from your CHANSE CLINIC system.</p>
                            <p><strong>Timestamp:</strong> ' . date('Y-m-d H:i:s') . '</p>
                            <p><strong>From:</strong> ' . SENDGRID_FROM_EMAIL . '</p>
                            <p><strong>System:</strong> CHANSE CLINIC Backend</p>
                            <hr>
                            <p style="color: #666; font-size: 12px;">This is an automated test email. Please ignore if received unexpectedly.</p>
                        </body>
                        </html>'
                    ]
                ]
            ];
            
            // Send email via SendGrid API
            $url = 'https://api.sendgrid.com/v3/mail/send';
            $headers = [
                'Authorization: Bearer ' . SENDGRID_API_KEY,
                'Content-Type: application/json'
            ];
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($emailData));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            
            if ($error) {
                echo "<p style='color: red;'><strong>❌ Send Error:</strong> " . htmlspecialchars($error) . "</p>";
            } elseif ($httpCode === 202) {
                echo "<p style='color: green;'><strong>✅ Email Sent Successfully!</strong></p>";
                echo "<p>The test email has been queued for delivery. Check your inbox (and spam folder).</p>";
            } else {
                echo "<p style='color: red;'><strong>❌ Send Failed:</strong> HTTP Code: " . $httpCode . "</p>";
                echo "<p><strong>Response:</strong> " . htmlspecialchars($response) . "</p>";
            }
        } else {
            echo "<p style='color: red;'><strong>❌ Invalid email address</strong></p>";
        }
    }
} else {
    echo "<p style='color: red;'><strong>❌ Cannot send test email - API key or admin email not properly configured</strong></p>";
}

echo "<h2>4. Configuration Summary</h2>";
echo "<p><strong>Status:</strong> ";
if (defined('SENDGRID_API_KEY') && SENDGRID_API_KEY !== 'YOUR_PRODUCTION_SENDGRID_API_KEY' && 
    defined('SENDGRID_FROM_EMAIL') && defined('ADMIN_EMAIL')) {
    echo "✅ Ready for Production";
} else {
    echo "❌ Needs Configuration";
}
echo "</p>";

echo "<hr>";
echo "<p><a href='admin/login.php' style='background: #007cba; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px;'>Go to Admin Panel</a></p>";
?> 