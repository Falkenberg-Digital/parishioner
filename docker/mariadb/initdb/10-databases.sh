#!/bin/bash
# Creates the local databases and users as the hosting's provisioning interface would (ADR-0002
# item 2, ADR-0011 item 5, ADR-0019 item 5):
# - every database without a character set, so it inherits the server default utf8mb3 as on the
#   hosting; `make setup` converts each one with `php artisan platform:provision-database`;
# - one migration user with data and DDL rights on every database;
# - runtime users that may only read and write rows: the central user, one per tenant database and
#   one for the database the deploy replica serves. Only on the test database, where the test
#   suite migrates its own schema, does the central runtime user get every right.
# - provision_scratch, an empty database for the provisioning tests.
set -euo pipefail

rows="SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY TABLES, LOCK TABLES"

mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_TEST_DATABASE}\`;
CREATE DATABASE IF NOT EXISTS \`tenant_a\`;
CREATE DATABASE IF NOT EXISTS \`tenant_b\`;
CREATE DATABASE IF NOT EXISTS \`replica\`;
CREATE DATABASE IF NOT EXISTS \`provision_scratch\`;

CREATE USER IF NOT EXISTS '${DB_MIGRATION_USERNAME}'@'%' IDENTIFIED BY '${DB_MIGRATION_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${MARIADB_DATABASE}\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`${DB_TEST_DATABASE}\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`tenant_a\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`tenant_b\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`replica\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`provision_scratch\`.* TO '${DB_MIGRATION_USERNAME}'@'%';

REVOKE ALL PRIVILEGES ON \`${MARIADB_DATABASE}\`.* FROM '${MARIADB_USER}'@'%';
GRANT ${rows} ON \`${MARIADB_DATABASE}\`.* TO '${MARIADB_USER}'@'%';
GRANT ALL PRIVILEGES ON \`${DB_TEST_DATABASE}\`.* TO '${MARIADB_USER}'@'%';

CREATE USER IF NOT EXISTS 'tenant_a'@'%' IDENTIFIED BY '${TENANT_A_DB_PASSWORD}';
GRANT ${rows} ON \`tenant_a\`.* TO 'tenant_a'@'%';

CREATE USER IF NOT EXISTS 'tenant_b'@'%' IDENTIFIED BY '${TENANT_B_DB_PASSWORD}';
GRANT ${rows} ON \`tenant_b\`.* TO 'tenant_b'@'%';

CREATE USER IF NOT EXISTS 'replica_app'@'%' IDENTIFIED BY '${REPLICA_DB_PASSWORD}';
GRANT ${rows} ON \`replica\`.* TO 'replica_app'@'%';

FLUSH PRIVILEGES;
SQL
