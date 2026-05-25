# Compliance Tracker — Deployment Guide (Hostinger)

## Overview
- **Frontend**: React.js (build and deploy to `public_html/`)
- **Backend**: PHP (deploy to `public_html/api/`)
- **Database**: MySQL (create via Hostinger hPanel)

---

## 1. MySQL Database Setup (Hostinger hPanel)

### Step 1 — Create the database
1. Log in to Hostinger hPanel
2. Go to **Hosting → Manage → Databases → MySQL Databases**
3. Database: `u882573761_compliance` ✅ already created
4. User: `u882573761_c_manager` ✅ already created
5. Ensure user has **all privileges** on the database

### Step 2 — Import the schema
1. Open **phpMyAdmin** from hPanel
2. Select `compliance_tracker`
3. Click the **SQL** tab
4. Paste the full contents of `database/schema.sql`
5. Click **Go**

> Default admin login after import:
> - Email: `admin@company.com`
> - Password: `Admin@123`
> **Change this immediately after first login!**
> Generate new hash:
> ```bash
> php -r "echo password_hash('YourNewPassword', PASSWORD_BCRYPT);"
> ```
> Then update via phpMyAdmin:
> ```sql
> UPDATE admins SET password = 'new_hash_here' WHERE email = 'admin@company.com';
> ```

---

## 2. Backend Deployment (PHP)

### Folder structure in `public_html/`
```
public_html/
├── api/                  ← PHP backend (rename 'backend' folder to 'api')
│   ├── config/
│   ├── helpers/
│   ├── api/
│   │   ├── auth/
│   │   ├── employees/
│   │   ├── documents/
│   │   ├── alerts/
│   │   ├── audit/
│   │   └── dashboard/
│   ├── uploads/          ← writable directory
│   └── .htaccess
└── index.html            ← React build output
```

### Step 1 — Update database credentials
Edit `backend/config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'u123456_compliance_tracker');  // Hostinger format
define('DB_USER', 'u123456_admin');               // your DB user
define('DB_PASS', 'YourStrongPassword');
```

### Step 2 — Update CORS origin
Edit `backend/config/config.php`:
```php
define('CORS_ORIGIN', 'https://yourdomain.com');
```

### Step 3 — Upload via FTP / File Manager
1. Connect with an FTP client (FileZilla) or use Hostinger's File Manager
2. Upload the entire `backend/` folder to `public_html/api/`
3. Set **permissions**:
   ```
   public_html/api/uploads/ → 755  (writable by PHP)
   public_html/api/config/  → 644  (not web-accessible)
   ```

### Step 4 — Verify .htaccess
Hostinger uses Apache. The `.htaccess` in `backend/` should already handle:
- Blocking directory listing
- Allowing CORS headers

---

## 3. Frontend Build & Deployment

### Step 1 — Set environment variable
`frontend/.env.production` is already configured:
```
REACT_APP_API_URL=https://compliance.kurukshetraanalytics.com/api
```
This means the PHP backend must be deployed at: `public_html/api/`

### Step 2 — Build the React app
```bash
cd frontend
npm install
npm run build
```
This creates `frontend/build/` with static files.

### Step 3 — Upload to public_html
Upload **all contents** of `frontend/build/` directly to `public_html/`:
```
public_html/
├── index.html         ← React entry point
├── static/
│   ├── css/
│   └── js/
└── ...
```

### Step 4 — Add React Router support (.htaccess)
Create `public_html/.htaccess` to handle React Router (SPA routing):
```apache
Options -MultiViews
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.html [QSA,L]
```

---

## 4. Folder Structure Reference

```
e:\Compliance tracker\
├── database/
│   └── schema.sql                    ← Run this in phpMyAdmin
├── backend/                          ← Upload as public_html/api/
│   ├── config/
│   │   ├── database.php              ← Update DB credentials here
│   │   └── config.php                ← Update CORS origin here
│   ├── helpers/
│   │   ├── auth_helper.php
│   │   └── response_helper.php
│   ├── api/
│   │   ├── auth/login.php
│   │   ├── auth/logout.php
│   │   ├── employees/create.php
│   │   ├── employees/list.php
│   │   ├── employees/get.php
│   │   ├── employees/update.php
│   │   ├── documents/upload.php
│   │   ├── documents/list.php
│   │   ├── documents/download.php
│   │   ├── alerts/list.php
│   │   ├── audit/list.php
│   │   └── dashboard/stats.php
│   ├── uploads/                      ← Ensure chmod 755
│   └── .htaccess
└── frontend/                         ← Run npm build; upload /build contents
    ├── public/
    ├── src/
    ├── package.json
    └── .env.example
```

---

## 5. API Endpoint Reference

| Method | Endpoint                      | Description                |
|--------|-------------------------------|----------------------------|
| POST   | /api/auth/login.php           | Admin login                |
| POST   | /api/auth/logout.php          | Admin logout               |
| GET    | /api/employees/list.php       | List employees (paginated) |
| POST   | /api/employees/create.php     | Create employee            |
| GET    | /api/employees/get.php?id=    | Get single employee        |
| POST   | /api/employees/update.php     | Update employee            |
| GET    | /api/documents/list.php       | List employee documents    |
| POST   | /api/documents/upload.php     | Upload document            |
| GET    | /api/documents/download.php   | Download file              |
| GET    | /api/alerts/list.php          | Get all alerts             |
| GET    | /api/audit/list.php           | Audit readiness report     |
| GET    | /api/dashboard/stats.php      | Dashboard statistics       |

All endpoints except login require: `Authorization: Bearer <token>` header.

---

## 6. Local Development Setup

### Backend (XAMPP)
1. Copy `backend/` to `C:\xampp\htdocs\compliance-tracker\backend\`
2. Set `DB_HOST=localhost` in `config/database.php`
3. Update your MySQL credentials
4. Backend URL: `http://localhost/compliance-tracker/backend/api`

### Frontend
```bash
cd frontend
cp .env.example .env.local
# Edit .env.local → REACT_APP_API_URL=http://localhost/compliance-tracker/backend/api
npm install
npm start
```
App runs at: `http://localhost:3000`

---

## 7. Security Checklist (Before Going Live)

- [ ] Change the default admin password
- [ ] Set CORS_ORIGIN to your exact domain (not `*`)
- [ ] Ensure `public_html/api/config/` files are not web-accessible
- [ ] Ensure `public_html/api/uploads/` has no direct listing
- [ ] Use HTTPS on Hostinger (free SSL in hPanel)
- [ ] Review PHP error reporting (disable `display_errors` in production)
- [ ] Ensure `upload_max_filesize` and `post_max_size` are set in php.ini or .htaccess

---

## 8. Default Login Credentials

| Field    | Value               |
|----------|---------------------|
| Email    | admin@company.com   |
| Password | Admin@123           |

**Change immediately after first login via phpMyAdmin!**
