<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

//report session managemente class

//report superclass

/**
 * The tenant condition of a report query. $tenantId: a tenant's id, 0 for the main site of a cloud instance
 * (only its own records, as getTenantQuery() keeps them everywhere else), null when there is no tenancy.
 */
function report_tenant_condition($tenantId, string $column, string $glue = 'AND'): string
{
    if ($tenantId === null || $tenantId === '') {
        return '';
    }

    return ' ' . $glue . ' ' . $column . ((int) $tenantId > 0 ? ' = ' . (int) $tenantId : ' IS NULL') . ' ';
}

class Report
{
    public $id_report;

    public $report_name = '';

    public $report_descr = '';

    public $back_url = '';
    public $jump_url = '';
    public $next_url = '';

    public $lang;

    public $usestandardtitle_rows = true;
    //var $usestandardtitle_cols = true;

    public $columns_categories = [];

    public $db = null;

    protected $session;

    public const _REPORT_SESSION = 'report_tempdata';
    public const _RS_ID = 'id_report';
    public const _RS_ROWS_FILTER = 'rows_filter';
    public const _RS_COLS_FILTER = 'columns_filter';
    public const _RS_COLS_CATEGORY = 'columns_filter_category';

    public function __construct($id_report, $report_name = false)
    {
        $this->id_report = $id_report;
        if ($report_name == false) {
            $this->_load();
        } else {
            $this->lang = Tangerine365Language::createInstance('report', 'framework');
            $this->report_name = $this->lang->def($report_name);
            $this->report_descr = $this->lang->def($report_name);
        }

        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    }

    public function get_name()
    {
        return $this->report_name;
    }

    public function get_description()
    {
        return $this->report_descr;
    }

    //function to override in subclasses
    public function play_filter_rows()
    {
        return '';
    }

    //function to override in subclasses
    public function play_filter_columns()
    {
        return '';
    }

    public function apply_filter()
    {
    }

    //******************************************************************************
    /**
     * The tenant a report run is for: the report's own (the results page and the scheduler pass it in the data),
     * else the tenant of the site the user is on. Null for a report of the main site.
     */
    public function reportTenant($data): ?int
    {
        $tenant = is_array($data) ? ($data['tenant_id'] ?? null) : null;
        if ($tenant === null && function_exists('isCloudInstance') && isCloudInstance()) {
            $tenant = isTenantInstance() ? (int) getCurrentTenantId() : 0; // 0: the main site
        }

        return $tenant === null ? null : (int) $tenant;
    }

    /** " AND alias.tenant_id = N" for a tenant's report, nothing for the main site's */
    public function tenantSql($data, string $alias = ''): string
    {
        return report_tenant_condition($this->reportTenant($data), ($alias !== '' ? $alias . '.' : '') . 'tenant_id');
    }

    /** " AND <column> IN (users of the tenant)" for a tenant's report, for queries that read enrolments or tracks directly */
    public function tenantUserSql($data, string $userColumn): string
    {
        $tenant = $this->reportTenant($data);

        return $tenant === null ? '' : ' AND ' . $userColumn . ' IN (SELECT idst FROM %adm_user WHERE 1 ' . report_tenant_condition($tenant, 'tenant_id') . ') ';
    }

    /**
     * Keeps the ids whose $table row belongs to the report's tenant, in their order (all of them for the main site).
     * The user lists the engines start from (getAllUsersIdst and friends) span every tenant: they go through here.
     */
    public function tenantIds($ids, string $table, string $idColumn, $data)
    {
        $tenant = $this->reportTenant($data);
        if ($tenant === null || !is_array($ids) || !$ids) {
            return $ids;
        }
        $keep = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 1000) as $chunk) {
            $res = sql_query('SELECT ' . $idColumn . ' FROM ' . $table . ' WHERE ' . $idColumn . ' IN (' . implode(',', $chunk) . ')' . report_tenant_condition($tenant, 'tenant_id'));
            while ($res && ([$id] = sql_fetch_row($res))) {
                $keep[(int) $id] = true;
            }
        }

        return array_values(array_filter($ids, fn ($id) => isset($keep[(int) $id])));
    }

    public function _set_columns_category($key, $name, $filter, $results, $get_data, $stdtitle = true)
    {
        $this->columns_categories[$key] = [
            'key' => $key,
            'name' => $name,
            'filter' => $filter,
            'show' => $results,
            'get_data' => $get_data,
            'stdtitle' => $stdtitle,
        ];
    }

    public function get_columns_categories()
    {
        $temp = [];
        foreach ($this->columns_categories as $key => $value) {
            $temp[$key] = $value['name'];
        }

        return $temp;
    }

    public function get_columns_filter($cat)
    {
        $name_func = $this->columns_categories[$cat]['filter'];

        return $this->$name_func();
    }

    public function useStandardTitle_Rows()
    {
        return $this->usestandardtitle_rows;
    }

    public function useStandardTitle_Columns()
    {
        $reportTempData = $this->session->get(self::_REPORT_SESSION);
        if (array_key_exists('columns_filter_category', $reportTempData) && isset($reportTempData['columns_filter_category'])) {
            $temp = $reportTempData['columns_filter_category'];
        } else {
            return true;
        }

        if (isset($this->columns_categories[$temp])) {
            return $this->columns_categories[$temp]['stdtitle'];
        } else {
            return true;
        }
    }

    public function show_results($cat = false, $report_data = null)
    {
        $reportTempData = $this->session->get(self::_REPORT_SESSION);

        if (!$cat) {
            $cat = $reportTempData['columns_filter_category'];
        }

        $name_func = $this->columns_categories[$cat]['show']; //['get_data'];

        return $this->$name_func($report_data);
    }

    public function _get_data($type = 'html', $cat = false, $report_data = null)
    {
        $reportTempData = $this->session->get(self::_REPORT_SESSION);
        if (!$cat) {
            $cat = $reportTempData['columns_filter_category'];
        }

        if (!isset($this->columns_categories[$cat]['get_data'])) {
            //throw new \Exception("Missing 'get_data' function mapping for category: " . print_r($cat, true));
            return null;
        }

        $name_func = $this->columns_categories[$cat]['get_data'];

        if (is_string($name_func) && method_exists($this, $name_func)) {
            return $this->$name_func($type, $report_data);
        } else {
            //throw new \Exception("Invalid or undefined method name: " . print_r($name_func, true));
            return null;
        }
    }

    public function getHTML($cat = false, $report_data = null)
    {
        return $this->_get_data('html', $cat, $report_data);
    }

    /**
     * @return string|false PDF content, false when the report is too large to print
     */
    public function getPDF($cat = false, $report_data = null, $title = 'Report')
    {
        require_once _lms_ . '/admin/modules/report/report_pdf.php';

        return ReportPdf::fromHtml($this->getHTML($cat, $report_data), $title);
    }

    public function getCSV($cat = false, $report_data = null)
    {
        return $this->_get_data('csv', $cat, $report_data);
    }

    public function getXLS($cat = false, $report_data = null)
    {
        return $this->_get_data('xls', $cat, $report_data);
    }

    /**
     * load the report info into the class variables.
     */
    public function _load()
    {
        $this->lang = Tangerine365Language::createInstance('report', 'framework');

        $query_report = "
		SELECT report_name
		FROM %lms_report
		WHERE id_report = '" . $this->id_report . "'";
        $re_report = sql_query($query_report);
        list($report_name) = sql_fetch_row($re_report);

        $this->report_name = $this->lang->def($report_name);
        $this->report_descr = $this->lang->def($report_name);
    }

    public function play($jump_url, $back_url, $alluser, $org_chart_subdivision, $start_rime, $end_time)
    {
    }

    public function getAllUserIdst()
    {
        $p_dr = new PeopleDataRetriever($GLOBALS['dbConn'], $GLOBALS['prefix_fw']);

        $userlevelid = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId();
        if ($userlevelid != ADMIN_GROUP_GODADMIN) {
            require_once _base_ . '/lib/lib.preference.php';
            $adminManager = new AdminPreference();
            $p_dr->intersectGroupFilter(
                $adminManager->getAdminTree(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt())
            );
        }

        $re_people = $p_dr->getAllRowsIdst();

        $user_selected = [];
        if (!$re_people) {
            return $user_selected;
        }

        while (list($idst) = sql_fetch_row($re_people)) {
            $user_selected[$idst] = $idst;
        }

        return $user_selected;
    }
}

//little class for filter box management
if (!class_exists('ReportBox', false)) { // the other report class file may have declared it already (a plugin report loads both)
class ReportBox
{
    public $id = '';

    public $title = '';
    public $description = '';
    public $body = '';
    public $footer = '';
    public $title_css = 'filter_details';

    public $collapsed = false;

    public $show_collapse_cmd = false;

    public function __construct($id = '')
    {
        $this->id = $id;
    }

    //...

    public function get()
    {
        $boxid = ($this->id != '' ? ' id="' . $this->id . '"' : '');
        $output = '<div' . $boxid . ' class="filter_container' . ($this->collapsed ? '' : '') . '">';

        $output .=
            '<div class="fc_header">' .
            //'<div class="tl_corner"></div>'.
            '<h2 class="' . $this->title_css . '">' . $this->title . '</h2>' .
            //'<div class="cmd_expand"><a href="#">'.'Expand'.'</a></div>'.
            '';
        if ($this->show_collapse_cmd) {
            $output .= '<div class="cmd_collapse"><a href="#">Collapse</a></div>';
        }
        $output .= '' . //'<div class="tr_corner"></div>'.
            '</div>';

        if ($this->description) {
            $output .= '<p class="fc_sec_header">' . $this->description . '</p>';
        }

        $output .= '<div class="fc_body_filter">' . $this->body . '</div>';

        if ($this->footer != '') {
            $output .= '<p class="fc_sec_header align_right">' . $this->footer . '</p>';
        }

        $output .= '</div>';

        return $output;
    }
}
}

if (!class_exists('ReportSessionManager', false)) { // the other report class file may have declared it already (a plugin report loads both)
class ReportSessionManager
{
    public $data = null;

    protected $session;

    public const _REPORT_SESSION = 'report_tempdata';
    public const _RS_ID = 'id_report';
    public const _RS_ROWS_FILTER = 'rows_filter';
    public const _RS_COLS_FILTER = 'columns_filter';
    public const _RS_COLS_CATEGORY = 'columns_filter_category';

    public function __construct()
    {
        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if (!$this->_is_initialized()) {
            $this->_initialize();
        }
    }

    public function _is_initialized()
    {
        return $this->session->has(self::_REPORT_SESSION);
    }

    public function _initialize()
    {
        $this->session->set(self::_REPORT_SESSION, [
            self::_RS_ID => false,
            self::_RS_ROWS_FILTER => false,
            self::_RS_COLS_CATEGORY => false,
            self::_RS_COLS_FILTER => false,
        ]);
        $this->session->save();
    }

    public function setId($id)
    {
        $this->data[self::_RS_ID] = $id;
    }

    public function getId()
    {
        return $this->data[self::_RS_ID];
    }

    public function setRowsFilter($data)
    {
        $this->data[self::_RS_ROWS_FILTER] = $data;
    }

    public function getRowsFilter()
    {
        return $this->data[self::_RS_ROWS_FILTER];
    }

    public function setColsFilter($data)
    {
        $this->data[self::_RS_COLS_FILTER] = $data;
    }

    public function getColsFilter()
    {
        return $this->data[self::_RS_COLS_FILTER];
    }

    public function setColsCategory($category)
    {
        $this->data[self::_RS_COLS_CATEGORY] = $category;
    }

    public function getColsCategory()
    {
        return $this->data[self::_RS_COLS_CATEGORY];
    }

    public function flush()
    {
        $this->initialize();
    }

    private function initialize()
    {
    }
}
}
