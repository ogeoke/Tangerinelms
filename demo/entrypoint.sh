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
touch demo/.demo_mode   # tells the demo-only menu rule in appCore/menu/menu_over.php that this is the demo site
chown -R www-data:www-data files 2>/dev/null

# the pretend AI service: answers from the course text, draws grey pictures. No outside connection.
PHP_CLI_SERVER_WORKERS=4 nohup php -S 127.0.0.1:18090 demo/ai_server.php > /tmp/ai_server.log 2>&1 &

step() {
    # runs one build step; on failure shows what it said and stops
    local name="$1"; shift
    echo "-> $name"
    "$@" > /tmp/step.out 2>&1
    local code=$?
    if [ $code -ne 0 ]; then
        echo "FAILED at: $name (exit $code). Its output:"
        tail -n 40 /tmp/step.out | cut -c1-300
        exit 1
    fi
    tail -n 3 /tmp/step.out | cut -c1-200
}

# bump this number when the build steps change: the demo is then rebuilt from scratch on the next start
DEMO_BUILD=6
if ! php demo/db.php built "$DEMO_BUILD"; then
    echo "First start: building the demo (about two minutes)..."
    step "empty the database" php demo/db.php reset
    step "write the table definitions" bash -c 'php tests/cloud-docker/gen_schema.php mysql > /tmp/core.sql && test -s /tmp/core.sql && ! grep -q "Fatal error" /tmp/core.sql || { head -c 1500 /tmp/core.sql; exit 1; }'
    step "create the tables" php tests/cloud-docker/build_db.php /tmp/core.sql
    step "run the LMS migrations" php demo/run_migrations.php
    step "relax required columns" php demo/relax_schema.php
    step "create the administrator" php demo/seed_core.php
    step "load the English texts" php demo/seed_language.php
    step "switch on the AI plugins" php demo/seed_plugins.php
    step "point the AI at the pretend AI" php demo/db.php file demo/seed_ai.sql
    step "add the invented learners and courses" php demo/seed_demo.php
    step "mark the demo as built" php demo/db.php mark "$DEMO_BUILD"
    echo "Demo built."
fi
chown -R www-data:www-data files templates/standard/script 2>/dev/null   # the LMS rewrites script/clientconfig.js with this site's own address

[ -n "${DEMO_SKIP_APACHE:-}" ] && { echo "(Apache skipped)"; exit 0; }
# Apache refuses to start when two "MPM" (worker model) modules are enabled; keep only prefork, and say what was there
echo "Apache worker modules before: $(ls /etc/apache2/mods-enabled 2>/dev/null | grep -i '^mpm_' | tr '\n' ' ')"
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
for f in load conf; do [ -e /etc/apache2/mods-available/mpm_prefork.$f ] && ln -sf /etc/apache2/mods-available/mpm_prefork.$f /etc/apache2/mods-enabled/mpm_prefork.$f; done
grep -rIl "LoadModule mpm_" /etc/apache2/apache2.conf /etc/apache2/conf-enabled /etc/apache2/sites-enabled 2>/dev/null | sed 's/^/Apache: an MPM is also loaded from /'
echo "Apache worker modules now: $(ls /etc/apache2/mods-enabled | grep -i '^mpm_' | tr '\n' ' ')"
apache2ctl -t 2>&1 | tail -3
# Listen on port 80 (what Railway's public address points at by default) and, when a different PORT is given, on that one too
if [ "$PORT" != "80" ]; then
    printf 'Listen 80\nListen %s\n' "$PORT" > /etc/apache2/ports.conf
    sed -i "s#<VirtualHost \*:80>#<VirtualHost *:80 *:${PORT}>#" /etc/apache2/sites-available/000-default.conf
fi
echo "Open the address Railway shows for this service. Sign in as demoadmin or maria.santos (passwords in demo/README-RAILWAY.md)."
exec apache2-foreground
