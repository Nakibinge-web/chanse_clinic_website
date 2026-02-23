<?php
/**
 * SendGrid Email Configuration for CHANSE CLINIC
 * Alternative to SMTP - more reliable and easier to set up
 */

// Fallback SendGrid Configuration (used if database settings are not available)
if (!defined('SENDGRID_API_KEY')) define('SENDGRID_API_KEY', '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');
if (!defined('SENDGRID_FROM_EMAIL')) define('SENDGRID_FROM_EMAIL', 'chansehospitals@gmail.com');
if (!defined('SENDGRID_FROM_NAME')) define('SENDGRID_FROM_NAME', 'CHANSE CLINIC');

// Clinic Information
if (!defined('CLINIC_NAME')) define('CLINIC_NAME', 'CHANSE PHYSICIAN & CHILDREN\'S CLINIC');
if (!defined('CLINIC_PHONE')) define('CLINIC_PHONE', '+1 (555) 123-4567');
if (!defined('CLINIC_EMAIL')) define('CLINIC_EMAIL', 'chansehospitals@gmail.com');
if (!defined('CLINIC_ADDRESS')) define('CLINIC_ADDRESS', 'Namulanda, Entebbe, Uganda');

/**
 * Get email settings from database
 */
function getEmailSettings($pdo) {
    try {
        $settings = [];
        
        // Get SendGrid settings from database
        $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN (?, ?, ?)");
        $stmt->execute(['sendgrid_api_key', 'from_email', 'from_name']);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($results as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        
        return [
            'api_key' => $settings['sendgrid_api_key'] ?? SENDGRID_API_KEY,
            'from_email' => $settings['from_email'] ?? SENDGRID_FROM_EMAIL,
            'from_name' => $settings['from_name'] ?? SENDGRID_FROM_NAME
        ];
    } catch (Exception $e) {
        error_log("Error getting email settings: " . $e->getMessage());
        // Return fallback values if database fails
        return [
            'api_key' => SENDGRID_API_KEY,
            'from_email' => SENDGRID_FROM_EMAIL,
            'from_name' => SENDGRID_FROM_NAME
        ];
    }
}

/**
 * Send email using SendGrid API with database settings
 */
function sendEmailViaSendGrid($to, $subject, $htmlContent, $textContent = '', $pdo = null) {
    // Get email settings from database if PDO is provided
    if ($pdo) {
        $emailSettings = getEmailSettings($pdo);
        $apiKey = $emailSettings['api_key'];
        $fromEmail = $emailSettings['from_email'];
        $fromName = $emailSettings['from_name'];
    } else {
        // Fallback to constants if no PDO provided
        $apiKey = SENDGRID_API_KEY;
        $fromEmail = SENDGRID_FROM_EMAIL;
        $fromName = SENDGRID_FROM_NAME;
    }
    
    // Validate required settings
    if (empty($apiKey)) {
        return ['success' => false, 'message' => 'SendGrid API key is not configured'];
    }
    
    if (empty($fromEmail)) {
        return ['success' => false, 'message' => 'Sender email is not configured'];
    }
    
    // Create email data
    $data = [
        'personalizations' => [
            [
                'to' => [
                    ['email' => $to]
                ],
                'subject' => $subject
            ]
        ],
        'from' => [
            'email' => $fromEmail,
            'name' => $fromName
        ],
        'subject' => $subject,
        'content' => [],
        'headers' => [
            'X-Priority' => '1',
            'X-MSMail-Priority' => 'High',
            'Importance' => 'high',
            'X-Mailer' => 'CHANSE CLINIC Email System'
        ],
        'mail_settings' => [
            'footer' => [
                'enable' => false
            ],
            'sandbox_mode' => [
                'enable' => false
            ]
        ],
        'tracking_settings' => [
            'click_tracking' => [
                'enable' => true,
                'enable_text' => true
            ],
            'open_tracking' => [
                'enable' => true
            ],
            'subscription_tracking' => [
                'enable' => false
            ]
        ]
    ];
    
    // Add plain text content first (SendGrid requirement)
    if (!empty($textContent)) {
        $data['content'][] = [
            'type' => 'text/plain',
            'value' => $textContent
        ];
    }
    
    // Add HTML content
    $data['content'][] = [
        'type' => 'text/html',
        'value' => $htmlContent
    ];
    
    // Send via cURL with optimized settings
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://api.sendgrid.com/v3/mail/send');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        'User-Agent: CHANSE-CLINIC/1.0'
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 202) {
        return ['success' => true, 'message' => 'Email sent successfully'];
    } else {
        $error = json_decode($response, true);
        return ['success' => false, 'message' => 'SendGrid Error: ' . ($error['errors'][0]['message'] ?? 'Unknown error')];
    }
}

/**
 * Get clinic information array
 */
function getClinicInfo() {
    return [
        'name' => CLINIC_NAME,
        'phone' => CLINIC_PHONE,
        'email' => CLINIC_EMAIL,
        'address' => CLINIC_ADDRESS
    ];
}
?> 