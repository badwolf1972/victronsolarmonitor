#!/usr/bin/env bash

set -euo pipefail

cd "$(dirname "$0")/../.."

PHP_BIN="${PHP_BIN:-/usr/bin/php8.4}"

if [[ "${1:-}" != "--reset-test-database" ]]; then
    echo "This suite resets the isolated integration database."
    echo "Usage: $0 --reset-test-database"
    exit 1
fi

STARTED=$(date +%s)

run_test() {
    echo
    echo "========================================"
    echo "Running: $*"
    echo "========================================"

    "$PHP_BIN" "$@"
}

run_test tests/integration/reset.php --confirm-reset

run_test tests/integration/historical-migration.php --apply

run_test tests/integration/historical-repository.php

run_test tests/integration/historical-transactions.php

run_test tests/integration/historical-rollup.php

run_test tests/integration/historical-counter-reset.php

run_test tests/integration/historical-rollup-rollback.php

run_test tests/integration/historical-retention.php

run_test tests/integration/historical-counter-continuity.php

run_test tests/integration/historical-recorder.php

run_test tests/integration/historical-configuration.php

run_test tests/integration/historical-estimate.php
run_test tests/integration/historical-read.php

echo
echo "========================================"
echo "ALL INTEGRATION TEST SCRIPTS PASSED"
echo "Runtime: $(($(date +%s) - STARTED)) seconds"
echo "========================================"
