# Local setup and verification

Run commands from the repository root unless a block changes the directory. On Windows, use PowerShell and XAMPP MariaDB or an equivalent MySQL/MariaDB server.

## 1. Backend and database

Use PHP 8.2 or newer, Composer 2, and the mysqli, curl, mbstring, and OpenSSL extensions. Start MySQL/MariaDB on port 3306 and create the local `gmb_management_db` database if needed.

```powershell
cd backend
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Copy the example only on a fresh checkout. Enter your local database credentials in `backend/.env`. The workspace starts empty and imports locations from Google after you connect an account.

```powershell
php spark migrate
php spark serve --host localhost --port 8090
```

The database health endpoint is `http://localhost:8090/api/v1/health`.

## 2. Frontend

Open a second terminal at the repository root. Use Node.js 24 and npm.

```powershell
cd frontend
npm.cmd ci
npm.cmd start
```

Open `http://localhost:8100`. Use `localhost` for both services so the browser can use the local session cookie.

## 3. Google configuration

Create or select a Web application OAuth client for the Google Cloud project used by GBP Manager. Register both redirect URIs.

- `http://localhost:8090/api/v1/auth/google/callback`
- `http://localhost:8090/api/v1/accounts/callback`

Set `google.clientId`, `google.clientSecret`, and `app.frontendUrl` in `backend/.env`. Set an encryption key using the interactive `php spark key:generate` command from `backend` on a new installation. Preserve the existing key on installations with saved credentials.

Sign in from the frontend, then open **Google Accounts** to connect your authorized account and import locations. If the OAuth application is in Testing, add the Business Profile account as a test user. Business Profile imports and writes require API access on the same Google Cloud project. The [project status](PROGRESS.md) records the latest verification and external dependencies.

## 4. Reviews and scheduled jobs

Configure per-rating replies under **Settings → Review replies**. Manual replies are available for all ratings. Fixed templates and local AI drafts are limited to 4 and 5 stars. For AI drafts, install [Ollama](https://ollama.com/download/windows) and run `ollama pull qwen2.5:1.5b`.

To run scheduled sync or publishing, configure Windows Task Scheduler to launch the applicable command with `backend` as its working directory.

- `php spark gbp:sync`
- `php spark gbp:publish-posts`
- `php spark gbp:reply-reviews` for opted-in first-party automation only. See [project status](PROGRESS.md#per-rating-review-replies) for setup and constraints.

## Posts

Run `php spark migrate` in `backend` after starting MySQL. Open **Posts** in the sidebar. Select a location to list its Google posts. Choose **New post** or **Edit** to open the editor. Use the editor to draft an Update, Event, or Offer for one or more locations. Choose Publish now on a saved draft, or enter a future publish time and choose its time zone. The editor defaults to your browser time zone and remembers the zone on each scheduled post. The backend converts the chosen time to UTC and sends the post when it is due. Events and Offers use calendar dates and times at each business location. Google controls which profiles can publish each post type and whether a submission passes review.

The file picker accepts JPEG and PNG photos from 10 KB to 5 MB with a minimum size of 250 by 250 pixels, and MP4 videos up to 30 MB.

### Run the backend and attachment tunnel together

Install `cloudflared` once (on Windows, `winget install --id Cloudflare.cloudflared --exact`). Stop any existing PHP server on port 8090 and close the old proxy and tunnel terminals. With MySQL running, start the backend from `backend`.

```powershell
php spark gbp:run
```

The command starts the API on port 8090, serves saved media through a separate loopback listener, and starts a Cloudflare Quick Tunnel for that listener. The temporary address is passed to the API automatically. PHP serves only individual media downloads through the tunnel. Keep the command running until Google processes uploaded media. Use Ctrl+C to stop it. If the executable is installed elsewhere, pass `--cloudflared "C:\path\to\cloudflared.exe"`.

`php spark gbp:run` checks due posts every minute. Add `--jobs` to also run enabled profile sync, or pass `--no-jobs` if an external scheduler runs your jobs. Keep the built-in frontend dev server and MySQL running as usual. Saved local attachments use the active tunnel address when published, including drafts saved before a tunnel restart.

For separately hosted media, set `posts.publicMediaBaseUrl` to the publicly reachable HTTPS URL for `/api/v1/post-media` in `backend/.env` and start the API as usual. When starting the API separately, for 30 MB videos set PHP's `upload_max_filesize` to at least 30M and `post_max_size` to a larger value such as 32M. The files are stored in `backend/writable/post-media`.

## 5. Verification

Run backend tests with a reachable, migrated local development database. On Windows when SQLite3 is unavailable, the project's test configuration uses the local MySQL connection. Use a development machine and database only.

```powershell
# In backend/
php vendor/phpunit/phpunit/phpunit tests/unit tests/feature --no-coverage

# In frontend/
npm.cmd test -- --watch=false
npm.cmd run build
```

Import the [Postman collection](../postman/gbp-manager.postman_collection.json) and [local environment](../postman/local.postman_environment.json). Sign in through the browser, use that local session in Postman's cookie jar, and run the session request to populate the CSRF token before writes. Run live Google writes individually against an authorized test location.
