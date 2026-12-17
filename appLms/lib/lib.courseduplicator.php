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

class CourseDuplicator
{
    private static $lo_types_cache = false;

    /**
     * Duplicate default courses for a tenant.
     */
    public function duplicateCourses(array|int $courseIds, ?int $tenantId = null, array $overrides = []): array
    {
        $idCoursesToDuplicate = is_array($courseIds) ? $courseIds : [$courseIds];

        $successCount = 0;
        $failedCount = 0;
        $newCourseIds = [];

        foreach ($idCoursesToDuplicate as $idCourseToDuplicate) {
            $idCourseToDuplicate = (int) $idCourseToDuplicate;
            if ($idCourseToDuplicate <= 0) {
                $failedCount++;
                continue;
            }

            try {
                $newCourseId = $this->duplicateCourse($idCourseToDuplicate, $tenantId, $overrides);
                if ($newCourseId) {
                    $this->linkTenantCopy($idCourseToDuplicate, (int) $newCourseId, $tenantId);
                    $newCourseIds[] = $newCourseId;
                    $successCount++;
                } else {
                    $failedCount++;
                }
            } catch (\Exception $e) {
                $failedCount++;
            }
        }

        ob_clean();
        if ($successCount > 0) {
            return [
                'success'        => true,
                'count'          => $successCount,
                'failed'         => $failedCount,
                'new_course_ids' => $newCourseIds,
            ];
        }

        return [
            'success' => false,
            'message' => 'Failed to duplicate all courses',
            'count'   => $successCount,
            'failed'  => $failedCount,
        ];
    }

    /**
     * A tenant's copy of a base default course remembers its source (learning_course.source_course_id), so taking the
     * course off the default list or deleting it can find exactly its copies (lib.tenantcourseremoval.php).
     */
    private function linkTenantCopy(int $sourceId, int $newCourseId, ?int $tenantId): void
    {
        if ((int) $tenantId <= 0 || !sql_column_exists('%lms_course', 'source_course_id')) {
            return;
        }
        sql_query('UPDATE %lms_course SET source_course_id = ' . $sourceId . ' WHERE idCourse = ' . $newCourseId
            . ' AND EXISTS (SELECT 1 FROM (SELECT idCourse FROM %lms_course WHERE idCourse = ' . $sourceId . ' AND tenant_id IS NULL AND is_default_course = 1) src)');
    }

    /**
     * The tenant's category matching a source category: same path (e.g. /root/General/Gen Cat1), owned by the tenant.
     * Each missing level of the path is created for the tenant, parent first. 0 (no category) stays 0.
     */
    private function tenantCategoryId(int $sourceCategoryId, int $tenantId): int
    {
        if ($sourceCategoryId <= 0) {
            return 0;
        }

        // the source category and its ancestors, root side first
        $chain = [];
        for ($id = $sourceCategoryId; $id > 0 && count($chain) < 50; $id = (int) $row['idParent']) {
            $row = sql_fetch_assoc(sql_query('SELECT idCategory, idParent, path, tenant_id FROM %lms_category WHERE idCategory = ' . $id));
            if (!$row) {
                return 0;
            }
            array_unshift($chain, $row);
        }

        if ((int) end($chain)['tenant_id'] === $tenantId) {
            return $sourceCategoryId;
        }

        require_once _lms_ . '/lib/category/class.categorytree.php';
        $tree = new CategoryTree();

        $parentId = 0;
        $parentPath = '/root';
        foreach ($chain as $category) {
            $name = substr((string) $category['path'], strrpos((string) $category['path'], '/') + 1);
            $path = $parentPath . '/' . $name;

            $existing = sql_fetch_row(sql_query('SELECT idCategory FROM %lms_category WHERE tenant_id = ' . $tenantId
                . ' AND idParent = ' . $parentId . " AND path = '" . sql_escape_string($path) . "'"));
            if ($existing) {
                $parentId = (int) $existing[0];
            } else {
                $parentId = (int) $tree->addFolderById($parentId, sql_escape_string($name));
                if ($parentId <= 0) {
                    return 0;
                }
                // addFolder stamps the tenant of the request (none for the super admin), so set the target tenant here
                sql_query('UPDATE %lms_category SET tenant_id = ' . $tenantId . ' WHERE idCategory = ' . $parentId);
            }
            $parentPath = $path;
        }

        return $parentId;
    }

    /**
     * Handles the duplication process for one course.
     */
    private function duplicateCourse(int $idCourseToDuplicate, ?int $tenantId = null, array $overrides = []): ?int
    {
        // === This is your existing logic but inside here ===
        // I kept all of your SQL queries, file copies, menus, learning objects, etc.
        // For brevity, I’ll indicate where your big blocks go instead of pasting them all twice.

        // 1. Read the old course
        $query = "SELECT * FROM %lms_course WHERE idCourse = '" . $idCourseToDuplicate . "' ";
        $result = sql_query($query);
        $courseData = sql_fetch_assoc($result);

        if (!$courseData) {
            return null;
        }

        if (!empty($overrides)) {
            $courseData = array_merge($courseData, $overrides);
        }

        $newCourseFileData = [];

        if (!empty($courseData['imgSponsor'])) {
            $newFileNameArray = explode('_', str_replace('course_sponsor_logo_', '', $courseData['imgSponsor']));
            if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                $filename = 'course_sponsor_logo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_sponsor_logo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['imgSponsor']);

                $newCourseFileData[0]['old'] = $courseData['imgSponsor'];
                $newCourseFileData[0]['new'] = $filename;
                $courseData['imgSponsor'] = $filename;
            }
        }

        if (!empty($courseData['img_course'])) {
            $newFileNameArray = explode('_', str_replace('course_logo_', '', $courseData['img_course']));

            if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                $filename = 'course_logo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_logo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_course']);

                $newCourseFileData[1]['old'] = $courseData['img_course'];
                $newCourseFileData[1]['new'] = $filename;
                $courseData['img_course'] = $filename;
            }
        }

        if (!empty($courseData['img_material'])) {
            $newFileNameArray = explode('_', str_replace('course_user_material_', '', $courseData['img_material']));
            if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                $filename = 'course_user_material_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_user_material_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_material']);

                $newCourseFileData[2]['old'] = $courseData['img_material'];
                $newCourseFileData[2]['new'] = $filename;
                $courseData['img_material'] = $filename;
            }
        }

        if (!empty($courseData['img_othermaterial'])) {
            $newFileNameArray = explode('_', str_replace('course_otheruser_material_', '', $courseData['img_othermaterial']));
            if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                $filename = 'course_otheruser_material_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_otheruser_material_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['img_othermaterial']);

                $newCourseFileData[3]['old'] = $courseData['img_othermaterial'];
                $newCourseFileData[3]['new'] = $filename;
                $courseData['img_othermaterial'] = $filename;
            }
        }

        if (!empty($courseData['course_demo'])) {
            $newFileNameArray = explode('_', str_replace('course_demo_', '', $courseData['course_demo']));
            if (is_array($newFileNameArray) && count($newFileNameArray) >= 2) {
                $filename = 'course_demo_' . random_int(0, 100) . '_' . time() . '_' . str_replace('course_demo_' . $newFileNameArray[0] . '_' . $newFileNameArray[1] . '_', '', $courseData['course_demo']);

                $newCourseFileData[4]['old'] = $courseData['course_demo'];
                $newCourseFileData[4]['new'] = $filename;
                $courseData['course_demo'] = $filename;
            }
        }

        // a copy for a tenant goes in the tenant's own category with the same path, created when it is missing
        if ($tenantId) {
            $courseData['idCategory'] = $this->tenantCategoryId((int) ($courseData['idCategory'] ?? 0), $tenantId);
        }

        // duplicate the entry of learning_course
        $insertQuery = getQuery('CourseAlms', 'dupcourse', [
            'courseData' => $courseData,
            'new_name' => stripslashes($courseData['name']),
            'tenant_id' => $tenantId
        ]);

        $insertResult = sql_query($insertQuery);

        if (!$insertResult) {
            return null;
        }

        // the id of the new course created
        $newCourseId = sql_insert_id();

        $duplicateImages = 1;
        //Create the new course file
        if (!empty($duplicateImages)) {
            $path = Tangerine365\lib\Get::sett('pathcourse');
            $path = '/appLms/' . Tangerine365\lib\Get::sett('pathcourse') . (substr($path, -1) != '/' && substr($path, -1) != '\\' ? '/' : '');

            require_once _base_ . '/lib/lib.upload.php';

            sl_open_fileoperations();

            foreach ($newCourseFileData as $fileInfo) {
                sl_copy($path . $fileInfo['old'], $path . $fileInfo['new']);
            }

            sl_close_fileoperations();
        }

        //--- copy menu data via Standard menu template --------------------------------

        // Require the menu management library
        require_once _lms_ . '/lib/lib.course.php';
        require_once _lms_ . '/lib/lib.manmenu.php';
        require_once _lms_ . '/lib/lib.subscribe.php';

        // Get the Standard menu template for the tenant
        // This ensures the menu belongs to the current tenant and is tenant-scoped
        $standardMenuId = getCustomMenuIdByName('Standard menu', $tenantId);
        
        if (empty($standardMenuId)) {
            // Fallback 1: If no Standard menu exists, try to get the first available menu for this tenant
            $standardMenuId = getFirstCustomMenuIdByTenant($tenantId);
        }
        
        if (!empty($standardMenuId)) {
            // Use the custom menu template for this tenant
            $course_idst = Tangerine365Course::createCourseLevel($newCourseId);
            if (!createCourseMenuFromCustom($standardMenuId, $newCourseId, $course_idst)) {
                // Log warning but don't fail - course can work without custom menu assignment
                error_log("Warning: Failed to assign menu to course {$newCourseId} for tenant {$tenantId}");
            }
            $menuDuplicated = true;
        } else {
            // Fallback 2: If no tenant-scoped menu exists, use direct course menu copy
            // (for backward compatibility with non-tenant instances or when no templates exist)
            $menuSequence = [];
            $query = "SELECT * FROM %lms_menucourse_main WHERE idCourse = '" . $idCourseToDuplicate . "' ";
            $menuResult = sql_query($query);
            while ($courseDatamen = sql_fetch_assoc($menuResult)) {
                $query = 'INSERT INTO %lms_menucourse_main ' .
                    ' (idCourse, sequence, name, image) ' .
                    ' VALUES ' .
                    " ( '" . $newCourseId . "', '" . $courseDatamen['sequence'] . "', '" . $courseDatamen['name'] . "', '" . $courseDatamen['image'] . "' )";
                $result = sql_query($query);
                $menuSequence[$courseDatamen['idMain']] = sql_insert_id();
            }

            $insertQueryList = [];
            $query = "SELECT * FROM %lms_menucourse_under WHERE idCourse = '" . $idCourseToDuplicate . "' ";
            $menuUnderResult = sql_query($query);
            while ($menuUnderRow = sql_fetch_assoc($menuUnderResult)) {
                $idMain = $menuSequence[$menuUnderRow['idMain']];
                $insertQueryList[] = "('" . $idMain . "', '" . $newCourseId . "', '" . $menuUnderRow['sequence'] . "', '" . $menuUnderRow['idModule'] . "', '" . $menuUnderRow['my_name'] . "')";
            }
            $menuDuplicated = true;
            if (!empty($insertQueryList)) {
                $query = 'INSERT INTO %lms_menucourse_under
                        (idMain, idCourse, sequence, idModule, my_name)
                        VALUES ' . implode(',', $insertQueryList);
                $menuDuplicated = sql_query($query);
            }
        }

        //--- end menu -----------------------------------------------------------

        $formaCourse = new Tangerine365Course($idCourseToDuplicate);
        $subscribeManager = new CourseSubscribe_Manager();

        $newCourseGroupLevels = Tangerine365Course::createCourseLevel($newCourseId);
        $oldCourseGroupLevels = $formaCourse->getCourseLevel($idCourseToDuplicate);
        $newCoursePermissions = createPermForDuplicatedCourse($oldCourseGroupLevels, $newCourseId, $idCourseToDuplicate);
        $levels = $subscribeManager->getUserLevel();

        foreach ($levels as $level => $levelName) {
            foreach ($newCoursePermissions[$level] as $idrole => $value) {
                if ($newCourseGroupLevels[$level] !== 0 && $idrole !== 0) {
                    \Tangerine365\lib\Tangerine365::getAclManager()->addToRole($idrole, $newCourseGroupLevels[$level]);
                }
            }
        }

        $duplicateCertificates = 1;
        //Create the new course file
        if (!empty($duplicateCertificates)) {
            // duplicate the certificate assigned
            $insertQueryList = [];
            $query = "SELECT * FROM %lms_certificate_course WHERE id_course = '" . $idCourseToDuplicate . "' ";
            $certificatesResult = sql_query($query);
            while ($certificateData = sql_fetch_assoc($certificatesResult)) {
                $insertQueryList[] = "('" . $certificateData['id_certificate'] . "', '" . $newCourseId . "',
						'" . $certificateData['available_for_status'] . "', '" . $certificateData['point_required'] . "' )";
            }
            $menuDuplicated = true;

            if (!empty($insertQueryList)) {
                $query = 'INSERT INTO %lms_certificate_course
						(id_certificate, id_course, available_for_status, point_required)
						VALUES ' . implode(',', $insertQueryList);
                $menuDuplicated = sql_query($query);
            }
        }

        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/organization/orglib.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.param.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/track.object.php');
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/learning.object.php');

        $duplicateLearningObjects = 1;
        if (!empty($duplicateLearningObjects)) {
            $learningObjectList = $this->getLoIdList($idCourseToDuplicate);

            $learningObjects = [];
            $learningObjectsIdOrgs = [];
            $learningObjectPrerequisites = [];

            // retrive all the folders and object, the order by grant that folder are created before the elements contained in them
            $query = 'SELECT * FROM %lms_organization WHERE idCourse = ' . (int)$idCourseToDuplicate . ' ORDER BY path ASC';
            $learningObjectResult = sql_query($query);

            // Go trough all the entry of learning_organization
            while ($source = sql_fetch_assoc($learningObjectResult)) {
                $source = (object)$source;
                // check if LO id is checked
                if (in_array($source->idOrg, $learningObjectList, true)) {
                    // if it's an object we must make a copy, if it's a folder we can create a row
                    // inside learning_orgation and save the id for later use
                    if (empty($source->objectType)) {
                        // is a folder
                        // create a new row in learning_organization
                        $query = "INSERT INTO %lms_organization (
								idParent,
								path, lev, title,
								objectType, idResource, idCategory, idUser,
								idAuthor, version, difficult, description,
								language, resource, objective, dateInsert,
								idCourse, prerequisites, isTerminator, idParam,
								visible, milestone)
								VALUES
								('" . ($learningObjectsIdOrgs[$source->idParent] ?? 0) . "',
								'" . $source->path . "', '" . $source->lev . "', '" . sql_escape_string($source->title) . "',
								'" . $source->objectType . "', '" . $source->idResource . "', '" . $source->idCategory . "', '" . $source->idUser . "',
								'" . $source->idAuthor . "', '" . $source->version . "', '" . $source->difficult . "', '" . sql_escape_string($source->description) . "',
								'" . $source->language . "', '" . $source->resource . "', '" . $source->objective . "', '" . $source->dateInsert . "',
								'" . $newCourseId . "', '" . $source->prerequisites . "', '" . $source->isTerminator . "', '" . $source->idParam . "',
								'" . $source->visible . "', '" . $source->milestone . "')";
                        $result = sql_query($query);
                        if ($result) {
                            $newIdReference = sql_insert_id();

                            // map for later use
                            $learningObjects['folder'][$source->idOrg] = $newIdReference;
                        }
                    } else {
                        // is an object
                        // make a copy
                        $newlearningObject = $this->createLO($source->objectType);
                        $newIdResource = $newlearningObject->copy($source->idResource);

                        // create a new row in learning_organization
                        $query = "INSERT INTO %lms_organization (
								idParent, path, lev, title,
								objectType, idResource, idCategory, idUser,
								idAuthor, version, difficult, description,
								language, resource, objective, dateInsert,
								idCourse, prerequisites, isTerminator, idParam,
								visible, milestone)
								VALUES
								('" . ($learningObjectsIdOrgs[$source->idParent] ?? 0) . "',
								'" . $source->path . "', '" . $source->lev . "', '" . sql_escape_string($source->title) . "',
								'" . $source->objectType . "', '" . $newIdResource . "', '" . $source->idCategory . "', '" . $source->idUser . "',
								'" . $source->idAuthor . "', '" . $source->version . "', '" . $source->difficult . "', '" . sql_escape_string($source->description) . "',
								'" . $source->language . "', '" . $source->resource . "', '" . $source->objective . "', '" . $source->dateInsert . "',
								'" . $newCourseId . "', '" . $source->prerequisites . "', '" . $source->isTerminator . "', '0',
								'" . $source->visible . "', '" . $source->milestone . "')";
                        $result = sql_query($query);
                        if ($result) {
                            $newIdReference = sql_insert_id();

                            // for a learning_object we have to create a row in lo_param as well
                            // with 4.1 or 4.2 we plan to remove this table, but until then we need this
                            $query = "INSERT INTO %lms_lo_param (param_name, param_value) VALUES ('idReference', '" . $newIdReference . "') ";
                            $result = sql_query($query);
                            if ($result) {
                                $idLoParam = sql_insert_id();

                                $query = "UPDATE %lms_lo_param SET idParam = '" . $idLoParam . "' WHERE id = '" . $idLoParam . "' ";
                                $result = sql_query($query);

                                $query = "UPDATE %lms_organization SET idParam = '" . $idLoParam . "' WHERE idOrg = '" . $newIdReference . "' ";
                                $result = sql_query($query);

                                // map for later use
                                $learningObjects[$source->objectType][$source->idResource] = $newIdResource;
                            }
                        }
                    }
                    // create a map for the olds and new idReferences
                    $learningObjectsIdOrgs[$source->idOrg] = $newIdReference;
                    if ($source->prerequisites != '') {
                        $learningObjectPrerequisites[$newIdReference] = $source->prerequisites;
                    }
                }
            }

            // updates prerequisites
            foreach ($learningObjectPrerequisites as $newIdReference => $oldPrerequisites) {
                $newPrerequisites = [];
                $oldPrerequisites = explode(',', $oldPrerequisites);
                foreach ($oldPrerequisites as $oldPrerequisite) {
                    //a prerequisite can be a pure number or something like 7=NULL, or 7=incomplete

                    if (array_key_exists((int)$oldPrerequisite, $learningObjectsIdOrgs)) {
                        $newLearningObjectId = $learningObjectsIdOrgs[(int)$oldPrerequisite];

                        if ($newLearningObjectId !== $newIdReference) {
                            $newPrerequisites[] = $newLearningObjectId;
                        }
                    }
                }
                if (!empty($newPrerequisites)) {
                    $query = "UPDATE %lms_organization "
                        . 'SET prerequisites = "' . implode(",", $newPrerequisites) . '" '
                        . "WHERE idOrg = " . $newIdReference . " ";
                    sql_query($query);
                }
            }

            //--- copy forum data --------------------------------------------------

            $insertQueryList = [];
            $query = "SELECT * FROM %lms_forum WHERE idCourse = '" . $idCourseToDuplicate . "' ";
            $result = sql_query($query);

            while ($forum = sql_fetch_assoc($result)) {
                $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($forum['title']) . "', '" . sql_escape_string($forum['description']) . "',
						'" . $forum['locked'] . "', '" . $forum['sequence'] . "', '" . $forum['emoticons'] . "')";
            }
            if (!empty($insertQueryList)) {
                $query = 'INSERT INTO %lms_forum
						(idCourse, title, description, locked, sequence, emoticons)
						VALUES ' . implode(',', $insertQueryList);
                sql_query($query);
            }

            //--- end forum --------------------------------------------------------

            //--- copy coursereports data ------------------------------------------

            //create a conversion table for tests and scoitems coursereports
            $organizationArray = [
                'test' => [],
                'scoitem' => [],
            ];
            $itemsArray = [
                'test' => [],
                'scoitem' => [],
            ];

            $query = "SELECT source_of, id_source
					FROM %lms_coursereport WHERE id_course = '" . $idCourseToDuplicate . "'
					AND source_of IN ('test', 'scoitem')";
            $result = sql_query($query);

            while($row = sql_fetch_assoc($result)) {
                switch ($row['source_of']) {
                    case 'scoitem':
                        $itemsArray['scoitem'][] = $row['id_source'];
                        break;
                    default:
                }
            }

            if (!empty($itemsArray['scoitem'])) {
                //retrieve idOrgs of scoitems' scormorgs
                $oldIdOrganizationsArray = [];
                $oldIdentifiersArray = [];
                $query = "SELECT o.idOrg, o.idResource, s.idscorm_item, s.item_identifier
						FROM %lms_organization AS o
						JOIN %lms_scorm_items AS s
						ON (o.idResource = s.idscorm_organization)
						WHERE s.idscorm_item IN (" . implode(",", $itemsArray["scoitem"]) . ')
						AND o.objectType = "scormorg"';
                $res = sql_query($query);

                while($row = sql_fetch_assoc($res)) {
                    list($idOrg, $idResource, $idscorm_item, $item_identifier) = $row;

                    $oldIdOrganizationsArray[] = $idOrg;
                    $oldIdentifiersArray[$idOrg . '/' . $item_identifier] = $idscorm_item;
                }
                if (!empty($oldIdOrganizationsArray)) {
                    $newIdOrganizationsArray = [];
                    foreach ($oldIdOrganizationsArray as $idOrg) {
                        $newIdOrganizationsArray[] = $learningObjectsIdOrgs[$idOrg];
                    }
                    $query = "SELECT o.idOrg, o.idResource, s.idscorm_item, s.item_identifier
							FROM %lms_organization AS o
							JOIN %lms_scorm_items AS s
							ON (o.idResource = s.idscorm_organization)
							WHERE o.idOrg IN (" . implode(",", $newIdOrganizationsArray) . ')
							AND o.objectType = "scormorg"';
                    $res = sql_query($query);
                    $newToOld = array_flip($learningObjectsIdOrgs);
                    while($row = sql_fetch_assoc($res)) {
                        list($idOrg, $idResource, $idscorm_item, $item_identifier) = $row;

                        $_key = $newToOld[$idOrg] . '/' . $item_identifier;
                        if (array_key_exists($_key, $oldIdentifiersArray)) {
                            $_index = $oldIdentifiersArray[$_key];
                            $organizationArray['scoitem'][$_index] = $idscorm_item;
                        }
                    }
                }
            }

            $insertQueryList = [];
            $query = "SELECT * FROM %lms_coursereport WHERE id_course = '" . $idCourseToDuplicate . "' ";
            $result = sql_query($query);
            while($newOrg = sql_fetch_assoc($result)) {
                $idSourceValue = 0;
                switch ($newOrg['source_of']) {
                    case 'test':
                        $idSourceValue = !isset($learningObjects['test'][$newOrg['id_source']])
                            ? 0
                            : $learningObjects['test'][$newOrg['id_source']];

                        break;
                    case 'scoitem':
                        $idSourceValue = !isset($organizationArray['scoitem'][$newOrg['id_source']]) || $organizationArray['scoitem'][$newOrg['id_source']] == ''
                            ? 0
                            : $organizationArray['scoitem'][$newOrg['id_source']];

                        break;
                    default:
                }

                $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($newOrg['title']) . "', '" . $newOrg['max_score'] . "',
						'" . $newOrg['required_score'] . "', '" . $newOrg['weight'] . "', '" . $newOrg['show_to_user'] . "',
						'" . $newOrg['use_for_final'] . "', '" . $newOrg['sequence'] . "', '" . $newOrg['source_of'] . "',
						'" . $idSourceValue . "')";
            }

            if (!empty($insertQueryList)) {
                $query = 'INSERT INTO %lms_coursereport
						(id_course,title,max_score,required_score,weight,show_to_user,use_for_final,sequence,source_of,id_source)
						VALUES ' . implode(',', $insertQueryList);
                sql_query($query);
            }
            //--- end coursereports ------------------------------------------------

            //--- copy htmlfront data ----------------------------------------------

            $insertQueryList = [];
            $query = "SELECT * FROM %lms_htmlfront WHERE id_course = '" . $idCourseToDuplicate . "' ";
            $result = sql_query($query);
            while ($newOrg = sql_fetch_assoc($result)) {
                $insertQueryList[] = "('" . $newCourseId . "', '" . sql_escape_string($newOrg['textof']) . "')";
            }

            if (!empty($insertQueryList)) {
                $query = 'INSERT INTO %lms_htmlfront
						(id_course, textof)
						VALUES ' . implode(',', $insertQueryList);
                sql_query($query);
            }

            //--- end htmlfront ----------------------------------------------------
        }

        $duplicateAdvice = 1;
        //Create the new course file
        if (!empty($duplicateAdvice)) {
            $query = 'SELECT * FROM %lms_advice WHERE idCourse = ' . (int)$idCourseToDuplicate;
            $result = sql_query($query);

            if (sql_num_rows($result) > 0) {
                $insertQueryList = [];

                $arraySub = [];
                $arrayReplace = [];

                foreach ($learningObjectsIdOrgs as $oldObjId => $newObjId) {
                    $arraySub[] = 'id_org=' . $oldObjId;
                    $arrayReplace[] = 'id_org=' . $newObjId;
                    //convert direct links to LOs. TO DO: make sure you are changing only the correct link urls
                    $arraySub[] = 'id_item=' . $oldObjId;
                    $arrayReplace[] = 'id_item=' . $newObjId;
                }

                while($row = sql_fetch_assoc($result)) {
                    $newDescription = (!empty($learningObjectsIdOrgs)) ? str_replace($arraySub, $arrayReplace, $row['description']) : $row['description'];
                    $insertQueryList[] = '(' . (int)$newCourseId . ", '" . $row['posted'] . "', " . (int)$row['author'] . ", '" . $row['title'] . "', '" . $newDescription . "', " . (int)$row['important'] . ')';
                }

                if (!empty($insertQueryList)) {
                    $query = 'INSERT INTO %lms_advice
							(idCourse, posted, author, title, description, important)
							VALUES ' . implode(',', $insertQueryList);
                    sql_query($query);
                }
            }
        }

        Events::trigger('lms.course.duplicated', ['id_source' => $idCourseToDuplicate, 'id_course' => (int) $newCourseId, 'objects' => $learningObjectsIdOrgs]);

        // At the end, return the new ID
        return $newCourseId ?? null;
    }

    /**
     * Create a Learning Object instance.
     */
    private function createLO(string $objectType, ?int $idResource = null)
    {
        if (self::$lo_types_cache === false) {
            self::$lo_types_cache = [];
            $query = 'SELECT objectType, className, fileName FROM %lms_lo_types';
            $rs = sql_query($query);
            while (list($type, $className, $fileName) = sql_fetch_row($rs)) {
                self::$lo_types_cache[$type] = [$className, $fileName];
            }
        }

        if (!isset(self::$lo_types_cache[$objectType])) {
            return null;
        }

        list($className, $fileName) = self::$lo_types_cache[$objectType];
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/class.module/' . $fileName);
        return new $className($idResource);
    }

    /**
     * Recursively collect LO ids for a course.
     */
    private function getLoIdList(int $idCourse, int $parentId = 0): array
    {
        $idOrgs = [];
        $query  = "SELECT idOrg FROM %lms_organization WHERE idCourse = " . (int) $idCourse . " AND idParent = " . (int) $parentId . " ORDER BY path ASC";
        $result = sql_query($query);

        while ($row = sql_fetch_array($result)) {
            $idOrgs[] = $row['idOrg'];
            $idOrgs   = array_merge($idOrgs, $this->getLoIdList($idCourse, $row['idOrg']));
        }

        return $idOrgs;
    }
}
