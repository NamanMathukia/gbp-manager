# Project Progress Tracker

## Status Summary
- **Current Phase:** Phase 9 — Settings, Final Polish & Acceptance — COMPLETE
- **Overall Completion:** **100%**
- **Last Updated:** 2026-10-20
- **Automated Test Suite:** 32 Tests, 174 Assertions passing (100% PHPUnit pass rate)
- **Frontend Build:** Clean Angular production build (0 errors, 0 warnings)

---

## Phase Breakdown

### Phase 0: Baseline & Environment Setup
- [x] CodeIgniter 4 backend initialized under `backend/`
- [x] Database configuration connected to `gmb_management_db`
- [x] `GET /api/v1/health` endpoint implemented with live DB check
- [x] Unit test (`HealthTest.php`) and Feature test (`HealthEndpointTest.php`) passing
- [x] Postman collection and local environment configured
- [x] Baseline audit completed and verified

### Phase 1: Frontend Foundation & Shell
- [x] Initialize Ionic + Angular standalone components application in `frontend/`
- [x] Configure modern responsive theme, layout shell, and header
- [x] Implement the exact 6 required sidebar items:
  1. Dashboard
  2. Businesses
  3. Reviews
  4. Change History
  5. Google Accounts
  6. Settings
- [x] Build Dashboard view with the 5 required metric cards (Total Businesses, Connected Accounts, Last Sync, Sync Issues, Recent Changes)
- [x] Implement central `ApiService` in Angular with full endpoints
- [x] Configure CodeIgniter CORS (`Cors.php` & `Filters.php`) for `http://localhost:8100` and `http://localhost:4200`
- [x] Verify end-to-end communication with `/api/v1/health`
- [x] Verify clean frontend build (`npm run build`)

### Phase 2: Database Schema & Migrations
- [x] Design normalized schema for accounts, businesses, reviews, posts, post_destinations, change_history
- [x] Implement CodeIgniter migrations (`CreateGbpInitialSchema.php`)
- [x] Execute migrations (`php spark migrate`) and verify tables in MySQL
- [x] Create backend models and validation rules (`GoogleAccountModel`, `BusinessModel`, `ReviewModel`, `PostModel`, `PostDestinationModel`, `ChangeHistoryModel`)
- [x] Add seeders for local development / test fixtures (`InitialDevelopmentSeeder.php`)
- [x] Automated unit test for 4/5-star review AI eligibility guardrail passing (6 tests, 8 assertions)

### Phase 3: Google Accounts & OAuth 2.0 Flow
- [x] Install `google/apiclient` via Composer
- [x] Implement `GoogleAuthService` with OAuth 2.0 authorization code flow, offline refresh token support, and token encryption at rest
- [x] Implement `Accounts` API controller (`GET /api/v1/accounts`, `GET /api/v1/accounts/oauth-url`, `GET /api/v1/accounts/callback`, `DELETE /api/v1/accounts/:id`)
- [x] Audit logging in `change_history` for account connect/reconnect/disconnect events
- [x] Feature tests (`AccountsEndpointTest.php`) verifying contract and token safety (3 tests, 16 assertions)
- [x] Postman collection updated with Phase 3 test cases
- [x] Frontend Google Accounts view with connection status & actions

### Phase 4: Businesses Management & In-Page Synchronization
- [x] Locations listing & search endpoint (`GET /api/v1/businesses`)
- [x] Single business detail with explicit field capability mapping (`GET /api/v1/businesses/:id`)
- [x] Profile field updates with per-field audit trail recording (`PUT /api/v1/businesses/:id`)
- [x] In-page synchronization endpoint & diagnostics (`POST /api/v1/businesses/:id/sync`, `GET /api/v1/businesses/:id/sync-status`)
- [x] Background/scheduled sync runner CLI command (`php spark gbp:sync`)
- [x] Automated feature tests (`BusinessesEndpointTest.php`) passing (5 tests, 23 assertions)
- [x] Postman collection updated with Phase 4 test cases
- [x] Frontend Businesses view with in-page sync controls and profile editing modal

### Phase 5: Dashboard Live Data Integration
- [x] Backend `/api/v1/dashboard/summary` endpoint
- [x] Connect the 5 metrics to live database aggregations (Total Businesses, Connected Accounts, Last Sync, Sync Issues, Recent Changes)
- [x] Activity feed returning last 5 audit entries with business location names
- [x] Frontend Dashboard connected with reactive refresh, loading, error, and empty states
- [x] Feature tests (`DashboardEndpointTest.php`) passing (1 test, 18 assertions)
- [x] Postman collection updated with Phase 5 requests

### Phase 6: Reviews & Filtered AI Automation Engine
- [x] Backend `GET /api/v1/reviews` with filtering by rating and status
- [x] Manual review reply endpoint `POST /api/v1/reviews/:id/reply` with audit logging
- [x] AI review automation test endpoint `POST /api/v1/reviews/automate-test`
- [x] Mandatory architectural rule enforced: **AI automated replies strictly allowed ONLY for 4 & 5 stars; 1-3 stars hard-rejected**
- [x] Dry-run mode for AI responses
- [x] Feature tests (`ReviewsEndpointTest.php`) passing (5 tests, 45 assertions)
- [x] Postman collection updated with Phase 6 test cases
- [x] Frontend Reviews view with rating filters, manual reply composer, and interactive policy sandbox

### Phase 7: Business Posts & Scheduling Engine
- [x] Posts API endpoints (`GET /api/v1/posts`, `POST /api/v1/posts`, `DELETE /api/v1/posts/:id`, `POST /api/v1/posts/:id/publish-now`)
- [x] Multi-location destination selection and independent status tracking per location
- [x] Media attachments (NONE, PHOTO, VIDEO) and call-to-action buttons
- [x] Background publisher CLI spark command (`php spark gbp:publish-posts`)
- [x] Feature tests (`PostsEndpointTest.php`) passing (4 tests, 17 assertions)
- [x] Postman collection updated with Phase 7 test cases
- [x] Frontend Post Composer & status tracker integrated in Businesses view

### Phase 8: Change History & Audit Trail
- [x] Backend `GET /api/v1/change-history` endpoint with action and status filtering
- [x] Audit interceptor logging across sync, posts, reviews, and profile modifications
- [x] Feature tests (`ChangeHistoryEndpointTest.php`) passing (2 tests, 7 assertions)
- [x] Postman collection updated with Phase 8 test cases
- [x] Frontend Change History view with before/after diff visualization and filter pills

### Phase 9: Settings & Final Polish
- [x] Backend Settings controller (`GET /api/v1/settings`, `PUT /api/v1/settings`)
- [x] Strict rule enforcement: settings reject enabling 1, 2, or 3 star ratings for AI automation
- [x] Feature tests (`SettingsEndpointTest.php`) passing (3 tests, 9 assertions)
- [x] Postman collection updated with Phase 9 test cases
- [x] Frontend Settings view with AI dry-run toggle, sync interval selector, and encryption specifications
- [x] Complete test run: 32 tests, 174 assertions passing (100%)
- [x] Clean Angular production build: 0 errors, 0 warnings

---

## Local Run & Verification Commands
- **Backend Dev Server:**
  ```powershell
  cd c:\dev\gbp-manager\backend
  php spark serve --port 8090
  ```
- **Backend Test Suite:**
  ```powershell
  cd c:\dev\gbp-manager\backend
  php vendor/phpunit/phpunit/phpunit tests/unit/ tests/feature/ --no-coverage
  ```
- **Frontend Dev Server:**
  ```powershell
  cd c:\dev\gbp-manager\frontend
  npm start
  ```
- **Frontend Production Build:**
  ```powershell
  cd c:\dev\gbp-manager\frontend
  npm run build
  ```

## Frontend demo refresh — 2026-12-03

- The local Ionic/Angular demo follows the screenshots in `frontend/to-be` and keeps the six required sidebar destinations. The synchronization reference informs the section inside Business Detail. Reviews and the Settings placeholder use the same theme.
- Run `npm start` from `frontend` and open `http://localhost:8100`. The demo uses in-memory sample data and resets on browser refresh. Profile editing, manual synchronization, review replies and draft previews, account actions, and scheduled post publication are simulated. Change History supports filtering, before/after comparison, and CSV export.
- The demo routes use `DemoWorkspace` without backend calls. The existing API client and previous pages are retained as integration references. Backend integration follows the frontend demo, one endpoint and verification at a time.

## Live workspace first milestone — 2026-12-03

- Google received the Business Profile API application. Its confirmation estimates 7–10 working days for review.
- Google OpenID Connect signs users into a session. The independent Google Accounts flow asks for Business Profile access. The protected dashboard, account list, locations, reviews and history read database rows owned by the signed-in Google subject. Existing unowned rows stay in the database and are outside these workspaces.
- The available import endpoint reads Google accounts and locations, stores profiles, and records each import in the workspace history. It needs Google API approval for end-to-end verification.
- Public API routes for incomplete write operations reject requests until they can perform real authorized Google actions. Verify and enable profile updates, in-page sync, live review import and replies, and posts individually. Settings remains a placeholder.
- Local setup uses the existing Google Web OAuth client. Register `http://localhost:8090/api/v1/auth/google/callback` and `http://localhost:8090/api/v1/accounts/callback` as authorized redirect URIs. Use `app.frontendUrl = 'http://localhost:8100'` in the backend environment, and configure the OAuth client credentials and CodeIgniter encryption key there. Keep the same hostname on frontend and backend for localhost cookie handling.
- The Postman collection has a Live workspace session and import folder. Complete sign-in in the browser and use its localhost session in Postman's cookie jar. Keep session credentials local and use the session request to populate the CSRF token before writes.

- Location import now distinguishes Google API enablement, OAuth permission, zero quota and rate limits when Google supplies the corresponding error details. The import error appears on the affected Google account card.

## Live profile, review and publishing workflows — 2026-12-03

- Run `php spark migrate` before using the live workflows. A second import of any previously imported location records its Google Business Profile account resource, which reviews and posts require.
- Business Detail supports pulling the current Google profile and writing name, website, phone and description. It also shows Google-suggested changes for review. Google determines whether an individual account or profile can accept a particular edit. Change History records the results.
- Import reviews from Business Detail and reply from Reviews. Draft previews use eligible 4- or 5-star ratings only and never dispatch replies. Adding `openai.apiKey` and `openai.reviewModel` in the backend environment enables AI-generated previews. With no model configured, previews use a template. The model receives only the rating.
- Business posts support drafts, scheduled or manual publishing, text and optional photos, plus per-location outcomes. Local drafts and scheduled posts can be cancelled. Published posts must be managed separately. A post whose Google dispatch cannot be confirmed should be checked in Google before rescheduling to avoid duplicates.
- Workspace Settings can opt into scheduled pulls and set their interval. To process schedules on Windows, configure Task Scheduler to run `php spark gbp:sync` and `php spark gbp:publish-posts` regularly with the backend directory as their working directory. Starting the web server alone does not run these commands in the background.
- Postman's Live workflows folder contains the current requests. Run write requests individually against a location explicitly approved for testing. Google Business Profile API approval is still required for the Google end-to-end smoke test.
- Verification completed locally with 37 backend tests (142 assertions). No live Google profile, reply or post was changed during verification.
