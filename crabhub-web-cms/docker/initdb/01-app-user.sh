#!/bin/sh
# Dev only: user aplikasi crab_app (bukan superuser), pemilik DB crab_erp_db.
set -e
psql -v ON_ERROR_STOP=1 -U postgres -d crab_erp_db <<SQL
CREATE ROLE crab_app LOGIN PASSWORD '${CRAB_APP_DB_PASSWORD}';
ALTER DATABASE crab_erp_db OWNER TO crab_app;
ALTER SCHEMA public OWNER TO crab_app;
SQL
