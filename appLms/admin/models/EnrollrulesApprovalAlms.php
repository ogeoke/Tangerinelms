<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/lib/lib.plugineventnotifier.php';
require_once __DIR__ . '/EnrollrulesEvents.php';

/**
 * The approval step of the enrollment rules.
 *
 * A rule can ask for approval (core_rules.need_approval) and say who approves (core_rules.approver_ids; empty = the super administrators). When such a rule
 * would enrol people, nothing is enrolled: the people and the courses wait in a request (core_rules_approval, core_rules_approval_item) and the approvers are told
 * through the Event Manager. An approver accepts (the people are enrolled, as the rules do, with a rule log that can be rolled back) or refuses (nobody is enrolled).
 * It follows the Content approval plugin: the approvers are chosen among the administrators, the requests wait in a list, each is accepted or refused with a comment.
 *
 * Where the migration has not run (the columns or the tables are missing) nothing here is active and the rules behave as before.
 */
class EnrollrulesApprovalAlms
{
    public const EVENT = EnrollRulesEvents::APPROVAL;

    /** a request that still waits after this many days gets a reminder, and again after the same number of days */
    public const REMIND_AFTER_DAYS = 3;

    /** @var bool|null */
    private static $ready = null;

    /** @var EnrollrulesAlms */
    private $rules;

    public function __construct(EnrollrulesAlms $rules)
    {
        $this->rules = $rules;
    }

    /** true when the migration has run: the two columns of the rules and the two tables of the requests exist */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            self::$ready = sql_column_exists('core_rules', 'need_approval') && sql_column_exists('core_rules', 'approver_ids')
                && sql_column_exists('core_rules_approval', 'id') && sql_column_exists('core_rules_approval_item', 'id');
        }

        return self::$ready;
    }

    /** the Event Manager notification sent to the approver chosen on the rule (see EnrollRulesEvents) */
    public static function eventDef(): array
    {
        return EnrollRulesEvents::approval();
    }

    // ---- settings of a rule

    /** @return array ['need' => bool, 'approvers' => int[]] */
    public function settings($id_rule): array
    {
        $out = ['need' => false, 'approvers' => []];
        if (!self::ready()) {
            return $out;
        }
        $row = sql_fetch_row(sql_query('SELECT need_approval, approver_ids FROM %adm_rules WHERE id_rule = ' . (int) $id_rule . getTenantQuery('%adm_rules')));
        if ($row) {
            $out['need'] = (int) $row[0] === 1;
            $out['approvers'] = self::ids((string) $row[1]);
        }

        return $out;
    }

    /**
     * @param int[] $approvers who approves; only administrators of the company count; none = the super administrators
     */
    public function saveSettings($id_rule, bool $need, array $approvers): bool
    {
        if (!self::ready()) {
            return false;
        }
        $allowed = array_keys($this->administrators());
        $approvers = array_values(array_intersect(array_unique(array_map('intval', $approvers)), $allowed));

        return (bool) sql_query('UPDATE %adm_rules SET need_approval = ' . ($need ? 1 : 0) . ", approver_ids = '" . implode(',', $approvers) . "' WHERE id_rule = " . (int) $id_rule . getTenantQuery('%adm_rules'));
    }

    /** @return array [idst => ['idst', 'userid', 'name']] the active administrators and super administrators of this company: the people who can be chosen as approvers */
    public function administrators(): array
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $groups = array_filter([(int) $acl->getGroupST(ADMIN_GROUP_GODADMIN), (int) $acl->getGroupST(ADMIN_GROUP_ADMIN)]);
        if (!$groups) {
            return [];
        }
        $out = [];
        $result = sql_query('SELECT DISTINCT u.idst, u.userid, u.firstname, u.lastname FROM %adm_user AS u JOIN %adm_group_members AS m ON m.idstMember = u.idst'
            . ' WHERE u.valid = 1 AND m.idst IN (' . implode(',', $groups) . ')' . getTenantQuery('%adm_user', 'u') . ' ORDER BY u.lastname, u.firstname');
        while ($row = sql_fetch_assoc($result)) {
            $name = trim($row['firstname'] . ' ' . $row['lastname']);
            $out[(int) $row['idst']] = ['idst' => (int) $row['idst'], 'userid' => ltrim((string) $row['userid'], '/'), 'name' => $name !== '' ? $name : ltrim((string) $row['userid'], '/')];
        }

        return $out;
    }

    /**
     * the super administrators of a company (this one, or the one given: the scheduler works for every company): they approve when a rule names nobody
     */
    private function superAdministrators($tenant = false): array
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        $group = (int) $acl->getGroupST(ADMIN_GROUP_GODADMIN);
        if ($group <= 0) {
            return [];
        }
        $out = [];
        $scope = $tenant === false ? getTenantQuery('%adm_user', 'u') : ($tenant === null ? ' AND u.tenant_id IS NULL' : ' AND u.tenant_id = ' . (int) $tenant);
        $result = sql_query('SELECT DISTINCT u.idst FROM %adm_user AS u JOIN %adm_group_members AS m ON m.idstMember = u.idst WHERE u.valid = 1 AND m.idst = ' . $group . $scope);
        while ($row = sql_fetch_row($result)) {
            $out[] = (int) $row[0];
        }

        return $out;
    }

    private static function ids(string $list): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $list)))));
    }

    /** the approvers of a request or a rule: the ones named, else the super administrators */
    private function approversOf(string $list, $tenant = false): array
    {
        $named = self::ids($list);

        return $named ?: $this->superAdministrators($tenant);
    }

    /**
     * Reminds the approvers of the requests that still wait: a request that has waited for $afterDays days since it was made (or since the last reminder) gets
     * the reminder event again. Called by the scheduler (Enrollment Approval Reminder Task), once a day, for every company.
     *
     * @return int the number of requests reminded
     */
    public function remind(int $afterDays = self::REMIND_AFTER_DAYS): int
    {
        if (!self::ready() || !sql_column_exists('core_rules_approval', 'last_reminded_at')) {
            return 0;
        }
        $limit = date('Y-m-d H:i:s', time() - max(1, $afterDays) * 86400);
        $result = sql_query("SELECT a.id, a.id_rule, a.approver_ids, a.tenant_id, a.created_at, a.last_reminded_at FROM core_rules_approval a WHERE a.approval_status = 'pending'"
            . " AND (CASE WHEN a.last_reminded_at IS NULL THEN a.created_at ELSE a.last_reminded_at END) <= '" . $limit . "' ORDER BY a.id");
        $reminded = 0;
        $due = [];
        while ($row = sql_fetch_assoc($result)) {
            $due[] = $row;
        }
        foreach ($due as $row) {
            $tenant = $row['tenant_id'] === null ? null : (int) $row['tenant_id'];
            $approvers = $this->approversOf((string) $row['approver_ids'], $tenant);
            $counts = sql_fetch_row(sql_query('SELECT COUNT(DISTINCT id_user), COUNT(DISTINCT id_course) FROM core_rules_approval_item WHERE id_approval = ' . (int) $row['id']));
            $rule = $this->rules->getRule((int) $row['id_rule']);
            $days = max(1, (int) floor((time() - strtotime((string) $row['created_at'])) / 86400));
            try {
                \PluginEventNotifier::fire(EnrollRulesEvents::approvalReminder(), $approvers, [
                    'rule' => htmlspecialchars((string) ($rule->title ?? ''), ENT_QUOTES, 'UTF-8'),
                    'days' => $days,
                    'people' => (int) ($counts[0] ?? 0),
                    'courses' => (int) ($counts[1] ?? 0),
                    'link' => htmlspecialchars(rtrim((string) \Tangerine365\lib\Get::site_url(), '/') . '/appLms/index.php?r=alms/enrollrules/approvals&open=' . (int) $row['id'], ENT_QUOTES, 'UTF-8'),
                ]);
            } catch (\Throwable $e) {
                continue;   // a message that cannot be sent never stops the others; it is tried again at the next run
            }
            sql_query('UPDATE core_rules_approval SET last_reminded_at = ' . sql_get_current_date() . ' WHERE id = ' . (int) $row['id']);
            \Tangerine365\lib\Audit\AuditLog::record('Enrollment Rule Approval Reminder', [
                'summary' => 'Approvers reminded of a request that waits',
                'event_type' => 'enrollment_rule.approval_reminded',
                'category' => 'enrollment',
                'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
                'resource' => \Tangerine365\lib\Audit\AuditLog::resource('enrollment_rule_approval', (int) $row['id']),
                'context' => ['Rule ID' => (int) $row['id_rule'], 'Days waiting' => $days, 'Approvers' => count($approvers)],
            ]);
            ++$reminded;
        }

        return $reminded;
    }

    // ---- requests

    /**
     * Puts people and courses in a request that waits for approval. The pairs already enrolled, and the pairs already waiting for the same rule, are left out.
     *
     * @param int[] $users
     * @param int[] $courses
     *
     * @return int the number of enrolments that wait now (0 when there was nothing new)
     */
    public function queue($id_rule, string $approvers, string $trigger, array $users, array $courses): int
    {
        if (!self::ready()) {
            return 0;
        }
        $users = array_values(array_unique(array_filter(array_map('intval', $users))));
        $courses = array_values(array_unique(array_filter(array_map('intval', $courses))));
        if (!$users || !$courses) {
            return 0;
        }

        $skip = [];
        foreach (array_chunk($users, 400) as $chunk) {
            $result = sql_query('SELECT idUser, idCourse FROM %lms_courseuser WHERE idUser IN (' . implode(',', $chunk) . ') AND idCourse IN (' . implode(',', $courses) . ')');
            while (list($u, $c) = sql_fetch_row($result)) {
                $skip[$u . '_' . $c] = true;
            }
            $result = sql_query('SELECT i.id_user, i.id_course FROM core_rules_approval_item i JOIN core_rules_approval a ON a.id = i.id_approval'
                . " WHERE a.approval_status = 'pending' AND a.id_rule = " . (int) $id_rule . ' AND i.id_user IN (' . implode(',', $chunk) . ') AND i.id_course IN (' . implode(',', $courses) . ')');
            while (list($u, $c) = sql_fetch_row($result)) {
                $skip[$u . '_' . $c] = true;
            }
        }
        $items = [];
        foreach ($users as $u) {
            foreach ($courses as $c) {
                if (!isset($skip[$u . '_' . $c])) {
                    $items[] = [$u, $c];
                }
            }
        }
        if (!$items) {
            return 0;
        }

        $approverIds = $this->approversOf($approvers);
        $actor = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $ok = sql_query('INSERT INTO core_rules_approval (id_rule, trigger_action, requested_by, approver_ids, approval_status) VALUES ('
            . (int) $id_rule . ", '" . sql_escape_string(substr($trigger, 0, 64)) . "', " . $actor . ", '" . implode(',', self::ids($approvers)) . "', 'pending')");
        if (!$ok) {
            return 0;
        }
        $id = (int) sql_insert_id();
        updateTenantIdAfterInsert('core_rules_approval', null, 'id');
        foreach (array_chunk($items, 500) as $chunk) {
            $values = [];
            foreach ($chunk as [$u, $c]) {
                $values[] = '(' . $id . ', ' . $u . ', ' . $c . ')';
            }
            sql_query('INSERT INTO core_rules_approval_item (id_approval, id_user, id_course) VALUES ' . implode(',', $values));
        }

        $this->notify($id, $id_rule, $trigger, count(array_unique(array_column($items, 0))), count(array_unique(array_column($items, 1))), $approverIds);
        \Tangerine365\lib\Audit\AuditLog::record('Enrollment Rule Approval Requested', [
            'summary' => 'Enrollment rule waits for approval',
            'event_type' => 'enrollment_rule.approval_requested',
            'category' => 'enrollment',
            'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('enrollment_rule_approval', $id),
            'context' => ['Rule ID' => (int) $id_rule, 'Trigger' => $trigger, 'People' => count(array_unique(array_column($items, 0))), 'Courses' => count(array_unique(array_column($items, 1)))],
        ]);

        return count($items);
    }

    /** the approvers are told through the Event Manager (an administrator can switch the event off there and reword its mail template) */
    private function notify($id_request, $id_rule, string $trigger, int $people, int $courses, array $approverIds): void
    {
        $rule = $this->rules->getRule($id_rule);
        $h = static function ($t) {
            return htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
        };
        $labels = ['_LOG_USERS_TO_GROUP' => 'people were added to a group', '_LOG_USERS_TO_FNCROLE' => 'people were given a company role', '_LOG_USERS_TO_ORGCHART' => 'people were added to a department',
            '_NEW_USER' => 'a new user was created, or the rule was applied to the existing users', '_USER_ASSIGNED_TO_TREE' => 'a user was added to a department'];
        $why = $labels[$trigger] ?? 'the rule was applied';
        try {
            \PluginEventNotifier::fire(self::eventDef(), $approverIds, [
                'rule' => $h($rule->title ?? ''),
                'people' => (int) $people,
                'courses' => (int) $courses,
                'trigger' => $h(Lang::t($trigger, 'enrollrules', [], false, $why)),
                'link' => $h(rtrim((string) \Tangerine365\lib\Get::site_url(), '/') . '/appLms/index.php?r=alms/enrollrules/approvals&open=' . (int) $id_request),
            ]);
        } catch (\Throwable $e) {
            // a message that cannot be sent never stops the request from being made
        }
    }

    /** @return int the number of requests waiting that this person can decide */
    public function pendingCount(int $user): int
    {
        return count($this->requests('pending', $user));
    }

    /**
     * @return array[] requests (newest first): id, id_rule, rule, trigger, requested_by (name), created_at, people, courses, status, comment, reviewer (name), reviewed_at
     */
    public function requests(string $status, int $user, int $limit = 100): array
    {
        if (!self::ready()) {
            return [];
        }
        $where = $status === 'pending' ? "a.approval_status = 'pending'" : "a.approval_status <> 'pending'";
        $result = sql_query('SELECT a.id, a.id_rule, a.trigger_action, a.requested_by, a.approver_ids, a.approval_status, a.comment, a.reviewed_by, a.reviewed_at, a.created_at, r.title,'
            . ' (SELECT COUNT(DISTINCT i.id_user) FROM core_rules_approval_item i WHERE i.id_approval = a.id) AS people,'
            . ' (SELECT COUNT(DISTINCT i.id_course) FROM core_rules_approval_item i WHERE i.id_approval = a.id) AS courses'
            . ' FROM core_rules_approval a LEFT JOIN %adm_rules r ON r.id_rule = a.id_rule WHERE ' . $where . getTenantQuery('core_rules_approval', 'a') . ' ORDER BY a.id DESC');
        $rows = [];
        $names = [];
        while ($row = sql_fetch_assoc($result)) {
            if (!$this->canDecide($user, (string) $row['approver_ids']) && !in_array($user, [(int) $row['reviewed_by'], (int) $row['requested_by']], true)) {
                continue;
            }
            $rows[] = $row;
            $names[(int) $row['requested_by']] = true;
            $names[(int) $row['reviewed_by']] = true;
            if (count($rows) >= $limit) {
                break;
            }
        }
        $names = $this->userNames(array_keys($names));
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'], 'id_rule' => (int) $row['id_rule'], 'rule' => (string) $row['title'], 'trigger' => (string) $row['trigger_action'],
                'requested_by' => $names[(int) $row['requested_by']] ?? '', 'created_at' => (string) $row['created_at'], 'people' => (int) $row['people'], 'courses' => (int) $row['courses'],
                'status' => (string) $row['approval_status'], 'comment' => (string) $row['comment'], 'reviewer' => $names[(int) $row['reviewed_by']] ?? '', 'reviewed_at' => (string) $row['reviewed_at'],
                'can_decide' => $row['approval_status'] === 'pending' && $this->canDecide($user, (string) $row['approver_ids']),
            ];
        }

        return $out;
    }

    /** a super administrator can decide every request; an approver the ones that name them (a request that names nobody is for the super administrators) */
    public function canDecide(int $user, string $approvers): bool
    {
        if (isSuperAdmin()) {
            return true;
        }

        return in_array($user, self::ids($approvers), true);
    }

    /** @return array|null one request with its people and courses (grouped by course), null when it does not exist or is not this company's */
    public function request(int $id, int $user): ?array
    {
        foreach (array_merge($this->requests('pending', $user, 1000), $this->requests('done', $user, 1000)) as $row) {
            if ($row['id'] === $id) {
                $items = [];
                $result = sql_query('SELECT i.id_user, i.id_course FROM core_rules_approval_item i WHERE i.id_approval = ' . $id);
                $users = [];
                $courses = [];
                while (list($u, $c) = sql_fetch_row($result)) {
                    $items[(int) $c][] = (int) $u;
                    $users[(int) $u] = true;
                    $courses[(int) $c] = true;
                }
                $userNames = $this->userNames(array_keys($users));
                $courseNames = [];
                if ($courses) {
                    $result = sql_query('SELECT idCourse, name FROM %lms_course WHERE idCourse IN (' . implode(',', array_keys($courses)) . ')');
                    while (list($c, $n) = sql_fetch_row($result)) {
                        $courseNames[(int) $c] = (string) $n;
                    }
                }
                $row['courses_list'] = [];
                foreach ($items as $c => $list) {
                    $row['courses_list'][] = ['id' => $c, 'name' => $courseNames[$c] ?? ('#' . $c), 'users' => array_map(static function ($u) use ($userNames) {
                        return $userNames[$u] ?? ('#' . $u);
                    }, $list)];
                }

                return $row;
            }
        }

        return null;
    }

    private function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $out = [];
        foreach (array_chunk($ids, 400) as $chunk) {
            $result = sql_query('SELECT idst, userid, firstname, lastname FROM %adm_user WHERE idst IN (' . implode(',', $chunk) . ')');
            while ($row = sql_fetch_assoc($result)) {
                $name = trim($row['firstname'] . ' ' . $row['lastname']);
                $out[(int) $row['idst']] = $name !== '' ? $name : ltrim((string) $row['userid'], '/');
            }
        }

        return $out;
    }

    /**
     * An approver accepts or refuses a request. Accepting enrols the people in the courses (those not in a course yet, active users, courses that still exist),
     * under one entry of the rule log, so that it can be rolled back; refusing enrols nobody.
     *
     * The request is claimed first, so two decisions at the same moment cannot both go through. If the enrolment fails the request waits again and can be accepted again
     * (the people enrolled so far are skipped then).
     *
     * @return array ['done' => bool, 'reason' => '' | 'unknown' | 'forbidden' | 'closed' | 'failed', 'enrolled' => int]
     */
    public function decide(int $id, string $decision, string $comment, int $user): array
    {
        $result = ['done' => false, 'reason' => '', 'enrolled' => 0];
        $request = self::ready() ? $this->request($id, $user) : null;
        if (!$request) {
            $result['reason'] = 'unknown';

            return $result;
        }
        if ($request['status'] !== 'pending') {
            $result['reason'] = 'closed';

            return $result;
        }
        if (!$request['can_decide']) {
            $result['reason'] = 'forbidden';

            return $result;
        }

        // the claim: only one decision can move the request out of "pending". The mark in the comment says which one did (the number of changed rows is not reliable on every database driver)
        $approve = $decision === 'approved';
        $claim = 'claim-' . bin2hex(random_bytes(8));
        sql_query("UPDATE core_rules_approval SET approval_status = '" . ($approve ? 'approved' : 'rejected') . "', reviewed_by = " . $user . ', reviewed_at = ' . sql_get_current_date()
            . ", comment = '" . $claim . "' WHERE id = " . $id . " AND approval_status = 'pending'");
        $owner = sql_fetch_row(sql_query('SELECT comment FROM core_rules_approval WHERE id = ' . $id));
        if (!$owner || (string) $owner[0] !== $claim) {
            $result['reason'] = 'closed';

            return $result;
        }

        if ($approve) {
            $enrolled = $this->enrol($request);
            if ($enrolled === null) {
                sql_query("UPDATE core_rules_approval SET approval_status = 'pending', reviewed_by = NULL, reviewed_at = NULL, comment = NULL WHERE id = " . $id);
                \Tangerine365\lib\Audit\AuditLog::record('Enrollment Rule Approval Failed', [
                    'summary' => 'Enrollment rule approval could not enrol the people; the request waits again',
                    'event_type' => 'enrollment_rule.approval_failed',
                    'category' => 'enrollment',
                    'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
                    'resource' => \Tangerine365\lib\Audit\AuditLog::resource('enrollment_rule_approval', $id),
                    'context' => ['Rule ID' => (int) $request['id_rule'], 'People' => (int) $request['people'], 'Courses' => (int) $request['courses']],
                ]);
                $result['reason'] = 'failed';

                return $result;
            }
            $result['enrolled'] = $enrolled;
        }

        sql_query("UPDATE core_rules_approval SET comment = '" . sanitizeData(substr($comment, 0, 1000)) . "' WHERE id = " . $id);
        \Tangerine365\lib\Audit\AuditLog::record($approve ? 'Enrollment Rule Approval Accepted' : 'Enrollment Rule Approval Refused', [
            'summary' => $approve ? 'Enrollment rule approval accepted' : 'Enrollment rule approval refused',
            'event_type' => $approve ? 'enrollment_rule.approval_approved' : 'enrollment_rule.approval_rejected',
            'category' => 'enrollment',
            'result' => \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('enrollment_rule_approval', $id),
            'context' => ['Rule ID' => (int) $request['id_rule'], 'People' => (int) $request['people'], 'Courses' => (int) $request['courses'], 'Enrolled' => (int) $result['enrolled']],
        ]);
        $result['done'] = true;

        return $result;
    }

    /** @return int|null the number of people enrolled, null when an enrolment failed */
    private function enrol(array $request): ?int
    {
        try {
            require_once _lms_ . '/lib/lib.subscribe.php';
            $cs = new CourseSubscribe_Management();
            $id_log = $this->rules->addLogEntry('_RULE_APPROVED', [$request['id_rule']]);
            if (!$id_log) {
                return null;
            }
            $exists = $this->rules->onlyExistingCourses(array_column($request['courses_list'], 'id'));
            $result_items = sql_query('SELECT i.id_user, i.id_course FROM core_rules_approval_item i WHERE i.id_approval = ' . (int) $request['id']);
            $byCourse = [];
            while (list($u, $c) = sql_fetch_row($result_items)) {
                if (in_array((int) $c, $exists, true)) {
                    $byCourse[(int) $c][] = (int) $u;
                }
            }
            $ok = true;
            $enrolled = 0;
            foreach ($byCourse as $course => $users) {
                $active = [];
                foreach (array_chunk($users, 400) as $chunk) {
                    $r = sql_query('SELECT idst FROM %adm_user WHERE valid = 1 AND idst IN (' . implode(',', $chunk) . ')' . getTenantQuery('%adm_user'));
                    while (list($idst) = sql_fetch_row($r)) {
                        $active[] = (int) $idst;
                    }
                }
                if ($active) {
                    $ok = $cs->subscribeUsers($active, $course, 3, $id_log) && $ok;   // keeps going: the other courses are not held back by one that fails
                    $enrolled += count($active);
                }
            }

            return $ok ? $enrolled : null;
        } catch (\Throwable $e) {
            error_log('Enrollment rule approval ' . (int) $request['id'] . ': ' . $e->getMessage());

            return null;
        }
    }
}
