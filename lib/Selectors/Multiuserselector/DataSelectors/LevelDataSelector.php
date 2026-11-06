<?php

namespace Tangerine365\lib\Selectors\Multiuserselector\DataSelectors;

/**
 * The "Levels" tab of the people selector: the three user levels (User, Administrator, Super administrator). A level is a hidden group of the LMS that holds every
 * person of that level, so choosing a level chooses all of its people, wherever the selector is used (a group is expanded into its people in the same way).
 * Only the three levels of the LMS are listed; other hidden groups are not.
 */
class LevelDataSelector extends DataSelector
{
    public const ADDITIONAL_COLS = [];

    /** the levels, in the order of their rank */
    public const LEVELS = ['user', 'admin', 'godadmin'];

    public function __construct()
    {
        $this->builder = null;
        $this->name = 'LevelDataSelector';

        parent::__construct();
    }

    public function getData($params = [])
    {
        $op = array_key_exists('op', $params) ? (string)$params['op'] : false;
        if ($op === 'selectall') {
            return $this->_selectAll($params);
        }

        $searchValue = array_key_exists('search', $params) && is_array($params['search']) ? trim((string)($params['search']['value'] ?? '')) : '';
        $rows = $this->rows($searchValue);

        // sorting (by the column the person chose; the levels keep their rank by default)
        $columns = array_key_exists('columns', $params) && is_array($params['columns']) ? $params['columns'] : [];
        $sort = '0';
        $dir = 'asc';
        if (array_key_exists('order', $params) && is_array($params['order']) && isset($params['order'][0]['column'])) {
            $sort = (string)($columns[$params['order'][0]['column']]['data'] ?? '0');
            $dir = strtolower((string)($params['order'][0]['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        }
        if (in_array($sort, ['name', 'usercount'], true)) {
            usort($rows, static function (array $a, array $b) use ($sort, $dir): int {
                $result = $sort === 'usercount' ? ($a['usercount'] <=> $b['usercount']) : strcasecmp(strip_tags($a['name']), strip_tags($b['name']));

                return $dir === 'desc' ? -$result : $result;
            });
        }

        $total = count($rows);
        $start = array_key_exists('start', $params) ? max(0, (int)$params['start']) : 0;
        $length = array_key_exists('length', $params) ? (int)$params['length'] : 25;
        $activeSearch = array_key_exists('active_search', $params) ? (int)$params['active_search'] : false;
        if ($activeSearch || $length <= 0) {
            $length = max(1, $total);
        }
        $pagination = [
            'startIndex' => $start,
            'results' => $length,
            'sort' => $sort,
            'dir' => $dir,
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'rowsPerPage' => array_key_exists('rowsPerPage', $params) ? (int)$params['rowsPerPage'] : $length,
            'data' => array_slice($rows, $start, $length),
        ];

        if (array_key_exists('json_format', $params)) {
            $pagination = $this->json->encode($pagination);
        }

        return $pagination;
    }

    public function getColumns()
    {
        return [
            [
                'data' => 'name',
                'title' => \Lang::t('_NAME', 'standard'),
                'sortable' => true,
                'searchable' => true,
                'search_field' => 'text',
            ],
            [
                'data' => 'usercount',
                'title' => \Lang::t('_USERS', 'standard'),
                'sortable' => true,
                'searchable' => false,
            ],
        ];
    }

    public function getHiddenColumns()
    {
        return [];
    }

    protected function _selectAll($params = [], $columnsFilter = [])
    {
        return $this->rows('');
    }

    /** the idst of every level (for "select all", without the ones the person left out) */
    public function getAllSelection($exclusions = [])
    {
        $ids = array_map(static function (array $row): int {
            return (int)$row['id'];
        }, $this->rows(''));

        return array_diff($ids, array_map('intval', (array)$exclusions));
    }

    protected function _getDynamicFilter($input)
    {
    }

    protected function mapData($records, $filter = '')
    {
        return $records;
    }

    /**
     * The levels as rows of the table: id (the idst of the level group), name (in the language of the LMS), usercount.
     *
     * @return array<int, array{id:int, name:string, usercount:int}>
     */
    private function rows(string $filter): array
    {
        $names = [];
        foreach (self::LEVELS as $level) {
            $names['/framework/level/' . $level] = $level;
        }
        $in = "'" . implode("','", array_keys($names)) . "'";
        $result = sql_query('SELECT g.idst, g.groupid, (SELECT COUNT(*) FROM %adm_group_members m WHERE m.idst = g.idst) AS usercount FROM %adm_group g WHERE g.groupid IN (' . $in . ')');
        $found = [];
        while ($result && ($row = sql_fetch_assoc($result))) {
            $found[$row['groupid']] = $row;
        }

        $rows = [];
        foreach ($names as $groupid => $level) {
            if (!isset($found[$groupid])) {
                continue;
            }
            $name = \Lang::t('_DIRECTORY_' . $groupid, 'admin_directory');
            if ($filter !== '' && stripos($name, $filter) === false) {
                continue;
            }
            $rows[] = [
                'id' => (int)$found[$groupid]['idst'],
                'name' => $filter !== '' ? highlightText($name, $filter) : $name,
                'usercount' => (int)$found[$groupid]['usercount'],
            ];
        }

        return $rows;
    }
}
