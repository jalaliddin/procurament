#!/bin/bash
# Development/test uchun alohida test bazasi. Production’da (MYSQL_CREATE_TEST_DB=false) yaratilmaydi.
set -e
if [ "${MYSQL_CREATE_TEST_DB:-true}" != "true" ]; then
  echo "procurament: test bazasi yaratilmadi (MYSQL_CREATE_TEST_DB=${MYSQL_CREATE_TEST_DB})"
  exit 0
fi
mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`procurament_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SQL
if [ -n "${MYSQL_USER}" ]; then
  mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" -e "GRANT ALL PRIVILEGES ON \`procurament_test\`.* TO '${MYSQL_USER}'@'%'; FLUSH PRIVILEGES;"
fi
