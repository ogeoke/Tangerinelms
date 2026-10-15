#!/usr/bin/env bash
set -e
cd /app
echo "Building the demo database (invented data)..."
php tests/cloud-docker/gen_schema.php mysql > /tmp/core.sql
php tests/cloud-docker/build_db.php /tmp/core.sql > /tmp/build.log 2>&1 || { cat /tmp/build.log; exit 1; }
php tests/preview/seed.php
php -S 127.0.0.1:8081 tests/preview/fake_model.php > /tmp/fake.log 2>&1 &
echo
echo "=================================================="
echo " Ready. Open  http://localhost:8080  in your browser"
echo "=================================================="
exec php -S 0.0.0.0:8080 tests/preview/app.php
