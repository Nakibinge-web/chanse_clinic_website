<?php
/**
 * Validator Class
 * Handles form validation for contact submissions
 */

class Validator {
    private $errors = [];
    
    /**
     * Validate contact form data
     */
    public function validateContact($data) {
        $this->errors = [];
        
        // Validate first name
        if (empty($data['firstName'])) {
            $this->errors['firstName'] = 'First name is required';
        } elseif (strlen($data['firstName']) < 2) {
            $this->errors['firstName'] = 'First name must be at least 2 characters long';
        } elseif (strlen($data['firstName']) > 50) {
            $this->errors['firstName'] = 'First name cannot exceed 50 characters';
        } elseif (!preg_match('/^[a-zA-Z\s\'-]+$/', $data['firstName'])) {
            $this->errors['firstName'] = 'First name contains invalid characters';
        }
        
        // Validate last name
        if (empty($data['lastName'])) {
            $this->errors['lastName'] = 'Last name is required';
        } elseif (strlen($data['lastName']) < 2) {
            $this->errors['lastName'] = 'Last name must be at least 2 characters long';
        } elseif (strlen($data['lastName']) > 50) {
            $this->errors['lastName'] = 'Last name cannot exceed 50 characters';
        } elseif (!preg_match('/^[a-zA-Z\s\'-]+$/', $data['lastName'])) {
            $this->errors['lastName'] = 'Last name contains invalid characters';
        }
        
        // Validate email
        if (empty($data['email'])) {
            $this->errors['email'] = 'Email address is required';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $this->errors['email'] = 'Please enter a valid email address';
        } elseif (strlen($data['email']) > 100) {
            $this->errors['email'] = 'Email address cannot exceed 100 characters';
        }
        
        // Validate phone
        if (empty($data['phone'])) {
            $this->errors['phone'] = 'Phone number is required';
        } elseif (!$this->isValidPhone($data['phone'])) {
            $this->errors['phone'] = 'Please enter a valid phone number';
        }
        
        // Validate message
        if (empty($data['message'])) {
            $this->errors['message'] = 'Message is required';
        } elseif (strlen($data['message']) < 10) {
            $this->errors['message'] = 'Message must be at least 10 characters long';
        } elseif (strlen($data['message']) > MAX_MESSAGE_LENGTH) {
            $this->errors['message'] = 'Message cannot exceed ' . MAX_MESSAGE_LENGTH . ' characters';
        }
        
        // Check for potential spam indicators
        if ($this->isSpam($data)) {
            $this->errors['spam'] = 'Your message has been flagged as potential spam';
        }
        
        return empty($this->errors);
    }
    
    /**
     * Validate phone number
     */
    public function isValidPhone($phone) {
        // Debug: Log the original phone number
        error_log("Validating phone: " . $phone);
        
        // Remove all non-digit characters except + for international format
        $cleanPhone = preg_replace('/[^0-9+]/', '', $phone);
        error_log("Cleaned phone: " . $cleanPhone);
        
        // Handle international format with +
        if (strpos($cleanPhone, '+') === 0) {
            $cleanPhone = substr($cleanPhone, 1); // Remove + for validation
            error_log("International format, digits after removing +: " . $cleanPhone);
        }
        
        // Check if it's a valid length (7-15 digits)
        $digitCount = strlen($cleanPhone);
        error_log("Final digit count: " . $digitCount);
        
        if ($digitCount < 7 || $digitCount > 15) {
            error_log("Phone validation failed: Invalid length");
            return false;
        }
        
        // Check for common spam patterns
        $spamPatterns = [
            '/^0{3,}/',           // Multiple leading zeros
            '/^1{3,}/',           // Multiple leading ones (but allow 1 at start for US numbers)
            '/^(\d)\1{6,}/',      // Repeated digits (7 or more of same digit)
            '/^000000/',          // All zeros
            '/^111111/'           // All ones
        ];
        
        foreach ($spamPatterns as $pattern) {
            if (preg_match($pattern, $cleanPhone)) {
                error_log("Phone validation failed: Spam pattern detected - " . $pattern);
                return false;
            }
        }
        
        // Check for sequential numbers but only if they're at the very beginning
        // and the number is short (likely spam)
        if (strlen($cleanPhone) <= 10 && preg_match('/^123456/', $cleanPhone)) {
            error_log("Phone validation failed: Sequential pattern at start");
            return false;
        }
        
        error_log("Phone validation passed");
        return true;
    }
    
    /**
     * Validate email address
     */
    public function isValidEmail($email) {
        if (empty($email)) {
            return false;
        }
        
        // Use PHP's built-in email validation
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        
        // Check length
        if (strlen($email) > 100) {
            return false;
        }
        
        // Check for obvious spam patterns (less restrictive for development)
        $spamPatterns = [
            '/^spam@/',           // Obvious spam
            '/^bot@/',            // Bot emails
            '/^noreply@/',        // No reply emails (but allow in development)
        ];
        
        foreach ($spamPatterns as $pattern) {
            if (preg_match($pattern, strtolower($email))) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Check for spam indicators
     */
    private function isSpam($data) {
        $spamIndicators = [
            // High-risk spam keywords
            'viagra', 'cialis', 'casino', 'poker', 'loan', 'debt', 'credit',
            'make money', 'earn money', 'work from home', 'get rich',
            'click here', 'buy now', 'free trial', 'limited time',
            'act now', 'call now', 'urgent', 'immediate',
            // Add medical spam keywords that are NOT legitimate
            'weight loss', 'diet pills', 'male enhancement', 'penis enlargement',
            'breast enlargement', 'hair loss cure', 'wrinkle cream'
        ];
        
        $message = strtolower($data['message']);
        $firstName = strtolower($data['firstName']);
        $lastName = strtolower($data['lastName']);
        
        // Check for spam keywords in message
        foreach ($spamIndicators as $indicator) {
            if (strpos($message, $indicator) !== false) {
                error_log("Spam detected: keyword '$indicator' found in message");
                return true;
            }
        }
        
        // Check for suspicious name patterns - but be more lenient
        // Only flag very obvious spam names (single letters, numbers, etc.)
        if (preg_match('/^[a-z0-9]{1}$/', $firstName) || preg_match('/^[a-z0-9]{1}$/', $lastName)) {
            error_log("Spam detected: single character name");
            return true;
        }
        
        // Check for excessive caps (but allow normal medical terms)
        $capsCount = preg_match_all('/[A-Z]/', $data['message']);
        $totalChars = strlen($data['message']);
        if ($totalChars > 0 && ($capsCount / $totalChars) > 0.8) { // Increased threshold to 80%
            error_log("Spam detected: excessive caps ratio: " . ($capsCount / $totalChars));
            return true;
        }
        
        // Check for excessive links
        $linkCount = preg_match_all('/https?:\/\/[^\s]+/', $data['message']);
        if ($linkCount > 3) { // Increased limit to 3 links
            error_log("Spam detected: too many links: $linkCount");
            return true;
        }
        
        // Check for repeated characters (like your test message)
        // But only if it's excessive and the message is long
        if (strlen($message) > 20) {
            $repeatedChars = preg_match_all('/(.)\1{4,}/', $message); // 5 or more repeated chars
            if ($repeatedChars > 0) {
                error_log("Spam detected: repeated characters pattern");
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Sanitize input data
     */
    public function sanitize($data) {
        $sanitized = [];
        
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                // Remove null bytes
                $value = str_replace(chr(0), '', $value);
                
                // Trim whitespace
                $value = trim($value);
                
                // Convert special characters to HTML entities
                $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                
                // Remove potential script tags
                $value = preg_replace('/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/mi', '', $value);
                
                $sanitized[$key] = $value;
            } else {
                $sanitized[$key] = $value;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Get validation errors
     */
    public function getErrors() {
        return $this->errors;
    }
    
    /**
     * Get first error message
     */
    public function getFirstError() {
        return !empty($this->errors) ? reset($this->errors) : '';
    }
}
?> 