# GBP Manager backend

The CodeIgniter application serves the API under `/api/v1`. See the [local setup guide](../docs/HOW_TO_USE.md) for installation and verification and the [API inventory](../docs/API_INVENTORY.md) for the route contracts.

- `app/Controllers/Api/V1/` contains HTTP endpoints.
- `app/Services/` contains Google access, synchronization, publication, and review workflows.
- `app/Commands/` contains the scheduled job entry points.
- `app/Database/Migrations/` contains the schema history.
- `tests/` contains endpoint and service tests. Endpoint tests use database transactions for their fixtures.
