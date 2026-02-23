<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/Mailer.php';
require_once __DIR__ . '/../utils/Settings.php';

class Newsletter {
    private $db;
    private $mailer;
    private $siteSettings;

    public function __construct($pdo = null) {
        // Use provided PDO connection or create one from config
        if ($pdo) {
            $this->db = $pdo;
        } else {
            // Create PDO connection from config
            $this->db = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
                ]
            );
        }
        $this->mailer = new Mailer($this->db);
        
        // Get site settings
        $this->siteSettings = Settings::getPublicSettings($this->db);
    }

    /**
     * Subscribe a new email to the newsletter
     */
    public function subscribe($email, $source = 'website', $ipAddress = null, $userAgent = null) {
        try {
            // Validate email
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ['success' => false, 'message' => 'Invalid email address'];
            }

            // Check if already subscribed
            $stmt = $this->db->prepare("SELECT id, status FROM newsletter_subscriptions WHERE email = ?");
            $stmt->execute([$email]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                if ($existing['status'] === 'unsubscribed') {
                    // Reactivate subscription
                    $verificationToken = $this->generateVerificationToken();
                    $stmt = $this->db->prepare("
                        UPDATE newsletter_subscriptions 
                        SET status = 'pending', verification_token = ?, verification_expires = DATE_ADD(NOW(), INTERVAL 24 HOUR),
                        updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$verificationToken, $existing['id']]);
                    
                    // Send verification email
                    $this->sendVerificationEmail($email, $verificationToken);
                    
                    return ['success' => true, 'message' => 'Subscription reactivated! Please check your email to confirm.'];
                } else {
                    return ['success' => false, 'message' => 'This email is already subscribed to our newsletter.'];
                }
            }

            // Create new subscription
            $verificationToken = $this->generateVerificationToken();
            $stmt = $this->db->prepare("
                INSERT INTO newsletter_subscriptions (email, verification_token, verification_expires, source, ip_address, user_agent)
                VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), ?, ?, ?)
            ");
            $stmt->execute([$email, $verificationToken, $source, $ipAddress, $userAgent]);

            // Send verification email
            $this->sendVerificationEmail($email, $verificationToken);

            return ['success' => true, 'message' => 'Thank you for subscribing! Please check your email to confirm your subscription.'];

        } catch (Exception $e) {
            error_log("Newsletter subscription error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred. Please try again.'];
        }
    }

    /**
     * Verify email subscription
     */
    public function verifySubscription($token) {
        try {
            $stmt = $this->db->prepare("
                SELECT id, email, status, verification_expires 
                FROM newsletter_subscriptions 
                WHERE verification_token = ? AND status = 'pending'
            ");
            $stmt->execute([$token]);
            $subscription = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$subscription) {
                return ['success' => false, 'message' => 'Invalid or expired verification link.'];
            }

            if (strtotime($subscription['verification_expires']) < time()) {
                return ['success' => false, 'message' => 'Verification link has expired. Please subscribe again.'];
            }

            // Confirm subscription
            $stmt = $this->db->prepare("
                UPDATE newsletter_subscriptions 
                SET status = 'confirmed', confirmed_at = NOW(), verification_token = NULL, verification_expires = NULL
                WHERE id = ?
            ");
            $stmt->execute([$subscription['id']]);

            // Send welcome email
            $this->sendWelcomeEmail($subscription['email']);

            return ['success' => true, 'message' => 'Email verified successfully! Welcome to our newsletter.'];

        } catch (Exception $e) {
            error_log("Newsletter verification error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred during verification.'];
        }
    }

    /**
     * Unsubscribe from newsletter
     */
    public function unsubscribe($email) {
        try {
            $stmt = $this->db->prepare("
                UPDATE newsletter_subscriptions 
                SET status = 'unsubscribed', unsubscribed_at = NOW() 
                WHERE email = ? AND status IN ('confirmed', 'pending')
            ");
            $stmt->execute([$email]);

            if ($stmt->rowCount() > 0) {
                return ['success' => true, 'message' => 'You have been successfully unsubscribed from our newsletter.'];
            } else {
                return ['success' => false, 'message' => 'Email not found or already unsubscribed.'];
            }

        } catch (Exception $e) {
            error_log("Newsletter unsubscribe error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An error occurred during unsubscription.'];
        }
    }

    /**
     * Get all confirmed subscribers
     */
    public function getConfirmedSubscribers() {
        try {
            $stmt = $this->db->prepare("
                SELECT id, email, created_at, confirmed_at 
                FROM newsletter_subscriptions 
                WHERE status = 'confirmed' 
                ORDER BY confirmed_at DESC
            ");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Get subscribers error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get subscription statistics
     */
    public function getStatistics() {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'unsubscribed' THEN 1 ELSE 0 END) as unsubscribed,
                    SUM(CASE WHEN status = 'bounced' THEN 1 ELSE 0 END) as bounced
                FROM newsletter_subscriptions
            ");
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Get statistics error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Create a new campaign
     */
    public function createCampaign($title, $subject, $content, $scheduledAt = null) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO newsletter_campaigns (title, subject, content, scheduled_at)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$title, $subject, $content, $scheduledAt]);
            
            return ['success' => true, 'campaign_id' => $this->db->lastInsertId()];
        } catch (Exception $e) {
            error_log("Create campaign error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create campaign'];
        }
    }

    /**
     * Send campaign to all confirmed subscribers
     */
    public function sendCampaign($campaignId) {
        try {
            // Get campaign details
            $stmt = $this->db->prepare("SELECT * FROM newsletter_campaigns WHERE id = ?");
            $stmt->execute([$campaignId]);
            $campaign = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$campaign) {
                return ['success' => false, 'message' => 'Campaign not found'];
            }
            
            // Get confirmed subscribers
            $subscribers = $this->getConfirmedSubscribers();
            
            $sentCount = 0;
            $failedCount = 0;
            
            foreach ($subscribers as $subscriber) {
                try {
                    $result = $this->mailer->sendGeneralEmail(
                        $subscriber['email'],
                        $campaign['subject'],
                        $this->processNewsletterContent($campaign['content']),
                        strip_tags($campaign['content'])
                    );
                    
                    if ($result['success']) {
                        $sentCount++;
                    } else {
                        $failedCount++;
                    }
                } catch (Exception $e) {
                    $failedCount++;
                    error_log("Failed to send campaign email to {$subscriber['email']}: " . $e->getMessage());
                }
            }
            
            // Update campaign status
            $stmt = $this->db->prepare("
                UPDATE newsletter_campaigns 
                SET sent_at = NOW(), sent_count = ?, failed_count = ?, status = 'sent'
                WHERE id = ?
            ");
            $stmt->execute([$sentCount, $failedCount, $campaignId]);
            
            return [
                'success' => true,
                'sent_count' => $sentCount,
                'failed_count' => $failedCount
            ];
            
        } catch (Exception $e) {
            error_log("Send campaign error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to send campaign'];
        }
    }

    /**
     * Generate verification token
     */
    private function generateVerificationToken() {
        return bin2hex(random_bytes(32));
    }

    /**
     * Send verification email
     */
    private function sendVerificationEmail($email, $token) {
        $verificationLink = "http://{$_SERVER['HTTP_HOST']}/backend/routes/newsletter.php?action=verify&token=" . $token;
        
        $subject = "Confirm Your Newsletter Subscription - {$this->siteSettings['site_name']}";
        
        $htmlContent = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: #27ae60; color: white; padding: 20px; text-align: center;'>
                <h1 style='margin: 0; font-size: 24px;'>{$this->siteSettings['site_name']}</h1>
                <p style='margin: 5px 0 0 0; font-size: 14px;'>Confirm Your Newsletter Subscription</p>
            </div>
            
            <div style='padding: 20px; background: #f8f9fa;'>
                <h2 style='color: #2c3e50; margin-top: 0;'>Welcome to Our Newsletter!</h2>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    Thank you for subscribing to our newsletter! To complete your subscription, please click the button below to confirm your email address.
                </p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$verificationLink}' style='background: #27ae60; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;'>
                        Confirm Subscription
                    </a>
                </div>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    If the button doesn't work, you can copy and paste this link into your browser:
                </p>
                <p style='color: #3498db; word-break: break-all;'>{$verificationLink}</p>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    This link will expire in 24 hours. If you didn't request this subscription, you can safely ignore this email.
                </p>
            </div>
            
            <div style='background: #34495e; color: white; padding: 15px; text-align: center; font-size: 12px;'>
                <p style='margin: 0;'><strong>{$this->siteSettings['site_name']}</strong></p>
                <p style='margin: 5px 0;'>{$this->siteSettings['address']}</p>
                <p style='margin: 5px 0;'>Phone: {$this->siteSettings['phone_number']} | Email: {$this->siteSettings['contact_email']}</p>
                <p style='margin: 5px 0;'>Hours: {$this->siteSettings['business_hours']}</p>
            </div>
        </div>";
        
        $textContent = "Welcome to Our Newsletter!

Thank you for subscribing to our newsletter! To complete your subscription, please visit this link:

{$verificationLink}

This link will expire in 24 hours. If you didn't request this subscription, you can safely ignore this email.

{$this->siteSettings['site_name']}
{$this->siteSettings['address']}
Phone: {$this->siteSettings['phone_number']}
Email: {$this->siteSettings['contact_email']}
Hours: {$this->siteSettings['business_hours']}";

        return $this->mailer->sendGeneralEmail($email, $subject, $htmlContent, $textContent);
    }

    /**
     * Send welcome email
     */
    private function sendWelcomeEmail($email) {
        $subject = "Welcome to Our Newsletter - {$this->siteSettings['site_name']}";
        
        $htmlContent = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: #27ae60; color: white; padding: 20px; text-align: center;'>
                <h1 style='margin: 0; font-size: 24px;'>{$this->siteSettings['site_name']}</h1>
                <p style='margin: 5px 0 0 0; font-size: 14px;'>Welcome to Our Newsletter!</p>
            </div>
            
            <div style='padding: 20px; background: #f8f9fa;'>
                <h2 style='color: #2c3e50; margin-top: 0;'>Welcome to Our Newsletter Family!</h2>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    Thank you for confirming your subscription to our newsletter! You're now part of our community and will receive regular updates about health tips, clinic news, and important information.
                </p>
                
                <div style='background: white; padding: 15px; border-left: 4px solid #27ae60; margin: 20px 0;'>
                    <h3 style='color: #2c3e50; margin-top: 0;'>What You'll Receive:</h3>
                    <ul style='color: #2c3e50; line-height: 1.6;'>
                        <li>Monthly health tips and wellness advice</li>
                        <li>Clinic updates and new service announcements</li>
                        <li>Seasonal health reminders</li>
                        <li>Special offers and promotions</li>
                    </ul>
                </div>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    We're committed to providing you with valuable, relevant content that helps you and your family stay healthy.
                </p>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    Best regards,<br>
                    <strong>The {$this->siteSettings['site_name']} Team</strong>
                </p>
            </div>
            
            <div style='background: #34495e; color: white; padding: 15px; text-align: center; font-size: 12px;'>
                <p style='margin: 0;'><strong>{$this->siteSettings['site_name']}</strong></p>
                <p style='margin: 5px 0;'>{$this->siteSettings['address']}</p>
                <p style='margin: 5px 0;'>Phone: {$this->siteSettings['phone_number']} | Email: {$this->siteSettings['contact_email']}</p>
                <p style='margin: 5px 0;'>Hours: {$this->siteSettings['business_hours']}</p>
            </div>
        </div>";
        
        $textContent = "Welcome to Our Newsletter Family!

Thank you for confirming your subscription to our newsletter! You're now part of our community and will receive regular updates about health tips, clinic news, and important information.

What You'll Receive:
- Monthly health tips and wellness advice
- Clinic updates and new service announcements
- Seasonal health reminders
- Special offers and promotions

We're committed to providing you with valuable, relevant content that helps you and your family stay healthy.

Best regards,
The {$this->siteSettings['site_name']} Team

{$this->siteSettings['site_name']}
{$this->siteSettings['address']}
Phone: {$this->siteSettings['phone_number']}
Email: {$this->siteSettings['contact_email']}
Hours: {$this->siteSettings['business_hours']}";

        return $this->mailer->sendGeneralEmail($email, $subject, $htmlContent, $textContent);
    }

    /**
     * Process newsletter content with dynamic settings
     */
    private function processNewsletterContent($content) {
        // Replace placeholders with dynamic content
        $content = str_replace('{{SITE_NAME}}', $this->siteSettings['site_name'], $content);
        $content = str_replace('{{SITE_DESCRIPTION}}', $this->siteSettings['site_description'], $content);
        $content = str_replace('{{CONTACT_EMAIL}}', $this->siteSettings['contact_email'], $content);
        $content = str_replace('{{PHONE_NUMBER}}', $this->siteSettings['phone_number'], $content);
        $content = str_replace('{{ADDRESS}}', $this->siteSettings['address'], $content);
        $content = str_replace('{{BUSINESS_HOURS}}', $this->siteSettings['business_hours'], $content);
        
        return $content;
    }
} 