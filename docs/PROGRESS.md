# Project status

## Implemented

- Google sign-in, workspace isolation, account authorization, and location import.
- Profile edits, scheduled pulls, manual sync, and Google-suggested changes. Workspace timestamps stored in UTC display in the browser’s time zone.
- New profile and attribute edits enter Change History as pending per field. Manual and scheduled sync check Google’s consumer-facing data and edit status before marking a field successful or rejected.
- Review import, manual replies, and workspace-specific reply rules.
- Posts has a dedicated sidebar page and separate screens for creating and editing posts. It lists Google posts by location, supports Google edits and deletion, and composes Updates, Events and Offers with file attachments and per-location publication results.
- Business Detail has a Photos gallery for business and customer images. A separate upload page shows which location will receive the JPEG or PNG before submitting it to Google.
- Workspace settings and change history with readable before-and-after values for changed fields and CSV export.
- Notifications list profile changes detected in manual and scheduled Google pulls. The first full pull establishes a baseline for fields beyond the previously cached business summary. If Google confirms an hours edit from its UI after an earlier local sync, Notifications can recover the event even when the old hours were never stored.

Local tests use fixture Google responses. Live verification requires an authorized profile and Google API access. The local `php spark gbp:run` command starts the API and its media-only tunnel. It checks due posts every minute using timestamps stored in UTC. The Posts editor defaults to the browser time zone. It stores the selected time zone with the schedule and displays it in the Posts list. Add `--jobs` for enabled profile sync or `--no-jobs` with an external scheduler. See the [local setup guide](HOW_TO_USE.md) and [API inventory](API_INVENTORY.md).

## Repository cleanup

- Removed superseded frontend pages and mock-data scaffolding. The active login and workspace pages are in `frontend/src/app/pages/auth` and `frontend/src/app/pages/workspace`.
- Removed unused backend post models, the sample-data seeder, and framework example tests. Existing databases and migrations are unchanged.
- Moved the original [design references](design/) outside the Angular source tree.

## Review reply rules

- Open **Reviews → Reply rules** to combine multiple ratings with conditions for text and photos. Rules can leave a review manual, suggest a fixed reply, or automatically send a template when authorized.
- Reviews rated 1–3 always require a person to send the reply. A template can still be suggested for those ratings. Reviews that match no rule stay manual.
- Google does not include photo attachment status in its Reviews response. The inbox starts with **Unknown** and lets the user confirm whether a photo is present. Reimporting keeps that confirmation.
- The dedicated rule editor and rule list require one confirmation before saving or removing a rule, labelled Confirm Save or Confirm Delete. Overlapping rules and stale edits are rejected when saving. The worker rechecks consent, available evidence and the Google reply before dispatch. Automatic publication needs the first-party workspace setting and explicit consent for the rule.
- Existing fixed templates migrate as review-first rules. Apply the migration with `php spark migrate`.

## Business information editor — 2026-12-08

- Businesses → Business Detail → Edit profile groups name, categories, description, partial opening date, phone, website, address, service area, opening status and hours into separate editable sections.
- Categories are searched through Google's catalog. Service areas use Google Place IDs. Regular, special and category-specific hours use Google field masks and are saved independently from attributes.
- Contact shows WhatsApp and SMS when available. The More tab uses Google attribute metadata, including groups such as Accessibility, Amenities, Children, Crowd, Parking, Payments, Service options and From the business when available for the selected profile.
- Google has retired short-name edits. Map pin coordinates are enabled only when the API client is approved for location coordinate edits and `google.allowMapPinEdits` is set to true. Google may accept an API submission for review before it appears publicly.
- The editor reads extended fields from Google, records attempted writes in Change History and updates the local business summary after readback. Apply current migrations with `php spark migrate` to enable per-field confirmation.
- Attribute discovery uses the location resource alone for eligibility and follows Google pagination. Read errors are distinguished from rejected edits.

## Business performance

Business Detail includes live Performance charts, daily and monthly grouping, the latest daily snapshot, and monthly keyword impressions. Performance responses are kept in memory for the active view.

- Performance distinguishes a disabled Google API from other request failures and links to the Cloud API library from the error state.

## Merchant Center products

Business Detail offers a Products catalog for merchant accounts linked to the location’s Business Profile group. Merchant permissions are requested separately. Declines persist per signed-in workspace and can be retried on reopen.

- Fixture tests exercise linked catalog discovery and listing, cross-account rejection, and Merchant API add and edit requests.
