# Panduan Deployment Production - Gizilens Backend

## Langkah-langkah Setelah Pull dari GitHub di Production

### 1. Set Permissions untuk Storage & Bootstrap Cache
```bash
cd /path/to/gizilens-backend

# Berikan permission untuk Laravel
chmod -R 775 storage bootstrap/cache

# Jika menggunakan user www-data (Apache/Nginx)
sudo chown -R www-data:www-data storage bootstrap/cache

# Atau jika menggunakan user nginx
sudo chown -R nginx:nginx storage bootstrap/cache

# Atau jika menggunakan user spesifik
sudo chown -R your-user:your-group storage bootstrap/cache
```

### 2. Pastikan Struktur Folder Storage Lengkap
```bash
# Buat folder jika belum ada
mkdir -p storage/app/public
mkdir -p storage/framework/cache/data
mkdir -p storage/framework/sessions
mkdir -p storage/framework/testing
mkdir -p storage/framework/views
mkdir -p storage/logs

# Set permission lagi
chmod -R 775 storage
```

### 3. Install/Update Dependencies
```bash
composer install --optimize-autoloader --no-dev
```

### 4. Setup Environment File
```bash
# Copy .env.example jika belum ada .env
cp .env.example .env

# Edit .env untuk production
nano .env
```

**Konfigurasi penting di .env:**
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

LOG_CHANNEL=daily
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=your-db-host
DB_PORT=3306
DB_DATABASE=your-database
DB_USERNAME=your-username
DB_PASSWORD=your-password
```

### 5. Generate Application Key (Jika belum ada)
```bash
php artisan key:generate
```

### 6. Clear & Cache Konfigurasi
```bash
# Clear semua cache
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear

# Cache untuk production (opsional, tapi recommended)
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### 7. Jalankan Migrations (Jika ada perubahan database)
```bash
php artisan migrate --force
```

### 8. Create Symbolic Link untuk Storage
```bash
php artisan storage:link
```

### 9. Test File Log
File `storage/logs/laravel.log` akan otomatis dibuat saat ada log pertama. Untuk test:

```bash
# Test manual
php artisan tinker
# Ketik di tinker:
Log::info('Testing log from production');
exit

# Cek apakah file sudah dibuat
ls -la storage/logs/
cat storage/logs/laravel.log
```

### 10. Monitoring Logs
```bash
# Lihat log real-time
tail -f storage/logs/laravel.log

# Lihat 50 baris terakhir
tail -n 50 storage/logs/laravel.log

# Cari error tertentu
grep "ERROR" storage/logs/laravel.log
```

---

## Troubleshooting

### Problem: Permission Denied pada storage/logs
**Solusi:**
```bash
sudo chmod -R 775 storage
sudo chown -R www-data:www-data storage
```

### Problem: File laravel.log tidak dibuat
**Solusi:**
```bash
# 1. Cek permission folder
ls -la storage/logs/

# 2. Pastikan folder bisa di-write
touch storage/logs/test.txt
rm storage/logs/test.txt

# 3. Cek konfigurasi LOG_CHANNEL di .env
cat .env | grep LOG_

# 4. Force create log file
php artisan tinker
Log::error('Force create log file');
exit
```

### Problem: SELinux blocking (CentOS/RHEL)
```bash
# Disable SELinux temporarily untuk test
sudo setenforce 0

# Atau set context yang benar
sudo chcon -R -t httpd_sys_rw_content_t storage/
sudo chcon -R -t httpd_sys_rw_content_t bootstrap/cache/
```

---

## Automated Deployment Script

Buat file `deploy.sh` untuk otomasi:

```bash
#!/bin/bash

echo "🚀 Starting deployment..."

# Pull latest code
git pull origin main

# Install dependencies
composer install --optimize-autoloader --no-dev

# Clear caches
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear

# Cache for production
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Run migrations
php artisan migrate --force

# Set permissions
chmod -R 775 storage bootstrap/cache

echo "✅ Deployment completed!"
echo "📝 Check logs: tail -f storage/logs/laravel.log"
```

Jalankan dengan:
```bash
chmod +x deploy.sh
./deploy.sh
```

---

## Checklist Deployment ✅

- [ ] Git pull dari repository
- [ ] Set permissions (775) untuk `storage` dan `bootstrap/cache`
- [ ] Set ownership ke web server user (www-data/nginx)
- [ ] Copy dan konfigurasi `.env`
- [ ] Run `composer install --no-dev`
- [ ] Run `php artisan key:generate` (jika baru)
- [ ] Clear semua cache
- [ ] Run migrations jika ada perubahan DB
- [ ] Test file log dibuat dengan benar
- [ ] Restart web server (nginx/apache)
- [ ] Test API endpoints
- [ ] Monitor logs untuk errors

---

## Log Levels

Laravel mendukung beberapa log levels (dari tertinggi ke terendah):

1. **emergency** - System tidak bisa digunakan
2. **alert** - Action harus segera dilakukan
3. **critical** - Kondisi kritis
4. **error** - Error runtime yang tidak memerlukan action immediate
5. **warning** - Warning tapi aplikasi masih berjalan
6. **notice** - Normal tapi significant
7. **info** - Informational messages
8. **debug** - Debug information (jangan gunakan di production)

Di production, set `LOG_LEVEL=error` di `.env` untuk hanya log error ke atas.

---

## Kontak & Support

Jika ada masalah deployment, hubungi tim development atau cek dokumentasi Laravel:
https://laravel.com/docs/11.x/deployment
