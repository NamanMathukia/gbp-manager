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

Open **Reviews → Reply rules**. **Add rule** or **Edit** opens a dedicated editor with links back to Reviews and Reply rules. Saving or removing a rule takes one confirmation. Create a rule by choosing any combination of ratings, text, and photo conditions. Write the template or leave the reply manual. Overlapping rules must be narrowed before saving. Confirm a review’s photo status in the inbox when applying a photo-specific rule. Google’s reviews API does not provide that field. Rules that include ratings 1–3 require a person to send the reply.

To run scheduled sync or publishing, configure Windows Task Scheduler to launch the applicable command with `backend` as its working directory.

- `php spark gbp:sync`
- `php spark gbp:publish-posts`
- `php spark gbp:reply-reviews` for opted-in first-party automation only. See [project status](PROGRESS.md#review-reply-rules) for setup and constraints.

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

## Google profile notifications

Apply the current migrations with `php spark migrate`. Use **Pull latest profile** from a business detail screen, or run scheduled sync through `php spark gbp:run --jobs` for workspaces with automatic sync enabled. Open **Notifications** to review detected changes and follow the link to the relevant profile editor tab. The first full pull compares locally cached fields and establishes the baseline for the remaining fields and attributes.

## Business photos

Open a business location and choose **Photos**. Switch between Business photos and Customer photos, and select a thumbnail to enlarge it. Choose **Upload photo** to open the location’s upload page. Select a JPEG or PNG between 10 KB and 5 MB and at least 250 × 250 pixels, choose a category, then submit it to Google. This upload goes directly through PHP to Google's location media API. Google can take time to approve and display the photo.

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

## Business performance

Open **Businesses → a business location → Performance**. Enable the Business Profile Performance API in the Google Cloud project. Choose a date range and metric. Group by month and select a month in the values table to see daily figures. The latest daily report uses the newest date Google returns for that range. Search keywords cover the selected whole months. The page reads live data and does not run a scheduled report or retain an archive.

## Merchant Center products

Apply the merchant migration with `php spark migrate`. Enable Merchant API and complete the Google Cloud project’s Merchant API developer registration. Register `http://localhost:8090/api/v1/merchant/callback` as an authorized redirect URI on the OAuth client. Open **Businesses → a location → Products** and grant Merchant Center access. If declined, reopen Products and select **Try again**. Select a linked catalog and use a primary API data source for edits. Product and image URLs must be publicly available over HTTPS.

### Maintaining Merchant Center products

- `frontend/src/app/pages/workspace/business-products.page.ts` loads the saved consent state, selects the linked catalog, and submits the add or edit form. Its HTML shows permission, catalog, and edit states.
- `backend/app/Controllers/Api/V1/MerchantProducts.php` handles the OAuth callback, checks location ownership, and validates each product submission. It records accepted writes in Change History.
- `backend/app/Services/MerchantCatalog.php` encrypts and refreshes credentials, checks the Merchant account's established Business Profile group link, and translates Google API errors.
- When the page reports missing developer registration, check the app's Cloud project registration first. A successful lookup with an empty catalog list instead calls for checking the connected Google user's Merchant access and the Business Profile group link.
- `backend/tests/feature/MerchantProductsEndpointTest.php` covers consent rejection and connected catalog requests with fixtures. `frontend/src/app/pages/workspace/business-products.page.spec.ts` covers catalog selection and editing through the page. Both run without a live Merchant account.
