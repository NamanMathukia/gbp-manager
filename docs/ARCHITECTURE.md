# System architecture

GBP Manager runs an Angular 22 and Ionic 9 frontend on port 8100, a CodeIgniter 4.7 API on port 8090, and MySQL or MariaDB for workspace state. The frontend sends JSON requests to the API. The backend holds the OAuth credentials and makes Google API calls.

## Frontend

The application shell provides the six workspace destinations. Angular lazy-loads the login under `pages/auth` and the signed-in workspace under `pages/workspace`. The workspace page keeps a shared layout for the dashboard, businesses, reviews, change history, Google Accounts, and settings. `WorkspaceSession` tracks the signed-in user. `ApiService` provides typed requests, consistent error handling, and session and CSRF headers where required.

## Backend

Explicit routes in `backend/app/Config/Routes.php` map versioned API requests to controllers. Google sign-in establishes an app session. A separate Google authorization grants access to Business Profile locations. Workspace endpoints require that session and scope database reads and writes to its owner. Write requests also require the session's CSRF token. CORS allows configured frontend origins. OAuth credentials are read from server configuration and Google tokens are encrypted before persistence.

Domain services handle location discovery, profile changes, reviews, and per-location post publication. Changes and publication results are recorded in the audit history. Local AI drafting uses Ollama over loopback. The model has no Google credentials or publishing access.

## Scheduled jobs

CodeIgniter Spark exposes `gbp:sync`, `gbp:publish-posts`, and `gbp:reply-reviews`. An external scheduler starts these commands. Review auto-publishing requires workspace opt-in and server-side first-party authorization. See the [local setup guide](HOW_TO_USE.md) for configuration and the [API inventory](API_INVENTORY.md) for HTTP endpoints.
