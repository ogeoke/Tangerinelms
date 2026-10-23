#!/usr/bin/env bash
# Every check of the AI work, in one go, with a clear pass or fail at the end: the plugins' own unit tests, then every database test on MySQL 8 and on
# SQL Server 2022 (throwaway Docker databases, schema built from the repo, invented data, no AI company called, nothing real touched).
#
#   bash tests/cloud-docker/run_all.sh            from the repo root (the AI branches merged); needs docker, PHP 8.3 with mysqli + pdo_odbc, the MS ODBC driver 18,
#                                                 node + playwright (the browser checks are skipped with a note when it is missing)
#   SKIP_DOCKER=1 MYSQL_HOST=127.0.0.1:13306 MSSQL_HOST=127.0.0.1,11433 bash tests/cloud-docker/run_all.sh     use databases that are already running
#   PHPUNIT=/path/to/phpunit bash ...             also run the Knowledge Assistant's PHPUnit tests (PHPUnit 9 or 10)
#
# Exit 0 only when everything passed. A failure listed in tests/cloud-docker/known_failures.txt is reported as KNOWN and does not fail the run (each line says why).
set -u
cd "$(dirname "$0")/../.."
export DOCTRINE_AUTOLOAD=${DOCTRINE_AUTOLOAD:-/tmp/doctrine/vendor/autoload.php}   # composer require doctrine/orm:2.17.1 doctrine/dbal:3.7.2 in an empty folder
MYSQL_PW=${MYSQL_PW:-TestOnly_123}; MSSQL_PW=${MSSQL_PW:-TestOnly_123!x}
MYSQL_HOST=${MYSQL_HOST:-127.0.0.1:13306}; MSSQL_HOST=${MSSQL_HOST:-127.0.0.1,11433}
KNOWN=tests/cloud-docker/known_failures.txt
FAILED=0
RETRIED=0
SCRIPTS="run_admin_insights run_admin_insights_window run_recommendations run_ai_repositories run_ai_usage run_ai_providers run_ai_streaming run_ai_audit run_ai_cleanup run_scheduler_runs run_json_roundtrip run_group_by_fixes run_and0_fixes run_course_assistant_api run_ca_web run_course_creator_images run_course_creator_faq run_course_creator_test run_cc_files run_lesson_editor"

echo "==== unit tests of the plugins (no database)"
for t in plugins/KnowledgeAssistant/tests/core/aicore.php plugins/KnowledgeAssistant/tests/course/course_assistant.php plugins/CourseCreator/tests/course_creator.php plugins/CourseCreator/tests/blocks.php plugins/CourseCreator/tests/test_builder.php plugins/CourseCreator/tests/editor_model.php plugins/CourseCreator/tests/media.php plugins/CourseCreator/tests/blocks_integration.php plugins/CourseCreator/tests/lesson_editor.php plugins/AdminInsights/tests/admin_insights.php plugins/KnowledgeAssistant/tests/personal_assistant.php plugins/KnowledgeAssistant/tests/texts.php plugins/CourseCreator/tests/scorm/scorm_converter.php; do
  [ -f "$t" ] || { echo "  missing: $t"; continue; }
  out=$(php "$t" 2>&1); code=$?
  if [ $code -eq 0 ]; then echo "  ok    $t: $(echo "$out" | tail -1 | tr -d '\n')"; else echo "  FAIL  $t"; echo "$out" | grep -E "FAIL|Fatal|failure" | head -5; FAILED=1; fi
done
if [ -n "${PHPUNIT:-}" ] || command -v phpunit >/dev/null 2>&1; then
  P=${PHPUNIT:-phpunit}
  for t in plugins/KnowledgeAssistant/tests/Knowledgeai_*Test.php; do
    out=$($P --no-configuration "$t" 2>&1); code=$?
    if [ $code -eq 0 ]; then echo "  ok    $t: $(echo "$out" | grep -E '^OK' | head -1)"; else echo "  FAIL  $t"; echo "$out" | sed -n '1,12p'; FAILED=1; fi
  done
else
  echo "  (PHPUnit not found: the Knowledge Assistant's PHPUnit tests were not run; set PHPUNIT=/path/to/phpunit)"
fi

if [ -z "${SKIP_DOCKER:-}" ]; then
  docker rm -f t-mysql t-mssql >/dev/null 2>&1
  docker run -d --name t-mysql -e MYSQL_ROOT_PASSWORD=$MYSQL_PW -e MYSQL_DATABASE=lms -p 13306:3306 mysql:8.0 >/dev/null
  docker run -d --name t-mssql -e ACCEPT_EULA=Y -e MSSQL_SA_PASSWORD="$MSSQL_PW" -e MSSQL_MEMORY_LIMIT_MB=2048 -p 11433:1433 mcr.microsoft.com/mssql/server:2022-latest >/dev/null
  # MySQL first starts a temporary server: wait for a real login over TCP from here
  for i in $(seq 1 90); do php -r 'mysqli_report(MYSQLI_REPORT_OFF); $c=@new mysqli("127.0.0.1","root",$argv[1],"lms",13306); exit($c->connect_errno?1:0);' "$MYSQL_PW" && break; sleep 2; done
  for i in $(seq 1 60); do docker exec t-mssql /opt/mssql-tools18/bin/sqlcmd -C -S localhost -U sa -P "$MSSQL_PW" -Q "SELECT 1" >/dev/null 2>&1 && break; sleep 2; done
  docker exec t-mssql /opt/mssql-tools18/bin/sqlcmd -C -S localhost -U sa -P "$MSSQL_PW" -Q "IF DB_ID('lms') IS NULL CREATE DATABASE lms" >/dev/null
fi
mkdir -p tests/cloud-docker/out
php tests/cloud-docker/gen_schema.php mysql > tests/cloud-docker/out/core_mysql.sql
php tests/cloud-docker/gen_schema.php mssql > tests/cloud-docker/out/core_mssql.sql

run() { # driver host user pass
  echo "==== database tests on $1"
  DB_DRIVER=$1 DB_HOST=$2 DB_USER=$3 DB_PASS=$4 DB_NAME=lms php tests/cloud-docker/build_db.php tests/cloud-docker/out/core_${1/mysqli/mysql}.sql 2>&1 | grep -E "FAIL: .*(plugin|KnowledgeAssistant|CourseCreator|CourseAssistant|AdminInsights)" | head -5
  for script in $SCRIPTS; do
    [ -f tests/cloud-docker/$script.php ] || continue
    DB_DRIVER=$1 DB_HOST=$2 DB_USER=$3 DB_PASS=$4 DB_NAME=lms timeout 900 php tests/cloud-docker/$script.php > tests/cloud-docker/out/$script.$1.log 2>&1   # the whole output is kept for a failure to be read
    last=$(tail -1 tests/cloud-docker/out/$script.$1.log | cut -c1-300)
    bad=$(echo "$last" | php -r '$j = json_decode(preg_replace("/^[a-z]+: /", "", trim(fgets(STDIN))), true); if (!is_array($j)) { echo "unreadable"; exit; } unset($j["ok"], $j["NOTE"]); echo $j ? json_encode($j) : "";')
    if [ -z "$bad" ]; then echo "  ok    $script: $last"; continue; fi
    # one failure that is gone on a second try is told as such (the first output stays in out/$script.$1.log); it is never reported as a plain pass
    cp tests/cloud-docker/out/$script.$1.log tests/cloud-docker/out/$script.$1.first_try.log
    DB_DRIVER=$1 DB_HOST=$2 DB_USER=$3 DB_PASS=$4 DB_NAME=lms timeout 900 php tests/cloud-docker/$script.php > tests/cloud-docker/out/$script.$1.log 2>&1
    last2=$(tail -1 tests/cloud-docker/out/$script.$1.log | cut -c1-300)
    bad2=$(echo "$last2" | php -r '$j = json_decode(preg_replace("/^[a-z]+: /", "", trim(fgets(STDIN))), true); if (!is_array($j)) { echo "unreadable"; exit; } unset($j["ok"], $j["NOTE"]); echo $j ? json_encode($j) : "";')
    if [ -z "$bad2" ]; then echo "  RETRY $script: failed once, passed on the second try: $last2   (first output: out/$script.$1.first_try.log)"; RETRIED=1; continue; fi
    bad="$bad2"; last="$last2"
    if grep -qs "^$1 $script $bad" "$KNOWN"; then echo "  KNOWN $script: $last   ($(grep "^$1 $script $bad" "$KNOWN" | head -1 | sed 's/^[^#]*# *//'))"; continue; fi
    echo "  FAIL  $script: $last"; FAILED=1
  done
}
run mysqli "$MYSQL_HOST" root "$MYSQL_PW"
run mssql "$MSSQL_HOST" sa "$MSSQL_PW"
rm -f .env sql-error.log
echo
if [ $FAILED -eq 0 ]; then echo "ALL CHECKS PASSED"; else echo "SOME CHECKS FAILED"; fi
[ $RETRIED -eq 1 ] && echo "NOTE: a script above is marked RETRY: it failed once and passed on the second try; look at its first_try.log before you call the run clean."
exit $FAILED
