<?php

// Development-only sample data for the learner Gamification pages, so the UI can be reviewed with real-looking data.
//
//   php bin/dev_seed_gamification.php --tenant=95       # a Cloud tenant id, or "enterprise" for the main site
//   php plugins/Gamification/tools/process-events.php run --tenant=95 --limit=5000   # then award the queued events
//   php bin/dev_seed_gamification.php --tenant=95 --finish   # then recount achievements, rebuild streaks, redeem
//
// Runs only when the root .env has APP_ENV=dev or APP_ENV=local. Safe to run again: learners, polls, quizzes and
// rewards are looked up by name first, and the queued events are de-duplicated by the outbox.
//
// What it does, through the plugin's own code paths:
// - the scope's default Gamification configuration must exist (plugins/Gamification/tools/defaults.php seed);
// - adds sample learners to the tenant (up to SAMPLE_LEARNERS), next to its existing learners;
// - moves the activation date of the scope's rules and achievements 60 days back: they only count activity completed
//   after they became active (historical protection), and the sample activity is spread over the last 40 days;
// - enables the default challenges;
// - queues LMS events (daily sign-ins, learning objects, courses, tests, certificates) with their completion times,
//   for the event worker: rules, achievements, badges, levels, streaks and challenges then award them as in production;
// - creates polls, quizzes and rewards, then has the learners vote, take the quizzes and redeem a reward.

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../');

require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
require_once _plugins_ . '/Gamification/src/bootstrap.php';

use Plugin\Gamification\Events\Actor;
use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\Tangerine365TenantRegistry;
use Plugin\Gamification\Infrastructure\TenantScope;
use Plugin\Gamification\Repositories\OutboxRepository;
use Plugin\Gamification\Repositories\QuizRepository;
use Plugin\Gamification\Services\AchievementEvaluator;
use Plugin\Gamification\Services\ChallengeCatalogService;
use Plugin\Gamification\Services\PollCatalogService;
use Plugin\Gamification\Services\PollResponseService;
use Plugin\Gamification\Services\QuizAttemptService;
use Plugin\Gamification\Services\QuizCatalogService;
use Plugin\Gamification\Services\RedemptionService;
use Plugin\Gamification\Services\RewardCatalogService;
use Plugin\Gamification\Services\RewardImageStorage;
use Plugin\Gamification\Services\SettingsService;
use Plugin\Gamification\Services\StreakTracker;
use Plugin\Gamification\Services\TerminologyService;

const SAMPLE_LEARNERS = [
    ['ada.okafor', 'Ada', 'Okafor'], ['bayo.adeyemi', 'Bayo', 'Adeyemi'], ['chiamaka.eze', 'Chiamaka', 'Eze'],
    ['dapo.bello', 'Dapo', 'Bello'], ['efe.musa', 'Efe', 'Musa'], ['funmi.ade', 'Funmi', 'Ade'],
];

if (!in_array(strtolower((string) \EnvUtil::getEnv('APP_ENV')), ['dev', 'local'], true)) {
    fwrite(STDERR, "Refusing to run: APP_ENV must be dev or local.\n");
    exit(1);
}

$opts = getopt('', ['tenant:']);
if (empty($opts['tenant'])) {
    fwrite(STDERR, "Usage: php bin/dev_seed_gamification.php --tenant=<id>|enterprise\n");
    exit(2);
}

$system = Db::system();
$db = $system->withScope(TenantScope::forCommandLine((string) $opts['tenant'], new Tangerine365TenantRegistry($system)));
$tenantId = $db->scope()->tenantId();
$tenantSql = $tenantId === null ? 'tenant_id IS NULL' : 'tenant_id = ' . (int) $tenantId;

if ((int) $db->scalar('SELECT COUNT(*) FROM {achievements} WHERE {tenant}') === 0) {
    fwrite(STDERR, "No Gamification configuration in this scope yet: run plugins/Gamification/tools/defaults.php seed first.\n");
    exit(1);
}

$say = static function (string $line): void {
    echo $line, "\n";
};

// ---------------------------------------------------------------- learners
$acl = \Tangerine365\lib\Tangerine365::getAclManager();
$orgId = (int) ($tenantId ?? 0);
$orgCode = $tenantId === null ? '' : (string) sql_fetch_row(sql_query('SELECT orgCode FROM core_domain_configs WHERE orgId = ' . $orgId))[0];
foreach (SAMPLE_LEARNERS as [$username, $first, $last]) {
    $userid = ($orgCode !== '' ? $orgCode . '/' : '') . $username;
    if ($acl->getUser(false, $userid)) {
        continue;
    }
    $idst = $acl->registerUser($userid, $first, $last, bin2hex(random_bytes(12)), $username . '@example.test', '', '', false, false, '', '', false, false, false, false, $tenantId, 1);
    if (!$idst) {
        continue;
    }
    if ($tenantId !== null) {
        sql_query('UPDATE core_user SET tenant_id = ' . $orgId . ' WHERE idst = ' . (int) $idst);
    }
    foreach ([ADMIN_GROUP_USER, '/oc_0', '/ocd_0', '/oc_' . $orgId, '/ocd_' . $orgId] as $group) {
        $acl->addToGroup($acl->getGroupST($group), $idst);
    }
}

// the scope's learners (not its admins), most recently created last
$learners = [];
$res = sql_query('SELECT u.idst, u.firstname FROM core_user u WHERE u.' . $tenantSql . ' AND u.valid = 1'
    . ' AND u.idst NOT IN (SELECT m.idstMember FROM core_group_members m JOIN core_group g ON g.idst = m.idst'
    . " WHERE g.groupid IN ('/framework/level/admin', '/framework/level/godadmin')) ORDER BY u.idst");
while ($res && ($row = sql_fetch_assoc($res))) {
    $learners[] = (int) $row['idst'];
}
$say(count($learners) . ' learners');

// ------------------------------------------------- activation and challenges
$since = gmdate('Y-m-d H:i:s', strtotime('-60 days'));
foreach (['rules', 'achievements'] as $table) {
    $db->execute('UPDATE {' . $table . '} SET active_since = :s WHERE {tenant} AND active_since IS NOT NULL', ['s' => $since]);
}
$challenges = new ChallengeCatalogService($db);
foreach ($db->select('SELECT id FROM {challenges} WHERE {tenant} AND status = :s AND archived_at IS NULL', ['s' => 'disabled']) as $c) {
    $challenges->setEnabled((int) $c['id'], true, 0);
}

// -------------------------------------------------------------------- events
// the scope's courses and their learning objects, as the activity
$courses = [];
$res = sql_query('SELECT idCourse FROM learning_course WHERE ' . $tenantSql . ' ORDER BY idCourse');
while ($res && ($row = sql_fetch_row($res))) {
    $courses[] = (int) $row[0];
}
$objects = [];
$tests = []; // course id => the course's test learning objects, [idOrg, idTest]
$res = sql_query('SELECT idOrg, idCourse, objectType, idResource FROM learning_organization WHERE idCourse IN (' . implode(',', $courses ?: [0]) . ") AND objectType <> ''");
while ($res && ($row = sql_fetch_assoc($res))) {
    $objects[] = ['lo_id' => (int) $row['idOrg'], 'course_id' => (int) $row['idCourse'], 'lo_type' => (string) $row['objectType']];
    if ($row['objectType'] === 'test') {
        $tests[(int) $row['idCourse']][] = [(int) $row['idOrg'], (int) $row['idResource']];
    }
}

// The LMS records behind the events: achievements count these (completed enrolments, LO tracking, passed course
// tests, issued certificates), the XP rules count the events. Each is written once.
require_once _lms_ . '/lib/lib.subscribe.php';
$subscribe = new CourseSubscribe_Management();
$sqlDate = static fn(DateTimeImmutable $at): string => $at->format('Y-m-d H:i:s');
$exists = static fn(string $sql): bool => ($r = sql_query($sql)) && sql_num_rows($r);
$lmsComplete = static function (int $course, int $user, DateTimeImmutable $at) use ($subscribe, $sqlDate, $exists): void {
    if (!$exists("SELECT 1 FROM learning_courseuser WHERE idUser = $user AND idCourse = $course")) {
        $subscribe->subscribeUser($user, $course, 3);
    }
    $when = $sqlDate($at);
    sql_query("UPDATE learning_courseuser SET status = 2, date_complete = '$when', date_first_access = COALESCE(date_first_access, '$when') WHERE idUser = $user AND idCourse = $course AND status <> 2");
};
$lmsTrack = static function (array $lo, int $user, DateTimeImmutable $at) use ($sqlDate, $exists): void {
    if (!$exists("SELECT 1 FROM learning_commontrack WHERE idReference = {$lo['lo_id']} AND idUser = $user")) {
        $when = $sqlDate($at);
        sql_query("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, dateAttempt, status, firstAttempt, first_complete, last_complete)"
            . " VALUES ({$lo['lo_id']}, $user, 0, '" . sql_escape_string($lo['lo_type']) . "', '$when', 'completed', '$when', '$when', '$when')");
    }
};
$lmsTest = static function (array $test, int $user, DateTimeImmutable $at, int $score) use ($sqlDate, $exists): void {
    [$lo, $idTest] = $test;
    if (!$exists("SELECT 1 FROM learning_testtrack WHERE idUser = $user AND idTest = $idTest")) {
        $when = $sqlDate($at);
        sql_query("INSERT INTO learning_testtrack (idUser, idReference, idTest, date_attempt, date_attempt_mod, date_end_attempt, last_page_seen, last_page_saved, number_of_save, number_of_attempt, score, bonus_score, score_status, comment)"
            . " VALUES ($user, $lo, $idTest, '$when', '$when', '$when', 0, 0, 0, 1, $score, 0, 'passed', '')");
    }
};
$lmsCertify = static function (int $course, int $user, DateTimeImmutable $at) use ($sqlDate, $exists): int {
    if (!$exists("SELECT 1 FROM learning_certificate_assign WHERE id_course = $course AND id_user = $user")) {
        sql_query("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date, cert_file) VALUES (2, $course, $user, '" . $sqlDate($at) . "', '')");
    }
    return (int) sql_fetch_row(sql_query("SELECT id FROM learning_certificate_assign WHERE id_course = $course AND id_user = $user"))[0];
};

$outbox = new OutboxRepository($db);
$queued = 0;
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$events = []; // every sample event, also those queued on an earlier run, for the streak days in --finish
$queue = static function (string $name, int $user, DateTimeImmutable $at, array $fields = [], string $occurrence = '') use ($outbox, &$queued, &$events, $now): void {
    // the learner's own activity: streak days are recorded only for events a learner caused
    $event = NormalizedEvent::create($name, $user, $at, $fields, $occurrence)->withCompletedAt($at)->withActor(Actor::user($user));
    $events[] = $event;
    if ($outbox->enqueue($event, null, $now) !== null) {
        $queued++;
    }
};

$today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$latest = $now->modify('-1 minute'); // today's activity never later than now
foreach ($learners as $i => $user) {
    // a different activity level per learner, so the leaderboard, levels and badges vary; the first learner (the one
    // usually signed in for review) gets a lot, so most tabs show unlocked items next to items still in progress
    $level = $i === 0 ? 9 : max(1, 8 - $i);
    $streakDays = min(40, 3 + $level * 4);
    mt_srand($user); // the same sample activity on every run
    for ($d = $streakDays - 1; $d >= 0; $d--) {
        $day = $today->modify('-' . $d . ' days');
        $queue('user.login', $user, min($day->setTime(8, 30), $latest), [], 'login-' . $day->format('Ymd'));
        if ($objects && mt_rand(0, 9) < 6 + intdiv($level, 3)) {
            $lo = $objects[mt_rand(0, count($objects) - 1)];
            $at = min($day->setTime(10, mt_rand(0, 59)), $latest);
            $lmsTrack($lo, $user, $at);
            $queue('lo.completed', $user, $at, $lo);
        }
    }
    foreach (array_slice($courses, 0, min(count($courses), $level + 1)) as $n => $course) {
        $at = min($today->modify('-' . max(0, $streakDays - 3 - $n * 3) . ' days')->setTime(15, 0), $latest);
        $lmsComplete($course, $user, $at);
        $queue('course.completed', $user, $at, ['course_id' => $course]);
        foreach ($tests[$course] ?? [] as $k => $test) {
            $score = ($n + $k) % 3 === 0 ? 100 : 75 + 5 * (($n + $k) % 4);
            $lmsTest($test, $user, $at->modify('-1 hour'), $score);
            $queue('test.passed', $user, $at->modify('-1 hour'), ['test_id' => $test[1], 'course_id' => $course, 'score' => (float) $score, 'attempt' => 1], 'test-' . $test[1]);
        }
        if ($n % 2 === 0) {
            $certificate = $lmsCertify($course, $user, $at);
            $queue('certificate.earned', $user, $at, ['certificate_id' => $certificate, 'course_id' => $course]);
        }
    }
}
$say($queued . ' events queued');

// --------------------------------------------------------- polls and quizzes
$start = $today->format('Y-m-d');
$end = $today->modify('+30 days')->format('Y-m-d');
$terms = TerminologyService::fromSettings(new SettingsService($db));

$pollCatalog = new PollCatalogService($db);
$pollIds = [];
foreach ([
    ['question' => 'Which learning format do you prefer?', 'type' => 'single_choice', 'options' => ['Short videos', 'Reading material', 'Live sessions', 'Hands-on exercises'], 'xp' => '20'],
    ['question' => 'Which topics should we add next?', 'type' => 'multiple_choice', 'options' => ['Data protection', 'Leadership', 'Customer service', 'Digital skills'], 'max_selections' => '2', 'xp' => '25'],
    ['question' => 'How would you rate this quarter\'s training?', 'type' => 'rating_scale', 'options' => [], 'low_label' => 'Poor', 'high_label' => 'Excellent', 'xp' => '15'],
] as $p) {
    $id = (int) $db->scalar('SELECT id FROM {polls} WHERE {tenant} AND question = :q AND archived_at IS NULL', ['q' => $p['question']]);
    if ($id === 0) {
        $id = $pollCatalog->create([
            'question' => $p['question'], 'description' => 'Help us shape the learning programme.', 'type' => $p['type'],
            'options' => json_encode($p['options']), 'max_selections' => $p['max_selections'] ?? '', 'low_label' => $p['low_label'] ?? '', 'high_label' => $p['high_label'] ?? '',
            'start_date' => $start, 'end_date' => $end, 'xp' => $p['xp'], 'anonymous' => '0', 'show_results' => '1',
        ], 0);
    }
    $pollIds[$id] = $p['type'];
}
$polls = new PollResponseService($db, $terms);
foreach ($learners as $i => $user) {
    foreach (array_keys($pollIds) as $n => $pollId) {
        if (($i + $n) % 3 === 2 || $i === 0 && $n === 2) {
            continue; // leave some polls open, also for the first learner
        }
        $options = array_map('intval', array_column($db->select('SELECT id FROM {poll_options} WHERE {tenant} AND poll_id = :p ORDER BY sort_order', ['p' => $pollId]), 'id'));
        $answer = $pollIds[$pollId] === 'rating_scale' ? ['rating' => (string) (3 + $i % 3)] : ['options' => array_slice($options, $i % max(1, count($options) - 1), $pollIds[$pollId] === 'multiple_choice' ? 2 : 1)];
        try {
            $polls->respond($pollId, $user, $answer);
        } catch (\Throwable $e) {
            // already answered on an earlier run
        }
    }
}

$quizCatalog = new QuizCatalogService($db);
$quizIds = [];
foreach ([
    ['title' => 'Data Protection Basics', 'questions' => [
        ['prompt' => 'Which of these is personal data?', 'options' => ['An email address', 'A company logo', 'A public holiday date'], 'correct' => 0],
        ['prompt' => 'Who should you report a data breach to?', 'options' => ['Nobody', 'Your data protection officer', 'Social media'], 'correct' => 1],
        ['prompt' => 'A strong password is…', 'options' => ['Your name', '123456', 'Long and unique'], 'correct' => 2],
    ]],
    ['title' => 'Workplace Safety Check', 'questions' => [
        ['prompt' => 'What do you do first when the fire alarm sounds?', 'options' => ['Leave by the nearest exit', 'Finish your work', 'Use the lift'], 'correct' => 0],
        ['prompt' => 'Where is first-aid equipment kept?', 'options' => ['Nowhere', 'At marked first-aid points', 'In a locked office'], 'correct' => 1],
    ]],
] as $q) {
    $id = (int) $db->scalar('SELECT id FROM {quizzes} WHERE {tenant} AND title = :t AND archived_at IS NULL', ['t' => $q['title']]);
    if ($id === 0) {
        $id = $quizCatalog->create([
            'title' => $q['title'], 'description' => 'A short knowledge check.', 'questions' => json_encode($q['questions']),
            'pass_score' => '60', 'attempts_allowed' => '3', 'time_unit' => 'unlimited', 'time_limit' => '', 'xp_reward' => '50', 'perfect_bonus' => '20',
            'start_date' => $start, 'end_date' => $end, 'badge' => '', 'leaderboard' => '1',
        ], 0);
        try {
            $quizCatalog->activate($id, 0);
        } catch (\Throwable $e) {
            // created active already
        }
    }
    $quizIds[] = $id;
}
$attempts = new QuizAttemptService($db, $terms);
$quizRepo = new QuizRepository($db);
foreach ($learners as $i => $user) {
    foreach ($quizIds as $n => $quizId) {
        if ($i === 0 && $n === 1 || ($i + $n) % 4 === 3) {
            continue; // some quizzes still to take
        }
        if ((int) $db->scalar('SELECT COUNT(*) FROM {quiz_attempts} WHERE {tenant} AND quiz_id = :q AND user_id = :u', ['q' => $quizId, 'u' => $user]) > 0) {
            continue;
        }
        $answers = [];
        foreach ($quizRepo->questions($quizId, true) as $k => $question) {
            $right = array_values(array_filter($question['options'], static fn($o) => $o['is_correct']))[0]['id'];
            $wrong = array_values(array_filter($question['options'], static fn($o) => !$o['is_correct']))[0]['id'];
            $answers[$question['id']] = ($i + $k) % 4 === 3 ? $wrong : $right; // mostly right, some perfect scores
        }
        try {
            $run = $attempts->start($quizId, $user);
            $attempts->submit($quizId, $user, $run['run'], $answers);
        } catch (\Throwable $e) {
            fwrite(STDERR, 'quiz ' . $quizId . ' for ' . $user . ': ' . $e->getMessage() . "\n");
        }
    }
}

// ------------------------------------------------------------------- rewards
$rewardCatalog = new RewardCatalogService($db, RewardImageStorage::forTenant($tenantId));
$rewardIds = [];
foreach ([
    ['name' => 'Branded notebook', 'description' => 'A notebook for your learning notes.', 'reward_type' => 'physical', 'points_cost' => '150', 'stock_remaining' => '25'],
    ['name' => 'Lunch with a mentor', 'description' => 'An hour with a senior colleague of your choice.', 'reward_type' => 'custom', 'points_cost' => '400', 'stock_remaining' => ''],
    ['name' => 'Extra day of study leave', 'description' => 'One day to focus on a course of your choice.', 'reward_type' => 'custom', 'points_cost' => '1200', 'stock_remaining' => '5', 'min_level' => '3'],
    ['name' => 'Conference ticket', 'description' => 'A ticket to an industry conference.', 'reward_type' => 'physical', 'points_cost' => '3000', 'stock_remaining' => '2'],
] as $r) {
    $id = (int) $db->scalar('SELECT id FROM {rewards} WHERE {tenant} AND name = :n AND archived_at IS NULL', ['n' => $r['name']]);
    $rewardIds[] = $id ?: $rewardCatalog->create($r + ['max_per_learner' => '', 'active' => '1'], null, 0);
}
$redemptions = new RedemptionService($db);
$say(count($pollIds) . ' polls, ' . count($quizIds) . ' quizzes, ' . count($rewardIds) . ' rewards');

if (!in_array('--finish', $argv, true)) {
    $say('Next: php plugins/Gamification/tools/process-events.php run --tenant=' . $opts['tenant'] . ' --limit=5000');
    $say('Then: php bin/dev_seed_gamification.php --tenant=' . $opts['tenant'] . ' --finish');
    exit(0);
}

// --finish, once the worker has processed the events: the streak days of the sample activity (the worker records them
// only for events it processes live), achievements counted again from the LMS records (an event only re-counts its
// own kind) and the streak summaries rebuilt, then redemptions with the points earned
$tracker = new StreakTracker($db);
foreach ($events as $event) {
    $tracker->onEvent($event); // records the learner's day for qualifying activity; a day already recorded stays as it is
}
$evaluator = new AchievementEvaluator($db);
foreach ($learners as $user) {
    $evaluator->evaluate($user, $now);
}
passthru(PHP_BINARY . ' ' . escapeshellarg(_plugins_ . '/Gamification/tools/streaks.php') . ' rebuild --tenant=' . escapeshellarg((string) $opts['tenant']));
foreach ($learners as $i => $user) {
    if ($i % 2 === 1 || (int) $db->scalar('SELECT COUNT(*) FROM {reward_redemptions} WHERE {tenant} AND user_id = :u', ['u' => $user]) > 0) {
        continue;
    }
    try {
        $h = bin2hex(random_bytes(16)); // a version 4 UUID, as the learner page sends
        $uuid = substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-a' . substr($h, 17, 3) . '-' . substr($h, 20, 12);
        $redemptions->submit($user, $rewardIds[$i % 2], $uuid, 'Sample redemption');
    } catch (\Throwable $e) {
        fwrite(STDERR, 'redemption for ' . $user . ': ' . $e->getMessage() . "\n");
    }
}
// the sample's notifications count as seen, so reviewing a page doesn't start with a stack of toasts
$seen = $now->format('Y-m-d H:i:s');
$db->execute('UPDATE {notifications} SET shown_at = :t, dismissed_at = :t WHERE {tenant} AND dismissed_at IS NULL', ['t' => $seen]);
$say('Done.');
