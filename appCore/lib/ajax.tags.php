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

/*
 * @package course management
 * @subpackage course catalogue
 * @category ajax server
 * @version $Id:$
 *
 */

if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    exit('You can\'t access');
}

require_once _adm_ . '/lib/lib.tags.php';

$op = Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '');
switch ($op) {
    case 'get_platform_cloud':
        $tags = new Tags('*');

        $cloud = $tags->getPlatformTagCloud();
        aout($cloud);
     break;
    case 'get_course_cloud':
        $tags = new Tags('*');
        $cloud = $tags->getCourseTagCloud();
        aout($cloud);
     break;
    case 'get_user_cloud':
        $tags = new Tags('*');

        $cloud = $tags->getUserTagCloud(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        aout($cloud);
     break;
    case 'save_tag':
        $compiled_tags = Tangerine365\lib\Get::req('tags', DOTY_STRING, '');
        $id_resource = Tangerine365\lib\Get::req('id_resource', DOTY_INT, '');
        $resource_type = Tangerine365\lib\Get::req('resource_type', DOTY_ALPHANUM, '');

        $title = Tangerine365\lib\Get::req('title', DOTY_STRING, '');
        $sample = Tangerine365\lib\Get::req('sample_text', DOTY_STRING, '');
        $permalink = Tangerine365\lib\Get::req('permalink', DOTY_STRING, '');

        $private = false;
        $req_private = Tangerine365\lib\Get::req('private', DOTY_INT, '0');
        if ($req_private) {
            $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
            // requested to save as private, check if the user can do this operation
            if ($session->has('levelCourse') && $session->get('levelCourse') > 3) {
                $private = true;
            }
            if (\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() == ADMIN_GROUP_GODADMIN) {
                $private = true;
            }
        }

        $tags = new Tags($resource_type);
        $updated_tags = $tags->updateTagResource($id_resource, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $compiled_tags, $title, $sample, $permalink, $private);

        aout($updated_tags);
     break;
    default:
        $query = Tangerine365\lib\Get::req('query', DOTY_STRING, '');

        $tags = new Tags('*');
        $suggestion = $tags->getAutoComplete($query);

        $output = implode("\n", $suggestion);

        aout($output);
     break;
}
