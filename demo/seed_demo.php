<?php
// Demo site: invented learners, three invented courses (made with the Course Creator's own course builder, so they are real LMS courses), enrolments, a little
// AI usage so the usage screen has something to show. INVENTED data only. Run once after seed_core.php and seed_plugins.php.
define('CORE', true); define('IN_TANGERINE365', true); define('_deeppath_', '../');
chdir(dirname(__DIR__));
require_once dirname(__DIR__) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
// there is no web session on the command line: an in-memory one stands in
$sm = \Tangerine365\lib\Session\SessionManager::getInstance();
$sp = new ReflectionProperty($sm, 'session');
$sp->setAccessible(true);
$sp->setValue($sm, new \Symfony\Component\HttpFoundation\Session\Session(new \Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
require_once _plugins_ . '/CourseCreator/Plugin.php';
\Plugin\CourseCreator\Plugin::bootstrap();

$acl = new Tangerine365ACLManager();
$godId = (int)$acl->getUser(false, 'demoadmin')[0];
// act as the platform administrator, as a signed-in session would
$adminUser = \Tangerine365\lib\Tangerine365User::createFormaUserFromLogin('demoadmin', getenv('DEMO_ADMIN_PASSWORD') ?: 'DemoAdmin2026x');
if (!is_object($adminUser)) { exit("cannot sign in as demoadmin\n"); }
$adminUser->loadUserSectionST();
\Tangerine365\lib\Tangerine365User::setCurrentUser($adminUser);

$learners = [['maria.santos', 'Maria', 'Santos'], ['tunde.bello', 'Tunde', 'Bello'], ['aisha.khan', 'Aisha', 'Khan'], ['jan.kowalski', 'Jan', 'Kowalski'], ['chidi.okafor', 'Chidi', 'Okafor'], ['lena.fischer', 'Lena', 'Fischer']];
$password = getenv('DEMO_LEARNER_PASSWORD') ?: 'DemoLearner2026x';
$ids = [];
foreach ($learners as [$userid, $first, $last]) {
    $existing = $acl->getUser(false, $userid);
    $id = $existing ? (int)$existing[0] : (int)$acl->registerUser($userid, $first, $last, $password, $userid . '@demo.invalid', '', '');
    if (!$existing && $id) {
        $acl->addToGroup($acl->getGroupST('/framework/level/user'), $id);
        $acl->addToGroup($acl->getGroupST('/oc_0'), $id);
        $acl->addToGroup($acl->getGroupST('/ocd_0'), $id);
    }
    $ids[$userid] = $id;
}

$courses = [
    ['Workplace Fire Safety', 'How to prevent fires, raise the alarm and get everyone out safely.', ['Know the building', 'Raise the alarm', 'Evacuate calmly'], [
        ['Getting out', [
            ['Evacuation', 'How to leave the building safely.', "## Leave calmly\nWhen the alarm sounds, stop what you are doing and leave the building by the nearest exit. Do not stop to collect your things. Walk, do not run, and help anyone who needs it on your way out.\n\n## The assembly point\nEveryone goes to the assembly point in the car park, next to the main gate. The fire warden counts everyone there and reports to the fire service. Do not go back into the building until the fire warden says it is safe.\n\n## Lifts\nDo not use the lifts during an evacuation. Use the stairs. If you cannot use the stairs, wait at a stairwell landing and tell the fire warden where you are.\n\n## Key points\n- Leave by the nearest exit.\n- Go to the assembly point in the car park.\n- Never use the lifts."],
            ['Raising the alarm', 'What to do when you find a fire.', "## Find a fire\nIf you find a fire, press the nearest red call point. This sounds the alarm for the whole building. Then leave the building. Only try to put a fire out if it is small, you have a clear way out behind you and you have been trained.\n\n## Calling the fire service\nThe reception team calls the fire service. If you are outside and no one has called, call the emergency number yourself and give the address of the site.\n\n## Key points\n- Press the nearest call point.\n- Leave the building.\n- Reception calls the fire service."],
        ]],
        ['Fire equipment', [
            ['Fire extinguishers', 'Choosing and using an extinguisher.', "## Which extinguisher\nWater extinguishers are for paper, wood and cloth. Carbon dioxide extinguishers are for electrical fires. Never use water on an electrical fire or on burning oil.\n\n## How to use one\nRemember PASS. Pull the pin. Aim at the base of the fire. Squeeze the handle. Sweep from side to side. If the fire does not go out in a few seconds, leave the building.\n\n## Key points\n- Match the extinguisher to the fire.\n- Pull, Aim, Squeeze, Sweep.\n- Your safety comes before the building."],
            ['Fire doors', 'Why fire doors must stay shut.', "## What fire doors do\nA fire door holds back smoke and flames for at least thirty minutes. This gives people time to leave. A fire door that is propped open does nothing.\n\n## Your part\nNever wedge a fire door open. If a door does not close by itself, tell the facilities team the same day.\n\n## Key points\n- Fire doors buy time.\n- Never prop them open.\n- Report doors that do not close."],
        ]],
    ]],
    ['Data Protection Basics', 'What personal data is and how to look after it every day.', ['Recognise personal data', 'Handle it safely', 'Report a breach'], [
        ['Personal data', [
            ['What counts as personal data', 'The kinds of information that identify a person.', "## Personal data\nPersonal data is any information that can identify a living person: a name, an e-mail address, a phone number, a staff number, a photograph, or an online identifier. Information that is not obviously personal can become personal when combined with other details.\n\n## Special categories\nHealth, religion, union membership and similar details need extra care. Only collect them when there is a clear reason and a clear rule that allows it.\n\n## Key points\n- If it can identify a person, it is personal data.\n- Special categories need extra care."],
            ['Keeping data safe', 'Everyday habits that protect data.', "## Everyday habits\nLock your screen when you leave your desk. Use strong passwords and never share them. Send personal data only to people who need it, and check the address before you press send.\n\n## Paper and devices\nDo not leave papers on printers or desks. Keep laptops and phones with you or locked away. Report a lost device straight away.\n\n## Key points\n- Lock your screen.\n- Check the address before sending.\n- Report lost devices at once."],
        ]],
        ['When things go wrong', [
            ['Reporting a breach', 'What to do if data is lost or sent to the wrong person.', "## What is a breach\nA breach is any loss, theft or sharing of personal data that should not have happened. Sending an e-mail to the wrong person is a breach, even if it was a mistake.\n\n## What to do\nTell your manager and the data protection officer as soon as you notice. Do not try to hide it or fix it alone. The organisation may have only 72 hours to tell the regulator, so speed matters.\n\n## Key points\n- Report at once.\n- Do not hide it.\n- The 72 hour clock starts when the organisation becomes aware."],
        ]],
    ]],
    ['Welcome to the Team', 'A first-week guide for new starters.', ['Find your way around', 'Know who to ask'], [
        ['Your first week', [
            ['Who to ask for what', 'The people who can help you settle in.', "## Your manager\nYour manager sets your goals and signs off your time. Ask them about your work, your hours and your first month's plan.\n\n## IT help desk\nThe IT help desk sorts out passwords, laptops and software. Contact them through the service portal or by phone on extension 100.\n\n## Human resources\nHuman resources can help with contracts, pay, leave and benefits. Their office is on the second floor.\n\n## Key points\n- Manager: work and plans.\n- IT help desk: devices and passwords.\n- HR: contracts, pay and leave."],
            ['Working hours and leave', 'How time, holidays and sick leave work.', "## Hours\nCore hours are ten to four. Outside core hours you may start and finish when it suits you and your team.\n\n## Annual leave\nYou have twenty five days of annual leave plus public holidays. Request leave in the staff portal at least two weeks ahead.\n\n## Sick leave\nIf you are ill, tell your manager before your start time. For more than three days a doctor's note is needed.\n\n## Key points\n- Core hours ten to four.\n- Twenty five days of leave.\n- Tell your manager early if you are ill."],
        ]],
    ]],
];

$repo = new \Plugin\CourseCreator\Draft\DraftRepository();
$service = new \Plugin\CourseCreator\Service\CourseCreatorService();
$made = [];
foreach ($courses as [$title, $description, $objectives, $modules]) {
    $exists = sql_fetch_assoc(sql_query("SELECT idCourse FROM learning_course WHERE name = '" . sql_escape_string($title) . "'"));
    if ($exists) { $made[$title] = (int)$exists['idCourse']; continue; }
    $content = ['title' => $title, 'description' => $description, 'objectives' => $objectives, 'material' => '', 'modules' => []];
    foreach ($modules as [$moduleTitle, $lessons]) {
        $l = [];
        foreach ($lessons as [$lt, $summary, $body]) { $l[] = ['title' => $lt, 'summary' => $summary, 'body' => $body]; }
        $content['modules'][] = ['title' => $moduleTitle, 'lessons' => $l];
    }
    $draftId = $repo->save(0, 'course', $godId, $content, ['pasted' => false, 'lessons' => []]);
    $built = $service->createCourse($godId, $draftId);
    $made[$title] = $built['course_id'];
    echo "$title: course " . $built['course_id'] . ', failed ' . json_encode($built['failed']) . "\n";
}
// open the courses to learners (the Course Creator leaves a new course closed, in preparation) and enrol everybody
foreach ($made as $title => $courseId) {
    sql_query("UPDATE learning_course SET status = 1, can_subscribe = 1, subscribe_method = 2 WHERE idCourse = " . (int)$courseId);
    foreach ($ids as $userid => $idst) {
        if (!sql_fetch_assoc(sql_query("SELECT idUser FROM learning_courseuser WHERE idUser = $idst AND idCourse = $courseId"))) {
            sql_query("INSERT INTO learning_courseuser (idUser, idCourse, edition_id, level, status, waiting, date_inscr) VALUES ($idst, $courseId, 0, 3, 0, 0, '" . date('Y-m-d H:i:s') . "')");
        }
    }
}
// the demo administrator is also each course's teacher (level 7), so the course's own content screens (Learning object management) open for them
foreach ($made as $title => $courseId) {
    if (!sql_fetch_assoc(sql_query("SELECT idUser FROM learning_courseuser WHERE idUser = $godId AND idCourse = $courseId"))) {
        sql_query("INSERT INTO learning_courseuser (idUser, idCourse, edition_id, level, status, waiting, date_inscr) VALUES ($godId, $courseId, 0, 7, 0, 0, '" . date('Y-m-d H:i:s') . "')");
    }
    $acl->addToGroup($acl->getGroupST('/lms/course/' . $courseId . '/subscribed/7'), $godId);
}
// a test and an FAQ in the first course, made visible, so the AI buttons inside those screens can be tried
$first = (int)reset($made);
if ($first > 0 && !sql_fetch_assoc(sql_query("SELECT idOrg FROM learning_organization WHERE idCourse = $first AND objectType = 'test'"))) {
    $t = (new \Plugin\CourseCreator\Content\TestBuilder())->create($first, 'Safety check', [
        ['question' => 'Where should you look first when a fire starts?', 'options' => ['At the nearest exit', 'At your phone', 'At the clock', 'At the ceiling'], 'answer' => 0, 'explanation' => 'Know your exit.'],
        ['question' => 'What do you do after you hear the alarm?', 'options' => ['Carry on working', 'Leave by the nearest exit', 'Wait for an e-mail', 'Hide'], 'answer' => 1, 'explanation' => 'Leave at once.'],
    ], $godId);
    sql_query('UPDATE learning_organization SET visible = 1 WHERE idOrg = ' . (int)$t['organization_id']);
    $f = (new \Plugin\CourseCreator\Content\FaqBuilder())->create($first, 'Common questions', [['question' => 'Who is the fire warden?', 'answer' => 'Ask your manager.']], $godId);
    sql_query('UPDATE learning_organization SET visible = 1 WHERE idOrg = ' . (int)$f['organization_id']);
    echo 'test ' . $t['test_id'] . ', faq ' . $f['faq_id'] . "\n";
}
echo "learners: " . json_encode($ids) . "\ncourses: " . json_encode($made) . "\n";
