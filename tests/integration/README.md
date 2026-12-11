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

169 numbered database integration assertions and
36 historical recorder assertions pass, in addition
to migration and reset checks.

The recorder tests use simulated storage, configuration,
locking, logging and clock dependencies to verify failure
isolation, duplicate suppression and automatic recovery.

Live MQTT collection, full application deployment and
other database engines require separate testing.
