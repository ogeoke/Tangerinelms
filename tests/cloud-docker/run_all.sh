#!/usr/bin/env bash
# Throwaway test databases in Docker (MySQL 8 and SQL Server 2022), schema built from the repo (no dump), invented data, then every DB test.
# Usage: bash tests/cloud-docker/run_all.sh   (from the repo root; needs docker, php 8.3 with mysqli + pdo_odbc and the MS ODBC driver 18)
set -u
cd "$(dirname "$0")/../.."
export DOCTRINE_AUTOLOAD=${DOCTRINE_AUTOLOAD:-/tmp/doctrine/vendor/autoload.php}   # composer require doctrine/orm:2.17.1 doctrine/dbal:3.7.2 in an empty folder
MYSQL_PW='TestOnly_123'; MSSQL_PW='TestOnly_123!x'
docker rm -f t-mysql t-mssql >/dev/null 2>&1
docker run -d --name t-mysql -e MYSQL_ROOT_PASSWORD=$MYSQL_PW -e MYSQL_DATABASE=lms -p 13306:3306 mysql:8.0 >/dev/null
docker run -d --name t-mssql -e ACCEPT_EULA=Y -e MSSQL_SA_PASSWORD="$MSSQL_PW" -e MSSQL_MEMORY_LIMIT_MB=2048 -p 11433:1433 mcr.microsoft.com/mssql/server:2022-latest >/dev/null
# MySQL first starts a temporary server: wait for a real login over TCP from here
for i in $(seq 1 90); do php -r 'mysqli_report(MYSQLI_REPORT_OFF); $c=@new mysqli("127.0.0.1","root",$argv[1],"lms",13306); exit($c->connect_errno?1:0);' "$MYSQL_PW" && break; sleep 2; done
for i in $(seq 1 60); do docker exec t-mssql /opt/mssql-tools18/bin/sqlcmd -C -S localhost -U sa -P "$MSSQL_PW" -Q "SELECT 1" >/dev/null 2>&1 && break; sleep 2; done
docker exec t-mssql /opt/mssql-tools18/bin/sqlcmd -C -S localhost -U sa -P "$MSSQL_PW" -Q "IF DB_ID('lms') IS NULL CREATE DATABASE lms" >/dev/null
mkdir -p tests/cloud-docker/out
php tests/cloud-docker/gen_schema.php mysql > tests/cloud-docker/out/core_mysql.sql
php tests/cloud-docker/gen_schema.php mssql > tests/cloud-docker/out/core_mssql.sql
run() { # driver host user pass
  for script in build_db run_admin_insights run_recommendations run_ai_repositories; do
    echo "---- $1: $script"
    if [ $script = build_db ]; then arg=tests/cloud-docker/out/core_${1/mysqli/mysql}.sql; else arg=; fi
    DB_DRIVER=$1 DB_HOST=$2 DB_USER=$3 DB_PASS=$4 DB_NAME=lms php tests/cloud-docker/$script.php $arg 2>&1 | cut -c1-600
  done
}
run mysqli 127.0.0.1:13306 root "$MYSQL_PW"
run mssql 127.0.0.1,11433 sa "$MSSQL_PW"
rm -f .env sql-error.log
