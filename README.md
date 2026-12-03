# ZenFlow — Spa Appointment & Operations Management System

ZenFlow is a web-based spa appointment, workforce scheduling, room tracking, billing, and reporting management system built with **Laravel 12** (PHP 8.2+), **Tailwind CSS / Vite**, **Alpine.js**, and **DomPDF**.

---

## System Requirements & Prerequisites

- **PHP:** `>= 8.2` (with extensions: `bcmath`, `ctype`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql` / `pdo_sqlite`, `tokenizer`, `xml`, `gd` or `imagick`, `zip`)
- **Composer:** `>= 2.x`
- **Node.js & npm:** Node `>= 18.x` and `npm >= 9.x`
- **Database:** MySQL `8.0+` / MariaDB `10.6+` (or SQLite for local/testing)
- **Web Server:** Nginx or Apache (with `mod_rewrite` enabled)

---

## System Deployment Procedure & Process

### 1. Obtain Source Code
Clone or extract the project files to the target server directory (e.g., `/var/www/zenflow` or `C:\xampp\htdocs\zenflow`):
```bash
git clone <repository-url> zenflow
cd zenflow
```

### 2. Install Backend & Frontend Dependencies
Install PHP packages (use `--no-dev --optimize-autoloader` in production) and Node packages:
```bash
composer install --no-dev --optimize-autoloader
npm install
```

### 3. Configure Environment Variables
Copy `.env.example` to `.env` and generate the application encryption key:
```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env` to match the target environment:
```env
APP_NAME="ZenFlow Spa"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

# Database (MySQL example)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=zenflow_spa
DB_USERNAME=your_db_user
DB_PASSWORD=your_db_password

# Session & Security
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true   # Set to false only for local HTTP (non-HTTPS)

# Optional: AI Sales Insights
GEMINI_API_KEY=your_gemini_api_key
GEMINI_MODEL=gemini-3.1-flash-lite
```

### 4. Run Database Migrations & Seeders
Create the database schema and seed initial data (roles, landing settings, services/packages):
```bash
php artisan migrate --force
php artisan db:seed --force
```
> **Note:** For local demonstration/testing with sample accounts and bookings, you may also run:
> ```bash
> php artisan db:seed --class=ZenFlowLocalTestingSeeder
> ```

### 5. Create Storage Symlink & Set Permissions
Link `public/storage` to `storage/app/public` so uploaded images and assets are accessible:
```bash
php artisan storage:link
```
On Linux servers, ensure the web server user (e.g., `www-data`) owns or can write to `storage/` and `bootstrap/cache/`:
```bash
chmod -R 775 storage bootstrap/cache
```

### 6. Build Frontend Assets
Compile Tailwind CSS and JavaScript bundles via Vite:
```bash
npm run build
```

### 7. Optimize & Cache for Production
Cache configuration, routes, events, and Blade views:
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
> Whenever `.env` or routes are updated, clear caches with `php artisan optimize:clear` and re-run the cache commands above.

### 8. Configure Web Server & Background Services
- **Document Root:** Point Nginx or Apache's document root to the project's `public/` directory (never the project root).
- **HTTPS / SSL:** Enable SSL/TLS (e.g., Let's Encrypt / Certbot) so `SESSION_SECURE_COOKIE=true` and encrypted medical notes/auth cookies are protected in transit.
- **Scheduler (Cron):** Add the Laravel scheduler cron entry to run every minute:
  ```cron
  * * * * * cd /path/to/zenflow && php artisan schedule:run >> /dev/null 2>&1
  ```
- **Queue Worker (if using async jobs):**
  ```bash
  php artisan queue:work --tries=3 --timeout=90
  ```

### 9. Post-Deployment Verification & Backups
1. **Run Automated Tests** (in staging/pre-production):
   ```bash
   php artisan test
   ```
2. **Verify Core Flows:**
   - Public landing page, terms/privacy pages, and booking wizard (`/book`)
   - Role-based logins (Admin, Receptionist, Staff/Therapist, Customer)
   - PDF Preview/Download & Excel/CSV exports (Appointments, Sales, Business Intelligence, Attendance, Rooms, Service Popularity, Staff Utilization, Commissions, Weekly Schedule, Invoices)
   - Admin **Database Backup & Restore** (`/admin/database-backup`) — create a baseline backup immediately after deployment and verify restore on staging.

---

## Local Development Quick Start

For local development or capstone defense demonstration:
```bash
composer run setup
php artisan serve
```
Or run all local dev services concurrently (Laravel server, queue listener, logs, and Vite HMR):
```bash
composer run dev
```
