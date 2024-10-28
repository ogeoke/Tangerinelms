<?php

class CA_Manmenu
{
    private static $acl_manager;
    private static $levels;

    private static function init()
    {
        if (is_null(self::$acl_manager)) {
            self::$acl_manager = \FormaLms\lib\Forma::getAclManager();
        }
        if (is_null(self::$levels)) {
            self::$levels = \CourseLevel::getTranslatedLevels();
        }
    }

    public static function getIdCustomFromMain($id_main)
    {
        self::init();
        $query_custom = "
        SELECT idCustom
        FROM learning_menucustom_main
        WHERE idMain = '" . $id_main . "'";
        list($id_custom) = sql_fetch_row(sql_query($query_custom));

        return $id_custom;
    }

    public static function getModuleRoleSt($module_name, $all_token, $idCourse = null, $flip = false)
    {
        self::init();
        $map = [];
        $courseTag = !empty($idCourse) ? "{$idCourse}/" : '';

        // Find the idst of all the roles for the selected module
        foreach ($all_token as $token) {
            $code = $token['code'];
            $role_info = self::$acl_manager->getRole(false, '/lms/course/private/' . $courseTag . $module_name . '/' . $code);

            if ($role_info === false) {
                $id_role = self::$acl_manager->registerRole('/lms/course/private/' . $courseTag . $module_name . '/' . $code, '');
            } else {
                $id_role = $role_info[ACL_INFO_IDST];
            }

            if ($flip === false) {
                $map[$code] = $id_role;
            } else {
                $map[$id_role] = $code;
            }
        }

        return $map;
    }

    public static function getCustomLevelSt($id_custom)
    {
        self::init();
        $map = [];

        // Find all the groups created for this menu custom for permission management
        foreach (self::$levels as $level => $levelName) {
            $group_info = self::$acl_manager->getGroup(false, '/lms/custom/' . $id_custom . '/' . $level);
            $map[$level] = $group_info[ACL_INFO_IDST];
        }

        return $map;
    }

    public static function getCourseLevelSt($id_course)
    {
        $map = [];
        $levels = \CourseLevel::getTranslatedLevels();
        $acl_man = \FormaLms\lib\Forma::getAclManager();

        // find all the group created for this menu custom for permission management
        foreach ($levels as $lv => $name_level) {
            $group_info = $acl_man->getGroup(false, '/lms/course/' . $id_course . '/subscribed/' . $lv);
            $map[$lv] = $group_info[ACL_INFO_IDST];
        }

        return $map;
    }

    public static function fromTokenToSt(&$tokens, &$map_idst)
    {
        self::init();
        $new_perm = [];

        // Convert all the permissions from token code to idst
        foreach (self::$levels as $lv => $name_level) {
            if (is_array($tokens[$lv])) {
                foreach ($tokens[$lv] as $token_code => $v) {
                    $new_perm[$lv][$map_idst[$token_code]] = 1;
                }
            }
        }

        return $new_perm;
    }

    public static function getAllModulesPermissionSt($group_idst, $idst_cast = false)
    {
        self::init();
        $old_perm = [];

        // Find all the roles associated with the main groups
        foreach (self::$levels as $lv => $name_level) {
            $lv_perm = self::$acl_manager->getRolesContainer($group_idst[$lv], true);
            if ($idst_cast === false) {
                $old_perm[$lv] = $lv_perm;
            } else {
                $old_perm[$lv] = [];
                foreach ($lv_perm as $idst => $v) {
                    if (isset($idst_cast[$idst])) {
                        $old_perm[$lv][$idst] = 1;
                    }
                }
            }
        }

        return $old_perm;
    }

    public static function getModuleNextSeq($id_main, $tableName = "learning_menucustom_under")
    {
        $query_seq = "SELECT MAX(sequence) FROM " . $tableName . " WHERE idMain = '" . $id_main . "'";
        list($seq) = sql_fetch_row(sql_query($query_seq));

        return $seq + 1;
    }
}
?>
