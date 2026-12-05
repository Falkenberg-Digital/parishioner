#!/bin/bash
# Creates the test database and the two local tenant databases, each tenant with its own user
# (ADR-0002 item 2, ADR-0011 item 5). Every database is created as utf8mb4 although the server
# default is utf8mb3, as on the target host.
set -euo pipefail

mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
ALTER DATABASE \`${MARIADB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`${DB_TEST_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${DB_TEST_DATABASE}\`.* TO '${MARIADB_USER}'@'%';

CREATE DATABASE IF NOT EXISTS \`tenant_a\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'tenant_a'@'%' IDENTIFIED BY '${TENANT_A_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`tenant_a\`.* TO 'tenant_a'@'%';

CREATE DATABASE IF NOT EXISTS \`tenant_b\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'tenant_b'@'%' IDENTIFIED BY '${TENANT_B_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`tenant_b\`.* TO 'tenant_b'@'%';

FLUSH PRIVILEGES;
SQL
