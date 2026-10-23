<?php
// Calls the real LMS functions that contain the "AND 0" / "WHERE 0" conditions, in the situation that takes that branch.
// Usage (DB_* set): php run_and0_fixes.php out/and0_<label>_<driver>.json
require __DIR__ . '/harness.php';

wipe();
$GLOBALS['framework']['visuItem'] = 25;
$W = world('m', null);
set_tenant(null);
$zero = mkuser('zeroadm', null);          // an administrator with no learners and no courses assigned
$user = $W['l6'];                         // a plain learner who belongs to no catalogue
$quiet = function (callable $f) { ob_start(); try { return $f(); } finally { ob_end_clean(); } };

// ---- CourseAlms::loadCourse (already fixed in the first commit)
check('CourseAlms', 'loadCourse: administrator with no courses', function () use ($zero) {
    set_user($zero, ADMIN_GROUP_ADMIN);
    require_once _lms_ . '/admin/models/CourseAlms.php';
    $r = (new CourseAlms())->loadCourse(0, 10, 'c.name', 'ASC', []);

    return $r && !sql_fetch_assoc($r) ? true : 'rows or no result';
});

// ---- DashboardAdm: 11 charts, administrator with no learners (users_filter empty)
foreach (['getCoursesMonthsStats' => [], 'getUsersChartAccessData' => [30], 'getUsersChartRegisterData' => [30], 'getUsersChartAccessDataJS' => [30], 'getUsersChartRegisterDataJS' => [30],
    'getCoursesChartSubscriptionData' => [30], 'getCoursesChartStartAttendingData' => [30], 'getCoursesChartCompletedData' => [30], 'getCoursesChartSubscriptionDataJS' => [30],
    'getCoursesChartStartAttendingDataJS' => [30], 'getCoursesChartCompletedDataJS' => [30]] as $method => $args) {
    check('DashboardAdm', "$method: administrator with no learners", function () use ($zero, $method, $args) {
        set_user($zero, ADMIN_GROUP_ADMIN);
        require_once _adm_ . '/models/DashboardAdm.php';
        $d = new DashboardAdm();
        $out = $d->$method(...$args);

        return true;
    });
}

// ---- lib/lib.aclmanager.php PeopleDataRetriever with an empty user list (WHERE 1 = 0)
foreach (['getRows', 'getAllRowsIdst', 'getTotalRows'] as $method) {
    check('PeopleDataRetriever', "$method: empty user filter", function () use ($method) {
        $r = new PeopleDataRetriever(false, 'core');
        $r->setUserFilter([]);
        $res = $r->$method();
        if ($method === 'getRows') {
            return is_array($res) || $res ? true : 'no result';
        }
        if ($method === 'getTotalRows') {
            return (int)$res === 0 ? true : "total $res";
        }

        return $res && !sql_fetch_row($res) ? true : 'has rows';
    });
}
check('PeopleDataRetriever', 'getTotalRows: no filter (WHERE 1 branch, for comparison)', function () {
    $r = new PeopleDataRetriever(false, 'core');

    return (int)$r->getTotalRows() > 0 ? true : 'no users';
});

// ---- appCore/lib/user_selector/lib.dynamicuserfilter.php getUsers (WHERE 1 = 0 OR (...))
check('DynamicUserFilter', 'getUsers: filter on first name', function () {
    require_once _base_ . '/appCore/lib/user_selector/lib.dynamicuserfilter.php';
    $f = new DynamicUserFilter('t');
    $res = $f->getUsers(['exclusive' => false, 'filters' => [['id_field' => _STANDARD_FIELDS_PREFIX . '_1', 'value' => json_encode(['cond' => 0, 'value' => 'l1'])]]]);

    return is_array($res) && count($res) >= 1 ? true : 'found ' . json_encode($res);
});

// ---- appCore/lib/lib.tags.php
check('Tags', 'getResourceByTags (tags switched on)', function () {
    $GLOBALS['framework']['use_tag'] = 'on';
    require_once _adm_ . '/lib/lib.tags.php';
    $t = new Tags('course');
    $t->getResourceByTags(1);

    return true;
});

// ---- appLms/models/CatalogLms.php getTotalCourseNumber: a learner with no catalogue, "on_catalogue_empty" off
check('CatalogLms', 'getTotalCourseNumber: learner without a catalogue', function () use ($user) {
    set_user($user, ADMIN_GROUP_USER);
    require_once _lms_ . '/models/CatalogLms.php';
    $n = (new CatalogLms())->getTotalCourseNumber('');

    return (int)$n === 0 ? true : "count $n";
});

// ---- screen code: the real selector classes, as an administrator with nothing assigned
foreach ([['Selector_Course', '/lib/lib.course.php', 'loadCourseSelector'], ['Selector_Catalogue', '/lib/lib.catalogue.php', 'loadCatalogueSelector'], ['Selector_CoursePath', '/lib/lib.coursepath.php', 'loadCoursepathSelector']] as [$class, $file, $method]) {
    check('Selector (screen)', "$class::$method: administrator with nothing assigned", function () use ($zero, $class, $file, $method, $quiet) {
        set_user($zero, ADMIN_GROUP_ADMIN);
        require_once _lms_ . $file;
        require_once _lib_ . '/lib.template.php';
        require_once _lib_ . '/lib.pagewriter.php';
        $GLOBALS['page'] = $GLOBALS['page'] ?? StdPageWriter::createInstance();
        $quiet(function () use ($class, $method) {
            $s = new $class();
            $s->$method(true);
        });

        return true;
    });
}
// ---- the exact statements the other screens build, with the changed condition (these screens cannot run without a web request)
$fragments = [
    'catalogue.php catlist (WHERE 1 = 0)' => 'SELECT idCatalogue, name, description FROM %lms_catalogue WHERE 1 = 0 ORDER BY name',
    'coursepath.php pathlist (AND 1 = 0)' => 'SELECT id_path, path_name FROM %lms_coursepath WHERE 1 AND 1 = 0',
    'lib.coursecatalogue.php displayCourseList (AND 1 = 0)' => "SELECT COUNT(*) FROM %lms_course AS c WHERE c.status NOT IN (0, 3, 4) AND c.course_type <> 'assessment' AND 1 = 0",
    'report_user (AND 1 = 0)' => 'SELECT cu.idUser, c.idCourse FROM %lms_courseuser AS cu JOIN %lms_course AS c ON (cu.idCourse = c.idCourse) JOIN %adm_user AS u ON (cu.idUser = u.idst) WHERE u.valid = 1 AND 1 = 0 ORDER BY c.name',
    'lib.tags.php getResourceByTags, third statement (WHERE 1 = 0 OR ...), without its GROUP BY' => "SELECT t.id_tag, t.tag_name, rel.id_resource, rel.resource_type FROM %adm_tag AS t JOIN %adm_tag_relation AS rel ON ( t.id_tag = rel.id_tag ) WHERE 1 = 0 OR ( rel.resource_type = 'course' AND rel.id_resource IN ( 1,2 ) )",
    'ajax.dynamicuserfilter.php (WHERE 1 = 0 OR)' => "SELECT idst, userid FROM %adm_user WHERE 1 = 0 OR ( firstname LIKE '%l1%' )",
];
foreach ($fragments as $name => $sql) {
    check('Changed statement', $name, function () use ($sql) {
        $r = sql_query($sql);

        return $r ? true : 'no result';
    });
}

finish(__DIR__ . '/out/and0_' . ($argv[1] ?? 'x') . '_' . getDatabaseDriver() . '.json');
