<?php

// Development-only test data for the learner "My Skills" page (modname=mycompetences).
//
//   php bin/dev_seed_my_skills.php --user=11840            # (re)create the sample skills for that user
//   php bin/dev_seed_my_skills.php --user=11840 --remove   # remove them again
//
// Runs only when the root .env has APP_ENV=dev or APP_ENV=local. Everything goes through the real model
// (CompetencesAdm): categories and competences are created with createCategory/createCompetence, linked to
// courses with assignCourseCompetences, and awarded with assignCourseCompetencesToUser, the same call the LMS
// makes when a learner completes a course (lib.stats.php / lib.subscribe.php). Only courses the user has
// actually completed award skills; awards are then dated to that course's completion date, as they would
// have been had the links existed at the time. A few more skills are linked to courses still in progress.
//
// Seeded categories carry the description marker below; --remove deletes those categories, their
// competences and every row that points at them (course links, user awards, award history).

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
require_once _lms_ . '/lib/lib.subscribe.php';

const SEED_MARKER = '[dev-seed:my-skills]';

if (!in_array(strtolower((string) \EnvUtil::getEnv('APP_ENV')), ['dev', 'local'], true)) {
    fwrite(STDERR, "Refusing to run: APP_ENV must be dev or local.\n");
    exit(1);
}

$opts = getopt('', ['user:', 'remove']);
$idUser = (int) ($opts['user'] ?? 0);
if ($idUser <= 0) {
    fwrite(STDERR, "Usage: php bin/dev_seed_my_skills.php --user=IDST [--remove]\n");
    exit(1);
}

$lang = Lang::get();
$model = new CompetencesAdm();

function seedCategories(): array
{
    $ids = [];
    $re = sql_query("SELECT id_category FROM %lms_competence_category_lang WHERE description = '" . SEED_MARKER . "'");
    while ($re && ([$id] = sql_fetch_row($re))) {
        $ids[] = (int) $id;
    }

    return $ids;
}

function removeSeed(CompetencesAdm $model): void
{
    $cats = seedCategories();
    if (!$cats) {
        echo "No seeded skills found.\n";

        return;
    }
    $comps = [];
    $re = sql_query('SELECT id_competence FROM %lms_competence WHERE id_category IN (' . implode(',', $cats) . ')');
    while ($re && ([$id] = sql_fetch_row($re))) {
        $comps[] = (int) $id;
    }
    if ($comps) {
        $in = implode(',', $comps);
        sql_query("DELETE FROM %lms_competence_user WHERE id_competence IN ($in)");
        sql_query("DELETE FROM %lms_competence_track WHERE id_competence IN ($in)");
        sql_query("DELETE FROM %lms_competence_course WHERE id_competence IN ($in)");
        sql_query("DELETE FROM %lms_competence_required WHERE id_competence IN ($in)");
        foreach ($comps as $id) {
            $model->deleteCompetence($id);
        }
    }
    // leaf categories; deleteCategory keeps the nested-set bounds consistent
    foreach (array_reverse($cats) as $id) {
        $model->deleteCategory($id);
    }
    echo 'Removed ' . count($comps) . ' skills in ' . count($cats) . " categories.\n";
}

removeSeed($model);
if (isset($opts['remove'])) {
    exit(0);
}

// courses this user has completed (status 2), with their completion dates; only these award skills
$completed = [];
$re = sql_query('SELECT cu.idCourse, cu.date_complete FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse'
    . ' WHERE cu.idUser = ' . $idUser . ' AND cu.status = ' . _CUS_END . ' AND c.tenant_id IS NULL');
while ($re && ([$id, $date] = sql_fetch_row($re))) {
    $completed[(int) $id] = $date;
}
$enrolled = [];
$re = sql_query('SELECT cu.idCourse FROM %lms_courseuser cu JOIN %lms_course c ON c.idCourse = cu.idCourse'
    . ' WHERE cu.idUser = ' . $idUser . ' AND cu.status IN (' . _CUS_SUBSCRIBED . ',' . _CUS_BEGIN . ') AND c.tenant_id IS NULL');
while ($re && ([$id] = sql_fetch_row($re))) {
    $enrolled[(int) $id] = true;
}

// category => [name, typology, type, description, [course => score]]
// Courses 4, 7621, 4007, 3 and 2 are completed by the local admin user; 104, 106, 107, 7436 are in progress;
// 102 (Financial Accounting) is enrolled but not started.
$plan = [
    'Management' => [
        ['Project Management', 'skill', 'score', 'Plan, schedule and deliver projects on time and within budget, from scoping to closure.', [4 => 40, 4007 => 20]],
        ['Strategic Planning', 'skill', 'score', 'Translate organisational goals into measurable objectives and practical plans.', [4 => 30]],
        ['Risk Management', 'skill', 'score', 'Identify, assess and mitigate operational and financial risks.', [4007 => 40]],
    ],
    'Communication' => [
        ['Business Communication', 'skill', 'score', 'Write and present clearly to colleagues, executives and customers.', [4 => 30]],
        ['Report Writing', 'skill', 'score', 'Structure evidence-based reports with clear findings and recommendations.', [7621 => 30]],
        ['Stakeholder Engagement', 'skill', 'score', 'Build trust with stakeholders and keep them informed throughout a piece of work.', [106 => 30]],
    ],
    'Technical' => [
        ['Data Analysis', 'knowledge', 'score', 'Collect, clean and interpret data to support decisions, using spreadsheets and dashboards.', [7621 => 40]],
        ['Microsoft Dynamics CRM', 'skill', 'flag', 'Use Microsoft Dynamics CRM to manage customer records, cases and pipelines.', [7621 => 1, 107 => 1]],
    ],
    'Finance' => [
        ['Financial Accounting', 'knowledge', 'score', 'Prepare and read financial statements in line with accounting standards.', [4007 => 50]],
        ['Budget Management', 'skill', 'score', 'Set, monitor and adjust budgets, and explain variances.', [4007 => 35]],
        ['Asset & Liability Management', 'knowledge', 'score', 'Balance assets and liabilities to manage liquidity and interest-rate risk.', [104 => 40]],
        ['Financial Reporting (IFRS)', 'knowledge', 'score', 'Prepare financial statements that comply with International Financial Reporting Standards.', [102 => 40]],
    ],
    'Operations' => [
        ['Process Improvement', 'skill', 'score', 'Map processes, find waste and run improvements that stick.', [3 => 30, 2 => 25]],
        ['Quality Management', 'skill', 'score', 'Apply quality standards and controls so work is right first time.', [3 => 30]],
        ['Operational Excellence', 'skill', 'score', 'Run day-to-day operations reliably and efficiently.', [7436 => 35]],
    ],
    'Leadership' => [
        ['Team Leadership', 'attitude', 'score', 'Set direction, support and develop a team, and hold people to clear standards.', [2 => 35]],
        ['Decision Making', 'attitude', 'score', 'Weigh evidence and trade-offs and make timely, well-reasoned decisions.', [4 => 25]],
    ],
    'Compliance' => [
        ['Regulatory Compliance', 'knowledge', 'flag', 'Understand and apply the regulations that govern your role, including data protection and PII.', [7621 => 1]],
    ],
];

$langs = static fn ($name, $descr) => [$lang => ['name' => $name, 'description' => $descr]];
$awardCourses = [];
$created = 0;
foreach ($plan as $category => $skills) {
    $idCat = $model->createCategory(0, $langs($category, SEED_MARKER));
    foreach ($skills as [$name, $typology, $type, $descr, $courses]) {
        $params = new stdClass();
        $params->typology = $typology;
        $params->type = $type;
        $params->langs = $langs($name, $descr);
        $idComp = (int) $model->createCompetence($idCat, $params);
        ++$created;
        foreach ($courses as $idCourse => $score) {
            if (isset($completed[$idCourse]) || isset($enrolled[$idCourse])) {
                $model->assignCourseCompetences($idCourse, [$idComp => $score]);
                if (isset($completed[$idCourse])) {
                    $awardCourses[$idCourse] = true;
                }
            }
        }
    }
}

// award through the completion hook, oldest completion first so accumulated scores build up in order
uksort($awardCourses, static fn ($a, $b) => strcmp($completed[$a], $completed[$b]));
$seeded = [];
$re = sql_query('SELECT id_competence FROM %lms_competence WHERE id_category IN (' . implode(',', seedCategories()) . ')');
while ($re && ([$id] = sql_fetch_row($re))) {
    $seeded[] = (int) $id;
}
$in = implode(',', $seeded);
foreach (array_keys($awardCourses) as $idCourse) {
    // only this seed's links: leave competences other admins linked to the same course alone
    $links = $model->getCourseCompetences($idCourse, true);
    $foreign = array_diff(array_keys($links), $seeded);
    if ($foreign) {
        fwrite(STDERR, "Course $idCourse also awards existing competences (" . implode(',', $foreign) . "); skipped to leave them untouched.\n");
        continue;
    }
    $model->assignCourseCompetencesToUser($idCourse, $idUser);
    $date = $completed[$idCourse];
    // date the award to the course completion, as the hook would have at the time
    sql_query("UPDATE %lms_competence_track SET date_assignment = '$date' WHERE id_user = $idUser AND id_course = $idCourse AND operation = 'course_finish' AND id_competence IN ($in)");
    sql_query("UPDATE %lms_competence_user cu JOIN %lms_competence_course cc ON cc.id_competence = cu.id_competence AND cc.id_course = $idCourse"
        . " SET cu.last_assign_date = '$date' WHERE cu.id_user = $idUser AND cu.id_competence IN ($in)");
}

[$awarded] = sql_fetch_row(sql_query("SELECT COUNT(*) FROM %lms_competence_user WHERE id_user = $idUser AND score_got > 0 AND id_competence IN ($in)"));
echo "Created $created skills in " . count($plan) . " categories; $awarded awarded to user $idUser from " . count($awardCourses) . " completed courses.\n";
