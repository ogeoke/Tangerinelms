#!/usr/bin/env bash
# Runs the LMS Gamification test suite against the full database matrix:
# MySQL 8.0, MariaDB 10.11 and SQL Server 2022, in throwaway Docker
# containers. See tests/README.md.
#
#   plugins/Gamification/tests/run-matrix.sh          # start servers, run, keep servers
#   GMF_KEEP=0 plugins/Gamification/tests/run-matrix.sh   # remove the servers afterwards
#
# Needs: docker, and PHP 8.1+ with ext-mysqli on the host (MySQL/MariaDB
# runs). SQL Server runs inside a PHP image that ships pdo_sqlsrv.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
PLUGIN="$(dirname "$HERE")"
REPO="$(cd "$PLUGIN/../.." && pwd)"
PASS="${GMF_TEST_PASSWORD:-Gmf_test_1!}"
NET=gmf-test-net
MSSQL_PHP_IMAGE="${GMF_MSSQL_PHP_IMAGE:-namoshek/php-mssql:8.4-cli}"

if [ ! -x "$HERE/vendor/bin/phpunit" ]; then
    composer install --no-interaction --working-dir="$HERE"
fi

start() { # name image port env...
    local name=$1 image=$2 port=$3; shift 3
    if ! docker ps --format '{{.Names}}' | grep -qx "$name"; then
        docker rm -f "$name" >/dev/null 2>&1 || true
        docker run -d --name "$name" --network "$NET" -p "127.0.0.1:$port:${CONTAINER_PORT}" "$@" "$image" >/dev/null
    fi
}

docker network create "$NET" >/dev/null 2>&1 || true
CONTAINER_PORT=3306 start gmf-test-mysql mysql:8.0 23306 -e MYSQL_ROOT_PASSWORD="$PASS"
CONTAINER_PORT=3306 start gmf-test-mariadb mariadb:10.11 23307 -e MARIADB_ROOT_PASSWORD="$PASS"
CONTAINER_PORT=1433 start gmf-test-mssql mcr.microsoft.com/mssql/server:2022-latest 21433 -e ACCEPT_EULA=Y -e MSSQL_SA_PASSWORD="$PASS"

wait_for() { # description command...
    local what=$1; shift
    for _ in $(seq 1 60); do "$@" >/dev/null 2>&1 && return 0; sleep 2; done
    echo "Timed out waiting for $what" >&2; exit 1
}
wait_for "MySQL" docker exec gmf-test-mysql mysqladmin ping -h127.0.0.1 --protocol=TCP -uroot -p"$PASS" --silent
wait_for "MariaDB" docker exec gmf-test-mariadb mariadb-admin ping -h127.0.0.1 --protocol=TCP -uroot -p"$PASS" --silent
wait_for "SQL Server" docker exec gmf-test-mssql /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P "$PASS" -C -Q "SELECT 1"

status=0
cd "$PLUGIN"
echo "=== MySQL 8.0 (unit + schema + infrastructure)"
GMF_TEST_MYSQL="host=127.0.0.1;port=23306;user=root;password=$PASS" php tests/vendor/bin/phpunit -c phpunit.xml.dist || status=1
echo "=== MariaDB 10.11 (MySQL-driver suites)"
GMF_TEST_MYSQL="host=127.0.0.1;port=23307;user=root;password=$PASS" php tests/vendor/bin/phpunit -c phpunit.xml.dist --filter '(MysqlDbTest|MysqlSchemaTest)::' || status=1
echo "=== SQL Server 2022 (MSSQL-driver suites, Forma Mssql driver over pdo_sqlsrv)"
docker run --rm --network "$NET" -v "$REPO":/app -w /app/plugins/Gamification \
    -e GMF_TEST_MSSQL="host=gmf-test-mssql,1433;user=sa;password=$PASS" \
    "$MSSQL_PHP_IMAGE" php tests/vendor/bin/phpunit -c phpunit.xml.dist --filter '(MssqlDbTest|MssqlSchemaTest)::' || status=1

if [ "${GMF_KEEP:-1}" = "0" ]; then
    docker rm -f gmf-test-mysql gmf-test-mariadb gmf-test-mssql >/dev/null
    docker network rm "$NET" >/dev/null 2>&1 || true
fi
exit $status
