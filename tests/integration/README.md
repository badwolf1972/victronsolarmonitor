# Historical database integration tests

These tests exercise the historical storage backend using
Nextcloud database abstraction classes and a real MariaDB
database.

## Requirements

- PHP 8.4 with PDO MySQL support.
- MariaDB.
- An isolated Nextcloud library installation.
- A dedicated integration database and restricted account.

The current integration bootstrap expects:

- Nextcloud libraries:
  ~/nextcloud-development/integration-nextcloud
- Database: vsm_integration_test
- Database account: vsm_test@localhost
- Authentication: local Unix socket
- Table prefix: oc_

The integration account must not have access to production
Nextcloud databases.

## Running the tests

From the application repository:

    ./tests/integration/run.sh --reset-test-database

WARNING: This command intentionally deletes and recreates
the historical tables in the isolated integration database.

The reset script verifies the database identity, account,
explicit confirmation argument and permitted table names.

Never configure this suite to use a production database.

## Coverage

- Database schema migration.
- Double-precision measurement storage.
- Historical metric identity.
- Duplicate reading prevention.
- Concurrent database writer protection.
- Atomic raw reading transactions.
- Hourly and daily aggregation.
- Persistent aggregation progress.
- Late reading protection.
- Counter resets and extended outages.
- Atomic aggregation rollback.
- Bounded historical retention.
- Protection of unaggregated readings.
- Counter continuity after complete historical expiry.

Fixed measurement timestamps and simulated future dates
are used to make tests repeatable without changing the
system clock.

## Current validation

Validated against Nextcloud 35.0.3, PHP 8.4 and
MariaDB 11.8.6.

169 numbered database integration assertions,
36 historical recorder assertions and 62 historical
configuration controller assertions pass, in addition
to migration and reset checks.

The configuration controller tests use in-memory
configuration storage to verify validation, persistence,
failure handling, recovery and response cache controls.

A separate standalone PHP historical storage estimator
test contains 32 assertions.

The JavaScript historical storage estimator regression
test contains 47 assertions covering calculations,
configuration refresh events, invalid settings,
network failures and recovery.

Run the standalone estimator tests from the repository root:

    /usr/bin/php8.4 tests/historical-estimate.php
    node tests/history-estimate.js

The JavaScript tests use a simulated DOM and fetch API
without additional Node.js dependencies.

The recorder tests use simulated storage, configuration,
locking, logging and clock dependencies to verify failure
isolation, duplicate suppression and automatic recovery.

Live MQTT collection, full application deployment and
other database engines require separate testing.

### Historical administration milestone

Verified on 11 December 2026 using PHP 8.4,
Nextcloud 35 and MariaDB 11.8.

| Test category | Passing assertions |
|---|---:|
| Standalone PHP baseline | 340 |
| PHP storage estimator | 32 |
| JavaScript measurement mapping | 21 |
| JavaScript storage estimator | 47 |
| Database integration | 169 |
| Historical recorder | 36 |
| Historical configuration controller | 62 |
| Historical estimate controller | 31 |
| Total | 738 |

All 738 assertions passed with zero failures.

The estimator controller tests verify read-only configuration
access, numeric measurement eligibility, collection mode
validation, cache controls and recovery from configuration
failures.

The complete integration suite finished in two seconds.

Live browser, HTTP middleware, production upgrade and
sustained MQTT/database performance testing remain pending.

### Historical administration milestone

Verified on 11 December 2026 using PHP 8.4,
Nextcloud 35 and MariaDB 11.8.

| Test category | Passing assertions |
|---|---:|
| Standalone PHP baseline | 340 |
| PHP storage estimator | 32 |
| JavaScript measurement mapping | 21 |
| JavaScript storage estimator | 47 |
| Database integration | 169 |
| Historical recorder | 36 |
| Historical configuration controller | 62 |
| Historical estimate controller | 31 |
| Total | 738 |

All 738 assertions passed with zero failures.

The estimator controller tests verify read-only configuration
access, numeric measurement eligibility, collection mode
validation, cache controls and recovery from configuration
failures.

The complete integration suite finished in two seconds.

Live browser, HTTP middleware, production upgrade and
sustained MQTT/database performance testing remain pending.
