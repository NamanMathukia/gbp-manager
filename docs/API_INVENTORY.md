# API Inventory

API paths below are relative to `/api/v1`. Workspace requests use the application session cookie. POST, PUT and DELETE also require the session-specific `X-CSRF-Token` returned by `GET /auth/me`.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/health` | Public health and database check |
| GET | `/auth/google` | Start browser sign-in with Google |
| GET | `/auth/google/callback` | Verify Google's identity response and establish a session |
| GET | `/auth/me` | Read signed-in identity and CSRF token |
| POST | `/auth/logout` | End the app session |
| GET | `/dashboard/summary` | Read workspace metrics and recent activity |
| GET | `/accounts` | List the user's connected Google accounts |
| GET | `/accounts/oauth-url`, `/accounts/oauth-redirect` | Start Business Profile consent |
| GET | `/accounts/callback` | Save the Business Profile authorization |
| DELETE | `/accounts/:id` | Disconnect and remove credentials from this workspace |
| POST | `/accounts/:id/import` | Discover and import locations from Google |
| GET | `/businesses`, `/businesses/:id` | List and inspect authorized locations |
| PUT | `/businesses/:id` | Update name, phone, website or description on Google using a field mask |
| GET, PUT | `/businesses/:id/profile-editor` | Read live profile fields or patch a changed section |
| GET | `/businesses/:id/profile-categories` | Search Google's category catalog by country and name |
| GET, PUT | `/businesses/:id/profile-attributes` | Read Google-supported attributes or write the selected attributes |
| POST | `/businesses/:id/sync` | Pull the current Google profile and record the result |
| GET | `/businesses/:id/sync-status` | Read sync status and errors |
| GET | `/businesses/:id/google-updates` | Inspect suggested Google changes and pending fields |
| POST | `/businesses/:id/reviews/import` | Import paginated reviews and replies from Google |
| GET | `/reviews` | List workspace reviews, optionally filtered by location, rating or reply status |
| POST | `/reviews/:id/reply` | Publish a manually submitted reply |
| PUT | `/reviews/:id/photo` | Save user-confirmed photo presence as `true`, `false`, or `null` for unknown |
| GET | `/businesses/:id/posts` | Fetch a page of live posts from Google. Pass `page_token` to continue |
| GET | `/businesses/:id/posts/:postId` | Fetch the current Google post for the editor |
| PUT | `/businesses/:id/posts/:postId` | Edit a Google post. Supply the content and `fields` to update |
| DELETE | `/businesses/:id/posts/:postId` | Delete the post from the selected Google location |
| POST | `/post-media` | Upload a multipart `file` and use its returned `key` as `media_key` |
| GET | `/post-media/:key` | Serve an attachment to Google using its public capability URL |
| PUT | `/posts/:id` | Update an unpublished draft or scheduled post |
| GET | `/posts` | List workspace posts with per-location publication status |
| POST | `/posts` | Save a multi-location draft, or schedule it with `scheduled_local_time` and `schedule_timezone` or an ISO 8601 `scheduled_at` |
| DELETE | `/posts/:id` | Cancel an unpublished draft or scheduled post |
| POST | `/posts/:id/publish-now` | Publish an unpublished post to its Google locations |
| GET | `/businesses/:id/photos` | List Google gallery photos. Pass `source=business` or `source=customers`, then `page_token` for the next page. |
| POST | `/businesses/:id/photos` | Submit a Business Profile photo. Send multipart `file` and an optional `category` such as `PRODUCT` or `ADDITIONAL`. |
| GET | `/notifications` | List profile changes detected during successful Google pulls. Use `limit` and `before_id` to page through history. |
| GET | `/change-history` | Read workspace audit records |
| GET | `/review-rules` | List the workspace’s review reply rules and their revision |
| PUT | `/review-rules` | Replace the workspace’s rule list after validating overlap and consent. Send the latest `revision` to guard against concurrent edits. |
| GET, PUT | `/settings` | Read or save the workspace's scheduled synchronization preferences |

The **Live workspace session and import** and **Live workflows** folders contain the current Postman requests. The OAuth callback routes are browser-driven. Local PHPUnit tests cover session protection, workspace isolation, database behavior and Google request construction with mocked responses. Live operations still need end-to-end checks using an approved Google Cloud project and an authorized location.

Profile and attribute changes are recorded as individual pending audit entries. After a manual or scheduled sync, a match against Google’s consumer-facing value can confirm the entry. Confirmed or rejected entries include `confirmed_at`. If Google’s edit-status endpoint is unavailable, the status stays pending.

## Business performance

`GET /businesses/{id}/performance?start=YYYY-MM-DD&end=YYYY-MM-DD` reads live daily Performance API values for a workspace location. Use `view=keywords` for monthly search impressions and `page_token` to continue pagination. Responses use `Cache-Control: no-store`.

## Merchant Center products

`GET /businesses/{id}/products` returns Merchant consent state and linked accounts. Add `account=accounts/{merchantId}` and optional `page_token` for products and writable sources. `POST /businesses/{id}/products/authorize` starts OAuth via `GET /merchant/callback`. `POST /businesses/{id}/products` inserts and `PUT /businesses/{id}/products` updates a product in the selected API data source.
