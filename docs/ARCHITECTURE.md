# Architecture and troubleshooting

GBP Manager uses an Angular and Ionic frontend on port 8100, a CodeIgniter API on port 8090, and MySQL or MariaDB. The API owns the database and Google credentials. Angular sends JSON and multipart requests to the API using the browser session.

## Where to make changes

| Area | Entry points and responsibilities |
| --- | --- |
| Navigation and layout | `frontend/src/app/app.routes.ts` controls route access and lazy loading. `app.component.ts`, its template and styles, and `frontend/src/global.scss` define the shell and shared UI. |
| Workspace pages | `frontend/src/app/pages/workspace/` contains Dashboard, Businesses, Reviews, Posts, Notifications, Change History, Google Accounts, and Settings. The detailed profile editor and Posts screens have their own components. |
| HTTP and session | `frontend/src/app/services/` contains typed requests and client session state. `backend/app/Config/Routes.php` and `backend/app/Filters/WorkspaceSession.php` enforce API routing, authentication and CSRF. |
| Google sign-in and connection | `Auth.php` verifies the user and creates an app session. `Accounts.php` and `GoogleAuthService.php` authorize Business Profile access separately. The app uses the verified Google subject for workspace ownership. |
| Business fields and confirmation | `ProfileEditor.php` and `Businesses.php` receive changes. `ProfileFields.php` and `ProfileAttributes.php` validate editable data. `LiveBusinessProfile.php` calls Google. `ProfileEditConfirmation.php` checks the public profile and records each outcome. |
| Notifications | `BusinessProfileSync.php` compares each pull against the last profile snapshot under a database lock. The Notifications page displays the resulting Google-change entries and links to editor tabs. |
| History | `ChangeHistoryModel.php` records the original and submitted values. `change-history-format.ts` presents field differences to the user. The CSV export uses the audit values. |
| Posts and attachments | `Posts.php` stores drafts and manages Google posts. `PostSchedule.php` resolves the selected time zone. `PostPublication.php` claims a due post and tracks its destinations. `PostMediaStorage.php` resolves keys for the active media host. |
| Local runner and jobs | `RunLocalBackend.php` starts the API and a Quick Tunnel that reaches only the media router in `backend/dev/`. Spark commands handle scheduled sync, due posts, and opted-in automatic review replies. |
| Reviews | `ReviewImport.php` imports customer reviews and replies. `ReviewReplyRules.php` validates rating, text, and photo conditions. `AutomaticReviewReplies.php` enforces consent and duplicate-attempt rules. |
| Data schema | `backend/app/Database/Migrations/` is the schema history. Add a migration when changing an already-deployed table. Models declare the fields each workflow persists. |

## Troubleshooting

| Symptom | First checks |
| --- | --- |
| Login redirects back or the API returns 401 | Verify the localhost URLs and redirect URI in `backend/.env`. Sign in again before testing a workspace request. |
| An authenticated write returns 403 | Check the session cookie, `X-CSRF-Token`, and configured CORS origin. For a message from Google, check the connected account's permissions and project API access. |
| A profile edit is still pending | Pull the latest profile to run confirmation. Google must expose the submitted value on its consumer-facing profile. A failed read or a pending lifecycle stage leaves the audit entry pending. |
| A scheduled post hasn't published | Confirm the selected publish time zone and that `php spark gbp:run` is running with jobs enabled. Check the destination status in Posts and the attempt in Change History before retrying. |
| A file uploads but Google rejects it | Check that the runner is online and that the media URL returns the selected file. The current tunnel address is injected when the runner starts. |
| A migration or database operation fails | Make sure MySQL is running and the API uses the intended development database. Check `php spark migrate:status` and the most recent ignored log under `backend/writable/logs/`. |

## Configuration and generated files

`frontend/angular.json`, the TypeScript configs, and `frontend/ionic.config.json` define builds and editor tooling. Composer and npm manifests declare dependencies. Their lockfiles record resolved versions and should be updated through the package managers. The Postman collection describes requests and the local environment defines their variables. These files use their normal parser formats.

Framework defaults live in `backend/app/Config/`, `backend/app/Views/`, and the entry points under `backend/public/` and `backend/spark`. Keep installed dependencies, generated output, `.env`, sessions, and uploaded media local. Design screenshots under `docs/design/` are references for the UI.

## Before pushing

1. Review your changes with `git diff` and stage the files for your task. Leave local credentials and uploaded files out of Git.
2. From `backend`, run `php spark migrate:status` and `php vendor/phpunit/phpunit/phpunit tests/unit tests/feature --no-coverage` against a migrated development database.
3. From `frontend`, run `npm.cmd run lint`, `npm.cmd test -- --watch=false`, and `npm.cmd run build`.
4. Use the Postman collection to verify the relevant HTTP contract. Run writes to Google individually against an authorized test location.

See the [local setup guide](HOW_TO_USE.md), [API inventory](API_INVENTORY.md), and [project status](PROGRESS.md) for the current setup and verification limits.
