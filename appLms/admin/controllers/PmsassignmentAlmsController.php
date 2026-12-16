<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once _lms_ . '/lib/lib.pms_assignment.php';

/**
 * E-learning > PMS Assignments (1Gov only): the courses supervisors assigned from Gov PMS, enrolled or still pending
 * (the learner has not signed in to the LMS yet). Read only. Open to the administrators who can see the courses.
 */
class PmsassignmentAlmsController extends AlmsController
{
    private const PAGE_SIZE = 25;

    public function init()
    {
        // not parent::init(): AlmsController asks for /lms/admin/pmsassignment/view, a role that does not exist, so every
        // administrator but a Super Administrator would be refused. The page uses the courses' view role, as its menu entry does.
        if (!is1Gov()) { // its menu entry is hidden in CoreMenu too
            http_response_code(404);
            accessDenied();
        }
        checkPerm('view', false, 'course', 'lms');
    }

    public function show()
    {
        // a ministry's site lists its own assignments; the main site lists every ministry's
        $idOrg = isCloudInstance() && isTenantInstance() ? (int) getCurrentTenantId() : 0;
        $status = Tangerine365\lib\Get::req('status', DOTY_STRING, '');
        $search = Tangerine365\lib\Get::req('search', DOTY_STRING, '');
        [$rows, $total, $page] = PmsAssignment::adminList($idOrg, $status, $search, Tangerine365\lib\Get::req('page', DOTY_INT, 1), self::PAGE_SIZE);

        $ministries = [];
        if ($idOrg === 0 && isCloudInstance()) {
            $ministries = array_column((new MultitenancyAdm())->getAllTenants(), 'title', 'orgId');
        }

        $this->render('show', [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE_SIZE)),
            'per_page' => self::PAGE_SIZE,
            'status' => $status,
            'search' => $search,
            'ministries' => $ministries,
            'show_ministry' => $idOrg === 0,
        ]);
    }
}
