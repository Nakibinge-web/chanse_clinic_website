# 🏥 CHANSE CLINIC - XAMPP Setup Guide

## 🚀 Quick Start

### 1. Start XAMPP
1. Open **XAMPP Control Panel**
2. Start **Apache** (click "Start" next to Apache)
3. Start **MySQL** (click "Start" next to MySQL)
4. Both should show green status

### 2. Access Your Website
- **Main Website:** http://localhost/chanse-clinic/
- **Admin Dashboard:** http://localhost/chanse-clinic/backend/admin/dashboard.php
- **Test Admin Access:** http://localhost/chanse-clinic/backend/test-admin-access.php

## 📊 Database Setup

### Option 1: Automatic Setup (Recommended)
1. Go to: http://localhost/chanse-clinic/backend/setup-database-xampp.php
2. This will create all necessary tables automatically

### Option 2: Manual Setup via phpMyAdmin
1. Open: http://localhost/phpmyadmin
2. Create new database: `chanse_clinic`
3. Import: `backend/setup/database.sql`

## 🔐 Admin Access

### Login Credentials
- **Username:** admin
- **Password:** chanse2024

### Admin Dashboard URLs
- **Main Dashboard:** http://localhost/chanse-clinic/backend/admin/dashboard.php
- **Contact Management:** http://localhost/chanse-clinic/backend/admin/index.php
- **Appointment Dashboard:** http://localhost/chanse-clinic/backend/admin/appointment-dashboard.php?admin_key=your_admin_secret_key
- **Newsletter Dashboard:** http://localhost/chanse-clinic/backend/admin/newsletter-dashboard.php?admin_key=your_admin_secret_key
- **Spam Protection:** http://localhost/chanse-clinic/backend/admin/spam-dashboard.php?admin_key=your_admin_secret_key

## 📧 Email Configuration

### Gmail SMTP Setup
1. Edit: `backend/config/database.php`
2. Update SMTP settings:
   ```php
   // Gmail SMTP Settings
   define('SMTP_HOST', 'smtp.gmail.com');
   define('SMTP_PORT', 587);
   define('SMTP_USERNAME', 'your-email@gmail.com');
   define('SMTP_PASSWORD', 'your-app-password');
   define('SMTP_FROM_EMAIL', 'your-email@gmail.com');
   define('SMTP_FROM_NAME', 'CHANSE CLINIC');
   ```

## 🧪 Testing

### Test Forms
1. **Contact Form:** http://localhost/chanse-clinic/contact.html
2. **Appointment Form:** http://localhost/chanse-clinic/index.html
3. **Newsletter Form:** Available on all pages

### Test Backend
1. **Database Connection:** http://localhost/chanse-clinic/backend/test-db.php
2. **Email System:** http://localhost/chanse-clinic/backend/test-email.php
3. **Admin Access:** http://localhost/chanse-clinic/backend/test-admin-access.php

## 📁 Project Structure
```
chanse-clinic/
├── index.html              # Homepage with appointment form
├── about.html              # About page
├── contact.html            # Contact page
├── services.html           # Services page
├── doctors.html            # Doctors page
├── backend/
│   ├── admin/              # Admin dashboards
│   ├── config/             # Database configuration
│   ├── models/             # PHP models
│   ├── routes/             # API endpoints
│   ├── utils/              # Utility classes
│   └── setup/              # Database setup files
└── img/                    # Images and assets
```

## 🔧 Troubleshooting

### Common Issues
1. **404 Errors:** Make sure Apache is running
2. **Database Errors:** Check MySQL is running and database exists
3. **Email Not Working:** Verify SMTP settings in config file
4. **Admin Access Denied:** Use correct admin key parameter

### Port Conflicts
- If Apache won't start, change port in XAMPP Control Panel
- Default ports: Apache (80), MySQL (3306)

## 🎯 Features Available

### ✅ Working Features
- **Contact Form** with spam protection and CSRF tokens
- **Appointment Booking** with email notifications
- **Newsletter Subscription** with email verification
- **Admin Dashboard** for managing all submissions
- **Spam Protection** with honeypot fields and rate limiting
- **Professional Email Templates** with clinic branding

### 🔒 Security Features
- CSRF protection on all forms
- Rate limiting to prevent abuse
- Spam detection with multiple layers
- Input validation and sanitization
- Secure admin access with keys

## 📞 Support
If you encounter any issues:
1. Check XAMPP error logs
2. Verify database connection
3. Test individual components
4. Check browser console for JavaScript errors

---
**🎉 Your CHANSE CLINIC is now running on XAMPP!** 