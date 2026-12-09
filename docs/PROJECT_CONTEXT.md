# Project Context: Google Business Profile Manager

## 1. Overview & Business Goals
Google Business Profile Manager is an enterprise-grade web application tailored for multi-location businesses, agencies, and business owners. It provides a single, unified control plane to:
- Connect multiple Google Accounts via OAuth 2.0 with proper scope management.
- Discover, list, filter, and inspect authorized business locations.
- View and update business profile information with field-capability awareness.
- Execute bidirectional data synchronization with configurable schedules (defaulting to hourly) and manual triggers with full error diagnostics.
- Monitor and reply to customer reviews, with template rules and automatic publication limited to 4- and 5-star reviews.
- Compose, media-attach, schedule, and publish business posts across single or multiple locations simultaneously with per-location status tracking.
- Maintain Change History with field-level modifications, original and submitted values, sync tasks, and verified outcomes. Confirmation updates the status and timestamp on the audit entry.

## 2. Core Stakeholder Requirements
1. **Sidebar Navigation:** Exactly 8 main items: `Dashboard`, `Businesses`, `Reviews`, `Posts`, `Notifications`, `Change History`, `Google Accounts`, `Settings`.
2. **Sync Location:** Sync controls belong inside individual business detail pages, not in a top-level sidebar page.
3. **Dashboard Metrics:** 5 mandatory widgets:
   - Total Businesses
   - Connected Google Accounts
   - Last Successful Sync
   - Sync Issues
   - Recent Changes
4. **Review Automation Constraints:**
   - 4-star and 5-star: Eligible for opted-in automatic template replies.
   - 1-star, 2-star, and 3-star: Strictly prohibited from automated reply.
   - New rules default to review-first. Automatic dispatch requires explicit consent and hardcoded eligibility tests.
5. **Scheduled Posts:** Multi-location targeting, text and supported media, background/cron scheduling runner, independent status per target.
6. **Settings:** Implemented last; no premature backend implementation.

## 3. Technology Stack & Local Environment
- **Backend:** PHP 8.2.12, CodeIgniter 4.7.5, Composer 2.10.3 (`backend/`).
- **Frontend:** Ionic with Angular (Standalone components, modern responsive dashboard), Node.js v24.18.0, npm 11.16.0 (`frontend/`).
- **Database:** MySQL / MariaDB (XAMPP localhost:3306, `gmb_management_db`).
- **API Testing:** Postman (`postman/gbp-manager.postman_collection.json`, `local.postman_environment.json`).
- **Figma Reference:** [User Flow Diagram](https://www.figma.com/make/phRG31GMCYnOLRHDvmV2Pn/User-Flow-Diagram-Creation?t=Qr4FZHqg5neYYd3o-1).

## 4. Authentication & Security
- Google OAuth 2.0 (Authorization Code Flow with offline access for refresh tokens).
- Client ID & Client Secret held in server environment (`backend/.env`), never leaked to client or version control.
- Tokens encrypted in the database using CodeIgniter's Encryption library.
- CORS restricted to known local origins (`http://localhost:8100`, `http://localhost:4200`).
