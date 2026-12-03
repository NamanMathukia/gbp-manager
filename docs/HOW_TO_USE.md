# Google Business Profile Manager — User & Developer Guide

Welcome to the **Google Business Profile Manager (GBP Manager)**. This comprehensive guide details how to run the application locally (backend, frontend, database), how to use every feature, how to execute test suites, and how to connect your real Google Cloud OAuth credentials for live production testing.

---

## 1. System Requirements & Prerequisites

Before running the application locally, ensure you have:
- **Operating System:** Windows 10/11 (or macOS / Linux)
- **PHP:** PHP 8.2 or higher (`php -v`) with `mysqli`, `curl`, `mbstring`, `openssl` enabled.
- **Web Server & Database:** XAMPP (or MySQL / MariaDB server running on `localhost:3306`).
- **Composer:** Composer 2.x (`composer -v`).
- **Node.js & npm:** Node.js v18+ (tested on v24.x) and npm 10+ (`node -v`, `npm -v`).
- **Ionic CLI (Optional):** Global Ionic CLI (`npm install -g @ionic/cli`), or use npm scripts directly.

---

## 2. Step-by-Step Local Setup & Execution

### Step 1: Start MySQL Database
1. Launch **XAMPP Control Panel**.
2. Start the **MySQL** module (default port `3306`).
3. Ensure the database exists:
   - Open phpMyAdmin (`http://localhost/phpmyadmin`) or MySQL CLI:
     ```sql
     CREATE DATABASE IF NOT EXISTS gmb_management_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
     ```
4. Verify database credentials in `backend/.env`:
   ```ini
   database.default.hostname = localhost
   database.default.database = gmb_management_db
   database.default.username = gmb_app
   database.default.password = gmb_secret_pass
   database.default.DBDriver = MySQLi
   database.default.port     = 3306
   ```

### Step 2: Run Database Migrations & Seeds
From the project root:
```powershell
cd c:\dev\gbp-manager\backend
php spark migrate
```
*(Optional: Seed development fixtures including sample accounts, business locations, and 1- to 5-star customer reviews)*:
```powershell
php spark db:seed InitialDevelopmentSeeder
```

### Step 3: Start the CodeIgniter 4 Backend Server
Run the CodeIgniter dev server on port **8090**:
```powershell
cd c:\dev\gbp-manager\backend
php spark serve --port 8090
```
- **Backend API Base URL:** `http://localhost:8090/api/v1`
- **Health Check Ping:** Open `http://localhost:8090/api/v1/health` in your browser. You should see:
  ```json
  {
    "success": true,
    "message": "Service is healthy.",
    "data": { "service": "gbp-manager-api", "status": "ok", "database": { "status": "up" } }
  }
  ```

### Step 4: Start the Ionic / Angular Frontend
In a separate terminal window:
```powershell
cd c:\dev\gbp-manager\frontend
npm install
npm start
```
- **Frontend Dashboard URL:** Open your browser to **`http://localhost:8100`**.
- The frontend will compile and open the modern, responsive GBP Manager dashboard.

---

## 3. How to Run Automated Verification & Test Suites

### 1. PHPUnit Automated Tests (Backend)
The backend test suite covers unit logic and full feature integration across all phases:
```powershell
cd c:\dev\gbp-manager\backend
php vendor/phpunit/phpunit/phpunit tests/unit/ tests/feature/ --no-coverage
```
**Expected Result:**
```text
OK (32 tests, 174 assertions)
```

### 2. Angular Production Build (Frontend)
To verify TypeScript compilation, standalone components, and CSS budgets:
```powershell
cd c:\dev\gbp-manager\frontend
npm run build
```
**Expected Result:**
```text
Application bundle generation complete. [~10 seconds]
Output location: C:\dev\gbp-manager\frontend\www
0 Errors, 0 Warnings
```

### 3. Background CLI Worker Commands
The backend includes CLI Spark commands for background/cron scheduling:
- **Run Business Synchronization:**
  ```powershell
  php spark gbp:sync
  ```
- **Dispatch Scheduled Business Posts:**
  ```powershell
  php spark gbp:publish-posts
  ```

### 4. Postman API Collection
1. Open Postman.
2. Import `postman/gbp-manager.postman_collection.json`.
3. Import environment `postman/local.postman_environment.json` (sets `baseUrl` to `http://localhost:8090`).
4. Select the **"GBP Local"** environment and run the collection. All requests across Phases 0–9 include automated validation tests.

---

## 4. Feature Walkthrough & How to Use Each Module

The application shell strictly contains the **6 mandatory navigation views**:

```
+--------------------------------------------------------------+
| GBP MANAGER | [Connected Accounts] [Sync Status]            |
+-------------------+------------------------------------------+
| 1. Dashboard      | Key Metrics & Recent Activity Feed       |
| 2. Businesses     | Profiles, In-Page Sync & Post Scheduler  |
| 3. Reviews        | Customer Reviews & 4/5-Star AI Engine    |
| 4. Change History | Immutable Audit Trail & Diffs            |
| 5. Google Accounts| OAuth 2.0 Authorization & Scope Status   |
| 6. Settings       | AI Guardrail Rules & Sync Intervals      |
+-------------------+------------------------------------------+
```

### 1. Dashboard
- **5 Mandatory Performance Widgets:**
  1. **Total Businesses:** Number of authorized locations managed.
  2. **Connected Google Accounts:** Active OAuth 2.0 connected accounts.
  3. **Last Successful Sync:** Timestamp of the most recent profile sync.
  4. **Sync Issues:** Count of profiles requiring attention or error resolution.
  5. **Recent Changes:** Total audit logs captured.
- **Backend Health Ping:** Real-time pulse indicator showing API and MySQL database connectivity.
- **Recent Activity Feed:** Live stream of the latest 5 operations (profile edits, sync runs, review replies) joined with business location names.

### 2. Businesses (Profiles, In-Page Sync & Scheduled Posts)
- **Locations Tab:**
  - Displays business cards with address, phone, website, and Google sync status (`synced`, `pending`, `error`).
  - **In-Page Synchronization:** Click **"Sync with Google"** on any card to trigger instant bidirectional sync.
  - **Profile Editor:** Click **"Edit Profile"** to modify editable profile fields (name, phone, website, category, description). Every change is marked pending sync and logged to the audit trail.
- **Scheduled Posts Tab:**
  - **Multi-Location Post Composer:** Select one or multiple target locations with checkboxes.
  - Enter update summary, choose Call-to-Action (`LEARN_MORE`, `BOOK`, `CALL`, `ORDER`, `SIGN_UP`), attach photos/videos, and set a future publication date.
  - **Status Tracker:** View dispatched posts with per-location status badges (`pending`, `published`, `failed`). Click **"Publish Now"** to instantly dispatch.

### 3. Reviews & Filtered AI Automation Engine
- **Customer Reviews List:** Filter reviews by star rating (All, 5★, 4★, 3★, 2★, 1★) or reply status.
- **Manual Reply Composer:** Click **"Write Reply"** to type a response to any customer review.
- **Strict AI Automation Guardrail Policy:**
  - **Architectural Rule:** AI automated responses are strictly allowed **ONLY for 4-star and 5-star reviews**. Reviews rated 1, 2, or 3 stars are **strictly rejected** by backend business logic.
  - **Interactive Sandbox:** Click on star buttons in the sandbox card to test the policy live against the backend.
  - **Dry-Run Simulation:** Click **"Simulate AI Reply (Dry Run)"** on 4/5-star reviews to generate a polite, contextual appreciation message without publishing live.

### 4. Change History (Audit Trail)
- **Immutable Log:** Every account connection, profile field edit, sync execution, and review reply is recorded with timestamps and status.
- **Before/After Visual Diffs:** Clear visual tags displaying `BEFORE: [old value]` -> `AFTER: [new value]`.
- **Filtering:** Filter logs by action type (`Sync Runs`, `Profile Edits`, `Review Replies`, `AI Replies`, `Scheduled Posts`, `Account Events`).

### 5. Google Accounts (OAuth 2.0)
- View connected Google accounts with email, name, avatar, and expiration times.
- **AES-256 Token Encryption:** Access and refresh tokens are encrypted at rest and never exposed in frontend responses.
- Click **"Disconnect"** to revoke OAuth access and clean up local credentials.

### 6. Settings
- **AI Automation Policies:**
  - Toggle **Dry-Run Test Mode** (defaults to ON for safety).
  - Review locked permitted ratings (fixed to 4 & 5 stars).
  - Customize 5-Star and 4-Star AI response templates.
- **Two-Way Synchronization:**
  - Configure automated sync interval (15m, 30m, 1 hour, 2 hours, 6 hours, 24 hours).
- **Security & Scopes Specifications:** Inspect the active encryption cipher (`AES-256-GCM`) and authorized Google scopes.

---

## 5. How to Connect Your Real Google Account (Production OAuth)

When you are ready to test against your **real Google account** and live Google Business Profiles:

### 1. Google Cloud Console Configuration
1. Go to the [Google Cloud Console](https://console.cloud.google.com/).
2. Create a new project (e.g., `GBP-Manager-Live`).
3. In **APIs & Services > Library**, enable:
   - **Google Business Profile API**
   - **My Business Account Management API**
   - **My Business Business Information API**
4. In **APIs & Services > Credentials**:
   - Create an **OAuth 2.0 Client ID** (Application type: *Web application*).
   - Under **Authorized redirect URIs**, add:
     ```text
     http://localhost:8090/api/v1/accounts/callback
     ```
   - Copy your **Client ID** and **Client Secret**.

### 2. Add Credentials to Backend Environment
Open `backend/.env` and update the Google configuration section:
```ini
# Google OAuth 2.0 Credentials
google.clientId     = "YOUR_ACTUAL_CLIENT_ID.apps.googleusercontent.com"
google.clientSecret = "GOCSPX-YOUR_ACTUAL_CLIENT_SECRET"
google.redirectUri  = "http://localhost:8090/api/v1/accounts/callback"
```

### 3. Connect from Dashboard
1. Open the frontend: `http://localhost:8100/google-accounts`.
2. Click **"Connect Account"**.
3. You will be redirected to Google's official authorization screen.
4. Log in with your Google account that owns or manages Google Business Profiles.
5. Grant the requested business management permissions.
6. Google redirects back to `http://localhost:8090/api/v1/accounts/callback`, which exchanges the authorization code for encrypted tokens and saves your connected account.
7. Return to **Businesses** to manage your real locations and trigger synchronization!

---

## 6. Common Troubleshooting & FAQs

### Q1: `No connection could be made because the target machine actively refused it`
- **Cause:** MySQL server is stopped.
- **Fix:** Open XAMPP Control Panel and start the MySQL module. Verify port 3306 is listening.

### Q2: Port 8090 or 8100 is already in use
- **Check listening ports on Windows:**
  ```powershell
  netstat -ano | findstr 8090
  netstat -ano | findstr 8100
  ```
- If a process is hung, terminate it with:
  ```powershell
  taskkill /PID <PID_NUMBER> /F
  ```

### Q3: CORS error in browser console (`Access-Control-Allow-Origin`)
- **Fix:** CodeIgniter CORS is preconfigured in `backend/app/Config/Cors.php` to allow `http://localhost:8100`, `http://localhost:4200`, and `http://localhost:8080` with credentials enabled. Ensure you are accessing the frontend via `http://localhost:8100`.

---

*Google Business Profile Manager is complete, tested, and ready for localhost verification and future deployment.*
