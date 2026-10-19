#!/usr/bin/env bash
# First start: builds the tables and the invented data in the empty database Railway gives you. Next starts: skips that and just serves.
set -u
cd "${APP_DIR:-/var/www/html}"

# Railway's MySQL add-on gives MYSQLHOST, MYSQLPORT, MYSQLUSER, MYSQLPASSWORD, MYSQLDATABASE; DB_* override them
export DB_DRIVER=mysqli
DB_HOST_ONLY="${DB_HOST:-${MYSQLHOST:-}}"
DB_PORT_ONLY="${DB_PORT:-${MYSQLPORT:-3306}}"
export DB_USER="${DB_USER:-${MYSQLUSER:-root}}"
export DB_PASS="${DB_PASS:-${MYSQLPASSWORD:-}}"
export DB_NAME="${DB_NAME:-${MYSQLDATABASE:-railway}}"
if [ -z "$DB_HOST_ONLY" ]; then
    echo "No database address. Add a MySQL service to the project and give this service the MySQL variables (see demo/README-RAILWAY.md)."
    exit 1
fi
export DB_HOST="$DB_HOST_ONLY:$DB_PORT_ONLY"
export DEMO_ADMIN_PASSWORD="${DEMO_ADMIN_PASSWORD:-DemoAdmin2026x}"
export DEMO_LEARNER_PASSWORD="${DEMO_LEARNER_PASSWORD:-DemoLearner2026x}"
PORT="${PORT:-8080}"

echo "Waiting for the database..."
php demo/db.php wait || exit 1

# the LMS's settings file, from its own template
sed -e "s#\[%-DB_TYPE-%\]#mysqli#" -e "s#\[%-DB_HOST-%\]#${DB_HOST//#/\\#}#" -e "s#\[%-DB_USER-%\]#${DB_USER//#/\\#}#" \
    -e "s#\[%-DB_PASS-%\]#${DB_PASS//#/\\#}#" -e "s#\[%-DB_NAME-%\]#${DB_NAME//#/\\#}#" \
    -e "s#\[%-SMTP_[A-Z_]*-%\]##" config_template.php > config.php
echo "APP_INSTANCE=main" > .env

mkdir -p files
chown -R www-data:www-data files 2>/dev/null

# the pretend AI service: answers from the course text, draws grey pictures. No outside connection.
PHP_CLI_SERVER_WORKERS=4 nohup php -S 127.0.0.1:18090 demo/ai_server.php > /tmp/ai_server.log 2>&1 &

if ! php demo/db.php built; then
    echo "First start: building the demo (about two minutes)..."
    set -e
    php demo/db.php reset
    php tests/cloud-docker/gen_schema.php mysql > /tmp/core.sql
    php tests/cloud-docker/build_db.php /tmp/core.sql > /tmp/build.log 2>&1 || { tail -20 /tmp/build.log; exit 1; }
    php demo/run_migrations.php
    php demo/relax_schema.php
    php demo/seed_core.php
    php demo/seed_language.php
    php demo/seed_plugins.php
    php demo/db.php file demo/seed_ai.sql
    php demo/seed_demo.php
    php demo/db.php mark
    set +e
    echo "Demo built."
fi
chown -R www-data:www-data files 2>/dev/null

[ -n "${DEMO_SKIP_APACHE:-}" ] && { echo "(Apache skipped)"; exit 0; }
sed -i "s/Listen 80/Listen ${PORT}/; s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf
echo "Open the address Railway shows for this service. Sign in as demoadmin or maria.santos (passwords in demo/README-RAILWAY.md)."
exec apache2-foreground
