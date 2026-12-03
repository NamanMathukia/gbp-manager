# API Inventory

All API endpoints are prefixed with `/api/v1` and return uniform JSON envelopes.

| Endpoint | Method | Purpose | Auth | Status | Postman Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `/api/v1/health` | GET | Health check & DB reachability ping | Public | Active (Phase 0) | Verified (Passed) |
| `/api/v1/dashboard/summary` | GET | Aggregates the 5 mandatory dashboard metrics | App | Active (Phase 5) | Verified (Passed) |
| `/api/v1/accounts` | GET | List connected Google accounts | App | Active (Phase 3) | Verified (Passed) |
| `/api/v1/accounts/oauth-url` | GET | Generate Google OAuth consent URL | App | Active (Phase 3) | Verified (Passed) |
| `/api/v1/accounts/callback` | GET | Handle Google OAuth code exchange | App | Active (Phase 3) | Verified (Passed) |
| `/api/v1/accounts/:id` | DELETE | Disconnect account & revoke token | App | Active (Phase 3) | Verified (Passed) |
| `/api/v1/businesses` | GET | List authorized business profiles | App | Active (Phase 4) | Verified (Passed) |
| `/api/v1/businesses/:id` | GET | Fetch single business detail & capabilities | App | Active (Phase 4) | Verified (Passed) |
| `/api/v1/businesses/:id` | PUT | Update supported business fields | App | Active (Phase 4) | Verified (Passed) |
| `/api/v1/businesses/:id/sync` | POST | Trigger manual sync for business | App | Active (Phase 4) | Verified (Passed) |
| `/api/v1/businesses/:id/sync-status` | GET | Get latest sync run status & errors | App | Active (Phase 4) | Verified (Passed) |
| `/api/v1/reviews` | GET | List reviews with filters (business, rating) | App | Active (Phase 6) | Verified (Passed) |
| `/api/v1/reviews/:id/reply` | POST | Submit manual review reply | App | Active (Phase 6) | Verified (Passed) |
| `/api/v1/reviews/automate-test` | POST | Test AI reply eligibility (4/5★ only) | App | Active (Phase 6) | Verified (Passed) |
| `/api/v1/posts` | GET | List posts & scheduled updates | App | Active (Phase 7) | Verified (Passed) |
| `/api/v1/posts` | POST | Create & schedule multi-location update | App | Active (Phase 7) | Verified (Passed) |
| `/api/v1/posts/:id` | DELETE | Cancel/delete scheduled post | App | Active (Phase 7) | Verified (Passed) |
| `/api/v1/posts/:id/publish-now` | POST | Immediately dispatch post to destinations | App | Active (Phase 7) | Verified (Passed) |
| `/api/v1/change-history` | GET | List audit trail logs with filtering | App | Active (Phase 8) | Verified (Passed) |
| `/api/v1/settings` | GET | Fetch application configuration | App | Active (Phase 9) | Verified (Passed) |
| `/api/v1/settings` | PUT | Update application settings | App | Active (Phase 9) | Verified (Passed) |
