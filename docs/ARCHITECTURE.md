# System Architecture

## 1. System Topology
The application follows a decoupled client-server architecture:

```
+-------------------------------------------------------+
|             Frontend (Ionic 8 + Angular 18/19)        |
|             Port: 8100 (Dev Server)                   |
|  - App Shell / 6-Item Sidebar Navigation              |
|  - Standalone Components & Reactive Services (RxJS)   |
|  - ApiService (BaseUrl config, error interceptors)    |
+---------------------------+---------------------------+
                            | JSON / REST over HTTP
                            v
+-------------------------------------------------------+
|             Backend (CodeIgniter 4.7)                 |
|             Port: 8090 (Spark Server)                 |
|  - Routes (/api/v1/...)                               |
|  - CORS & Security Filters                            |
|  - Controllers (Request validation & JSON response)   |
|  - Services (Google API, Sync, Review Automation)     |
|  - Models & Migrations                                |
+---------------------------+---------------------------+
                            |
           +----------------+----------------+
           |                                 |
           v                                 v
+-----------------------+        +------------------------+
|   MySQL Database      |        |  Google My Business    |
|   (gmb_management_db) |        |  & GBP APIs (OAuth 2.0)|
+-----------------------+        +------------------------+
```

## 2. Frontend Architecture
- **Framework:** Ionic Framework with Angular (Standalone components).
- **Navigation:** Fixed sidebar with 6 required routes (`/dashboard`, `/businesses`, `/reviews`, `/change-history`, `/google-accounts`, `/settings`).
- **State & Data Access:** Centralized `ApiService` injectable handling standard JSON envelope responses `{ success: boolean, message: string, data: any }`.
- **Styling:** Modern SaaS aesthetic with curated color palettes, responsive side-menu, cards, chips, and modals.

## 3. Backend Architecture
- **Framework:** CodeIgniter 4.7 with strict PSR-4 namespaces (`App\...`).
- **Routing:** Explicit RESTful routing grouped under `api/v1` in `app/Config/Routes.php`.
- **Response Format:** Uniform JSON contract:
  ```json
  {
    "success": true,
    "message": "Human readable message",
    "data": { ... }
  }
  ```
- **Security:**
  - Strict CORS filter restricting origins to `http://localhost:8100` and `http://localhost:4200`.
  - Database credentials and Google API secrets stored in `.env`.
  - OAuth tokens encrypted using CodeIgniter's `Encryption` service before persistence.

## 4. Background Processing & CLI
- Scheduled operations (sync checks, scheduled post publishing) run via CodeIgniter Spark CLI commands (`php spark gbp:sync`, `php spark gbp:publish-posts`) suitable for Windows Task Scheduler or crontab.
