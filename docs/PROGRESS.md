# Project status

## Implemented

- Google sign-in, workspace isolation, account authorization, and location import.
- Profile edits, scheduled pulls, manual sync, and Google-suggested changes. Workspace timestamps stored in UTC display in the browser’s time zone.
- New profile and attribute edits enter Change History as pending per field. Manual and scheduled sync check Google’s consumer-facing data and edit status before marking a field successful or rejected.
- Review import, manual replies, and workspace-specific fixed-template and AI reply policies.
- Posts has a dedicated sidebar page and separate screens for creating and editing posts. It lists Google posts by location, supports Google edits and deletion, and composes Updates, Events and Offers with file attachments and per-location publication results.
- Workspace settings and change history with readable before-and-after values for changed fields and CSV export.

Local tests use fixture Google responses. Live verification requires an authorized profile and Google API access. The local `php spark gbp:run` command starts the API and its media-only tunnel. It checks due posts every minute using timestamps stored in UTC. The Posts editor defaults to the browser time zone. It stores the selected time zone with the schedule and displays it in the Posts list. Add `--jobs` for enabled profile sync or `--no-jobs` with an external scheduler. See the [local setup guide](HOW_TO_USE.md) and [API inventory](API_INVENTORY.md).

## Repository cleanup

- Removed superseded frontend pages and mock-data scaffolding. The active login and workspace pages are in `frontend/src/app/pages/auth` and `frontend/src/app/pages/workspace`.
- Removed unused backend post models, the sample-data seeder, and framework example tests. Existing databases and migrations are unchanged.
- Moved the original [design references](design/) outside the Angular source tree.

## Per-rating review replies

- Run the new migration with `php spark migrate`. In Settings → Review replies, independently choose manual, a fixed template, or local AI for 4 and 5 stars. A fixed template is reproduced verbatim. Manual replies remain available in all modes and are the only available path for 1–3 stars.
- For local AI, install [Ollama](https://ollama.com/download/windows), leave it bound to loopback, and run `ollama pull qwen2.5:1.5b`. The official [model package](https://ollama.com/library/qwen2.5:1.5b) uses Apache-2.0. No paid model API is involved. If Ollama or the model is unavailable, the UI reports that the draft failed and the user can reply manually. There is no fallback to a template in AI mode.
- The local model receives the rating and a length-limited review comment with obvious contact details redacted. It has no tools or Google credentials. Structured replies are checked for length and unsafe formats. These controls reduce abuse risk and cannot guarantee suitable wording in every case.
- Automatic delivery requires per-rating consent and is disabled server-wide until `reviews.automaticOwnerSub` is set to the Google identity subject for the Google Cloud project owner workspace. An administrator can get the subject from the owner workspace's existing `google_accounts.owner_sub` column. Keep the value empty for shared-project and review-first operation. See [Google's Business Profile API policies](https://developers.google.com/my-business/content/policies) for first-party automation and consent restrictions.
- For an explicitly authorized first-party workspace, schedule `php spark gbp:reply-reviews` in the backend directory. The worker imports reviews for connected locations, checks that each review is newer than the applicable consent, skips reviews already answered on Google, and records publication attempts in Change History. It does not repeat an ambiguous attempt. Switch delivery to review-first or manual to stop new automatic sends.

## Business information editor — 2026-12-08

- Businesses → Business Detail → Edit profile groups name, categories, description, partial opening date, phone, website, address, service area, opening status and hours into separate editable sections.
- Categories are searched through Google's catalog. Service areas use Google Place IDs. Regular, special and category-specific hours use Google field masks and are saved independently from attributes.
- Contact shows WhatsApp and SMS when available. The More tab uses Google attribute metadata, including groups such as Accessibility, Amenities, Children, Crowd, Parking, Payments, Service options and From the business when available for the selected profile.
- Google has retired short-name edits. Map pin coordinates are enabled only when the API client is approved for location coordinate edits and `google.allowMapPinEdits` is set to true. Google may accept an API submission for review before it appears publicly.
- The editor reads extended fields from Google, records attempted writes in Change History and updates the local business summary after readback. Apply current migrations with `php spark migrate` to enable per-field confirmation.
- Attribute discovery uses the location resource alone for eligibility and follows Google pagination. Read errors are distinguished from rejected edits.
