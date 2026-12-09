# GBP Manager

Manage authorized Google Business Profile locations, reviews, and posts from one workspace. The app uses Angular and Ionic, a CodeIgniter 4 API, and MySQL or MariaDB.

## Repository layout

| Path | Purpose |
| --- | --- |
| [frontend](frontend) | Angular routes, login and workspace pages, API services, and UI tests |
| [backend](backend) | API controllers, Google integrations, database migrations, scheduled commands, and tests |
| [postman](postman) | API collection and local environment |
| [docs](docs) | Setup, architecture, API inventory, project status, and design references |

Start with the [local setup guide](docs/HOW_TO_USE.md). See the [API inventory](docs/API_INVENTORY.md) for endpoints and [project status](docs/PROGRESS.md) for verification and Google access requirements.

## Run locally

Start MySQL and apply migrations with `php spark migrate` from `backend`. After configuring OAuth and installing `cloudflared`, start the API and media tunnel in that directory.

```powershell
php spark gbp:run
```

Start the Angular workspace from `frontend`.

```powershell
npm.cmd start
```

Open `http://localhost:8100`. See [Architecture and troubleshooting](docs/ARCHITECTURE.md) for where to make changes and what to check before pushing.
