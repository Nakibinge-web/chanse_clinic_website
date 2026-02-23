<?php
/**
 * Appointment Model
 * Handles appointment booking, management, and notifications
 */

require_once __DIR__ . '/../utils/Mailer.php';
require_once __DIR__ . '/../utils/Validator.php';
require_once __DIR__ . '/../utils/SpamProtection.php';
require_once __DIR__ . '/../utils/Settings.php';

class Appointment {
    private $db;
    private $mailer;
    private $validator;
    private $spamProtection;
    private $siteSettings;

    public function __construct($pdo = null) {
        if ($pdo) {
            $this->db = $pdo;
        } else {
            require_once __DIR__ . '/../config/database.php';
            try {
                $this->db = new PDO(
                    "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                    DB_USER,
                    DB_PASS,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]
                );
            } catch (PDOException $e) {
                throw new Exception('Database connection failed: ' . $e->getMessage());
            }
        }
        
        $this->mailer = new Mailer($this->db);
        $this->validator = new Validator();
        $this->spamProtection = new SpamProtection($this->db);
        
        // Get site settings
        $this->siteSettings = Settings::getPublicSettings($this->db);
    }

    /**
     * Book a new appointment
     */
    public function bookAppointment($data, $ipAddress = null, $userAgent = null) {
        try {
            // Validate input data
            $validation = $this->validateAppointmentData($data);
            if (!$validation['valid']) {
                return ['success' => false, 'message' => $validation['message']];
            }

            // Check spam protection
            $spamCheck = $this->spamProtection->detectSpam($data);
            if ($spamCheck['is_spam']) {
                error_log("Appointment spam detected: " . implode(', ', $spamCheck['warnings']));
                return ['success' => false, 'message' => 'Invalid request detected.'];
            }

            // Check for duplicate appointments
            $duplicateCheck = $this->checkDuplicateAppointment($data['email'], $data['date'], $data['time']);
            if ($duplicateCheck) {
                return ['success' => false, 'message' => 'You already have an appointment scheduled for this date and time.'];
            }

            // Check availability
            $availabilityCheck = $this->checkAvailability($data['date'], $data['time']);
            if (!$availabilityCheck['available']) {
                return ['success' => false, 'message' => 'This time slot is not available. Please select another time.'];
            }

            // Generate appointment ID
            $appointmentId = $this->generateAppointmentId();

            // Insert appointment
            $stmt = $this->db->prepare("
                INSERT INTO appointments (
                    appointment_id, name, email, phone, preferred_date, preferred_time,
                    service_type, notes, status, ip_address, user_agent, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
            ");

            $stmt->execute([
                $appointmentId,
                $data['name'],
                $data['email'],
                $data['phone'],
                $data['date'],
                $data['time'],
                $data['service_type'] ?? 'General Consultation',
                $data['notes'] ?? '',
                $ipAddress,
                $userAgent
            ]);

            $appointmentId = $this->db->lastInsertId();

            // Send confirmation emails (wrapped in try-catch to prevent HTML output)
            try {
                $this->sendAppointmentConfirmation($data, $appointmentId);
            } catch (Exception $e) {
                error_log("Appointment confirmation email error: " . $e->getMessage());
            }
            
            try {
                $this->sendAdminNotification($data, $appointmentId);
            } catch (Exception $e) {
                error_log("Admin notification email error: " . $e->getMessage());
            }

            // Log the appointment
            $this->logAppointment($appointmentId, 'booked', $data);

            return [
                'success' => true,
                'message' => 'Appointment booked successfully! We will contact you shortly to confirm.',
                'appointment_id' => $appointmentId
            ];

        } catch (Exception $e) {
            error_log("Appointment booking error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to book appointment. Please try again.'];
        }
    }

    /**
     * Validate appointment data
     */
    private function validateAppointmentData($data) {
        $required = ['name', 'email', 'phone', 'date', 'time'];
        
        foreach ($required as $field) {
            if (empty($data[$field])) {
                return ['valid' => false, 'message' => ucfirst($field) . ' is required.'];
            }
        }

        // Validate email
        if (!$this->validator->isValidEmail($data['email'])) {
            return ['valid' => false, 'message' => 'Please enter a valid email address.'];
        }

        // Validate phone
        if (!$this->validator->isValidPhone($data['phone'])) {
            return ['valid' => false, 'message' => 'Please enter a valid phone number.'];
        }

        // Validate date (must be future date)
        $appointmentDate = new DateTime($data['date']);
        $today = new DateTime();
        $today->setTime(0, 0, 0);
        
        if ($appointmentDate < $today) {
            return ['valid' => false, 'message' => 'Appointment date must be in the future.'];
        }

        // Validate time (clinic hours: 8 AM - 6 PM)
        $appointmentTime = new DateTime($data['time']);
        $startTime = new DateTime('08:00');
        $endTime = new DateTime('18:00');
        
        if ($appointmentTime < $startTime || $appointmentTime > $endTime) {
            return ['valid' => false, 'message' => 'Appointment time must be between 8:00 AM and 6:00 PM.'];
        }

        // Validate name length
        if (strlen($data['name']) < 2 || strlen($data['name']) > 100) {
            return ['valid' => false, 'message' => 'Name must be between 2 and 100 characters.'];
        }

        return ['valid' => true];
    }

    /**
     * Check for duplicate appointments
     */
    private function checkDuplicateAppointment($email, $date, $time) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as count 
            FROM appointments 
            WHERE email = ? AND preferred_date = ? AND preferred_time = ? 
            AND status IN ('pending', 'confirmed')
        ");
        $stmt->execute([$email, $date, $time]);
        $result = $stmt->fetch();
        
        return $result['count'] > 0;
    }

    /**
     * Check appointment availability
     */
    private function checkAvailability($date, $time) {
        // Check if slot is already booked
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as count 
            FROM appointments 
            WHERE preferred_date = ? AND preferred_time = ? 
            AND status IN ('pending', 'confirmed')
        ");
        $stmt->execute([$date, $time]);
        $result = $stmt->fetch();
        
        return ['available' => $result['count'] == 0];
    }

    /**
     * Generate unique appointment ID
     */
    private function generateAppointmentId() {
        return 'APT-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 6));
    }

    /**
     * Send appointment confirmation email to patient
     */
    private function sendAppointmentConfirmation($data, $appointmentId) {
        $subject = "Appointment Confirmation - {$this->siteSettings['site_name']}";
        
        $htmlContent = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: #27ae60; color: white; padding: 20px; text-align: center;'>
                <h1 style='margin: 0; font-size: 24px;'>{$this->siteSettings['site_name']}</h1>
                <p style='margin: 5px 0 0 0; font-size: 14px;'>Appointment Confirmation</p>
            </div>
            
            <div style='padding: 20px; background: #f8f9fa;'>
                <h2 style='color: #2c3e50; margin-top: 0;'>Dear {$data['name']},</h2>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    Thank you for scheduling an appointment with us. We have received your request and will contact you shortly to confirm the details.
                </p>
                
                <div style='background: white; padding: 15px; border-left: 4px solid #27ae60; margin: 20px 0;'>
                    <h3 style='color: #2c3e50; margin-top: 0;'>Appointment Details</h3>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Appointment ID:</strong> {$appointmentId}</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Date:</strong> " . date('l, F j, Y', strtotime($data['date'])) . "</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Time:</strong> " . date('g:i A', strtotime($data['time'])) . "</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Service:</strong> {$data['service_type']}</p>
                    " . (!empty($data['notes']) ? "<p style='color: #2c3e50; margin: 5px 0;'><strong>Notes:</strong> {$data['notes']}</p>" : "") . "
                </div>
                
                <p style='color: #2c3e50; line-height: 1.6;'>
                    Please arrive 10 minutes before your scheduled appointment time. If you need to reschedule or cancel, please contact us at least 24 hours in advance.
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
        
        $textContent = "Appointment Confirmation - {$this->siteSettings['site_name']}

Dear {$data['name']},

Thank you for scheduling an appointment with us. We have received your request and will contact you shortly to confirm the details.

Appointment Details:
- Appointment ID: {$appointmentId}
- Date: " . date('l, F j, Y', strtotime($data['date'])) . "
- Time: " . date('g:i A', strtotime($data['time'])) . "
- Service: {$data['service_type']}
" . (!empty($data['notes']) ? "- Notes: {$data['notes']}\n" : "") . "

Please arrive 10 minutes before your scheduled appointment time. If you need to reschedule or cancel, please contact us at least 24 hours in advance.

Best regards,
The {$this->siteSettings['site_name']} Team

{$this->siteSettings['site_name']}
{$this->siteSettings['address']}
Phone: {$this->siteSettings['phone_number']}
Email: {$this->siteSettings['contact_email']}
Hours: {$this->siteSettings['business_hours']}";

        return $this->mailer->sendGeneralEmail($data['email'], $subject, $htmlContent, $textContent);
    }

    /**
     * Send admin notification email
     */
    private function sendAdminNotification($data, $appointmentId) {
        $subject = "New Appointment Request - {$this->siteSettings['site_name']}";
        
        $htmlContent = "
        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
            <div style='background: #2c3e50; color: white; padding: 20px; text-align: center;'>
                <h1 style='margin: 0; font-size: 24px;'>{$this->siteSettings['site_name']}</h1>
                <p style='margin: 5px 0 0 0; font-size: 14px;'>New Appointment Request</p>
            </div>
            
            <div style='padding: 20px; background: #f8f9fa;'>
                <h2 style='color: #2c3e50; margin-top: 0;'>New Appointment Request</h2>
                
                <div style='background: white; padding: 15px; border-left: 4px solid #3498db; margin: 20px 0;'>
                    <h3 style='color: #2c3e50; margin-top: 0;'>Patient Information</h3>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Name:</strong> {$data['name']}</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Email:</strong> {$data['email']}</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Phone:</strong> {$data['phone']}</p>
                    
                    <h3 style='color: #2c3e50; margin-top: 20px;'>Appointment Details</h3>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Appointment ID:</strong> {$appointmentId}</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Date:</strong> " . date('l, F j, Y', strtotime($data['date'])) . "</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Time:</strong> " . date('g:i A', strtotime($data['time'])) . "</p>
                    <p style='color: #2c3e50; margin: 5px 0;'><strong>Service:</strong> {$data['service_type']}</p>
                    " . (!empty($data['notes']) ? "<p style='color: #2c3e50; margin: 5px 0;'><strong>Notes:</strong> {$data['notes']}</p>" : "") . "
                </div>
                
                <p style='color: #7f8c8d; font-size: 12px; margin-top: 20px;'>
                    This appointment request was submitted through the website.
                </p>
            </div>
            
            <div style='background: #34495e; color: white; padding: 15px; text-align: center; font-size: 12px;'>
                <p style='margin: 0;'><strong>{$this->siteSettings['site_name']}</strong></p>
                <p style='margin: 5px 0;'>{$this->siteSettings['address']}</p>
                <p style='margin: 5px 0;'>Phone: {$this->siteSettings['phone_number']} | Email: {$this->siteSettings['contact_email']}</p>
                <p style='margin: 5px 0;'>Hours: {$this->siteSettings['business_hours']}</p>
            </div>
        </div>";
        
        $textContent = "New Appointment Request - {$this->siteSettings['site_name']}

New Appointment Request

Patient Information:
- Name: {$data['name']}
- Email: {$data['email']}
- Phone: {$data['phone']}

Appointment Details:
- Appointment ID: {$appointmentId}
- Date: " . date('l, F j, Y', strtotime($data['date'])) . "
- Time: " . date('g:i A', strtotime($data['time'])) . "
- Service: {$data['service_type']}
" . (!empty($data['notes']) ? "- Notes: {$data['notes']}\n" : "") . "

This appointment request was submitted through the website.

{$this->siteSettings['site_name']}
{$this->siteSettings['address']}
Phone: {$this->siteSettings['phone_number']}
Email: {$this->siteSettings['contact_email']}
Hours: {$this->siteSettings['business_hours']}";

        return $this->mailer->sendAdminEmail($subject, $htmlContent, $textContent);
    }

    /**
     * Log appointment activity
     */
    private function logAppointment($appointmentId, $action, $data) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO appointment_logs (appointment_id, action, details, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([$appointmentId, $action, json_encode($data)]);
        } catch (Exception $e) {
            error_log("Failed to log appointment activity: " . $e->getMessage());
        }
    }

    /**
     * Get appointment statistics
     */
    public function getStatistics() {
        try {
            $stats = [];
            
            // Total appointments
            $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM appointments");
            $stmt->execute();
            $result = $stmt->fetch();
            $stats['total_appointments'] = $result['count'];
            
            // Today's appointments
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count 
                FROM appointments 
                WHERE DATE(preferred_date) = CURDATE()
            ");
            $stmt->execute();
            $result = $stmt->fetch();
            $stats['today_appointments'] = $result['count'];
            
            // Pending appointments
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count 
                FROM appointments 
                WHERE status = 'pending'
            ");
            $stmt->execute();
            $result = $stmt->fetch();
            $stats['pending_appointments'] = $result['count'];
            
            // Confirmed appointments
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count 
                FROM appointments 
                WHERE status = 'confirmed'
            ");
            $stmt->execute();
            $result = $stmt->fetch();
            $stats['confirmed_appointments'] = $result['count'];
            
            return $stats;
            
        } catch (Exception $e) {
            error_log("Get appointment statistics error: " . $e->getMessage());
            return [
                'total_appointments' => 0,
                'today_appointments' => 0,
                'pending_appointments' => 0,
                'confirmed_appointments' => 0
            ];
        }
    }

    /**
     * Get appointments with pagination
     */
    public function getAppointments($page = 1, $limit = 20, $status = null) {
        try {
            $offset = ($page - 1) * $limit;
            $whereClause = '';
            $params = [];
            
            if ($status) {
                $whereClause = 'WHERE status = ?';
                $params[] = $status;
            }
            
            $stmt = $this->db->prepare("
                SELECT * FROM appointments 
                {$whereClause}
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?
            ");
            
            $params[] = $limit;
            $params[] = $offset;
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Get appointments error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Update appointment status
     */
    public function updateAppointmentStatus($appointmentId, $status, $notes = '') {
        try {
            $stmt = $this->db->prepare("
                UPDATE appointments 
                SET status = ?, notes = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$status, $notes, $appointmentId]);
            
            if ($stmt->rowCount() > 0) {
                // Log the status change
                $this->logAppointment($appointmentId, 'status_updated', [
                    'new_status' => $status,
                    'notes' => $notes
                ]);
                
                return ['success' => true, 'message' => 'Appointment status updated successfully'];
            } else {
                return ['success' => false, 'message' => 'Appointment not found'];
            }
            
        } catch (Exception $e) {
            error_log("Update appointment status error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update appointment status'];
        }
    }
}
?> 