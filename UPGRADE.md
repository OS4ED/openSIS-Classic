# openSIS Upgrade Guide - PHP 8.5

This guide provides instructions for upgrading openSIS to work with PHP 8.5.

## Table of Contents
- [Requirements](#requirements)
- [Before You Begin](#before-you-begin)
- [Ubuntu/Debian Server](#ubuntudebian-server)
- [CentOS/RHEL Server](#centosrhel-server)
- [Windows (XAMPP)](#windows-xampp)
- [Required PHP Extensions](#required-php-extensions)
- [Verify Installation](#verify-installation)
- [Troubleshooting](#troubleshooting)

---

## Requirements

| Component | Minimum Version | Recommended |
|-----------|----------------|-------------|
| PHP | 8.4 | 8.5+ |
| MySQL | 5.7 | 8.0+ |
| MariaDB | 10.3 | 10.6+ |
| Apache | 2.4 | 2.4+ |

---

## Before You Begin

**⚠️ Important: Backup your system before upgrading!**

```bash
# Backup database
mysqldump -u root -p opensis > opensis_backup_$(date +%Y%m%d).sql

# Backup files
tar -czvf opensis_files_backup_$(date +%Y%m%d).tar.gz /var/www/html/opensis
```

---

## Ubuntu/Debian Server

### Step 1: Add PHP Repository

```bash
sudo apt update
sudo apt install -y software-properties-common
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update
```

### Step 2: Install PHP 8.5 and Extensions

```bash
sudo apt install -y php8.5 php8.5-cli php8.5-fpm php8.5-mysql \
    php8.5-curl php8.5-gd php8.5-mbstring php8.5-xml \
    php8.5-zip php8.5-intl php8.5-bcmath php8.5-soap \
    php8.5-readline php8.5-common
```

### Step 3: Install Apache Module

```bash
sudo apt install -y libapache2-mod-php8.5
```

### Step 4: Switch Apache to PHP 8.5

```bash
# Disable old PHP versions
sudo a2dismod php8.3
sudo a2dismod php8.4

# Enable PHP 8.5
sudo a2enmod php8.5

# Restart Apache
sudo systemctl restart apache2
```

### Step 5: Set PHP 8.5 as Default CLI

```bash
sudo update-alternatives --set php /usr/bin/php8.5
sudo update-alternatives --set phar /usr/bin/phar8.5
```

### Step 6: Verify Installation

```bash
php -v
# Should show: PHP 8.5.x
```

### Step 7: (Optional) Remove Old PHP Versions

```bash
sudo apt remove php8.3 php8.3-* -y
sudo apt remove php8.4 php8.4-* -y
sudo apt autoremove -y
```

---

## CentOS/RHEL Server

### Step 1: Add Remi Repository

```bash
# For RHEL 9 / Rocky Linux 9 / AlmaLinux 9
sudo dnf install -y epel-release
sudo dnf install -y https://rpms.remirepo.net/enterprise/remi-release-9.rpm

# For RHEL 8 / Rocky Linux 8 / AlmaLinux 8
sudo dnf install -y epel-release
sudo dnf install -y https://rpms.remirepo.net/enterprise/remi-release-8.rpm
```

### Step 2: Enable PHP 8.5 Module

```bash
sudo dnf module reset php
sudo dnf module enable php:remi-8.5 -y
```

### Step 3: Install PHP 8.5

```bash
sudo dnf install -y php php-cli php-mysqlnd php-curl php-gd \
    php-mbstring php-xml php-zip php-intl php-bcmath php-soap
```

### Step 4: Restart Web Server

```bash
sudo systemctl restart httpd
# or for nginx
sudo systemctl restart php-fpm
sudo systemctl restart nginx
```

### Step 5: Verify Installation

```bash
php -v
```

---

## Windows (XAMPP)

### Option 1: Download Latest XAMPP

1. Download XAMPP with PHP 8.5 from:
   - https://www.apachefriends.org/download.html

2. Install to a new directory (e.g., `C:\xampp85`)

3. Copy your openSIS files to the new `htdocs` folder

4. Import your database backup

### Option 2: Manual PHP Update

1. **Download PHP 8.5** (Thread Safe, VS17 x64):
   - https://windows.php.net/download/

2. **Backup current PHP folder:**
   ```
   Rename C:\xampp\php to C:\xampp\php_old
   ```

3. **Extract new PHP:**
   - Extract downloaded PHP to `C:\xampp\php`

4. **Configure php.ini:**
   - Copy `php.ini-production` to `php.ini`
   - Edit `php.ini` and enable extensions:
   
   ```ini
   extension_dir = "ext"
   
   extension=curl
   extension=fileinfo
   extension=gd
   extension=gettext
   extension=intl
   extension=mbstring
   extension=mysqli
   extension=openssl
   extension=pdo_mysql
   extension=zip
   ```

5. **Restart Apache** from XAMPP Control Panel

6. **Verify:**
   - Open `http://localhost/dashboard/phpinfo.php`
   - Check PHP version shows 8.5.x

---

## Required PHP Extensions

| Extension | Required | Purpose |
|-----------|----------|---------|
| mysqli | ✅ Yes | Database connection |
| curl | ✅ Yes | HTTP requests |
| gd | ✅ Yes | Image processing |
| mbstring | ✅ Yes | Multi-byte string handling |
| xml | ✅ Yes | XML parsing |
| zip | ✅ Yes | File compression |
| intl | ⭐ Recommended | Internationalization |
| bcmath | ⭐ Recommended | Arbitrary precision math |
| fileinfo | ⭐ Recommended | File type detection |
| openssl | ⭐ Recommended | SSL/TLS support |

### Check Extensions

```bash
# Linux
php -m | grep -E "mysqli|curl|gd|mbstring|xml|zip"

# Windows (PowerShell)
php -m | Select-String "mysqli|curl|gd|mbstring|xml|zip"
```

---

## Verify Installation

### Check PHP Version

```bash
php -v
```

Expected output:
```
PHP 8.5.x (cli) (built: ...)
Copyright (c) The PHP Group
...
```

### Test with PHP Info

Create a test file:

```bash
echo "<?php phpinfo(); ?>" > /var/www/html/info.php
```

Visit `http://your-server/info.php` in browser.

**⚠️ Delete this file after testing for security:**

```bash
rm /var/www/html/info.php
```

### Test openSIS

1. Clear browser cache (Ctrl+Shift+Delete)
2. Visit your openSIS URL
3. Login and test key functionality

---

## Troubleshooting

### Common Issues

| Issue | Solution |
|-------|----------|
| "Module not found" | Install missing extension: `sudo apt install php8.5-<module>` |
| Apache won't start | Check config: `sudo apache2ctl configtest` |
| "Permission denied" session errors | Fix permissions: `sudo chmod 1733 /var/lib/php/sessions` |
| File upload errors | Check `upload_max_filesize` in php.ini |
| White screen / 500 error | Check error log: `sudo tail -f /var/log/apache2/error.log` |

### Check Apache Configuration

```bash
sudo apache2ctl configtest
# Should show: Syntax OK
```

### Check PHP Error Log

```bash
# Ubuntu/Debian
sudo tail -100 /var/log/apache2/error.log

# CentOS/RHEL
sudo tail -100 /var/log/httpd/error_log
```

### Fix Session Directory Permissions

```bash
sudo mkdir -p /var/lib/php/sessions
sudo chmod 1733 /var/lib/php/sessions
sudo chown root:root /var/lib/php/sessions
```

### Fix File Permissions

```bash
sudo chown -R www-data:www-data /var/www/html/opensis
sudo find /var/www/html/opensis -type d -exec chmod 755 {} \;
sudo find /var/www/html/opensis -type f -exec chmod 644 {} \;
```

---

## Rollback (If Needed)

If you encounter issues, rollback to previous PHP version:

### Ubuntu/Debian

```bash
sudo a2dismod php8.5
sudo a2enmod php8.4  # or php8.3
sudo systemctl restart apache2
sudo update-alternatives --set php /usr/bin/php8.4
```

### Restore Database Backup

```bash
mysql -u root -p opensis < opensis_backup_YYYYMMDD.sql
```

---

## Support

If you encounter issues:

1. Check the [GitHub Issues](https://github.com/OS4ED/openSIS-Classic/issues)
2. Review the error logs
3. Create a new issue with:
   - PHP version (`php -v`)
   - MySQL version (`mysql --version`)
   - Operating system
   - Error message from logs

---

## Changelog

### PHP 8.5 Compatibility Update

- ✅ Replaced deprecated `ereg()` with `preg_match()`
- ✅ Replaced deprecated `eregi()` with `preg_match()` (case-insensitive)
- ✅ Fixed XSS vulnerability in password reset
- ✅ Improved input sanitization
- ✅ Added null coalescing operators for PHP 8.x compatibility

