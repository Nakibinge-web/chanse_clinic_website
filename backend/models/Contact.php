<?php
/**
 * Contact Model
 * Handles contact form data operations
 */

class Contact {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Save contact form submission to database
     */
    public function saveContact($data) {
        try {
            $sql = "INSERT INTO contacts (first_name, last_name, email, phone, message, ip_address, user_agent, created_at) 
                    VALUES (:first_name, :last_name, :email, :phone, :message, :ip_address, :user_agent, NOW())";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':first_name' => $data['firstName'],
                ':last_name' => $data['lastName'],
                ':email' => $data['email'],
                ':phone' => $data['phone'],
                ':message' => $data['message'],
                ':ip_address' => $this->getClientIP(),
                ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
            ]);
            
            return $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log("Error saving contact: " . $e->getMessage());
            throw new Exception("Failed to save contact information");
        }
    }
    
    /**
     * Check rate limiting for contact submissions
     */
    public function checkRateLimit($email, $ip) {
        try {
            $sql = "SELECT COUNT(*) as count FROM contacts 
                    WHERE (email = :email OR ip_address = :ip) 
                    AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)";
            
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':email' => $email,
                ':ip' => $ip
            ]);
            
            $result = $stmt->fetch();
            return $result['count'] < RATE_LIMIT_PER_HOUR;
        } catch (PDOException $e) {
            error_log("Error checking rate limit: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get all contacts for admin panel with search and filtering
     */
    public function getAllContacts($limit = 50, $offset = 0, $search = '', $status = '', $sort = 'created_at', $order = 'DESC') {
        try {
            $whereConditions = [];
            $params = [];
            
            // Search functionality
            if (!empty($search)) {
                $whereConditions[] = "(first_name LIKE :search OR last_name LIKE :search OR email LIKE :search OR message LIKE :search)";
                $params[':search'] = '%' . $search . '%';
            }
            
            // Status filtering
            if ($status === 'read') {
                $whereConditions[] = "is_read = 1";
            } elseif ($status === 'unread') {
                $whereConditions[] = "is_read = 0";
            }
            
            $whereClause = '';
            if (!empty($whereConditions)) {
                $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
            }
            
            // Validate sort field
            $allowedSortFields = ['created_at', 'first_name', 'last_name', 'email', 'is_read'];
            $sort = in_array($sort, $allowedSortFields) ? $sort : 'created_at';
            $order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
            
            $sql = "SELECT * FROM contacts {$whereClause} ORDER BY {$sort} {$order} LIMIT :limit OFFSET :offset";
            $stmt = $this->pdo->prepare($sql);
            
            // Bind search parameters
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Error fetching contacts: " . $e->getMessage());
            throw new Exception("Failed to fetch contacts");
        }
    }
    
    /**
     * Get contact by ID
     */
    public function getContactById($id) {
        try {
            $sql = "SELECT * FROM contacts WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id]);
            
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Error fetching contact: " . $e->getMessage());
            throw new Exception("Failed to fetch contact");
        }
    }
    
    /**
     * Mark contact as read
     */
    public function markAsRead($id) {
        try {
            $sql = "UPDATE contacts SET is_read = 1, read_at = NOW() WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id]);
            
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Error marking contact as read: " . $e->getMessage());
            throw new Exception("Failed to mark contact as read");
        }
    }
    
    /**
     * Mark contact as unread
     */
    public function markAsUnread($id) {
        try {
            $sql = "UPDATE contacts SET is_read = 0, read_at = NULL WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id]);
            
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Error marking contact as unread: " . $e->getMessage());
            throw new Exception("Failed to mark contact as unread");
        }
    }
    
    /**
     * Delete contact
     */
    public function deleteContact($id) {
        try {
            $sql = "DELETE FROM contacts WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':id' => $id]);
            
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Error deleting contact: " . $e->getMessage());
            throw new Exception("Failed to delete contact");
        }
    }
    
    /**
     * Get unread contacts count
     */
    public function getUnreadCount() {
        try {
            $sql = "SELECT COUNT(*) as count FROM contacts WHERE is_read = 0";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            
            $result = $stmt->fetch();
            return $result['count'];
        } catch (PDOException $e) {
            error_log("Error getting unread count: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get total contacts count with search and filtering
     */
    public function getTotalCount($search = '', $status = '') {
        try {
            $whereConditions = [];
            $params = [];
            
            // Search functionality
            if (!empty($search)) {
                $whereConditions[] = "(first_name LIKE :search OR last_name LIKE :search OR email LIKE :search OR message LIKE :search)";
                $params[':search'] = '%' . $search . '%';
            }
            
            // Status filtering
            if ($status === 'read') {
                $whereConditions[] = "is_read = 1";
            } elseif ($status === 'unread') {
                $whereConditions[] = "is_read = 0";
            }
            
            $whereClause = '';
            if (!empty($whereConditions)) {
                $whereClause = 'WHERE ' . implode(' AND ', $whereConditions);
            }
            
            $sql = "SELECT COUNT(*) as count FROM contacts {$whereClause}";
            $stmt = $this->pdo->prepare($sql);
            
            // Bind search parameters
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            
            $stmt->execute();
            $result = $stmt->fetch();
            return $result['count'];
        } catch (PDOException $e) {
            error_log("Error getting total count: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get today's contacts count
     */
    public function getTodayCount() {
        try {
            $sql = "SELECT COUNT(*) as count FROM contacts WHERE DATE(created_at) = CURDATE()";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            
            $result = $stmt->fetch();
            return $result['count'];
        } catch (PDOException $e) {
            error_log("Error getting today's count: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get client IP address
     */
    private function getClientIP() {
        $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}
?> 