# Architectural Decision Records (ADRs)

## ADR 001: Standalone Architecture vs. Monolith UI
- **Decision:** Decoupled Ionic + Angular single-page application communicating via REST JSON API with CodeIgniter 4 backend.
- **Rationale:** Aligns with modern frontend expectations, ensures clean API testability in Postman, and fits stakeholder requirement for Ionic with Angular.

## ADR 002: In-Page Synchronization Controls
- **Decision:** No separate "Sync" sidebar item. All sync buttons, interval indicators, error logs, and trigger buttons are placed within the Business detail pages and dashboard widgets.
- **Rationale:** Mandatory stakeholder specification. Users manage locations contextually rather than in an abstract global sync page.

## ADR 003: Review Automation Strict Rating Guardrails
- **Decision:** Hardcoded business logic guardrail rejecting any automatic reply for reviews rated 1, 2, or 3 stars. Only 4 and 5-star reviews may proceed to response generation.
- **Rationale:** Strict stakeholder policy to prevent PR or customer service risks on dissatisfied customer reviews. Must be tested via independent automated test fixtures.

## ADR 004: Encryption at Rest for OAuth Tokens
- **Decision:** Google OAuth refresh and access tokens are encrypted in MySQL using CodeIgniter's `Encryption` library with AES-256-CTR / SHA512.
- **Rationale:** Security best practice to protect customer Google API tokens if database backups or dumps are accessed.

## ADR 005: Independent Status Tracking for Multi-Location Posts
- **Decision:** Multi-location scheduled posts utilize a `posts` parent table and a `post_destinations` junction table.
- **Rationale:** Each location publication can succeed or fail independently. The summary can report a failure while successful destinations retain their individual publication status. Check Google before recreating a post after an ambiguous request.
