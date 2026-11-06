<?php

namespace Tangerine365\lib\Selectors\Multiuserselector;

use Tangerine365\lib\Selectors\Multiuserselector\DataSelectors\DataSelector;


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

class MultiUserSelector
{
    protected $dataSelectors = array();
    protected $accessProcessor = null;
    protected $db;

    protected $requestParams = [];

    public const NAMESPACE = 'Tangerine365\lib\Selectors\Multiuserselector\DataSelectors\\';

    public const PROCESSOR_NAMESPACE = 'Tangerine365\lib\Processors\Access\\';

    public const PROCESSOR_SUFFIX = 'AccessProcessor';

    public const ALL_USER_ACCESS = 1; //è l'idst che corrisponde al nodo master di org di forma che non è selezionabile in alcun modo dallo user selector e solo tramite il checkbox apposito



    public function __construct(array $requestParams)
    {
        $this->db =\Tangerine365\db\DbConn::getInstance();
        $this->requestParams = $requestParams;

    }

    public function setDataSelectors(string $dataSelector, string $key): self
    {
        $className = self::NAMESPACE . $dataSelector;
        try {
            $this->dataSelectors[$key] = new $className();
        } catch(\Exception $e) {
            dd($e);
        }

        return $this;
    }

    public function setAccessProcessor(string $type) : self {

        $className = self::PROCESSOR_NAMESPACE . ucfirst($type) . self::PROCESSOR_SUFFIX;

        try {
            $this->accessProcessor = new $className($this->requestParams);
        } catch(\Exception $e) {
            dd($e);
        }

        return $this;

    }

    public function getDataSelectors(): array
    {
        return $this->dataSelectors;
    }

   public function associate($instanceId, $selection)
   {

        $return = $this->accessProcessor->applyAssociation($instanceId, $selection);

        return $return;
   }


   public function getAccessList($instanceId, $parsing = false)
   {

        $selection = $this->accessProcessor->getAccessList($instanceId);


       if ($parsing) {
           $selection = $this->parseSelection($selection);
       }

       return $selection;
   }


   public function getAccessProcessor(): object
   {
       return $this->accessProcessor;
   }

   public function getSelectedAllValue(): int
   {
       return self::ALL_USER_ACCESS;
   }

    public function retrieveDataSelector($key): ?DataSelector
    {
        return $this->dataSelectors[$key];
    }


    public function parseSelection_old($selectedIds)
    {
        $selection = [];

        $selectString = count($selectedIds) ? implode(",", $selectedIds) : 0;
        $query = "SELECT STRING_AGG(coretables.idst, ',') AS ids, nametables.table_name AS selector
        FROM
        (
            SELECT DISTINCT idst, 'user' AS table_name FROM core_user WHERE idst IN ( " . $selectString . " )
            UNION ALL
            SELECT DISTINCT idst, 'role' AS table_name FROM core_role WHERE idst IN ( " . $selectString . " )
            UNION ALL
            SELECT DISTINCT idst, 'org' AS table_name FROM core_group WHERE idst IN ( " . $selectString . " ) AND groupid LIKE '%/oc%'
            UNION ALL
            SELECT DISTINCT idst, 'group' AS table_name FROM core_group WHERE idst IN ( " . $selectString . " ) AND groupid NOT LIKE '%/oc%'
        ) coretables
        RIGHT JOIN
        (
            SELECT 'user' AS table_name
            UNION
            SELECT 'role' AS table_name
            UNION
            SELECT 'org' AS table_name FROM core_group WHERE groupid LIKE '%/oc%'
            UNION
            SELECT 'group' AS table_name FROM core_group WHERE groupid NOT LIKE '%/oc%'
        ) nametables
        ON nametables.table_name = coretables.table_name
        GROUP BY nametables.table_name";
        $results = sql_query($query) ?? [];

        if ($results) {
            foreach ($results as $result) {
                $selection[$result['selector']] = $result['ids'] ? explode(',', $result['ids']) : [];
            }
        }

        return $selection;
    }

    public function parseSelection($selectedIds)
    {
        $selection = [];
        $selectString = count($selectedIds) ? implode(",", $selectedIds) : 0;

        // Queries for each type
        $queries = [
            'user' => "SELECT DISTINCT idst FROM core_user WHERE idst IN ($selectString)",
            'role' => "SELECT DISTINCT idst FROM core_role WHERE idst IN ($selectString)",
            'org' => "SELECT DISTINCT idst FROM core_group WHERE idst IN ($selectString) AND groupid LIKE '%/oc%'",
            // the three user levels are groups too, but they have a tab of their own
            'level' => "SELECT DISTINCT idst FROM core_group WHERE idst IN ($selectString) AND groupid LIKE '/framework/level/%'",
            'group' => "SELECT DISTINCT idst FROM core_group WHERE idst IN ($selectString) AND groupid NOT LIKE '%/oc%' AND groupid NOT LIKE '/framework/level/%'"
        ];

        // Execute each query and collect results
        foreach ($queries as $type => $query) {
            $results = sql_query($query) ?? [];
            if ($results) {
                $selection[$type] = [];
                foreach ($results as $result) {
                    $selection[$type][] = $result['idst'];
                }
            } else {
                $selection[$type] = [];
            }
        }

        return $selection;
    }



}
