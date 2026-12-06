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
# - the two tenant databases of the test suite, parishioner_test_a and parishioner_test_b, each
#   reached by the runtime user of its development twin, so tests never touch development data, and
#   replica_tenant, the tenant database the deploy rehearsal registers (ADR-0031 item 9).
# The script is idempotent: `make setup` runs it again, so an existing volume gains what it lacks.
set -euo pipefail

rows="SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY TABLES, LOCK TABLES"

mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_TEST_DATABASE}\`;
CREATE DATABASE IF NOT EXISTS \`tenant_a\`;
CREATE DATABASE IF NOT EXISTS \`tenant_b\`;
CREATE DATABASE IF NOT EXISTS \`replica\`;
CREATE DATABASE IF NOT EXISTS \`provision_scratch\`;
CREATE DATABASE IF NOT EXISTS \`parishioner_test_a\`;
CREATE DATABASE IF NOT EXISTS \`parishioner_test_b\`;
CREATE DATABASE IF NOT EXISTS \`replica_tenant\`;

CREATE USER IF NOT EXISTS '${DB_MIGRATION_USERNAME}'@'%' IDENTIFIED BY '${DB_MIGRATION_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${MARIADB_DATABASE}\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`${DB_TEST_DATABASE}\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`tenant_a\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`tenant_b\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`replica\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`provision_scratch\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`parishioner_test_a\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`parishioner_test_b\`.* TO '${DB_MIGRATION_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`replica_tenant\`.* TO '${DB_MIGRATION_USERNAME}'@'%';

REVOKE ALL PRIVILEGES ON \`${MARIADB_DATABASE}\`.* FROM '${MARIADB_USER}'@'%';
GRANT ${rows} ON \`${MARIADB_DATABASE}\`.* TO '${MARIADB_USER}'@'%';
GRANT ALL PRIVILEGES ON \`${DB_TEST_DATABASE}\`.* TO '${MARIADB_USER}'@'%';

CREATE USER IF NOT EXISTS 'tenant_a'@'%' IDENTIFIED BY '${TENANT_A_DB_PASSWORD}';
GRANT ${rows} ON \`tenant_a\`.* TO 'tenant_a'@'%';
GRANT ${rows} ON \`parishioner_test_a\`.* TO 'tenant_a'@'%';

CREATE USER IF NOT EXISTS 'tenant_b'@'%' IDENTIFIED BY '${TENANT_B_DB_PASSWORD}';
GRANT ${rows} ON \`tenant_b\`.* TO 'tenant_b'@'%';
GRANT ${rows} ON \`parishioner_test_b\`.* TO 'tenant_b'@'%';

CREATE USER IF NOT EXISTS 'replica_app'@'%' IDENTIFIED BY '${REPLICA_DB_PASSWORD}';
GRANT ${rows} ON \`replica\`.* TO 'replica_app'@'%';
GRANT ${rows} ON \`replica_tenant\`.* TO 'replica_app'@'%';

FLUSH PRIVILEGES;
SQL
