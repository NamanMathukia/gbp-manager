# Project status

## Implemented

- Google sign-in, workspace isolation, account authorization, and location import.
- Profile edits, scheduled pulls, manual sync, and Google-suggested changes.
- Review import, manual replies, and workspace-specific fixed-template and AI reply policies.
- Post drafting, scheduling, and publishing with per-location results.
- Workspace settings and change history with CSV export.

Live Google imports and writes still need verification after API access is granted. Scheduled jobs require an external scheduler. See the [local setup guide](HOW_TO_USE.md) and [API inventory](API_INVENTORY.md).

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
