<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
use Tangerine365\lib\Interfaces\Accessible;

abstract class TigaBaseModule implements Accessible {
    protected $session;
    protected $itemType; // 'poll' or 'quiz'

    public function __construct($mvc = false)
    {
        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
    }

    /* Accessible methods */
    public function accessList($item_id)
    {
        $records = [];
        $qtxt = "SELECT user_ids FROM learning_tiga_pollquiz_users WHERE item_id = '$item_id' AND item_type = '{$this->itemType}'";
        $re = sql_query($qtxt);

        if (!$re) {
            return $records;
        }

        while ($row = sql_fetch_array($re)) {
            $user_ids = unserialize($row['user_ids'], ['allowed_classes' => false]);
            if (is_array($user_ids)) {
                $records = array_merge($records, $user_ids);
            }
        }

        return $records;
    }

    public function updateAccessList($item_id, $old_selection, $new_selection)
    {
        $query_check = "SELECT user_ids FROM learning_tiga_pollquiz_users WHERE item_id = '$item_id' AND item_type = '{$this->itemType}'";
        $result = sql_query($query_check);

        if ($row = sql_fetch_assoc($result)) {
            $existing_users = unserialize($row['user_ids'], ['allowed_classes' => false]);
            if (!is_array($existing_users)) {
                $existing_users = [];
            }

            $updated_users = array_unique(array_merge(array_diff($existing_users, $old_selection), $new_selection));

            $query_update = "UPDATE learning_tiga_pollquiz_users SET user_ids = '" . serialize($updated_users) . "' WHERE item_id = '$item_id' AND item_type = '{$this->itemType}'";
            return sql_query($query_update);
        } else {
            $query_insert = "INSERT INTO learning_tiga_pollquiz_users (item_id, item_type, user_ids) VALUES ("
                . "'" . $item_id . "', "
                . "'{$this->itemType}', "
                . "'" . serialize($new_selection) . "'"
                . ")";
            return sql_query($query_insert);
        }
    }

    public function getAccessList($resourceId): array
    {
        return $this->accessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection): bool
    {
        $oldSelection = $this->getAccessList($resourceId);
        $result = $this->updateAccessList($resourceId, $oldSelection, $selection);
        return $result == true;
    }

    public function userHasAccess($item_id): bool
    {
        $arrst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt();
        $accessList = $this->accessList($item_id);

        if (empty($accessList)) {
            return true;
        }

        return !empty(array_intersect($arrst, $accessList));
    }


}

class TigaPollModule extends TigaBaseModule {
    protected $itemType = 'poll';
}

class TigaQuizModule extends TigaBaseModule {
    protected $itemType = 'quiz';
}
