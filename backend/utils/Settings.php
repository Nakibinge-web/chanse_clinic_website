<?php
/**
 * Settings Helper
 * Fetches public site settings from the database
 */
class Settings {
    public static $publicKeys = [
        'site_name',
        'site_description',
        'contact_email',
        'phone_number',
        'address',
        'business_hours'
    ];

    public static function getPublicSettings($pdo) {
        $placeholders = implode(',', array_fill(0, count(self::$publicKeys), '?'));
        $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ($placeholders)");
        $stmt->execute(self::$publicKeys);
        $settings = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    }
} 