<?php

namespace Tangerine365\lib\Processors\Access;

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

class OrgnodeAccessProcessor extends AccessProcessor
{

    public const NAME = 'orgnode';

    public function getAccessList($resourceId) : array {

        return $this->accessModel->getAccessList($resourceId);
    }

    public function setAccessList($resourceId, array $selection) : self {

        $idOrg = (int) $resourceId;
        // the Super Administrator's answer on the move confirmation page: 'confirm' moves the users, 'keep' leaves them out
        $choice = (string) ($this->requestParams['move_users'] ?? '');
        $check = $this->accessModel->checkNodeAssignment($idOrg, $selection);

        if (!$check['allowed']) {
            $this->setRedirect('index.php?r=adm/usermanagement/show&res=err_assignuser_tenant');

            return $this;
        }

        if (!empty($check['moves']) && !in_array($choice, ['confirm', 'keep'], true)) {
            $this->setReturnType('render');
            $this->setSubFolderView('usermanagement');
            $this->setReturnView('confirm_move_users');
            $this->setAdditionalPaths([]);
            $this->setParams([
                'idOrg' => $idOrg,
                'selection' => $check['users'],
                'moves' => $this->accessModel->describeMoves($idOrg, $check['moves']),
                'staying' => count($check['users']) - count($check['moves']),
            ]);

            return $this;
        }

        $res = $this->accessModel->assignUsers($idOrg, $selection, $choice === 'confirm');
        $skipped = $this->accessModel->lastSkippedUsers;
        $userIdsts=$userIds=[];
        foreach ($selection as $idst) {
            $uinfo = \Tangerine365\lib\Tangerine365::getAclManager()->getUser($idst, false);
            $userIdsts[] = $idst;
            $userIds[]= \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($uinfo[ACL_INFO_USERID]);
        }
        if ($res) {
            // User Assignment to Node
            \Events::trigger('core.logger.activitylog', [
                'action' => 'User Assignment to Node ',
                'details' => "User Assigned to Node : <br>" .
                            "Node Id: $resourceId <br>" .
                            "Users assigned to Node: <br>".
                            implode("<br>", array_map(function($u_idst, $u_userid) {
                                return "Userid: $u_idst, Username: $u_userid";
                            }, $userIdsts, $userIds))  . "<br>".
                            "Assigned By: Userid:". \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ", Username: " . \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId(),
                'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
                'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
            'other_info' => ''
            ]);
        }

        $result = !$res ? 'err_assignuser' : ($skipped > 0 ? 'ok_assignuser_skipped&skipped=' . $skipped : 'ok_assignuser');
        $this->setRedirect('index.php?r=adm/usermanagement/show&res=' . $result);

        return $this;

    }
}