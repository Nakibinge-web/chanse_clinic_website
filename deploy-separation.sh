#!/bin/bash

# CHANSE CLINIC - Frontend/Backend Separation Deployment Script
# This script helps automate the deployment process

set -e  # Exit on any error

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Configuration
FRONTEND_DOMAIN="chanseclinic.com"
BACKEND_DOMAIN="your-clinic-server.com"
CLINIC_NAME="CHANSE PHYSICIAN & CHILDREN'S CLINIC"

echo -e "${BLUE}🏥 CHANSE CLINIC - Frontend/Backend Separation Setup${NC}"
echo "=================================================="
echo ""

# Function to print colored output
print_status() {
    echo -e "${GREEN}✓ $1${NC}"
}

print_warning() {
    echo -e "${YELLOW}⚠ $1${NC}"
}

print_error() {
    echo -e "${RED}✗ $1${NC}"
}

print_info() {
    echo -e "${BLUE}ℹ $1${NC}"
}

# Check if running as root
if [[ $EUID -eq 0 ]]; then
   print_error "This script should not be run as root"
   exit 1
fi

# Step 1: Environment Check
echo -e "${BLUE}Step 1: Environment Check${NC}"
echo "------------------------"

# Check if required files exist
required_files=(
    "backend/config/environment.php"
    "backend/config/database.production.php"
    "backend/middleware/CORS.php"
    "frontend-config.js"
    "FRONTEND_BACKEND_SEPARATION_GUIDE.md"
)

for file in "${required_files[@]}"; do
    if [[ -f "$file" ]]; then
        print_status "Found: $file"
    else
        print_error "Missing: $file"
        exit 1
    fi
done

# Check PHP version
if command -v php &> /dev/null; then
    PHP_VERSION=$(php -r "echo PHP_VERSION;")
    print_status "PHP version: $PHP_VERSION"
    
    # Check if PHP version is sufficient
    if php -r "exit(version_compare(PHP_VERSION, '7.4.0', '<') ? 1 : 0);"; then
        print_status "PHP version is sufficient (>= 7.4)"
    else
        print_warning "PHP version should be 7.4 or higher"
    fi
else
    print_warning "PHP not found in PATH"
fi

# Check MySQL
if command -v mysql &> /dev/null; then
    print_status "MySQL client found"
else
    print_warning "MySQL client not found in PATH"
fi

echo ""

# Step 2: Configuration Updates
echo -e "${BLUE}Step 2: Configuration Updates${NC}"
echo "------------------------------"

# Update environment.php
if [[ -f "backend/config/environment.php" ]]; then
    print_info "Updating environment.php with your domains..."
    
    # Create backup
    cp backend/config/environment.php backend/config/environment.php.backup
    
    # Update domains (you'll need to manually edit these)
    print_warning "Please manually update these values in backend/config/environment.php:"
    echo "  - FRONTEND_URL: https://$FRONTEND_DOMAIN/"
    echo "  - BACKEND_URL: https://$BACKEND_DOMAIN/backend/"
    echo "  - ALLOWED_ORIGINS: ['https://$FRONTEND_DOMAIN', 'https://www.$FRONTEND_DOMAIN']"
fi

# Update database.production.php
if [[ -f "backend/config/database.production.php" ]]; then
    print_info "Updating database.production.php..."
    
    # Create backup
    cp backend/config/database.production.php backend/config/database.production.php.backup
    
    print_warning "Please manually update these values in backend/config/database.production.php:"
    echo "  - PROD_DB_HOST: localhost"
    echo "  - PROD_DB_NAME: chanse_clinic_prod"
    echo "  - PROD_DB_USER: chanse_clinic_user"
    echo "  - PROD_DB_PASS: YOUR_STRONG_PASSWORD_HERE"
    echo "  - PROD_CSRF_SECRET: YOUR_PRODUCTION_CSRF_SECRET_HERE"
    echo "  - PROD_SESSION_SECRET: YOUR_PRODUCTION_SESSION_SECRET_HERE"
    echo "  - PROD_SENDGRID_API_KEY: YOUR_PRODUCTION_SENDGRID_API_KEY"
fi

# Update frontend-config.js
if [[ -f "frontend-config.js" ]]; then
    print_info "Updating frontend-config.js..."
    
    # Create backup
    cp frontend-config.js frontend-config.js.backup
    
    print_warning "Please manually update these values in frontend-config.js:"
    echo "  - BACKEND_URL.production: https://$BACKEND_DOMAIN/backend/"
    echo "  - BACKEND_URL.clinic: https://$BACKEND_DOMAIN/backend/"
    echo "  - FRONTEND_URL.production: https://$FRONTEND_DOMAIN/"
    echo "  - FRONTEND_URL.clinic: https://$FRONTEND_DOMAIN/"
    echo "  - CLINIC_INFO.website: https://$FRONTEND_DOMAIN"
fi

echo ""

# Step 3: Database Setup
echo -e "${BLUE}Step 3: Database Setup${NC}"
echo "---------------------"

print_info "Database setup commands for your clinic server:"
echo ""
echo "1. Connect to MySQL as root:"
echo "   mysql -u root -p"
echo ""
echo "2. Create production database:"
echo "   CREATE DATABASE chanse_clinic_prod CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
echo ""
echo "3. Create dedicated user:"
echo "   CREATE USER 'chanse_clinic_user'@'localhost' IDENTIFIED BY 'YOUR_STRONG_PASSWORD';"
echo "   GRANT ALL PRIVILEGES ON chanse_clinic_prod.* TO 'chanse_clinic_user'@'localhost';"
echo "   FLUSH PRIVILEGES;"
echo ""
echo "4. Import database structure:"
echo "   mysql -u chanse_clinic_user -p chanse_clinic_prod < database-setup.sql"
echo ""

# Step 4: File Deployment
echo -e "${BLUE}Step 4: File Deployment${NC}"
echo "------------------------"

print_info "Files to deploy on Hostinger (Frontend):"
echo "  - index.html"
echo "  - about.html"
echo "  - contact.html"
echo "  - services.html"
echo "  - doctors.html"
echo "  - frontend-config.js"
echo "  - img/ folder"
echo ""

print_info "Files to deploy on Clinic Server (Backend):"
echo "  - backend/ folder (entire contents)"
echo "  - database-setup.sql"
echo ""

# Step 5: Security Checklist
echo -e "${BLUE}Step 5: Security Checklist${NC}"
echo "-------------------------"

security_items=(
    "HTTPS enabled on both servers"
    "SSL certificates valid and up-to-date"
    "CORS origins properly configured"
    "Database user has minimal privileges"
    "Strong passwords for all accounts"
    "Firewall rules configured"
    "Rate limiting enabled"
    "CSRF protection active"
    "Input validation implemented"
    "Error logging enabled"
)

for item in "${security_items[@]}"; do
    echo "  ☐ $item"
done

echo ""

# Step 6: Testing
echo -e "${BLUE}Step 6: Testing${NC}"
echo "------------"

print_info "Testing checklist:"
echo "  1. Test frontend at https://$FRONTEND_DOMAIN"
echo "  2. Test backend API endpoints"
echo "  3. Verify CORS headers"
echo "  4. Test contact form submission"
echo "  5. Test appointment booking"
echo "  6. Verify admin panel access"
echo "  7. Check error logs"
echo ""

# Step 7: Final Notes
echo -e "${BLUE}Step 7: Final Notes${NC}"
echo "----------------"

print_warning "IMPORTANT REMINDERS:"
echo "  - Change all placeholder passwords and secrets"
echo "  - Update domain names in configuration files"
echo "  - Test thoroughly before going live"
echo "  - Set up regular database backups"
echo "  - Monitor log files for issues"
echo "  - Keep SSL certificates up-to-date"
echo ""

print_status "Setup script completed!"
echo ""
echo -e "${GREEN}Next steps:${NC}"
echo "1. Update configuration files with your actual values"
echo "2. Set up your clinic server with the backend files"
echo "3. Upload frontend files to Hostinger"
echo "4. Configure your domains and SSL certificates"
echo "5. Test everything thoroughly"
echo "6. Go live!"
echo ""
echo -e "${BLUE}For detailed instructions, see: FRONTEND_BACKEND_SEPARATION_GUIDE.md${NC}"

# Create deployment summary
cat > deployment-summary.txt << EOF
CHANSE CLINIC - Deployment Summary
==================================

Frontend Domain: $FRONTEND_DOMAIN
Backend Domain: $BACKEND_DOMAIN
Clinic Name: $CLINIC_NAME

Files Created/Modified:
- backend/config/environment.php
- backend/config/database.production.php
- backend/middleware/CORS.php
- frontend-config.js
- FRONTEND_BACKEND_SEPARATION_GUIDE.md
- deploy-separation.sh

Backup Files Created:
- backend/config/environment.php.backup
- backend/config/database.production.php.backup
- frontend-config.js.backup

Next Steps:
1. Update configuration files with real values
2. Deploy backend to clinic server
3. Deploy frontend to Hostinger
4. Test thoroughly
5. Go live

Generated: $(date)
EOF

print_status "Deployment summary saved to: deployment-summary.txt"
