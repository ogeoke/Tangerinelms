<?php

/*
 * Admin > Reports > Attestations: learners and their attestations across courses.
 * AlmsController::init() requires the permission /lms/admin/attestation/view for every page here. Administrators
 * only see the courses and the users assigned to them.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once _plugins_ . '/Attestation/Features/lib/lib.attestation.php';

use Plugin\Attestation\Attestation;
use Tangerine365\lib\Get;

class AttestationAlmsController extends AlmsController
{
    private const PAGE_SIZE = 50;

    public function viewPath()
    {
        return _plugins_ . '/Attestation/Features/appLms/admin/views';
    }

    public function show()
    {
        $this->reportPage();
    }

    public function export()
    {
        $rows = Attestation::report($this->courses(), $this->users(), $this->filter());
        Attestation::download(Attestation::reportTable($rows), 'Attestations', (string) Get::req('format', DOTY_ALPHANUM, ''));
        $this->reportPage('The PDF could not be made for this many learners. Narrow the filters, or download the Excel file instead.');
    }

    /** One learner's answers to one attestation, as a PDF. */
    public function record()
    {
        $idUser = (int) Get::req('id_user', DOTY_INT, 0);
        $users = $this->users();
        $a = Attestation::find((int) Get::req('id', DOTY_INT, 0), (int) Get::req('id_course', DOTY_INT, 0));
        $history = $a && isset($this->courses()[(int) $a['id_course']]) && ($users === null || isset($users[$idUser])) ? Attestation::history((int) $a['id'], $idUser) : [];
        if (!$history) {
            Util::jump_to('index.php?r=alms/attestation/show');
        }
        require_once _base_ . '/lib/lib.download.php';
        sendStrAsFile(Attestation::recordPdf($history), Attestation::fileName($a['title'] . ' ' . $history[0]['username'], 'pdf'));
    }

    private function reportPage(string $error = ''): void
    {
        $courses = $this->courses();
        $filter = $this->filter();
        $rows = Attestation::report($courses, $this->users(), $filter);
        $used = array_column(Attestation::rows('SELECT DISTINCT id_course FROM attestation'), 'id_course', 'id_course');
        $pages = max(1, (int) ceil(count($rows) / self::PAGE_SIZE));
        $page = min($pages, max(1, (int) Get::req('page', DOTY_INT, 1)));
        $file = _plugins_ . '/Attestation/assets/attestation.css';
        echo '<link rel="stylesheet" href="' . Get::rel_path('plugins') . '/Attestation/assets/attestation.css?v=' . filemtime($file) . '">';
        $this->render('show', [
            'h' => static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'), 'error' => $error, 'filter' => $filter,
            'courses' => array_intersect_key($courses, $used), 'states' => array_count_values(array_column($rows, 'state')),
            'rows' => array_slice($rows, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE), 'total' => count($rows), 'page' => $page, 'pages' => $pages,
        ]);
    }

    private function filter(): array
    {
        $text = static fn (string $name) => isset($_GET[$name]) && is_string($_GET[$name]) ? trim(stripslashes($_GET[$name])) : '';
        $day = static fn (string $name) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($name)) ? $text($name) : '';

        return [
            'id_course' => max(0, (int) Get::req('id_course', DOTY_INT, 0)),
            'type' => isset(Attestation::TYPES[$text('type')]) ? $text('type') : '',
            'state' => $text('state') === Attestation::OPEN || isset(Attestation::STATES[$text('state')]) ? $text('state') : '',
            'text' => mb_substr($text('text'), 0, 100), 'from' => $day('from'), 'to' => $day('to'),
        ];
    }

    /** The courses of the administrator's course list (assigned courses, tenant), id => name. */
    private function courses(): array
    {
        static $courses = null;
        if ($courses === null) {
            $courses = [];
            require_once _lms_ . '/admin/models/CourseAlms.php';
            $result = (new CourseAlms())->loadCourse(0, 0, 'c.name', 'asc');
            while ($result && ($row = sql_fetch_assoc($result))) {
                $courses[(int) $row['idCourse']] = Attestation::plain($row['name']);
            }
        }

        return $courses;
    }

    /** The users assigned to the administrator, as keys; null for a super administrator. */
    private function users(): ?array
    {
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($user->getUserLevelId() === ADMIN_GROUP_GODADMIN) {
            return null;
        }
        require_once _base_ . '/lib/lib.preference.php';

        return array_flip(array_map('intval', (new AdminPreference())->getAdminUsers($user->getIdSt(), true)));
    }
}
