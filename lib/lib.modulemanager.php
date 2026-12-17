<?php

class ModuleManager
{
    private $moduleName;
    private $moduleDisplayName;
    private $defaultOp;
    private $fileName;
    private $className;
    private $moduleInfo;
    private $mvcPath;
    private $permissions;
    private $mainModuleId;

    private $aclManager;
    private $levels;

    private $moduleId = null;
    private $moduleDefaultName;

    public function __construct($moduleName, $moduleDisplayName, array $config = [])
    {
        $this->moduleName = $moduleName;
        $this->moduleDisplayName = $moduleDisplayName;
        $this->defaultOp = $config['default_op'] ?? 'show';
        $this->moduleDefaultName = $config['default_name'] ?? '_'.strtoupper($moduleName);
        $this->fileName = $config['file_name'] ?? 'class.' . strtolower($moduleName) . '.php';
        $this->className = $config['class_name'] ?? 'Module_' . ucfirst(strtolower($moduleName));
        $this->moduleInfo = $config['module_info'] ?? 'plugin';
        $this->mvcPath = $config['mvc_path'] ?? '';
        $this->permissions = $config['permissions'] ?? $this->getDefaultPermissions();
        $this->mainModuleId = $config['main_module_id'] ?? null;

        $this->aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->levels = \CourseLevel::getTranslatedLevels();
    }

    private function getDefaultPermissions(): array
    {
        return [
            7 => ['view' => 1, 'mod' => 1],
            6 => ['view' => 1, 'mod' => 1],
            5 => ['view' => 1, 'mod' => 1],
            4 => ['view' => 1, 'mod' => 1],
            3 => [],
            2 => [],
            1 => [],
        ];
    }

    public function getModuleId()
    {
        if ($this->moduleId !== null) {
            return $this->moduleId;
        }

        $query = "SELECT idModule FROM learning_module WHERE module_name = '" . $this->moduleName . "'";
        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            $this->moduleId = (int)sql_fetch_assoc($res)['idModule'];
        }

        return $this->moduleId;
    }

    public function installModule()
    {
        if ($this->getModuleId() !== null) {
            return true;
        }

        $insertQuery = "INSERT INTO learning_module 
            (module_name, default_op, default_name, token_associated, file_name, class_name, module_info, mvc_path) 
            VALUES(
                '" . $this->moduleName . "', 
                '" . $this->defaultOp . "', 
                '_" . strtoupper($this->moduleDefaultName) . "', 
                'view', 
                '" . $this->fileName . "', 
                '" . $this->className . "', 
                '" . $this->moduleInfo . "',
                '" . $this->mvcPath . "'
            )";

            $res = sql_query($insertQuery);
            return $res ? true : false;
    }

    public function uninstallModule($parentModuleName)
    {
        $this->removeModuleFromCourses($parentModuleName);
        if ($this->mainModuleId !== null) {
            $this->removeModuleFromLmsMenu();
        }

        $query = "DELETE FROM learning_module WHERE module_name = '" . $this->moduleName . "'";
        return sql_query($query);
    }


    public function addModuleToLmsMenu()
    {
        $idModule = $this->getModuleId();
        if ($idModule <= 0) {
            return false;
        }

        $idCustom = $this->getIdCustomFromMain($this->mainModuleId);
        $moduleInfo = $this->loadModuleInfo($idModule, 'createLmsModule');

        $allTokens = $moduleInfo['module_obj']->getAllToken($moduleInfo['module_op']);
        $roleMappings = $this->getModuleRoleSt($moduleInfo['module_name'], $allTokens);
        $newPermissions = $this->fromTokenToSt($this->permissions, $roleMappings);
        $levelMappings = $this->getCustomLevelSt($idCustom);
        $currentPermissions = $this->getAllModulesPermissionSt($levelMappings, array_flip($roleMappings));
        $changes = $this->getPermissionChanges($newPermissions, $currentPermissions);

        $this->applyPermissionChanges($changes, $levelMappings);

        $sequence = $this->getModuleNextSeq($this->mainModuleId, 'learning_menucustom_under');

        $query = "INSERT INTO learning_menucustom_under 
            (idCustom, idMain, idModule, sequence, my_name) 
            VALUES (
                '" . $idCustom . "', 
                '" . $this->mainModuleId . "', 
                '" . $idModule . "', 
                '" . $sequence . "', 
                '" . $this->moduleDisplayName . "'
            )";

        return sql_query($query);
    }

    public function removeModuleFromLmsMenu()
    {
        $idModule = $this->getModuleId();
        if ($idModule <= 0) {
            return false;
        }

        $idCustom = $this->getIdCustomFromMain($this->mainModuleId);
        $moduleInfo = $this->loadModuleInfo($idModule, 'createLmsModule');

        $allTokens = $moduleInfo['module_obj']->getAllToken($moduleInfo['module_op']);
        $roleMappings = $this->getModuleRoleSt($moduleInfo['module_name'], $allTokens);
        $levelMappings = $this->getCustomLevelSt($idCustom);
        $currentPermissions = $this->getAllModulesPermissionSt($levelMappings, array_flip($roleMappings));

        foreach ($this->levels as $level => $name) {
            $levelId = $levelMappings[$level];
            foreach ($currentPermissions[$level] as $roleId => $value) {
                $this->aclManager->removeFromRole($roleId, $levelId);
            }
        }

        $query = "DELETE FROM learning_menucustom_under 
                 WHERE idMain = '" . (int)$this->mainModuleId . "' 
                 AND idModule = '" . (int)$idModule . "'";

        return sql_query($query);
    }

    public function addModuleToCourses($parentModuleName)
    {
        $idModule = $this->getModuleId();
        if ($idModule <= 0 || empty($parentModuleName)) {
            return false;
        }

        $moduleInfo = $this->loadModuleInfo($idModule, 'createModule');

        // Get all courses with Teacher Area menu
        $query = "SELECT idMain, idCourse FROM learning_menucourse_main WHERE name = '$parentModuleName'";
        $result = sql_query($query);

        if ($result && sql_num_rows($result) > 0) {
            while ($row = sql_fetch_assoc($result)) {
                $this->addModuleToCourse($row['idCourse'], $row['idMain'], $idModule, $moduleInfo);
            }
            return true;
        }

        return false;
    }

    /** Adds the module to one course's menu area (e.g. 'Teacher Area'); false when the course has no such area. */
    public function addModuleToCourseMenu($courseId, $parentModuleName)
    {
        $idModule = $this->getModuleId();
        $row = sql_fetch_row(sql_query("SELECT idMain FROM learning_menucourse_main WHERE idCourse = " . (int) $courseId
            . " AND name = '" . sql_escape_string($parentModuleName) . "' ORDER BY idMain LIMIT 1"));
        if ($idModule <= 0 || !$row) {
            return false;
        }

        return $this->addModuleToCourse((int) $courseId, (int) $row[0], $idModule, $this->loadModuleInfo($idModule, 'createModule'));
    }

    private function addModuleToCourse($courseId, $mainMenuId, $moduleId, $moduleInfo)
    {
        $allTokens = $moduleInfo['module_obj']->getAllToken($moduleInfo['module_op']);
        $roleMappings = $this->getModuleRoleSt($moduleInfo['module_name'], $allTokens, $courseId);
        $newPermissions = $this->fromTokenToSt($this->permissions, $roleMappings);
        $levelMappings = $this->getCourseLevelSt($courseId);
        $currentPermissions = $this->getAllModulesPermissionSt($levelMappings, array_flip($roleMappings));
        $changes = $this->getPermissionChanges($newPermissions, $currentPermissions);

        $this->applyPermissionChanges($changes, $levelMappings);

        $sequence = $this->getModuleNextSeq($mainMenuId, 'learning_menucourse_under');

        $query = "INSERT INTO learning_menucourse_under 
            (idCourse, idMain, idModule, sequence, my_name) 
            VALUES (
                '" . $courseId . "', 
                '" . $mainMenuId . "', 
                '" . $moduleId . "', 
                '" . $sequence . "', 
                '" . $this->moduleDisplayName . "'
            )";

        return sql_query($query);
    }


    public function removeModuleFromCourses($parentModuleName)
    {
        $idModule = $this->getModuleId();
        if ($idModule <= 0 || empty($parentModuleName)) return false;

        $moduleInfo = $this->loadModuleInfo($idModule, 'createModule');

        $query = "SELECT idMain, idCourse FROM learning_menucourse_main WHERE name = '$parentModuleName'";
        $result = sql_query($query);

        if ($result && sql_num_rows($result) > 0) {
            while ($row = sql_fetch_assoc($result)) {
                $this->removeModuleFromCourse($row['idCourse'], $row['idMain'], $idModule, $moduleInfo);
            }
            return true;
        }

        return false;
    }

    private function removeModuleFromCourse($courseId, $mainMenuId, $moduleId, $moduleInfo)
    {
        $allTokens = $moduleInfo['module_obj']->getAllToken($moduleInfo['module_op']);
        $roleMappings = $this->getModuleRoleSt($moduleInfo['module_name'], $allTokens, $courseId);
        $levelMappings = $this->getCourseLevelSt($courseId);
        $currentPermissions = $this->getAllModulesPermissionSt($levelMappings, array_flip($roleMappings));

        foreach ($this->levels as $level => $name) {
            $levelId = $levelMappings[$level];
            foreach ($currentPermissions[$level] as $roleId => $value) {
                $this->aclManager->removeFromRole($roleId, $levelId);
            }
        }

        $query = "DELETE FROM learning_menucourse_under 
                 WHERE idMain = '" . (int)$mainMenuId . "' 
                 AND idModule = '" . (int)$moduleId . "' 
                 AND idCourse = '" . $courseId . "'";

        return sql_query($query);
    }

    private function getPermissionChanges($newPermissions, $currentPermissions)
    {
        $changes = [
            'add' => [],
            'remove' => []
        ];

        foreach ($this->levels as $level => $name) {
            if (isset($newPermissions[$level])) {
                $changes['add'][$level] = array_diff_assoc($newPermissions[$level], $currentPermissions[$level]);
                $changes['remove'][$level] = array_diff_assoc($currentPermissions[$level], $newPermissions[$level]);
            } else {
                $changes['add'][$level] = [];
                $changes['remove'][$level] = $currentPermissions[$level];
            }
        }

        return $changes;
    }

    private function applyPermissionChanges($changes, $levelMappings)
    {
        foreach ($this->levels as $level => $name) {
            $levelId = $levelMappings[$level];

            foreach ($changes['add'][$level] as $roleId => $value) {
                $this->aclManager->addToRole($roleId, $levelId);
            }

            foreach ($changes['remove'][$level] as $roleId => $value) {
                $this->aclManager->removeFromRole($roleId, $levelId);
            }
        }
    }

    private function loadModuleInfo($idModule, $action = 'createLmsModule')
    {
        $query = "SELECT module_name, default_name, file_name, class_name, default_op 
                 FROM learning_module 
                 WHERE idModule = '" . $idModule . "'";

        list($moduleName, $defaultName, $fileName, $className, $moduleOp) = sql_fetch_row(sql_query($query));

        switch ($action) {
            case 'createModule':
                $moduleObj = createModule($moduleName, $className, $fileName, 'lms');
                break;
            case 'createLmsModule':
            default:
                $moduleObj = createLmsModule($moduleName, $className, $fileName);
                break;
        }

        return [
            'module_name' => $moduleName,
            'module_op' => $moduleOp,
            'module_obj' => $moduleObj
        ];
    }

    public function getIdCustomFromMain($idMain)
    {
        
        $query = "SELECT idCustom FROM learning_menucustom_main WHERE idMain = '" . $idMain . "'";
        list($idCustom) = sql_fetch_row(sql_query($query));
        return $idCustom;
    }

    public function getModuleRoleSt($moduleName, $allTokens, $courseId = null, $flip = false)
    {
        
        $map = [];
        $courseTag = !empty($courseId) ? "{$courseId}/" : '';

        foreach ($allTokens as $token) {
            $rolePath = '/lms/course/private/' . $courseTag . $moduleName . '/' . $token['code'];
            $roleInfo = $this->aclManager->getRole(false, $rolePath);

            if ($roleInfo === false) {
                $roleId = $this->aclManager->registerRole($rolePath, '');
            } else {
                $roleId = $roleInfo[ACL_INFO_IDST];
            }

            if ($flip) {
                $map[$roleId] = $token['code'];
            } else {
                $map[$token['code']] = $roleId;
            }
        }

        return $map;
    }

    public function getCustomLevelSt($idCustom)
    {
        $map = [];

        foreach ($this->levels as $level => $levelName) {
            $groupInfo = $this->aclManager->getGroup(false, '/lms/custom/' . $idCustom . '/' . $level);
            $map[$level] = $groupInfo[ACL_INFO_IDST];
        }

        return $map;
    }

    public function getCourseLevelSt($courseId)
    {
        $map = [];

        foreach ($this->levels as $level => $name) {
            $groupInfo = $this->aclManager->getGroup(false, '/lms/course/' . $courseId . '/subscribed/' . $level);
            $map[$level] = $groupInfo[ACL_INFO_IDST];
        }

        return $map;
    }

    public function fromTokenToSt(&$tokens, &$roleMappings)
    {
        $newPermissions = [];

        foreach ($this->levels as $level => $name) {
            if (!empty($tokens[$level])) {
                foreach ($tokens[$level] as $tokenCode => $value) {
                    $newPermissions[$level][$roleMappings[$tokenCode]] = 1;
                }
            }
        }

        return $newPermissions;
    }

    public function getAllModulesPermissionSt($levelMappings, $roleIdMap = false)
    {
        
        $currentPermissions = [];

        foreach ($this->levels as $level => $name) {
            $levelPermissions = $this->aclManager->getRolesContainer($levelMappings[$level], true);

            if ($roleIdMap === false) {
                $currentPermissions[$level] = $levelPermissions;
            } else {
                $currentPermissions[$level] = [];
                foreach ($levelPermissions as $roleId => $value) {
                    if (isset($roleIdMap[$roleId])) {
                        $currentPermissions[$level][$roleId] = 1;
                    }
                }
            }
        }

        return $currentPermissions;
    }

    public function getModuleNextSeq($mainMenuId, $tableName = "learning_menucustom_under")
    {
        $query = "SELECT MAX(sequence) FROM " . $tableName . " WHERE idMain = '" . $mainMenuId . "'";
        list($seq) = sql_fetch_row(sql_query($query));
        return $seq + 1;
    }

}