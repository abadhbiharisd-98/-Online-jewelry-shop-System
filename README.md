# Online Jewelry Shop System (PHP 8.2 + Render + Aiven Cloud MySQL)

Complete PHP 8.2 + MySQLi Online Jewelry Shop web application configured for **Docker deployment on Render** with **Aiven Cloud MySQL (SSL enforced)** and a **1-Click Visual Database Importer (`db_setup.php`)**.

---

## Live Deployment Links

- **GitHub Repository:** https://github.com/abadhbiharisd-98/-Online-jewelry-shop-System
- **Live App URL (Render):** `https://online-jewelry-shop-system.onrender.com` *(replace with your assigned Render service URL once deployed)*
- **1-Click DB Installer:** `/db_setup.php`
- **Admin Login:** `/admin/login.php`
- **Customer Login:** `/login.php`
- **Health Check Endpoint:** `/admin/ajax.php?action=health`

---

## Default Login Credentials

| Role | Email | Password | Login URL |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@admin.com` | `admin123` | `/admin/login.php` |
| **Sample Customer** | `cblake@sample.com` | *(update via Admin / Signup)* | `/login.php` |

> **Security Note:** Please change the default admin password immediately after logging in to your live deployment.

---

## Aiven Cloud MySQL Environment Variables

Set these environment variables in your Render Web Service (**Environment** tab) or via `render.yaml` Blueprint:

| Variable | Example / Default | Description |
| :--- | :--- | :--- |
| `PORT` | `10000` | Dynamic HTTP port assigned by Render |
| `DB_SERVER` | `<your-service>.aivencloud.com` | Aiven MySQL hostname |
| `DB_PORT` | `26284` | Aiven MySQL custom 5-digit port |
| `DB_USERNAME` | `avnadmin` | Aiven MySQL username |
| `DB_PASSWORD` | `<your-aiven-password>` | Aiven MySQL password |
| `DB_NAME` | `jewelry_db` | Separate Aiven database name for this project (keeps `defaultdb` untouched) |
| `DB_SSL` | `true` | Enforces `MYSQLI_CLIENT_SSL` handshake (`require_secure_transport=ON`) |
| `BASE_URL` | `https://online-jewelry-shop-system.onrender.com` | Public HTTPS application URL |

---

## Key Upgrades Included

1. **PHP 8.x & Empty-DB Resilience (`admin/db_connect.php`, `admin/admin_class.php`):**
   - Class properties initialized safely inside `__construct()`.
   - `mysqli_init()` + `MYSQLI_CLIENT_SSL` configured for Aiven `require_secure_transport=ON`.
   - `mysqli_report(MYSQLI_REPORT_OFF)` + `instanceof mysqli_result` checks prevent fatal crashes when the database is empty.
   - Normalized MySQL 8 strict-mode dates (`database/jewelry_db.sql`).
2. **Render Reverse Proxy & Port 10000 Fixes (`Dockerfile`, `start.sh`, `.htaccess`):**
   - `php:8.2-apache` with `mysqli`, `pdo_mysql`, `gd`, `zip`, `mod_rewrite`, `headers`.
   - `UseCanonicalName Off`, `UseCanonicalPhysicalPort Off`, and `ServerName localhost` prevent internal `:10000` port leaks in redirects.
   - `AllowOverride All` enabled for `.htaccess` port-stripping and direct routing.
3. **1-Click Aiven DB Importer (`db_setup.php`):**
   - Visual health check showing SSL cipher, host, port, MySQL version, and table row counts.
   - Quote-aware SQL parser executes `database/jewelry_db.sql` with `SET FOREIGN_KEY_CHECKS = 0` and verifies the admin user.
4. **Original File Backups:**
   - Every modified file retains its `.original` backup alongside it, and the untouched original archive remains in `jewelry/`.

---

## Step-by-Step Deployment Guide

1. **Create / Use Aiven MySQL Service (Separate Database `jewelry_db`):**
   - If your `defaultdb` is already used by another project, you do **not** need a new Aiven instance.
   - Simply set `DB_NAME=jewelry_db` in Render Environment Variables — either create `jewelry_db` in **Aiven Console → Databases → Create database**, OR let `/db_setup.php` create `jewelry_db` automatically in 1-click!
2. **Deploy on Render:**
   - Create a new **Web Service** (or **Blueprint** using `render.yaml`) connected to `https://github.com/abadhbiharisd-98/-Online-jewelry-shop-System` on branch `main`.
   - Runtime: **Docker** (`Dockerfile`).
   - Add the Aiven Environment Variables listed above.
3. **Import Database (1-Click):**
   - Open `https://<your-render-url>/db_setup.php`.
   - Verify **Aiven MySQL Connected** and **SSL Enabled**.
   - Click **Import Database Now (1-Click)**.
4. **Verify Live App:**
   - Check `/admin/ajax.php?action=health` returns `{"status":"ok","db_connected":true,"tables_count":8,...}`.
   - Sign in at `/admin/login.php` with `admin@admin.com` / `admin123`.
