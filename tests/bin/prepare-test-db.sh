#!/usr/bin/env bash
# Prepare isolated MariaDB database for PHPUnit integration tests.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
DB_NAME="${CHOOSOLOGY_TEST_DB:-choosology_test}"

# How to reach the database as an administrator. GitHub Actions sets this to its service container.
read -r -a ADMIN <<< "${CHOOSOLOGY_TEST_DB_ADMIN:-sudo mariadb}"

"${ADMIN[@]}" -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
"${ADMIN[@]}" -e "CREATE USER IF NOT EXISTS 'choosology'@'127.0.0.1' IDENTIFIED BY 'choosology'; CREATE USER IF NOT EXISTS 'choosology'@'localhost' IDENTIFIED BY 'choosology'; GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO 'choosology'@'127.0.0.1'; GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO 'choosology'@'localhost'; FLUSH PRIVILEGES;"

# Drop and recreate for a clean schema
"${ADMIN[@]}" -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"

if [[ -f "$ROOT/choosology-schema.sql" ]]; then
  "${ADMIN[@]}" "$DB_NAME" < "$ROOT/choosology-schema.sql"
fi

for f in news_setup.sql updates_setup.sql; do
  if [[ -f "$ROOT/sql/$f" ]]; then
    "${ADMIN[@]}" "$DB_NAME" < "$ROOT/sql/$f" || true
  fi
done

# Everything added since choosology-schema.sql (lib/schema-upgrade.php).
CHOOSOLOGY_DB_DATABASE="$DB_NAME" php "$ROOT/scripts/upgrade_database.php"

echo "Prepared database: $DB_NAME"
