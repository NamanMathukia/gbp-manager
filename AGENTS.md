# AGENTS.md — Persistent Project Directives & Operational Rules

## 1. Project Identity & Purpose
- **Project Name:** Google Business Profile Manager (GBP Manager)
- **Purpose:** Centralized web-based dashboard allowing businesses and agencies to connect Google accounts via OAuth 2.0, manage multiple business locations, update profile information, perform two-way synchronization, manage and reply to reviews (with automatic template replies for 4- and 5-star reviews only), schedule multi-location business updates/posts, and inspect comprehensive audit/change history.

## 2. Mandatory Technology Stack
- **Backend:** PHP 8.2+ using CodeIgniter 4 (`codeigniter4/framework: ^4.7`) in `backend/`.
- **Frontend:** Ionic with Angular in `frontend/`.
- **Database:** MySQL / MariaDB (via XAMPP on Windows, port 3306, database `gmb_management_db`).
- **API Testing:** Postman (`postman/gbp-manager.postman_collection.json` & `postman/local.postman_environment.json`).
- **No Stack Changes:** Never replace CodeIgniter with Laravel, Angular with React, or MySQL with Postgres without explicit user approval.

## 3. Mandatory Sidebar Navigation (Strictly Ordered)
The application shell must contain exactly these 8 primary sidebar navigation items:
1. **Dashboard**
2. **Businesses**
3. **Reviews**
4. **Posts**
5. **Notifications**
6. **Change History**
7. **Google Accounts**
8. **Settings** (UI placeholder only until final phase; no premature backend implementation)

*Note:* No separate Sync sidebar item. Synchronization controls, status, and errors belong directly inside the relevant Business Detail view.

## 4. Key Architectural & Business Rules
1. **Google OAuth 2.0:** Secure authorization code flow. Refresh token rotation/storage. Encrypted at rest. Never expose tokens or secrets to frontend or logs.
2. **Field-Level Capabilities:** Do not assume all Google profile fields are read/write. Verify Google API capabilities before exposing edits.
3. **Review Automation Rule:**
   - Automatic template responses are strictly allowed **ONLY for 4-star and 5-star reviews**.
   - Reviews rated 1, 2, or 3 stars must **NEVER** be automatically replied to under any condition.
   - Rule must be enforced in backend business logic and verified with independent, hardcoded test fixtures.
   - Dry-run / test mode enabled by default; no automatic live customer replies without explicit user approval.
4. **Posts & Scheduling:** Support text and validated media (images/videos where API permits). Independent per-location publication tracking.
5. **Auditability (Change History):** Every sync, profile update, review reply, and post dispatch must log an audit record with previous/new values, timestamps, and status.
6. **CORS & Security:** Backend must enforce strictly configured CORS (e.g. `http://localhost:8100`, `http://localhost:4200`) and never use permissive wildcards with credentials.

## 5. Agent Workflow & Continuity Guidelines
- Always read `AGENTS.md`, `docs/PROJECT_CONTEXT.md`, and `docs/PROGRESS.md` before starting work.
- Keep documentation updated after completing meaningful tasks.
- Verify every feature with automated tests (PHPUnit / Postman / frontend build).
- Do not stop between phases; proceed autonomously through the agreed roadmap.
