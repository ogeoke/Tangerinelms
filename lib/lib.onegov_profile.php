<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Tangerine365\lib\Helpers\HelperTool;

/**
 * 1Gov user profile, shared by the learner's own profile page (r=lms/profile/show), the admin profile page
 * (r=adm/usermanagement/editprofile) and the admin quick-profile dialogs (dashboard "User profile" and
 * User Management "Details", both r=adm/usermanagement/profile_dialog).
 *
 * Everything comes from the existing UserProfile / UserProfileViewer / UserProfileData objects, so the same
 * field policies apply: names and e-mail hidden by the user's field visibility settings arrive as false,
 * custom fields go through getUserField (policy) or getUserFieldNoRestriction (god mode), date of birth and
 * marital status stay private to the user and administrators, and every edit action is the profile's own
 * URL (mod_profile, mod_profiledetail, mod_password, mod_policy, uploadavatar).
 */
class OneGovProfile
{
    /** @var UserProfileViewer */
    private $v;

    /** @var array */
    private $d;

    public function __construct(UserProfileViewer $viewer)
    {
        $this->v = $viewer;
        $this->d = $this->collect();
    }

    // ------------------------------------------------------------------ data

    private function collect(): array
    {
        $v = $this->v;
        $v->loadUserData($v->getViewer());
        $u = $v->user_info ?: []; // empty when the account no longer exists (callers show a notice instead)
        $pd = $v->user_profiledetail ?: [];
        $id = (int) $v->_id_user;
        $self = (int) $v->getViewer() === $id;
        $god = $v->_user_profile->godMode();

        $desc = static function ($value, $type) {
            $value = trim((string) $value);
            if ($value === '' || strtoupper($value) === 'NONE') {
                return '';
            }

            return trim((string) HelperTool::getItemDesc($value, $type));
        };
        $private = $self || $god;
        $dob = !empty($pd['date_of_birth']) && strtotime($pd['date_of_birth']) > 0 ? date('j F Y', strtotime($pd['date_of_birth'])) : '';

        require_once _lms_ . '/lib/lib.onegov_learner.php';
        require_once _base_ . '/lib/lib.utils_ext.php'; // getWeeklyTimeChartData, used by overview()
        $stats = OneGovLearner::overview($id);
        $skills = (new CompetencesAdm())->getUserCompetences($id) ?: [];
        // read from the directory at sign-in (Tangerine365User::syncLdapProfileFields); empty for the other accounts
        $ldap = sql_fetch_assoc(sql_query('SELECT employee_id, department, job_role FROM %adm_user WHERE idst = ' . $id)) ?: [];

        return [
            'id' => $id,
            'self' => $self,
            'god' => $god,
            'edit' => $v->_user_profile->editMode(),
            'username' => (string) $v->acl_man->relativeId((string) ($u[ACL_INFO_USERID] ?? '')),
            'firstname' => ($u[ACL_INFO_FIRSTNAME] ?? null),
            'lastname' => ($u[ACL_INFO_LASTNAME] ?? null),
            'email' => ($u[ACL_INFO_EMAIL] ?? null),
            'valid' => (int) ($u[ACL_INFO_VALID] ?? null) === 1,
            'last_login' => $this->when(($u[ACL_INFO_LASTENTER] ?? null), true),
            'registered' => $this->when($u[ACL_INFO_REGISTER_DATE] ?? '', false),
            'online' => ($o = $v->_up_data_man->isOnline($id)) && $o !== 'unk',
            'department' => trim((string) ($ldap['department'] ?? '')) ?: $desc($pd['department'] ?? '', 'dept'), // the directory's, else the one picked in the profile
            'employee_id' => trim((string) ($ldap['employee_id'] ?? '')),
            'job_role' => trim((string) ($ldap['job_role'] ?? '')),
            'grade' => $desc($pd['organization_grade'] ?? '', 'orggrade'),
            'years' => trim((string) ($pd['years_in_org'] ?? '')),
            'education' => $desc($pd['education_level'] ?? '', 'edulevel'),
            'discipline' => $desc($pd['discipline'] ?? '', 'discipline'),
            'cert' => $desc($pd['professional_cert'] ?? '', 'profcert'),
            'interest' => trim((string) ($pd['learning_interest'] ?? '')),
            'hobby' => trim((string) ($pd['hobby'] ?? '')),
            'dob' => $private ? $dob : null,
            'marital' => $private ? trim((string) ($pd['marital_status'] ?? '')) : null,
            'contacts' => $v->loadUserContact() ?: [],
            'fields' => $v->loadUserField() ?: [],
            'community' => $v->_up_data_man->getUserStats($id),
            'friends' => count((array) $v->_up_data_man->getUserFriend($id)),
            'stats' => $stats,
            'skills' => count($skills),
        ];
    }

    /** A zero or empty date is "not recorded", never 1970 or 00-00-00. */
    private function when($value, bool $withTime): string
    {
        $t = empty($value) || strpos((string) $value, '0000-00-00') === 0 ? false : strtotime((string) $value);

        return $t > 0 ? date($withTime ? 'j M Y, g:i A' : 'j M Y', $t) : '';
    }

    private static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false);
    }

    private function url(string $action): string
    {
        return $this->v->_url_man->getUrl($this->v->_varname_action . '=' . $action);
    }

    private function fullName(): string
    {
        $name = trim($this->d['firstname'] . ' ' . $this->d['lastname']);

        // never null: a missing account has neither names nor username
        return $name !== '' ? $name : ((string) $this->d['username'] !== '' ? (string) $this->d['username'] : 'Unknown user');
    }

    // ------------------------------------------------------------------ pieces

    /** Identity card: avatar, name, username, e-mail, status and the profile's edit actions. */
    public function header(bool $compact, string $fullProfileUrl = ''): string
    {
        $d = $this->d;
        $v = $this->v;
        $avatar = '<img class="og-prof__avatar-img" src="' . self::e(getUserProfilePicture($d['id'])) . '" alt="">';
        if ($d['edit'] && $v->_user_profile->useAvatar()) {
            $avatar = '<a class="og-prof__avatar-edit" href="' . self::e($this->url('uploadavatar')) . '" title="Change photo">' . $avatar
                . '<span class="og-prof__avatar-badge" aria-hidden="true"><i data-lucide="camera"></i></span><span class="screenreader">Change photo</span></a>';
        }

        $badges = '<span class="og-badge og-badge--' . ($d['valid'] ? 'success' : 'danger') . '">' . ($d['valid'] ? 'Active' : 'Suspended') . '</span>';
        if ($d['online']) {
            $badges .= '<span class="og-badge og-badge--info"><i data-lucide="circle" aria-hidden="true"></i>Online</span>';
        }
        if ($d['department'] !== '') {
            $badges .= '<span class="og-badge og-badge--muted"><i data-lucide="building-2" aria-hidden="true"></i>' . self::e($d['department']) . '</span>';
        }

        $meta = [];
        $meta[] = '<span><i data-lucide="at-sign" aria-hidden="true"></i>' . self::e($d['username']) . '</span>';
        if ($d['email']) {
            $meta[] = '<span><i data-lucide="mail" aria-hidden="true"></i><a href="mailto:' . self::e($d['email']) . '">' . self::e($d['email']) . '</a></span>';
        }
        $meta[] = '<span><i data-lucide="log-in" aria-hidden="true"></i>' . ($d['last_login'] !== '' ? 'Last login ' . self::e($d['last_login']) : 'Never signed in') . '</span>';

        $actions = '';
        if ($d['edit']) {
            $actions .= '<a class="btn btn-primary btn-sm" href="' . self::e($this->url('mod_profile')) . '"><i data-lucide="pencil" aria-hidden="true"></i> Edit profile</a>';
            if (!$v->_user_profile->godMode() && !isLdapUser($d['id']) && !is1GovAccountLocked((int) $d['id'])) { // 1Gov accounts: password set in Gov Workspace
                $actions .= '<a class="btn btn-default btn-sm" href="' . self::e($this->url('mod_password')) . '"><i data-lucide="key-round" aria-hidden="true"></i> Change password</a>';
            }
            if ($v->_user_profile->policyMode()) {
                $actions .= '<a class="btn btn-default btn-sm" href="' . self::e($this->url('mod_policy')) . '"><i data-lucide="eye" aria-hidden="true"></i> Field visibility</a>';
            }
        }
        if ($fullProfileUrl !== '') {
            $actions .= '<a class="btn btn-default btn-sm" href="' . self::e($fullProfileUrl) . '"><i data-lucide="external-link" aria-hidden="true"></i> Full profile</a>';
        }

        return '<header class="og-prof__head' . ($compact ? ' og-prof__head--compact' : '') . '">'
            . '<div class="og-prof__avatar">' . $avatar . '</div>'
            . '<div class="og-prof__id">'
            . '<h2 class="og-prof__name">' . self::e($this->fullName()) . '</h2>'
            . '<p class="og-prof__meta">' . implode('', $meta) . '</p>'
            . '<div class="og-prof__badges">' . $badges . '</div>'
            . '</div>'
            . ($actions !== '' ? '<div class="og-prof__actions">' . $actions . '</div>' : '')
            . '</header>';
    }

    /** Learning summary tiles from the learner's enrolments, certificates and skills. */
    public function stats(bool $links): string
    {
        $s = $this->d['stats'];
        if (!$s) {
            return '';
        }
        $notStarted = max(0, (int) $s['totalCourses'] - (int) $s['inProgress'] - (int) $s['completed']);
        $tiles = [
            ['Enrolled courses', $s['totalCourses'], 'book-open', $links ? 'index.php?r=lms/mycourses/show' : ''],
            ['In progress', $s['inProgress'], 'loader', ''],
            ['Not started', $notStarted, 'circle-dashed', ''],
            ['Completed', $s['completed'], 'circle-check-big', ''],
            ['Certificates', $s['certificates'], 'award', $links ? 'index.php?r=lms/mycertificate/show' : ''],
            ['Skills acquired', $this->d['skills'], 'badge-check', $links ? 'index.php?modname=mycompetences&op=mycompetences' : ''],
        ];
        $html = '<dl class="og-prof__stats">';
        foreach ($tiles as [$label, $value, $icon, $href]) {
            $inner = '<span class="og-prof__stat-icon" aria-hidden="true"><i data-lucide="' . $icon . '"></i></span><span><dt>' . $label . '</dt><dd>' . (int) $value . '</dd></span>';
            $html .= $href !== '' ? '<a class="og-prof__stat" href="' . $href . '">' . $inner . '</a>' : '<div class="og-prof__stat">' . $inner . '</div>';
        }

        return $html . '</dl>';
    }

    /**
     * @param array $rows [label, value|null|false] - null: not provided, false: hidden by the user's visibility settings
     */
    private function section(string $title, string $icon, array $rows, string $editAction = '', string $empty = ''): string
    {
        $items = '';
        $filled = 0;
        foreach ($rows as $row) {
            [$label, $value] = $row;
            $none = $row[2] ?? 'Not provided';
            if ($value === false) {
                $items .= '<div><dt>' . self::e($label) . '</dt><dd class="og-prof__muted">Hidden</dd></div>';
                continue;
            }
            if ($value === null || $value === '') {
                $items .= '<div class="og-prof__row--empty"><dt>' . self::e($label) . '</dt><dd class="og-prof__muted">' . self::e($none) . '</dd></div>';
                continue;
            }
            ++$filled;
            $items .= '<div><dt>' . self::e($label) . '</dt><dd>' . $value . '</dd></div>';
        }
        $edit = $editAction !== '' && $this->d['edit']
            ? '<a class="og-prof__edit" href="' . self::e($this->url($editAction)) . '"><i data-lucide="pencil" aria-hidden="true"></i> Edit</a>'
            : '';
        $body = $filled === 0 && $empty !== ''
            ? '<p class="og-prof__empty">' . $empty . '</p>'
            : '<dl class="og-prof__list">' . $items . '</dl>';

        return '<section class="og-prof__card">'
            . '<header class="og-prof__card-head"><h3><i data-lucide="' . $icon . '" aria-hidden="true"></i>' . self::e($title) . '</h3>' . $edit . '</header>'
            . $body
            . '</section>';
    }

    private function text($value): ?string
    {
        if ($value === false) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : self::e($value);
    }

    /** Personal, professional, learning-profile, account and community cards. */
    public function details(bool $compact, string $extraCard = ''): string
    {
        $d = $this->d;
        $v = $this->v;
        $personal = [
            ['First name', $d['firstname'] === false ? false : $this->text($d['firstname'])],
            ['Last name', $d['lastname'] === false ? false : $this->text($d['lastname'])],
        ];
        if ($d['dob'] !== null) {
            $personal[] = ['Date of birth', $this->text($d['dob'])];
            $personal[] = ['Marital status', $this->text($d['marital'])];
        }
        foreach ($d['contacts'] as $c) {
            $value = trim((string) $c['value']);
            $personal[] = [strip_tags((string) $c['name']), $value === '' ? null : ($c['href'] ? '<a href="' . self::e($c['href']) . '">' . self::e($value) . '</a>' : self::e($value))];
        }
        foreach ($d['fields'] as $f) {
            $personal[] = [strip_tags((string) $f['name']), $this->text(strip_tags((string) $f['value']))];
        }

        $professional = [
            ['Department', $this->text($d['department'])],
            ['Organisation grade', $this->text($d['grade'])],
            ['Years in organisation', $this->text($d['years'])],
            ['Education level', $this->text($d['education'])],
            ['Discipline', $this->text($d['discipline'])],
            ['Professional certification', $this->text($d['cert'])],
        ];
        // shown only for the accounts that have them
        if ($d['job_role'] !== '') {
            array_unshift($professional, ['Job role', $this->text($d['job_role'])]);
        }
        if ($d['employee_id'] !== '') {
            array_unshift($professional, ['Employee ID', $this->text($d['employee_id'])]);
        }
        $learning = [
            ['Learning interests', $this->text($d['interest'])],
            ['Hobbies', $this->text($d['hobby'])],
        ];

        $account = [
            ['Username', self::e($d['username'])],
            ['Email', $d['email'] === false ? false : ($d['email'] ? '<a href="mailto:' . self::e($d['email']) . '">' . self::e($d['email']) . '</a>' : null)],
            ['Account status', $d['valid'] ? 'Active' : 'Suspended'],
            ['Member since', $this->text($d['registered']), 'Not recorded'],
            ['Last login', $d['last_login'] !== '' ? self::e($d['last_login']) : 'Never'],
        ];
        // org chart / group / role administrators of this user (admin information, as before)
        foreach ([['Org chart', $v->getManagerOrgBy($d['id'])], ['Role', $v->getMaganerRoleBy($d['id'])], ['Groups', $v->getManagerGroupBy($d['id'])]] as [$label, $m]) {
            if (!empty($m['cont'])) {
                $account[] = ['Managed by (' . $label . ')', $m['content']];
            }
        }
        if ($d['self']) {
            $account[] = ['Disk space', $this->quota()];
        }

        $community = [
            ['Forum posts', (int) $d['community']['forum_post']],
            ['Uploaded files', (int) $d['community']['loaded_file']],
        ];
        if ($d['friends'] > 0) {
            $community[] = ['Contacts', $d['friends']];
        }
        $community[] = ['Recent profile visitors', $this->visitors(), 'No visits yet'];

        $cards = [
            $this->section('Personal information', 'user-round', $personal, 'mod_profile'),
            $this->section('Professional information', 'briefcase-business', $professional, 'mod_profiledetail', 'No professional details yet.' . ($d['edit'] ? ' Use Edit to add department, grade and qualifications.' : '')),
            $this->section('Account', 'shield-check', $account),
            $this->section('Learning profile', 'lightbulb', $learning, 'mod_profiledetail', 'No learning interests or hobbies yet.'),
            $this->section('Community', 'users-round', $community),
        ];
        if ($extraCard !== '') {
            $cards[] = $extraCard;
        }

        return '<div class="og-prof__grid' . ($compact ? ' og-prof__grid--compact' : '') . '">' . implode('', $cards) . '</div>';
    }

    private function quota(): string
    {
        $dm = $this->v->_up_data_man;
        $max = $dm->getQuotaLimit($this->d['id']);
        $used = (float) $dm->getUsedQuota($this->d['id']) / (1024 * 1024);
        if ($max == USER_QUOTA_UNLIMIT) {
            return number_format($used, 2) . ' MB used (unlimited)';
        }
        $pct = $max > 0 ? min(100, round($used / $max * 100)) : 0;

        return '<span class="og-prof__quota"><span class="og-prof__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '" aria-label="Disk space used"><span style="width:' . $pct . '%"></span></span>'
            . number_format($used, 2) . ' of ' . (int) $max . ' MB</span>';
    }

    private function visitors(): ?string
    {
        $list = $this->v->_up_data_man->getUserProfileViewList($this->d['id'], 5);
        if (empty($list)) {
            return null;
        }
        $names = [];
        foreach ($list as $info) {
            $names[] = self::e($info['username']);
        }

        return implode(', ', $names);
    }

    /** Courses with the learner's status, dates, time and score (UserProfileData::getUserCourseStat). */
    public function courses(int $limit = 0, string $allUrl = ''): string
    {
        $rows = $this->v->_up_data_man->getUserCourseStat($this->d['id']);
        if (!$rows) {
            return '<p class="og-prof__empty">Not enrolled on any courses yet.</p>';
        }
        // most recent activity first
        uasort($rows, static fn ($a, $b) => strcmp((string) ($b['access_last'] ?: $b['date_inscr']), (string) ($a['access_last'] ?: $a['date_inscr'])));
        $total = count($rows);
        if ($limit > 0) {
            $rows = array_slice($rows, 0, $limit, true);
        }
        $tone = static function ($status) {
            $s = mb_strtolower((string) $status);
            if (strpos($s, 'complet') !== false || strpos($s, 'end') !== false) {
                return 'success';
            }
            if (strpos($s, 'progress') !== false || strpos($s, 'begin') !== false) {
                return 'info';
            }

            return 'muted';
        };
        $html = '<div class="og-prof__table" role="table" aria-label="Courses">'
            . '<div class="og-prof__tr og-prof__tr--head" role="row"><span role="columnheader">Course</span><span role="columnheader">Status</span><span role="columnheader">Enrolled</span><span role="columnheader">Last access</span><span role="columnheader">Time spent</span><span role="columnheader">Score</span></div>';
        foreach ($rows as $r) {
            $time = (int) $r['access_time'];
            $html .= '<div class="og-prof__tr" role="row">'
                . '<span role="cell" class="og-prof__course"><strong>' . self::e($r['course_name']) . '</strong>' . ($r['course_code'] !== '' ? '<small>' . self::e($r['course_code']) . '</small>' : '') . '</span>'
                . '<span role="cell" data-label="Status">' . ($r['user_status'] !== '' ? '<span class="og-badge og-badge--' . $tone($r['user_status']) . '">' . self::e($r['user_status']) . '</span>' : '—') . '</span>'
                . '<span role="cell" data-label="Enrolled">' . self::e($this->when($r['date_inscr'], false) ?: '—') . '</span>'
                . '<span role="cell" data-label="Last access">' . self::e($this->when($r['access_last'], false) ?: '—') . '</span>'
                . '<span role="cell" data-label="Time spent">' . ($time > 0 ? self::e(OneGovLearner::duration($time)) : '—') . '</span>'
                . '<span role="cell" data-label="Score">' . self::e($r['point_do'] !== '' ? $r['point_do'] : ($r['score_final'] ?: '—')) . '</span>'
                . '</div>';
        }
        $html .= '</div>';
        if ($allUrl !== '' && $total > count($rows)) {
            $html .= '<p class="og-prof__more"><a href="' . self::e($allUrl) . '">View all ' . $total . ' courses <i data-lucide="arrow-right" aria-hidden="true"></i></a></p>';
        }

        return $html;
    }

    /** Competences with category, type, score and role requirement (UserProfileData::getUserCompetences). */
    public function skills(): string
    {
        $comps = $this->v->_up_data_man->getUserCompetences($this->d['id']);
        if (!$comps) {
            return '<p class="og-prof__empty">No skills acquired yet.</p>';
        }
        $cmodel = new CompetencesAdm();
        $cats = $cmodel->getCategoriesLangs();
        $typologies = $cmodel->getCompetenceTypologies();
        $lang = Lang::get();
        $html = '<ul class="og-prof__chips">';
        foreach ($comps as $c) {
            $cat = $cats[$c->id_category][$lang]['name'] ?? '';
            $score = $c->type === 'score' ? ((int) $c->score > 0 ? (int) $c->score . ' pts' : 'Not acquired') : ((float) $c->score > 0 ? 'Acquired' : 'Not acquired');
            $gap = '';
            if ($c->required) {
                $met = $c->type === 'score' ? (int) $c->gap >= 0 : (float) $c->score > 0;
                $gap = '<span class="og-badge og-badge--' . ($met ? 'success' : 'warning') . '">' . ($met ? 'Meets role requirement' : 'Below role requirement') . '</span>';
            }
            $html .= '<li class="og-prof__chip">'
                . '<span class="og-prof__chip-name">' . self::e($c->name) . '</span>'
                . '<span class="og-prof__chip-meta">' . self::e(implode(' · ', array_filter([$cat, $typologies[$c->typology] ?? '']))) . '</span>'
                . '<span class="og-prof__chip-score">' . self::e($score) . '</span>' . $gap
                . '</li>';
        }

        return $html . '</ul>';
    }

    /** Company (functional) roles with competences obtained / required. */
    public function roles(): string
    {
        $roles = $this->v->_up_data_man->getUserFunctionalRoles($this->d['id']);
        if (!$roles) {
            return '<p class="og-prof__empty">Not assigned to any company role.</p>';
        }
        $html = '<ul class="og-prof__chips">';
        foreach ($roles as $r) {
            $obt = (int) $r->competences_obtained;
            $req = (int) $r->competences_required;
            $html .= '<li class="og-prof__chip"><span class="og-prof__chip-name">' . self::e($r->name) . '</span>'
                . '<span class="og-prof__chip-meta">' . $obt . ' of ' . $req . ' required skills</span>'
                . '<span class="og-badge og-badge--' . ($obt < $req ? 'warning' : 'success') . '">' . ($obt < $req ? 'Skills gap' : 'Requirements met') . '</span></li>';
        }

        return $html . '</ul>';
    }

    /** Org chart folders and groups the user belongs to. */
    public function groups(): string
    {
        $g = $this->v->_up_data_man->getUserGroupsList($this->d['id']) ?: [];
        $out = '';
        foreach ([['Organisation chart', 'network', $g['folders'] ?? []], ['Groups', 'users-round', $g['groups'] ?? []]] as [$title, $icon, $items]) {
            if (!$items) {
                continue;
            }
            natcasesort($items);
            $out .= '<h4 class="og-prof__subhead"><i data-lucide="' . $icon . '" aria-hidden="true"></i>' . $title . ' <span class="og-prof__count">' . count($items) . '</span></h4><ul class="og-prof__tags">';
            foreach ($items as $label) {
                $out .= '<li>' . self::e(strip_tags((string) $label)) . '</li>';
            }
            $out .= '</ul>';
        }

        return $out !== '' ? $out : '<p class="og-prof__empty">Not a member of any group or organisation unit.</p>';
    }

    public function counts(): array
    {
        $dm = $this->v->_up_data_man;
        $g = $dm->getUserGroupsList($this->d['id']) ?: [];

        return [
            'courses' => (int) ($this->d['stats']['totalCourses'] ?? 0),
            'skills' => count($dm->getUserCompetences($this->d['id']) ?: []),
            'roles' => count($dm->getUserFunctionalRoles($this->d['id']) ?: []),
            'groups' => count($g['folders'] ?? []) + count($g['groups'] ?? []),
        ];
    }

    // ------------------------------------------------------------------ layouts

    /** The complete profile page (learner's own profile, or an admin's full view of a user). */
    public function page(string $extraSections = ''): string
    {
        $self = $this->d['self'];
        $course = '<section class="og-prof__card og-prof__card--wide">'
            . '<header class="og-prof__card-head"><h3><i data-lucide="graduation-cap" aria-hidden="true"></i>Learning activity</h3>'
            . ($self ? '<a class="og-prof__edit" href="index.php?r=lms/mycourses/show">My Courses <i data-lucide="arrow-right" aria-hidden="true"></i></a>' : '')
            . '</header>' . $this->courses($self ? 8 : 0, $self ? 'index.php?r=lms/mycourses/show' : '') . '</section>';
        $skills = '<section class="og-prof__card og-prof__card--wide">'
            . '<header class="og-prof__card-head"><h3><i data-lucide="badge-check" aria-hidden="true"></i>Skills</h3>'
            . ($self ? '<a class="og-prof__edit" href="index.php?modname=mycompetences&amp;op=mycompetences">My Skills <i data-lucide="arrow-right" aria-hidden="true"></i></a>' : '')
            . '</header>' . $this->skills() . '</section>';
        $org = '<section class="og-prof__card">'
            . '<header class="og-prof__card-head"><h3><i data-lucide="network" aria-hidden="true"></i>Groups &amp; company roles</h3></header>'
            . $this->groups() . '<h4 class="og-prof__subhead"><i data-lucide="briefcase" aria-hidden="true"></i>Company roles</h4>' . $this->roles() . '</section>';

        return '<div class="og-prof og-prof--page">'
            . '<div class="og-prof__top">' . $this->header(false) . $this->stats($self) . '</div>'
            . $this->details(false, $org)
            . $course
            . $skills
            . $extraSections
            . '</div>';
    }

    /** Admin quick view: identity, then tabs (Profile, Learning, Skills, Company roles, Groups). */
    public function dialog(string $fullProfileUrl): string
    {
        $c = $this->counts();
        $tabs = [
            'profile' => ['Profile', $this->stats(false) . $this->details(true)],
            'course_stats' => ['Learning', $this->courses()],
            'competences' => ['Skills', $this->skills()],
            'roles' => ['Company roles', $this->roles()],
            'groups' => ['Groups', $this->groups()],
        ];
        $count = ['course_stats' => $c['courses'], 'competences' => $c['skills'], 'roles' => $c['roles'], 'groups' => $c['groups']];
        $active = Tangerine365\lib\Get::req('active_tab', DOTY_STRING, 'profile');
        if (!isset($tabs[$active])) {
            $active = 'profile';
        }

        $nav = '';
        $panes = '';
        foreach ($tabs as $key => [$label, $content]) {
            $on = $key === $active;
            // the same pill markup the legacy view used, so the dialogs' tab handling keeps working
            $nav .= '<li class="' . ($on ? 'active' : '') . '"><a data-toggle="pill" data-bs-toggle="pill" href="#' . $key . '" class="nav-link' . ($on ? ' active' : '') . '">'
                . $label . (isset($count[$key]) ? ' <span class="og-prof__count">' . (int) $count[$key] . '</span>' : '') . '</a></li>';
            $panes .= '<div class="tab-pane' . ($on ? ' active' : '') . '" id="' . $key . '">' . $content . '</div>';
        }

        return '<div class="og-prof og-prof--dialog">'
            . $this->header(true, $fullProfileUrl)
            . '<div id="user_profile_tabs" class="og-prof__tabs"><ul class="nav nav-pills og-prof__nav">' . $nav . '</ul>'
            . '<div class="tab-content og-prof__panes">' . $panes . '</div></div>'
            . '</div>';
    }
}

/**
 * 1Gov versions of the profile edit pages reached from the profile: Edit profile (ap=mod_profile), Edit details
 * (mod_profiledetail), Change password (mod_password), Change photo (uploadavatar) and Field visibility
 * (mod_policy). Each keeps the original form id, action, field names/ids, Form helpers and scripts, so the
 * existing save handlers in UserProfile::performAction (saveinfo, save_profiledetail, savepwd, saveavatar,
 * save_policy) and the undo button behave exactly as before; only the page structure changes.
 */
class OneGovProfileForms
{
    /** @var UserProfileViewer */
    private $v;

    private $self;

    public function __construct(UserProfileViewer $viewer)
    {
        $this->v = $viewer;
        $this->self = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() === (int) $viewer->_user_profile->getIdUser();
    }

    private static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false);
    }

    private function url(string $action): string
    {
        return $this->v->_url_man->getUrl($this->v->_varname_action . '=' . $action);
    }

    private function name(): string
    {
        $u = $this->v->user_info ?: [];
        $name = trim(($u[ACL_INFO_FIRSTNAME] ?? '') . ' ' . ($u[ACL_INFO_LASTNAME] ?? ''));
        $username = (string) $this->v->acl_man->relativeId((string) ($u[ACL_INFO_USERID] ?? ''));

        return $name !== '' ? $name : ($username !== '' ? $username : 'Unknown user');
    }

    /** Page header + breadcrumb (own profile under Settings, someone else's under User Management) and the identity strip. */
    private function open(string $title, string $subtitle): string
    {
        $crumbs = $this->self
            ? [['label' => 'Settings'], ['label' => 'User Profile', 'url' => $this->url('profileview')], ['label' => $title]]
            : [['label' => 'Users'], ['label' => 'User Management', 'url' => 'index.php?r=adm/usermanagement/show'], ['label' => $this->name(), 'url' => $this->url('profileview')], ['label' => $title]];
        $u = $this->v->user_info;

        return getContentHeader($title, $crumbs, $subtitle)
            . '<div class="og-pform">'
            . '<div class="og-pform__who">'
            . '<img src="' . self::e(getUserProfilePicture((int) $this->v->_user_profile->getIdUser())) . '" alt="">'
            . '<span><strong>' . self::e($this->name()) . '</strong><small>@' . self::e((string) $this->v->acl_man->relativeId((string) ($u[ACL_INFO_USERID] ?? ''))) . '</small></span>'
            . '</div>';
    }

    private function section(string $title, string $hint, string $icon, string $fields, bool $wide = false): string
    {
        if (trim(strip_tags($fields, '<input><select><textarea>')) === '') {
            return '';
        }

        return '<section class="og-pform__section">'
            . '<header class="og-pform__section-head"><h2><i data-lucide="' . $icon . '" aria-hidden="true"></i>' . self::e($title) . '</h2>'
            . ($hint !== '' ? '<p>' . $hint . '</p>' : '') . '</header>'
            . '<div class="og-pform__fields' . ($wide ? ' og-pform__fields--wide' : '') . '">' . $fields . '</div>'
            . '</section>';
    }

    private static function field(string $label, string $for, string $control, string $hint = ''): string
    {
        return '<div class="og-pform__field"><label for="' . $for . '">' . self::e($label) . '</label>' . $control
            . ($hint !== '' ? '<small class="og-pform__hint">' . $hint . '</small>' : '') . '</div>';
    }

    private function actions(string $saveLabel, string $extra = ''): string
    {
        return '<div class="og-pform__actions">'
            . '<button type="submit" class="btn btn-primary" name="save" id="save" value="1"><i data-lucide="check" aria-hidden="true"></i> ' . self::e($saveLabel) . '</button>'
            . '<button type="submit" class="btn btn-default" name="undo" id="undo" value="1" formnovalidate>Cancel</button>'
            . $extra
            . '</div>';
    }

    // ------------------------------------------------------------------ Edit profile (ap=mod_profile -> saveinfo)

    public function editProfile(): string
    {
        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.preference.php';
        $v = $this->v;
        $p = $v->_user_profile;
        $v->loadUserData($p->getIdUser());
        $u = $v->user_info;
        $god = $p->godMode();
        $req = static fn ($name, $default) => Tangerine365\lib\Get::req($name, DOTY_MIXED, $default, true);

        $identity = self::field('First name', 'up_firstname', Form::getInputTextfield('', 'up_firstname', 'up_firstname', $req('up_firstname', ($u[ACL_INFO_FIRSTNAME] ?? null)), 'First name', '255', 'autocomplete="given-name"'))
            . self::field('Last name', 'up_lastname', Form::getInputTextfield('', 'up_lastname', 'up_lastname', $req('up_lastname', ($u[ACL_INFO_LASTNAME] ?? null)), 'Last name', '255', 'autocomplete="family-name"'))
            . ($god
                ? self::field('Username', 'up_userid', Form::getInputTextfield('', 'up_userid', 'up_userid', $req('up_userid', $v->acl_man->relativeId(($u[ACL_INFO_USERID] ?? null))), 'Username', '255'))
                : self::field('Username', 'up_username_ro', '<input type="text" class="form-control" id="up_username_ro" value="' . self::e($v->acl_man->relativeId(($u[ACL_INFO_USERID] ?? null))) . '" readonly>', 'Your sign-in name cannot be changed here.'))
            // the e-mail is not editable here (as before) but is posted back unchanged
            . Form::getHidden('up_email', 'up_email', $req('up_email', ($u[ACL_INFO_EMAIL] ?? null)));

        $preference = new UserPreferences($p->getIdUser());

        $access = '';
        if ($god) {
            $access = Form::getPassword(Lang::t('_NEW_PASSWORD', 'register'), 'up_new_pwd', 'up_new_pwd', '255')
                . Form::getPassword(Lang::t('_RETYPE_PASSWORD', 'register'), 'up_repeat_pwd', 'up_repeat_pwd', '255');
            $current = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
            if ($current == ADMIN_GROUP_GODADMIN && Tangerine365\lib\Get::cur_plat() === 'framework') {
                $access .= Form::getCheckBox(Lang::t('_FORCE_PASSWORD_CHANGE', 'admin_directory'), 'force_changepwd', 'force_changepwd', 1, $u[ACL_INFO_FORCE_CHANGE]);
            }
            $lv = Tangerine365Language::createInstance('admin_directory', 'framework');
            $levels = $current == ADMIN_GROUP_GODADMIN
                ? [ADMIN_GROUP_GODADMIN => $lv->def('_DIRECTORY_' . ADMIN_GROUP_GODADMIN), ADMIN_GROUP_ADMIN => $lv->def('_DIRECTORY_' . ADMIN_GROUP_ADMIN), ADMIN_GROUP_USER => $lv->def('_DIRECTORY_' . ADMIN_GROUP_USER)]
                : [ADMIN_GROUP_USER => $lv->def('_DIRECTORY_' . ADMIN_GROUP_USER)];
            $access .= Form::getDropdown($v->_lang->def('_LEVEL'), 'up_level', 'up_level', $levels, $v->acl_man->getUserLevelId($p->getIdUser()));
        }

        return $this->open('Edit profile', $this->self ? 'Update your name, preferences and forum signature.' : 'Update this user\'s account details.')
            . Form::openForm('mod_up', $this->url('saveinfo'), 'og-pform__form', false, 'multipart/form-data')
            . $this->section('Name', 'How your name appears across the platform.', 'user-round', $identity)
            . $this->section('Additional information', '', 'list', $v->getPlayField())
            . $this->section('Preferences', '', 'sliders-horizontal', $preference->getModifyMask('ui.'))
            . ($god ? $this->section('Account access', 'Leave the password fields empty to keep the current password.', 'shield-check', $access) : '')
            . $this->section('Forum signature', $this->self ? 'Shown under your posts in the community forums.' : 'Shown under this user\'s forum posts.', 'pen-line', Form::getTextarea($v->_lang->def('_SIGNATURE'), 'up_signature', 'up_signature', $req('up_signature', $u[ACL_INFO_SIGNATURE])), true)
            . $this->actions('Save changes')
            . Form::closeForm()
            . '</div>';
    }

    // ------------------------------------------------------------------ Edit details (ap=mod_profiledetail -> save_profiledetail)

    public function details(): string
    {
        require_once _base_ . '/lib/lib.form.php';
        $v = $this->v;
        $v->loadUserData($v->_user_profile->getIdUser());
        $pd = $v->user_profiledetail ?: [];
        $l = $v->_lang;
        $val = static fn ($k) => (string) ($pd[$k] ?? '');
        $select = static function ($id, $name, $placeholder, $options, $multiple = false) {
            return '<select id="' . $id . '" name="' . $name . '" class="form-control select2"' . ($multiple ? ' multiple="multiple"' : '')
                . ' data-placeholder="' . self::e($placeholder) . '" style="width: 100%;"><option value=""></option>' . $options . '</select>';
        };
        $plain = static function (array $values, $current) {
            $html = '';
            foreach ($values as $option) {
                $html .= '<option' . ($current === $option ? ' selected="selected"' : '') . '>' . self::e($option) . '</option>';
            }

            return $html;
        };
        $dob = !empty($pd['date_of_birth']) ? \Format::date($pd['date_of_birth'], 'date') : '';

        $personal = self::field('Date of birth', 'date_of_birth', Form::getInputDatefield('', 'date_of_birth', 'date_of_birth', $dob, false, false, '', 'data-date-orientation="bottom" data-date-container="#profiledetform"'))
            . self::field('Marital status', 'marital_status', $select('marital_status', 'marital_status', 'Select marital status', $plain(['Single', 'Married', 'Divorced', 'Widowed'], $val('marital_status'))));
        // a department read from the directory at sign-in is the one shown everywhere, so it cannot be picked here; the
        // earlier pick is posted back unchanged
        $ldapDept = trim((string) (sql_fetch_row(sql_query('SELECT department FROM %adm_user WHERE idst = ' . (int) $v->_user_profile->getIdUser()))[0] ?? ''));
        $department = $ldapDept !== ''
            ? '<input type="text" class="form-control" id="department" value="' . self::e($ldapDept) . '" disabled="disabled">' . Form::getHidden('department_pick', 'department', $val('department'))
            : $select('department', 'department', 'Select department', HelperTool::getSysVariableWithOptions(1, '', $val('department')));
        $work = self::field('Department', 'department', $department, $ldapDept !== '' ? 'Set from your organisation\'s directory. It cannot be changed here.' : '')
            . self::field($l->def('_ORGANIZATION_GRADE'), 'org_grade', $select('org_grade', 'org_grade', 'Select organisation grade', HelperTool::getSysVariableWithOptions(5, '', $val('organization_grade'))))
            . self::field($l->def('_YEARS_IN_ORGANIZATION'), 'yearinorg', $select('yearinorg', 'yearinorg', 'Select years in organisation', $plain(['0 - 1 Year', '1 - 3 Years', '3 - 5 Years', '5 - 10 Years', '10 - 15 Years', '15 - 20 Years', '20 - Above'], $val('years_in_org'))));
        $education = self::field($l->def('_HIGHEST_LEVEL_OF_EDUCATION'), 'edulevel', $select('edulevel', 'edulevel', 'Select highest level of education', HelperTool::getSysVariableWithOptions(2, '', $val('education_level'))))
            . self::field($l->def('_DISCIPLINE'), 'discipline', $select('discipline', 'discipline', 'Select discipline', HelperTool::getSysVariableWithOptions(3, '', $val('discipline'))))
            . self::field($l->def('_PROFESSIONAL_CERTIFICATION'), 'profcert', $select('profcert', 'profcert[]', 'Select professional certifications', HelperTool::getSysVariableWithOptions(4, '', $val('professional_cert')), true), 'You can choose more than one.');
        $interests = self::field($l->def('_LEARNING_INTEREST'), 'learn_interest', '<input type="text" class="form-control" id="learn_interest" name="learn_interest" placeholder="e.g. Data analysis, leadership" value="' . self::e($val('learning_interest')) . '">')
            . self::field($l->def('_HOBBY'), 'hobby', '<input type="text" class="form-control" id="hobby" name="hobby" placeholder="e.g. Reading" value="' . self::e($val('hobby')) . '">');

        return $this->open('Edit details', 'Personal, professional and learning details shown on the profile.')
            . Form::openForm('profiledetform', $this->url('save_profiledetail'), 'og-pform__form', false, 'multipart/form-data')
            . $this->section('Personal details', 'Visible only to you and administrators.', 'user-round', $personal)
            . $this->section('Work', '', 'briefcase-business', $work)
            . $this->section('Education & qualifications', '', 'graduation-cap', $education)
            . $this->section('Learning profile', 'Helps recommend courses that match your interests.', 'lightbulb', $interests)
            . $this->actions('Save details')
            . Form::closeForm()
            . '</div>'
            // the same widget setup as the legacy page: Select2 with its dropdown inside the field, date picker below
            . '<script>$(function () {
                $("#profiledetform .select2").each(function () {
                    var $s = $(this), $p = $s.parent();
                    $p.css("position", "relative");
                    $s.select2({ dropdownParent: $p, width: "100%" });
                });
                $("#date_of_birth").datepicker({ autoclose: true, orientation: "bottom", container: "#profiledetform" });
            });</script>';
    }

    // ------------------------------------------------------------------ Change password (ap=mod_password -> savepwd)

    public function password(): string
    {
        require_once _base_ . '/lib/lib.form.php';
        require_once _base_ . '/lib/lib.password.php';
        $v = $this->v;
        $v->loadUserData($v->_user_profile->getIdUser());
        // same client-side encryption as the legacy page (form-utils.js encrypts the three fields before submit)
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/vendor_components/sjcl/sjcl.js?v=' . filemtime(_base_ . '/templates/modern/assets/vendor_components/sjcl/sjcl.js'), true, true, 'text/javascript', 'defer');
        Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/templates/modern/assets/js/form-utils.js?v=' . filemtime(_base_ . '/templates/modern/assets/js/form-utils.js'), true, true, 'text/javascript', 'defer');

        // the configured policy, as live checks (the server still validates with PasswordPolicies::check)
        $set = static fn ($k) => Tangerine365\lib\Get::sett($k, 0);
        $checks = [];
        if ((int) $set('pass_min_char') > 0) {
            $checks[] = ['min', (int) $set('pass_min_char'), 'At least ' . (int) $set('pass_min_char') . ' characters'];
        }
        if ((int) $set('pass_max_char') > 0) {
            $checks[] = ['max', (int) $set('pass_max_char'), 'No more than ' . (int) $set('pass_max_char') . ' characters'];
        }
        if ($set('pass_alfanumeric') === 'on') {
            $checks[] = ['alnum', 1, 'Letters and numbers'];
        }
        if ($set('pass_specialchars') === 'on') {
            $checks[] = ['special', 1, 'At least one special character'];
        }
        foreach ([['pass_min_digits', 'digit', 'digit'], ['pass_min_lower', 'lower', 'lowercase letter'], ['pass_min_upper', 'upper', 'uppercase letter'], ['pass_min_nonalphanum', 'nonalnum', 'symbol']] as [$key, $type, $word]) {
            if ((int) $set($key) > 0) {
                $n = (int) $set($key);
                $checks[] = [$type, $n, 'At least ' . $n . ' ' . $word . ($n > 1 ? 's' : '')];
            }
        }
        $rules = '';
        foreach ($checks as [$type, $n, $text]) {
            $rules .= '<li data-rule="' . $type . '" data-n="' . $n . '"><i data-lucide="circle" aria-hidden="true"></i>' . self::e($text) . '</li>';
        }
        $rules .= '<li data-rule="match"><i data-lucide="circle" aria-hidden="true"></i>Both new passwords match</li>';

        $pwd = static fn ($label, $id, $auto) => self::field($label, $id, '<span class="og-pform__pwd">'
            . Form::getInputPassword('', $id, $id, $label, '255', 'autocomplete="' . $auto . '"')
            . '<button type="button" class="og-pform__reveal" data-og-reveal="' . $id . '" aria-label="Show password" aria-pressed="false"><i data-lucide="eye" aria-hidden="true"></i></button></span>');

        $fields = '';
        if (!$v->_user_profile->godMode()) {
            $fields .= $pwd($v->_lang->def('_OLD_PWD'), 'up_old_pwd', 'current-password');
        }
        $fields .= $pwd(Lang::t('_NEW_PASSWORD', 'register'), 'up_new_pwd', 'new-password')
            . $pwd(Lang::t('_RETYPE_PASSWORD', 'register'), 'up_repeat_pwd', 'new-password');

        $html = $this->open('Change password', 'Choose a password you have not used here before.')
            . Form::openForm('mod_pwd', $this->url('savepwd'), 'og-pform__form', false, '', ' autocomplete="off" data-encrypt="true" data-password-ids="up_old_pwd,up_new_pwd,up_repeat_pwd" data-auth-selector="authentic_request_mod_pwd" ')
            . '<section class="og-pform__section og-pform__section--split">'
            . '<div><header class="og-pform__section-head"><h2><i data-lucide="key-round" aria-hidden="true"></i>New password</h2></header><div class="og-pform__fields og-pform__fields--stack">' . $fields . '</div></div>'
            . '<aside class="og-pform__rules" aria-live="polite"><h3>Password requirements</h3><ul id="og-pwd-rules">' . $rules . '</ul></aside>'
            . '</section>';
        // the legacy page offered Cancel only when profile_modify is "allow"
        $html .= Tangerine365\lib\Get::sett('profile_modify') == 'allow'
            ? $this->actions('Update password')
            : '<div class="og-pform__actions"><button type="submit" class="btn btn-primary" name="save" id="save" value="1"><i data-lucide="check" aria-hidden="true"></i> Update password</button></div>';

        return $html . Form::closeForm() . '</div>'
            . '<script>(function () {
                var nw = document.getElementById("up_new_pwd"), rp = document.getElementById("up_repeat_pwd");
                var tests = {
                    min: function (s, n) { return s.length >= n; },
                    max: function (s, n) { return s.length > 0 && s.length <= n; },
                    alnum: function (s) { return /[a-z]/i.test(s) && /[0-9]/.test(s); },
                    special: function (s) { return /[^a-zA-Z0-9]/.test(s); },
                    digit: function (s, n) { return (s.match(/[0-9]/g) || []).length >= n; },
                    lower: function (s, n) { return (s.match(/[a-z]/g) || []).length >= n; },
                    upper: function (s, n) { return (s.match(/[A-Z]/g) || []).length >= n; },
                    nonalnum: function (s, n) { return (s.match(/[^a-zA-Z0-9]/g) || []).length >= n; }
                };
                function check() {
                    document.querySelectorAll("#og-pwd-rules li").forEach(function (li) {
                        var r = li.dataset.rule, ok = r === "match" ? (nw.value !== "" && nw.value === rp.value) : tests[r](nw.value, parseInt(li.dataset.n, 10));
                        li.classList.toggle("is-ok", ok);
                    });
                }
                nw.addEventListener("input", check); rp.addEventListener("input", check);
                document.querySelectorAll("[data-og-reveal]").forEach(function (b) {
                    b.addEventListener("click", function () {
                        var f = document.getElementById(b.dataset.ogReveal), show = f.type === "password";
                        f.type = show ? "text" : "password";
                        b.setAttribute("aria-pressed", show ? "true" : "false");
                        b.setAttribute("aria-label", show ? "Hide password" : "Show password");
                    });
                });
                // the encrypted submit needs password fields: hide them again before the form is sent
                document.getElementById("mod_pwd").addEventListener("submit", function () {
                    ["up_old_pwd", "up_new_pwd", "up_repeat_pwd"].forEach(function (id) { var f = document.getElementById(id); if (f) { f.type = "password"; } });
                }, true);
            })();</script>';
    }

    // ------------------------------------------------------------------ Change photo (ap=uploadavatar -> saveavatar)

    public function avatar(int $maxPx): string
    {
        require_once _base_ . '/lib/lib.form.php';
        $v = $this->v;
        $v->loadUserData($v->_user_profile->getIdUser());
        $hasPhoto = (string) $v->user_info[ACL_INFO_AVATAR] !== '';
        $delete = $hasPhoto
            ? '<button type="submit" class="btn btn-default og-pform__danger" name="delete_current" id="delete_current" value="1" formnovalidate><i data-lucide="trash-2" aria-hidden="true"></i> Remove photo</button>'
            : '';

        return $this->open('Change photo', 'Your photo appears on your profile, in the forums and next to your name.')
            . Form::openForm('mod_avatar', $this->url('saveavatar'), 'og-pform__form', false, 'multipart/form-data')
            . '<section class="og-pform__section og-pform__photo">'
            . '<img class="og-pform__photo-preview up_avatar_preview_img" src="' . self::e(getUserProfilePicture((int) $v->_user_profile->getIdUser())) . '" alt="Current photo">'
            . '<div class="og-pform__photo-body">'
            . '<label class="og-pform__drop" for="up_avatar"><i data-lucide="image-up" aria-hidden="true"></i><strong>Choose a photo</strong><span id="og-avatar-name">PNG, JPG or GIF, up to 2 MB</span></label>'
            . '<input type="file" id="up_avatar" name="up_avatar" accept=".jpeg,.jpg,.png,.gif" class="og-pform__file">'
            . '<p class="og-pform__hint">' . str_replace('[max_px]', (string) $maxPx, $v->_lang->def('_AVATAR_PHOTO_INSTRUCTION')) . '</p>'
            . '</div></section>'
            . $this->actions('Save photo', $delete)
            . Form::closeForm() . '</div>'
            . '<script>document.getElementById("up_avatar").addEventListener("change", function (e) {
                var file = e.target.files[0];
                if (!file) { return; }
                document.getElementById("og-avatar-name").textContent = file.name;
                var reader = new FileReader();
                reader.onload = function (ev) { document.querySelector(".up_avatar_preview_img").src = ev.target.result; };
                reader.readAsDataURL(file);
            });</script>';
    }

    // ------------------------------------------------------------------ Field visibility (ap=mod_policy -> save_policy)

    public function policy(): string
    {
        require_once _base_ . '/lib/lib.form.php';
        $v = $this->v;
        $l = $v->_lang;
        $v->loadUserData($v->_id_user);
        $policies = [PFL_POLICY_FREE => $l->def('_ALL'), PFL_POLICY_TEACHER => $l->def('_PFL_POLICY_TEACHER'), PFL_POLICY_NOONE => $l->def('_PFL_POLICY_NOONE')];
        $reduced = [PFL_POLICY_FREE => $l->def('_ALL')];
        $current = $v->_up_data_man->getFieldAccessList($v->_id_user);
        $row = static function ($label, $value, $key, $options, $default) use ($current) {
            return '<li class="og-pform__policy">'
                . '<span class="og-pform__policy-what"><strong>' . self::e(strip_tags((string) $label)) . '</strong>'
                . ($value !== false ? '<small>' . ($value !== '' && $value !== null ? self::e(strip_tags((string) $value)) : '<em>Empty</em>') . '</small>' : '') . '</span>'
                . Form::getInputDropdown('dropdown_wh', 'policy_selected_' . $key, 'policy_selected[' . $key . ']', $options, $current[$key] ?? $default, 'aria-label="Who can see ' . self::e(strip_tags((string) $label)) . '"')
                . '</li>';
        };

        $fields = '';
        foreach ($v->loadUserField() ?: [] as $id => $f) {
            $fields .= $row($f['name'], $f['value'], $id, $policies, PFL_POLICY_NOONE);
        }
        $contacts = $row($l->def('_EMAIL'), $v->user_info[ACL_INFO_EMAIL], 'email', $policies, PFL_POLICY_NOONE);
        foreach ($v->loadUserContact() ?: [] as $id => $c) {
            $contacts .= $row($c['name'], $c['value'], $id, $policies, PFL_POLICY_NOONE);
        }
        // key names as stored by the legacy page (including "online_satus"), so saved settings keep applying
        $other = $row($l->def('_PRIVATE_MESSAGE_FROM'), false, 'message_recipients', $reduced, PFL_POLICY_FREE)
            . $row($l->def('_SHOWME_ONLINE'), false, 'online_satus', $reduced, PFL_POLICY_FREE);

        $list = static fn ($items) => $items !== '' ? '<ul class="og-pform__policies">' . $items . '</ul>' : '';
        $legend = '<ul class="og-pform__legend"><li><strong>' . self::e($l->def('_ALL')) . '</strong> anyone who can open your profile</li>'
            . '<li><strong>' . self::e($l->def('_PFL_POLICY_TEACHER')) . '</strong> your course teachers</li>'
            . '<li><strong>' . self::e($l->def('_PFL_POLICY_NOONE')) . '</strong> only you and administrators</li></ul>';

        return $this->open('Field visibility', 'Choose who can see each part of your profile.')
            . Form::openForm('mod_policy', $this->url('save_policy'), 'og-pform__form')
            . '<section class="og-pform__section"><header class="og-pform__section-head"><h2><i data-lucide="info" aria-hidden="true"></i>What the options mean</h2></header>' . $legend . '</section>'
            . ($fields !== '' ? '<section class="og-pform__section"><header class="og-pform__section-head"><h2><i data-lucide="list" aria-hidden="true"></i>Profile fields</h2></header>' . $list($fields) . '</section>' : '')
            . '<section class="og-pform__section"><header class="og-pform__section-head"><h2><i data-lucide="mail" aria-hidden="true"></i>Contact details</h2></header>' . $list($contacts) . '</section>'
            . '<section class="og-pform__section"><header class="og-pform__section-head"><h2><i data-lucide="settings-2" aria-hidden="true"></i>Messages &amp; presence</h2></header>' . $list($other) . '</section>'
            . $this->actions('Save visibility')
            . Form::closeForm() . '</div>';
    }
}
