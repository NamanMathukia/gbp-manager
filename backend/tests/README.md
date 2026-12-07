# Backend tests

Run from `backend` after installing Composer dependencies and migrating the local development database.

```powershell
php vendor/phpunit/phpunit/phpunit tests/unit tests/feature --no-coverage
```

- `unit/` exercises application rules and Google and Ollama request handling with mocked responses.
- `feature/` exercises API authentication, workspace isolation, and database-backed workflows. The shared fixture in `_support/WorkspaceFeatureCase.php` rolls its transaction back after each test.

See the [local setup guide](../../docs/HOW_TO_USE.md#5-verification) for database requirements and Postman checks.
