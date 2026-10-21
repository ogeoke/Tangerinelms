<?php

/*
 * Regression check for Track_Object::_setCourseCompleted() idTrack collisions.
 *
 * Runs the real Track_Object code against a DISPOSABLE MySQL/MariaDB database (never the LMS one).
 *   TRACK_TEST_DSN=mysql:host=127.0.0.1;port=33081;dbname=trk TRACK_TEST_USER=root TRACK_TEST_PASS=t \
 *   php tests/track_object_collision_check.php
 * The script drops/creates its own `learning_commontrack` table.
 */

define('IN_FORMA', true);
define('_lms_', sys_get_temp_dir() . '/trk_stub_lms');
@mkdir(_lms_ . '/lib', 0777, true);
@mkdir(_lms_ . '/modules/organization', 0777, true);
file_put_contents(_lms_ . '/lib/lib.coursecompletion.php', '<?php');
file_put_contents(_lms_ . '/modules/organization/orglib.php', '<?php');
const ORGFIELDISTERMINATOR = 'terminator';

$dsn = getenv('TRACK_TEST_DSN') ?: 'mysql:host=127.0.0.1;port=33081;dbname=trk';
$pdo = new PDO($dsn, getenv('TRACK_TEST_USER') ?: 'root', getenv('TRACK_TEST_PASS') ?: 't', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!preg_match('/dbname=(trk\w*)/', $dsn)) {
    exit("Refusing to run: database name must start with 'trk'\n");
}
$GLOBALS['prefix_lms'] = 'learning';
$GLOBALS['pdo'] = $pdo;
$GLOBALS['completed_calls'] = [];

// ---- stubs for the framework pieces _setCourseCompleted() touches --------------------------------
function sql_query($q)
{
    $q = str_replace('%lms_', 'learning_', $q);

    return $GLOBALS['pdo']->query($q);
}
function sql_num_rows($r)
{
    return $r->rowCount() ?: count($r->fetchAll());
}
function sql_fetch_row($r)
{
    return $r->fetch(PDO::FETCH_NUM);
}
function errorCommunication($m)
{
    throw new RuntimeException($m);
}
class Events
{
    public static function trigger($name, $data)
    {
        return $data;
    }
}
class OrgDirDb
{
    public function __construct($c)
    {
    }

    public function getFolderById($id)
    {
        return (object) ['otherValues' => []];
    }
}
class CourseCompletion
{
    public static function onObjectCompleted($c, $u, $t)
    {
        $GLOBALS['completed_calls'][] = [$c, $u, $t];
    }
}
require __DIR__ . '/track_stubs_ns.php';

require __DIR__ . '/../appLms/class.module/track.object.php';

function reset_db(PDO $pdo)
{
    $pdo->exec('DROP TABLE IF EXISTS learning_organization');
    $pdo->exec('CREATE TABLE learning_organization (idOrg INT PRIMARY KEY, idCourse INT NOT NULL)');
    $pdo->exec('INSERT INTO learning_organization VALUES (10,1),(20,1),(30,1)');
    $pdo->exec('DROP TABLE IF EXISTS learning_commontrack');
    $pdo->exec('CREATE TABLE learning_commontrack (id BIGINT AUTO_INCREMENT PRIMARY KEY, idReference INT NOT NULL, idUser INT NOT NULL,
        idTrack INT NOT NULL, objectType VARCHAR(20) NOT NULL, firstAttempt DATETIME NULL, dateAttempt DATETIME NULL, status VARCHAR(20) NOT NULL,
        first_complete DATETIME NULL, last_complete DATETIME NULL)');
}
function seed(PDO $pdo, $ref, $user, $track, $type, $status = 'attempted', $first = null, $last = null)
{
    $pdo->prepare('INSERT INTO learning_commontrack (idReference,idUser,idTrack,objectType,status,first_complete,last_complete) VALUES (?,?,?,?,?,?,?)')
        ->execute([$ref, $user, $track, $type, $status, $first, $last]);
}
function row(PDO $pdo, $user, $track, $type)
{
    $s = $pdo->prepare('SELECT status, first_complete, last_complete FROM learning_commontrack WHERE idUser=? AND idTrack=? AND objectType=?');
    $s->execute([$user, $track, $type]);

    return $s->fetch(PDO::FETCH_ASSOC);
}
function complete($ref, $user, $track, $type, $status = 'completed')
{
    $o = (new ReflectionClass('Track_Object'))->newInstanceWithoutConstructor();
    Track_Object::$environment = 'course_lo';
    $o->idReference = $ref;
    $o->idUser = $user;
    $o->idTrack = $track;
    $o->objectType = $type;
    $o->status = $status;
    $o->_setCourseCompleted();
}

$fail = 0;
function check($label, $cond)
{
    global $fail;
    echo ($cond ? 'PASS' : 'FAIL') . "  $label\n";
    $fail += $cond ? 0 : 1;
}
$OLD = '2020-01-01 00:00:00';

// 1+2: different types AND different learners sharing idTrack=3, both orders
foreach ([['test', 'link'], ['link', 'test']] as [$first, $second]) {
    reset_db($pdo);
    seed($pdo, 10, 1, 3, 'test', 'passed', $OLD, $OLD);   // learner A, test
    seed($pdo, 20, 2, 3, 'link', 'attempted');            // learner B, link (same idTrack)
    seed($pdo, 30, 3, 3, 'scormorg', 'completed', $OLD, $OLD); // learner C, scorm (same idTrack)
    $order = $first === 'test' ? [[10, 1, 3, 'test', 'passed'], [20, 2, 3, 'link', 'completed']] : [[20, 2, 3, 'link', 'completed'], [10, 1, 3, 'test', 'passed']];
    foreach ($order as $args) {
        complete(...$args);
    }
    $t = row($pdo, 1, 3, 'test');
    $l = row($pdo, 2, 3, 'link');
    $s = row($pdo, 3, 3, 'scormorg');
    check("[$first then $second] scorm row untouched", $s['first_complete'] === $OLD && $s['last_complete'] === $OLD);
    check("[$first then $second] test first_complete preserved", $t['first_complete'] === $OLD);
    check("[$first then $second] test last_complete refreshed", $t['last_complete'] > $OLD);
    check("[$first then $second] link got first_complete = last_complete (own completion)", $l['first_complete'] !== null && $l['first_complete'] > $OLD);
}

// 3: link completion must not touch a different-type row when the link row has NULL dates
reset_db($pdo);
seed($pdo, 10, 1, 7, 'test', 'passed', $OLD, $OLD);
seed($pdo, 20, 2, 7, 'link', 'completed');
complete(20, 2, 7, 'link');
check('NULL-date link row gets first_complete', row($pdo, 2, 7, 'link')['first_complete'] !== null);
check('colliding test row untouched', row($pdo, 1, 7, 'test')['last_complete'] === $OLD);

// 4: repeated completion keeps first_complete, moves last_complete
reset_db($pdo);
seed($pdo, 20, 2, 9, 'link', 'completed');
complete(20, 2, 9, 'link');
$a = row($pdo, 2, 9, 'link');
$pdo->exec("UPDATE learning_commontrack SET last_complete='$OLD' WHERE idTrack=9");
complete(20, 2, 9, 'link');
$b = row($pdo, 2, 9, 'link');
check('repeat completion keeps first_complete', $a['first_complete'] === $b['first_complete']);
check('repeat completion advances last_complete', $b['last_complete'] > $OLD);

// 5: non-completed status writes nothing; reopen (status back to attempted) leaves dates alone
reset_db($pdo);
seed($pdo, 20, 2, 9, 'link', 'attempted', $OLD, $OLD);
complete(20, 2, 9, 'link', 'attempted');
check('non-completed status leaves dates', row($pdo, 2, 9, 'link')['last_complete'] === $OLD);

// 6: course completion hook still fires with the learner/course
$GLOBALS['completed_calls'] = [];
seed($pdo, 20, 2, 11, 'link', 'completed');
complete(20, 2, 11, 'link');
check('CourseCompletion::onObjectCompleted still called', count($GLOBALS['completed_calls']) === 1);


// 7: SOAPLMS::updateCommonTrack (real method body, extracted from soaplms.php)
$src = file_get_contents(__DIR__ . '/../appLms/modules/scorm/soaplms.php');
preg_match('/public function updateCommonTrack.*?(?=\n    public function Finish)/s', $src, $m);
eval('class SoapUnderTest { ' . $m[0] . ' }');
$pdo->exec('DROP TABLE IF EXISTS learning_scorm_tracking');
$pdo->exec('CREATE TABLE learning_scorm_tracking (idscorm_tracking INT PRIMARY KEY, idReference INT, idUser INT)');
$pdo->exec('INSERT INTO learning_scorm_tracking VALUES (5,20,2)');
reset_db($pdo);
seed($pdo, 20, 2, 5, 'scormorg', 'completed');            // the learner finishing
seed($pdo, 20, 4, 5, 'scormorg', 'completed', $OLD, $OLD); // other learner, same reference
seed($pdo, 20, 2, 5, 'test', 'passed', $OLD, $OLD);        // other type, same idTrack/learner
(new SoapUnderTest())->updateCommonTrack((object) ['idtrack' => 5]);
check('soap: own scormorg row stamped', row($pdo, 2, 5, 'scormorg')['first_complete'] > $OLD);
check('soap: other learner untouched', row($pdo, 4, 5, 'scormorg')['last_complete'] === $OLD);
check('soap: other type untouched', row($pdo, 2, 5, 'test')['last_complete'] === $OLD);
reset_db($pdo);
seed($pdo, 20, 2, 5, 'scormorg', 'incomplete');
(new SoapUnderTest())->updateCommonTrack((object) ['idtrack' => 5]);
check('soap: incomplete scorm gets no dates', row($pdo, 2, 5, 'scormorg')['first_complete'] === null);

echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit($fail ? 1 : 0);
