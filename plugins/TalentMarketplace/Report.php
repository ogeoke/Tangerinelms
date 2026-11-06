<?php

namespace Plugin\TalentMarketplace;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\TalentMarketplace\Support\TenantScope;
use Plugin\TalentMarketplace\Support\Text;

/**
 * The report type "Talent Marketplace" of the LMS Reports (Reports > create report). Three reports to choose from in the columns step: time to fill vacancies,
 * applications by outcome, and internal moves (employees selected for a vacancy). Each can be limited to a period, saved, scheduled and exported like any
 * other report. Only the vacancies and applications of the administrator's own company are used (a scheduled report uses the company it was saved for), and
 * the people of the internal-moves report are limited to the ones the administrator may see. Nothing is written.
 */
class Report extends \ReportPlugin
{
    public $page_title = false;

    public function __construct($id_report, $report_name = false)
    {
        Plugin::bootstrap();
        parent::__construct($id_report, $report_name);
        $this->usestandardtitle_rows = false;

        $this->_set_columns_category('time_to_fill', '_TALENT_RPT_FILL', 'get_period_filter', 'show_report_fill', '_get_fill_data');
        $this->_set_columns_category('outcomes', '_TALENT_RPT_OUTCOMES', 'get_period_filter', 'show_report_outcomes', '_get_outcomes_data');
        $this->_set_columns_category('moves', '_TALENT_RPT_MOVES', 'get_period_filter', 'show_report_moves', '_get_moves_data');
    }

    // ---- the wizard ------------------------------------------------------------------------------

    /** the report data of the wizard is kept in the session as an array */
    private function remember(array $changes): array
    {
        $data = $this->session->get('report_tempdata');
        $data = is_array($data) ? $data : [];
        foreach ($changes as $key => $value) {
            $data[$key] = $value;
        }
        $this->session->set('report_tempdata', $data);
        $this->session->save();

        return $data;
    }

    /** these reports are about vacancies, not about a selection of users: this step is skipped */
    public function get_rows_filter()
    {
        $data = $this->session->get('report_tempdata');
        if (!is_array($data) || !isset($data['rows_filter'])) {
            $this->remember(['rows_filter' => ['users' => [], 'all_users' => true]]);
        }
        \Util::jump_to($this->next_url);
    }

    /** the one filter of the three reports: a period */
    public function get_period_filter()
    {
        if (isset($_POST['undo_filter'])) {
            \Util::jump_to($this->back_url);
        }
        $data = $this->session->get('report_tempdata');
        $data = is_array($data) ? $data : [];
        $filter = isset($data['columns_filter']) && is_array($data['columns_filter']) ? $data['columns_filter'] : ['start_date' => '', 'end_date' => ''];
        if (isset($_POST['update_tempdata'])) {
            $filter = [
                'start_date' => \Format::dateDb(\Tangerine365\lib\Get::req('tm_start_date', DOTY_STRING, ''), 'date'),
                'end_date' => \Format::dateDb(\Tangerine365\lib\Get::req('tm_end_date', DOTY_STRING, ''), 'date'),
            ];
            $this->remember(['columns_filter' => $filter]);
        }
        if (isset($_POST['import_filter']) || isset($_POST['show_filter']) || isset($_POST['pre_filter'])) {
            $url = $this->next_url;
            if (isset($_POST['pre_filter'])) {
                $url .= '&show=1&nosave=1';
            }
            if (isset($_POST['show_filter'])) {
                $url .= '&show=1';
            }
            \Util::jump_to($url);
        }
        $box = new \ReportBox('tm_period');
        $box->title = Text::t('Period');
        $box->description = Text::t('Leave the dates empty to include everything. Time to fill and applications use the date the vacancy was published or applied for; internal moves use the date of the decision.');
        $box->body .= \Form::getDatefield(Text::t('From'), 'tm_start_date', 'tm_start_date', (string)($filter['start_date'] ?? ''));
        $box->body .= \Form::getDatefield(Text::t('To'), 'tm_end_date', 'tm_end_date', (string)($filter['end_date'] ?? ''));
        $box->body .= \Form::getHidden('update_tempdata', 'update_tempdata', 1);
        cout($box->get());
    }

    // ---- showing ---------------------------------------------------------------------------------

    public function show_report_fill($data = null)
    {
        cout($this->_get_fill_data('html', $data));
    }

    public function show_report_outcomes($data = null)
    {
        cout($this->_get_outcomes_data('html', $data));
    }

    public function show_report_moves($data = null)
    {
        cout($this->_get_moves_data('html', $data));
    }

    // ---- the data --------------------------------------------------------------------------------

    /** @return array [start 'Y-m-d 00:00:00' or '', end 'Y-m-d 23:59:59' or '', tenant id] */
    private function scope($ref): array
    {
        $filter = isset($ref['columns_filter']) ? $ref['columns_filter'] : [];
        $one = static function ($v): string {
            $v = substr((string)$v, 0, 10);

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        };
        $start = $one($filter['start_date'] ?? '');
        $end = $one($filter['end_date'] ?? '');
        if ($start !== '' && $end !== '' && $start > $end) {
            $start = $end = '';
        }
        $tenant = isset($ref['tenant_id']) && $ref['tenant_id'] !== null ? (int)$ref['tenant_id'] : TenantScope::id();

        return [$start !== '' ? $start . ' 00:00:00' : '', $end !== '' ? $end . ' 23:59:59' : '', $tenant];
    }

    private function table(string $type, array $head, array $rows, string $empty): string
    {
        if (!$rows) {
            return '<p>' . Text::h($empty) . '</p>';
        }
        require_once _lms_ . '/admin/modules/report/report_tableprinter.php';
        require_once _lms_ . '/admin/modules/report/report_tableprinter.php';
        $buffer = new \ReportTablePrinter($type);
        $buffer->openTable('', '');
        $buffer->openHeader();
        $buffer->addHeader($head);
        $buffer->closeHeader();
        $buffer->openBody();
        foreach ($rows as $line) {
            $buffer->addLine($line);
        }
        $buffer->closeBody();
        $buffer->closeTable();

        return $buffer->get();
    }

    private function dataOf($report_data)
    {
        if ($report_data === null) {
            return $this->session->get('report_tempdata');
        }

        return $report_data;
    }

    private function inPeriod(string $column, string $start, string $end): string
    {
        return ($start !== '' ? ' AND ' . $column . " >= '" . $start . "'" : '') . ($end !== '' ? ' AND ' . $column . " <= '" . $end . "'" : '');
    }

    private function fetch(string $sql): array
    {
        $out = [];
        $result = sql_query($sql);
        while ($result && ($row = sql_fetch_assoc($result))) {
            $out[] = $row;
        }

        return $out;
    }

    /** vacancies from publishing to the day the last place was filled (the decision on the last selected application) */
    public function _get_fill_data($type = 'html', $report_data = null)
    {
        [$start, $end, $tenant] = $this->scope($this->dataOf($report_data));
        $before = TenantScope::$override;
        TenantScope::$override = $tenant;
        try {
            $rows = $this->fetch(
                'SELECT o.id, o.title, o.role_name, o.status, o.places_total, o.places_taken, o.published_at,'
                . " (SELECT MAX(a.decided_at) FROM tm_application a WHERE a.id_opportunity = o.id AND a.status = 'selected' AND a.tenant_id = o.tenant_id) AS filled_at"
                . ' FROM tm_opportunity o WHERE o.published_at IS NOT NULL' . TenantScope::andWhere('o') . $this->inPeriod('o.published_at', $start, $end)
                . ' ORDER BY o.published_at DESC, o.id DESC'
            );
        } finally {
            TenantScope::$override = $before;
        }
        $labels = ['draft' => Text::t('Draft'), 'published' => Text::t('Published'), 'closed' => Text::t('Closed'), 'filled' => Text::t('Filled'), 'cancelled' => Text::t('Cancelled')];
        $lines = [];
        $days = [];
        foreach ($rows as $r) {
            $took = '-';
            $filled = '';
            if ($r['status'] === 'filled' && !empty($r['filled_at']) && !empty($r['published_at'])) {
                $filled = substr((string)$r['filled_at'], 0, 10);
                $n = max(0, (int)floor((strtotime((string)$r['filled_at']) - strtotime((string)$r['published_at'])) / 86400));
                $days[] = $n;
                $took = (string)$n;
            }
            $lines[] = [(string)$r['title'], (string)$r['role_name'], $labels[$r['status']] ?? (string)$r['status'], substr((string)$r['published_at'], 0, 10), $filled !== '' ? $filled : '-', $took, $r['places_taken'] . ' / ' . $r['places_total']];
        }
        if ($days) {
            $lines[] = [Text::t('Average days to fill'), '', '', '', '', (string)round(array_sum($days) / count($days), 1), ''];
        }
        $head = [Text::t('Vacancy'), Text::t('Company role'), Text::t('Status'), Text::t('Published on'), Text::t('Filled on'), Text::t('Days to fill'), Text::t('Places filled')];

        return $this->table($type, $head, $lines, Text::t('There are no published vacancies in this period.'));
    }

    /** how the applications of each vacancy ended */
    public function _get_outcomes_data($type = 'html', $report_data = null)
    {
        [$start, $end, $tenant] = $this->scope($this->dataOf($report_data));
        $before = TenantScope::$override;
        TenantScope::$override = $tenant;
        try {
            $rows = $this->fetch(
                'SELECT o.id, o.title, a.status AS app_status, COUNT(a.id) AS n FROM tm_opportunity o JOIN tm_application a ON a.id_opportunity = o.id AND a.tenant_id = o.tenant_id'
                . ' WHERE 1 = 1' . TenantScope::andWhere('o') . $this->inPeriod('a.applied_at', $start, $end) . ' GROUP BY o.id, o.title, a.status ORDER BY o.id DESC'
            );
        } finally {
            TenantScope::$override = $before;
        }
        $order = ['submitted', 'in_review', 'shortlisted', 'selected', 'declined', 'withdrawn'];
        $per = [];
        foreach ($rows as $r) {
            $per[$r['id']]['title'] = (string)$r['title'];
            $per[$r['id']][(string)$r['app_status']] = (int)$r['n'];
        }
        $lines = [];
        $totals = array_fill_keys($order, 0);
        foreach ($per as $p) {
            $line = [$p['title']];
            $sum = 0;
            foreach ($order as $s) {
                $n = $p[$s] ?? 0;
                $totals[$s] += $n;
                $sum += $n;
                $line[] = (string)$n;
            }
            array_splice($line, 1, 0, [(string)$sum]);
            $line[] = $sum > 0 ? round(100 * ($p['selected'] ?? 0) / $sum) . '%' : '-';
            $lines[] = $line;
        }
        if ($lines) {
            $sumAll = array_sum($totals);
            $total = [Text::t('All vacancies'), (string)$sumAll];
            foreach ($order as $s) {
                $total[] = (string)$totals[$s];
            }
            $total[] = $sumAll > 0 ? round(100 * $totals['selected'] / $sumAll) . '%' : '-';
            $lines[] = $total;
        }
        $head = [Text::t('Vacancy'), Text::t('Applications'), Text::t('Received'), Text::t('Being reviewed'), Text::t('Shortlisted'), Text::t('Selected'), Text::t('Not taken forward'), Text::t('Withdrawn'), Text::t('Selected %')];

        return $this->table($type, $head, $lines, Text::t('There are no applications in this period.'));
    }

    /** the employees selected for a vacancy: who moved to which role, and when it was decided */
    public function _get_moves_data($type = 'html', $report_data = null)
    {
        $ref = $this->dataOf($report_data);
        [$start, $end, $tenant] = $this->scope($ref);
        $before = TenantScope::$override;
        TenantScope::$override = $tenant;
        try {
            $rows = $this->fetch(
                'SELECT a.id_user, o.title, o.role_name, o.department_code, a.decided_at, u.userid, u.firstname, u.lastname'
                . ' FROM tm_application a JOIN tm_opportunity o ON o.id = a.id_opportunity AND o.tenant_id = a.tenant_id JOIN core_user u ON u.idst = a.id_user'
                . " WHERE a.status = 'selected'" . TenantScope::andWhere('a') . $this->inPeriod('a.decided_at', $start, $end) . ' ORDER BY a.decided_at DESC, a.id DESC'
            );
        } finally {
            TenantScope::$override = $before;
        }
        // an administrator below the top level sees only the employees of the folders they manage
        $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        if ($report_data === null && $user && !$user->isAnonymous() && $user->getUserLevelId() != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $acl = new \Tangerine365ACLManager();
            $acl->include_suspended = true;
            $visible = array_flip(array_unique($acl->getAllUsersFromIdst((new \AdminPreference())->getAdminTree($user->getIdST()))));
            $rows = array_values(array_filter($rows, static function (array $r) use ($visible): bool {
                return isset($visible[(int)$r['id_user']]);
            }));
        }
        $lines = [];
        foreach ($rows as $r) {
            $name = trim($r['firstname'] . ' ' . $r['lastname']);
            $lines[] = [$name !== '' ? $name : ltrim((string)$r['userid'], '/'), ltrim((string)$r['userid'], '/'), (string)$r['title'], (string)$r['role_name'], (string)$r['department_code'], substr((string)$r['decided_at'], 0, 10)];
        }
        $head = [Text::t('Employee'), Text::t('User id'), Text::t('Vacancy'), Text::t('Company role'), Text::t('Department'), Text::t('Decided on')];

        return $this->table($type, $head, $lines, Text::t('Nobody was selected for a vacancy in this period.'));
    }
}
