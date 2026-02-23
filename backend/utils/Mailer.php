<?php
/**
 * Mailer Class
 * Handles email sending for contact form notifications
 * Uses SendGrid for reliable email delivery
 */

require_once __DIR__ . '/../config/email-sendgrid.php';
require_once __DIR__ . '/Settings.php';

class Mailer {
    private $pdo;
    private $adminEmail;
    private $clinicName;
    private $siteSettings;
    
    public function __construct($pdo = null) {
        $this->pdo = $pdo;
        
        // Get email settings from database if PDO is provided
        if ($pdo) {
            $emailSettings = getEmailSettings($pdo);
            $this->adminEmail = $emailSettings['from_email'];
            $this->clinicName = $emailSettings['from_name'];
            
            // Get all public site settings
            $this->siteSettings = Settings::getPublicSettings($pdo);
        } else {
            // Fallback to constants if no PDO provided
            $this->adminEmail = SENDGRID_FROM_EMAIL;
            $this->clinicName = SENDGRID_FROM_NAME;
            $this->siteSettings = [];
        }
        
        // Ensure all required settings have fallback values
        $this->siteSettings = array_merge([
            'site_name' => CLINIC_NAME,
            'site_description' => 'Professional healthcare services for families',
            'contact_email' => CLINIC_EMAIL,
            'phone_number' => CLINIC_PHONE,
            'address' => CLINIC_ADDRESS,
            'business_hours' => 'Monday-Friday: 8:00 AM - 6:00 PM, Saturday: 9:00 AM - 2:00 PM'
        ], $this->siteSettings);
    }
    
    /**
     * Send notification email to admin
     */
    public function sendAdminNotification($contactData) {
        $siteName = $this->siteSettings['site_name'] ?? CLINIC_NAME;
        $subject = "New Contact Form Submission - {$siteName}";
        $message = $this->createAdminEmailContent($contactData);
        
        return sendEmailViaSendGrid($this->adminEmail, $subject, $message, strip_tags($message), $this->pdo);
    }
    
    /**
     * Send confirmation email to user
     */
    public function sendUserConfirmation($contactData) {
        $siteName = $this->siteSettings['site_name'] ?? CLINIC_NAME;
        $subject = "Thank you for contacting {$siteName}";
        $message = $this->createUserEmailContent($contactData);
        
        return sendEmailViaSendGrid($contactData['email'], $subject, $message, strip_tags($message), $this->pdo);
    }
    
    /**
     * Send general email (for appointments, etc.)
     */
    public function sendGeneralEmail($toEmail, $subject, $htmlContent, $textContent) {
        return sendEmailViaSendGrid($toEmail, $subject, $htmlContent, $textContent, $this->pdo);
    }
    
    /**
     * Send admin email
     */
    public function sendAdminEmail($subject, $htmlContent, $textContent) {
        return sendEmailViaSendGrid($this->adminEmail, $subject, $htmlContent, $textContent, $this->pdo);
    }
    
    /**
     * Create admin email content
     */
    private function createAdminEmailContent($contactData) {
        $siteName = $this->siteSettings['site_name'] ?? CLINIC_NAME;
        $address = $this->siteSettings['address'] ?? CLINIC_ADDRESS;
        $phoneNumber = $this->siteSettings['phone_number'] ?? CLINIC_PHONE;
        $contactEmail = $this->siteSettings['contact_email'] ?? CLINIC_EMAIL;
        $businessHours = $this->siteSettings['business_hours'] ?? 'Monday-Friday: 8:00 AM - 6:00 PM, Saturday: 9:00 AM - 2:00 PM';
        
        return "
        <div style=\"font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;\">
            <div style=\"background: #2c3e50; color: white; padding: 20px; text-align: center;\">
                <h1 style=\"margin: 0; font-size: 24px;\">{$siteName}</h1>
                <p style=\"margin: 5px 0 0 0; font-size: 14px;\">New Contact Form Submission</p>
            </div>
            
            <div style=\"padding: 20px; background: #f8f9fa;\">
                <h2 style=\"color: #2c3e50; margin-top: 0;\">Contact Details</h2>
                
                <table style=\"width: 100%; border-collapse: collapse;\">
                    <tr>
                        <td style=\"padding: 8px 0; font-weight: bold; color: #2c3e50;\">Name:</td>
                        <td style=\"padding: 8px 0;\">{$contactData['name']}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 8px 0; font-weight: bold; color: #2c3e50;\">Email:</td>
                        <td style=\"padding: 8px 0;\">{$contactData['email']}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 8px 0; font-weight: bold; color: #2c3e50;\">Phone:</td>
                        <td style=\"padding: 8px 0;\">{$contactData['phone']}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 8px 0; font-weight: bold; color: #2c3e50;\">Subject:</td>
                        <td style=\"padding: 8px 0;\">{$contactData['subject']}</td>
                    </tr>
                </table>
                
                <h3 style=\"color: #2c3e50; margin-top: 20px;\">Message</h3>
                <div style=\"background: white; padding: 15px; border-left: 4px solid #3498db; margin: 10px 0;\">
                    " . nl2br(htmlspecialchars($contactData['message'])) . "
                </div>
                
                <p style=\"color: #7f8c8d; font-size: 12px; margin-top: 20px;\">
                    This message was sent from the contact form on {$siteName} website.
                </p>
            </div>
            
            <div style=\"background: #34495e; color: white; padding: 15px; text-align: center; font-size: 12px;\">
                <p style=\"margin: 0;\"><strong>{$siteName}</strong></p>
                <p style=\"margin: 5px 0;\">{$address}</p>
                <p style=\"margin: 5px 0;\">Phone: {$phoneNumber} | Email: {$contactEmail}</p>
                <p style=\"margin: 5px 0;\">Hours: {$businessHours}</p>
            </div>
        </div>";
    }
    
    /**
     * Create user email content
     */
    private function createUserEmailContent($contactData) {
        $siteName = $this->siteSettings['site_name'] ?? CLINIC_NAME;
        $address = $this->siteSettings['address'] ?? CLINIC_ADDRESS;
        $phoneNumber = $this->siteSettings['phone_number'] ?? CLINIC_PHONE;
        $contactEmail = $this->siteSettings['contact_email'] ?? CLINIC_EMAIL;
        $businessHours = $this->siteSettings['business_hours'] ?? 'Monday-Friday: 8:00 AM - 6:00 PM, Saturday: 9:00 AM - 2:00 PM';
        
        return "
        <div style=\"font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;\">
            <div style=\"background: #27ae60; color: white; padding: 20px; text-align: center;\">
                <h1 style=\"margin: 0; font-size: 24px;\">{$siteName}</h1>
                <p style=\"margin: 5px 0 0 0; font-size: 14px;\">Thank You for Contacting Us</p>
            </div>
            
            <div style=\"padding: 20px; background: #f8f9fa;\">
                <h2 style=\"color: #2c3e50; margin-top: 0;\">Dear {$contactData['name']},</h2>
                
                <p style=\"color: #2c3e50; line-height: 1.6;\">
                    Thank you for reaching out to us. We have received your message and will get back to you as soon as possible.
                </p>
                
                <div style=\"background: white; padding: 15px; border-left: 4px solid #27ae60; margin: 20px 0;\">
                    <h3 style=\"color: #2c3e50; margin-top: 0;\">Your Message Summary</h3>
                    <p style=\"color: #2c3e50; margin: 5px 0;\"><strong>Subject:</strong> {$contactData['subject']}</p>
                    <p style=\"color: #2c3e50; margin: 5px 0;\"><strong>Message:</strong></p>
                    <div style=\"background: #f8f9fa; padding: 10px; border-radius: 4px;\">
                        " . nl2br(htmlspecialchars($contactData['message'])) . "
                    </div>
                </div>
                
                <p style=\"color: #2c3e50; line-height: 1.6;\">
                    We typically respond within 24-48 hours during business days. If you have an urgent matter, 
                    please call us directly at <strong>{$phoneNumber}</strong>.
                </p>
                
                <p style=\"color: #2c3e50; line-height: 1.6;\">
                    Best regards,<br>
                    <strong>The {$siteName} Team</strong>
                </p>
            </div>
            
            <div style=\"background: #34495e; color: white; padding: 15px; text-align: center; font-size: 12px;\">
                <p style=\"margin: 0;\"><strong>{$siteName}</strong></p>
                <p style=\"margin: 5px 0;\">{$address}</p>
                <p style=\"margin: 5px 0;\">Phone: {$phoneNumber} | Email: {$contactEmail}</p>
                <p style=\"margin: 5px 0;\">Hours: {$businessHours}</p>
            </div>
        </div>";
    }
}
?>
