#!/bin/sh
# Dev only: DB terpisah untuk PHPUnit (DatabaseTestTrait mengosongkan & migrasi ulang DB ini).
set -e
psql -v ON_ERROR_STOP=1 -U postgres -d crab_erp_db -c "CREATE DATABASE crab_erp_test OWNER crab_app"
psql -v ON_ERROR_STOP=1 -U postgres -d crab_erp_test -c "ALTER SCHEMA public OWNER TO crab_app"
