<?php

/*
 * Contentapproval
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
use \Tangerine365\lib\Mailer\Handlers\MailTemplateHandler;
class ContentapprovalAlms extends Model
{
    protected $db;
    protected $acl;
    protected $acl_man;
    protected $mailer;
    protected $curUserIdst;

    const STATUS_ARR = [
        'pending' => 0,
        'approved' => 1,
        'rejected' => 2
    ];

    public function __construct()
    {
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->acl = \Tangerine365\lib\Tangerine365::getAcl();
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        $this->mailer = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance();
        $this->curUserIdst = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        parent::__construct();
    }

    public function getNewLO($id_course, $id_author=null)
    {
        if (empty($id_course)) {
            return [];
        }

        $lo_obj = [];

        $authorQuery = '';
        if(!empty($id_author)){
            $authorQuery = " AND lo.idAuthor = $id_author ";
        }

        $query_lo = "SELECT lo.idOrg, lo.title,lo.objectType, lo.idAuthor,lo.description,lo.idCourse, c.name AS course_name, c.code AS course_code,lo.created_at,lo.updated_at FROM learning_organization lo JOIN learning_course c ON lo.idCourse = c.idCourse WHERE lo.idCourse = '" . $id_course . "' AND (lo.isApproved = 0 OR lo.isApproved IS NULL) AND lo.idOrg NOT IN (SELECT idOrg FROM core_content_approvals) $authorQuery ORDER BY created_at DESC";

        $res = sql_query($query_lo);

        if($res && sql_num_rows($res) > 0){
            while($row = sql_fetch_assoc($res)){
                $lo_obj[$row['idOrg']] = $row;
                $lo_obj[$row['idOrg']]['author_name'] = $row['idAuthor'];
                $userInfo = $this->acl_man->getUser($row['idAuthor'], false);
                if(!empty($userInfo)){
                    $lo_obj[$row['idOrg']]['author_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                }
            }
        }

        return $lo_obj;
    }

    public function getAdminApprovalHistory($active_tab = 'pending_approval',  $idCourse, $created_date = '', $page = 1, $limit = 20){
        $output = [];

        //base query
        $query = "SELECT * FROM core_content_approvals WHERE 1=1 ";

         $userFilterQuery = '';
         if(!isBaseSuperAdmin()){
            $userFilterQuery = " AND " . sql_concatedata(["','", "admin_ids", "','"]) . " LIKE '%," . $this->curUserIdst . ",%' OR reviewed_by = " . $this->curUserIdst;
         }

         //approval status query
         $statusFilterQuery = '';
         switch($active_tab){
             case 'pending_approval':
                 $statusFilterQuery = " AND approval_status = 'pending' ";
                 break;
             case 'approval_history':
                 $statusFilterQuery = " AND approval_status != 'pending' ";
                 break;
             default:
                 $statusFilterQuery = '';
         }

         //order by
        $orderQuery = " ORDER BY created_at DESC ";

         //Calculate pagination OFFSET and LIMIT
        $limit = max(1, (int)$limit);
        $page = max(1, (int)$page);
        $offset = ($page - 1) * $limit;
        $paginationQuery = sql_get_limit($limit, $offset, true);

        $query .= $userFilterQuery . $statusFilterQuery . $orderQuery . $paginationQuery;

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0 ){
            while($row = sql_fetch_assoc($res)){
                //fetch all selected admin info
                $selectedAdmins = $row['admin_ids'];
                $adminsInfo = [];
                if(!empty($selectedAdmins)){
                    $selectedAdminsArr = explode(',',$selectedAdmins);
                    if(!empty($selectedAdminsArr)){
                        $userInfos = $this->acl_man->getUsers($selectedAdminsArr);
                        foreach($userInfos as $userInfo){
                            $adminsInfo[$userInfo['idst']] = [
                                'idst' => $userInfo['idst'],
                                'userid' => $this->acl_man->relativeId($userInfo['userid']),
                                'email' => $userInfo['email'],
                                'fullname' => ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']),
                            ];
                        }
                    }
                }
                $row['selected_admins'] = $adminsInfo;
                $row['reviewed_by_name'] = '';
                $reviewedBy = $row['reviewed_by'];
                if(!empty($reviewedBy)){
                    $userInfo = $this->acl_man->getUser($reviewedBy, false);
                    $row['reviewed_by_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                }
                //get the Learning Object Info
                $objectDet = $this->getObjectById($row['idOrg']);
                $row['objectDet'] = $objectDet;
                $output[] = $row;
            }
        }

         //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_content_approvals WHERE 1=1 " . $userFilterQuery . $statusFilterQuery;

        $totalRes = sql_query($metaQuery);
        $total = sql_fetch_assoc($totalRes)['total'];
        $totalPages = ceil($total / $limit);

        return [
            'data' => $output,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $total,
                'limit' => $limit
            ]
        ];
    }

    public function getTeacherApprovalHistory($idCourse, $id_author=null){
        $output = [];

        if(empty($idCourse)){
            return [];
        }

        $authorQuery = '';
        if(!empty($id_author)){
            $authorQuery = " AND userid = $id_author ";
        }

        //base query
        $query = "SELECT * FROM core_content_approvals WHERE idCourse = $idCourse $authorQuery ORDER BY created_at DESC ";

        $res = sql_query($query);

        if($res && sql_num_rows($res) > 0 ){
            while($row = sql_fetch_assoc($res)){
                //fetch all selected admin info
                $selectedAdmins = $row['admin_ids'];
                $adminsInfo = [];
                if(!empty($selectedAdmins)){
                    $selectedAdminsArr = explode(',',$selectedAdmins);
                    if(!empty($selectedAdminsArr)){
                        $userInfos = $this->acl_man->getUsers($selectedAdminsArr);
                        foreach($userInfos as $userInfo){
                            $adminsInfo[$userInfo['idst']] = [
                                'idst' => $userInfo['idst'],
                                'userid' => $this->acl_man->relativeId($userInfo['userid']),
                                'email' => $userInfo['email'],
                                'fullname' => ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']),
                            ];
                        }
                    }
                }
                $row['selected_admins'] = $adminsInfo;
                $row['reviewed_by_name'] = '';
                $reviewedBy = $row['reviewed_by'];
                if(!empty($reviewedBy)){
                    $userInfo = $this->acl_man->getUser($reviewedBy, false);
                    $row['reviewed_by_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                }
                //get the Learning Object Info
                $objectDet = $this->getObjectById($row['idOrg']);
                $row['objectDet'] = $objectDet;
                $output[] = $row;
            }
        }

        return $output;

    }

    public function getAdmins($adminType='B', $excludeCurrentAdmin = false)
    {
        $output = [];

        //admin group members
        if ($adminType == 'B' || $adminType == 'A'){
            $idst_admin = $this->acl_man->getGroupMembers($this->acl->getGroupST(ADMIN_GROUP_ADMIN));
            $userInfos = $this->acl_man->getUsers($idst_admin);
            foreach($userInfos as $userInfo){
                if ($excludeCurrentAdmin && $userInfo['idst'] == $this->curUserIdst) {
                    continue;
                }
                if (!isset($output[$userInfo['idst']])) {
                    $output[$userInfo['idst']] = [
                        'idst' => $userInfo['idst'],
                        'userid' => $this->acl_man->relativeId($userInfo['userid']),
                        'email' => $userInfo['email'],
                        'fullname' => ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']),
                    ];
                }
            }
        }

        // If includeSuperAdmins is true, process super admin group members
        if ($adminType == 'B' || $adminType == 'S'){
            $idst_superadmin = $this->acl_man->getGroupMembers($this->acl->getGroupST(ADMIN_GROUP_GODADMIN));
            $userInfos = $this->acl_man->getUsers($idst_superadmin);
            foreach($userInfos as $userInfo){
                if ($excludeCurrentAdmin && $userInfo['idst'] == $this->curUserIdst) {
                    continue;
                }
                if (!isset($output[$userInfo['idst']])) {
                    $output[$userInfo['idst']] = [
                        'idst' => $userInfo['idst'],
                        'userid' => $this->acl_man->relativeId($userInfo['userid']),
                        'email' => $userInfo['email'],
                        'fullname' => ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']),
                    ];
                }
            }
        }

        return $output;
    }

    public function sendApproval($idCourse,$idOrg, $selectedAdmins, $resend = 0){
        $objectDet = $this->getObjectById($idOrg);
        if(!empty($objectDet)){
            $userid = $objectDet['idAuthor'];
            $admin_ids = implode(',',$selectedAdmins);
            switch ($resend){
                case 0:
                case "0":
                    $query = "INSERT INTO core_content_approvals(idCourse, idOrg, userid, admin_ids) VALUES(". $idCourse . "," . $idOrg . "," . $userid . ",'$admin_ids')";
                    break;
                case 1:
                case "1":
                    $query = "UPDATE core_content_approvals SET approval_status = 'pending' WHERE idCourse = " . $idCourse . " AND idOrg = " . $idOrg;
                    break;
            }

            $res = sql_query($query);

            if($res){
                //send approval emails
                $placeholders = [
                    '[content_title]' => ucfirst($objectDet['title']),
                    '[author_name]' => $objectDet['author_name'],
                    '[course]' => $objectDet['course_name'],
                    '[created_at]' => \Format::date($objectDet['created_at'], 'datetime', true),
                    '[description]' => $objectDet['description']
                ];

                $templateCode = "CONTENT_APPROVAL_MAIL";
                $mailTemplateHandler = new MailTemplateHandler();
                $templateDet = $mailTemplateHandler->getTemplate($templateCode);
                $mailbody ='';
                $subject='Action Required: Content Pending Approval for [course]';
                $sender = null;

                if(!empty($templateDet)){
                    $mailbody = $templateDet['body'];
                    $subject =  $templateDet['subject'];
                }

                $subject = shortCodeReplacer($subject, $placeholders);
                $message = shortCodeReplacer($mailbody, $placeholders);

                $recipients = [];
                if(!empty($selectedAdmins)){
                    $userInfos = $this->acl_man->getUsers($selectedAdmins);
                    foreach($userInfos as $userInfo){
                        $recipients[] = $userInfo['email'];
                    }
                }
                $params['use_recipient_aclname'] = true;

                $this->mailer->SendMail($recipients, $subject, $message, $sender, [], $params);
            }

            return $res ? true : false;
        }

        return false;
    }

    public function getObjectById($idOrg)
    {
        if (empty($idOrg)) {
            return [];
        }

        $query = "SELECT lo.idOrg, lo.title, lo.objectType, lo.idAuthor, lo.description,
                         lo.idCourse, c.name AS course_name, c.code AS course_code,
                         lo.created_at, lo.updated_at,
                         ca.userid, ca.admin_ids, ca.approval_status, ca.comment,
                         ca.reviewed_by, ca.reviewed_at, ca.created_at AS submitted_at
                  FROM learning_organization lo
                  JOIN learning_course c ON lo.idCourse = c.idCourse
                  LEFT JOIN core_content_approvals ca ON lo.idOrg = ca.idOrg
                  WHERE lo.idOrg = '" . $idOrg . "'";

        $res = sql_query($query);
        $output = [];

        if ($res && sql_num_rows($res) > 0) {
            $output = sql_fetch_assoc($res);

            //Get the name of the author
            $output['author_name'] = $output['idAuthor'];
            $userInfo = $this->acl_man->getUser($output['idAuthor'], false);
            if (!empty($userInfo)) {
                $output['author_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
            }

            //Get the name of the reviewer
            $reviewedById = $output['reviewed_by'];
            $output['reviewed_by_name'] = $reviewedById;
            $userInfo = $this->acl_man->getUser($reviewedById, false);
            if (!empty($userInfo)) {
                $output['reviewed_by_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
            }
        }

        return $output;
    }

    public function getStatusBadge($status) {
        switch ($status) {
            case 0:
            case 'pending':
                $badgeClass = 'bg-warning';//'primary-light-bg';
                $statusText = 'Pending';
                break;
            case 1:
            case 'approved':
                $badgeClass = 'primary-bg';
                $statusText = 'Approved';
                break;
            case 2:
            case 'rejected':
                $badgeClass = 'bg-danger';//'delete-light-bg';
                $statusText = 'Rejected';
                break;
            default:
                $badgeClass = '';
                $statusText = '';
                break;
        }

        return '<span class="badge ' . $badgeClass . '">' . $statusText . '</span>';
    }

    public function getApprovalCourses(){
        $result = [];

        $query = "SELECT DISTINCT(ca.idCourse) as idCourse, c.name as courseName FROM core_content_approvals ca JOIN learning_course c ON ca.idCourse = c.idCourse  WHERE 1=1 ";
        //check if the current user is a super admin, if super admin then dont filter by user
        $userFilterQuery = " AND ',' + ca.admin_ids + ',' LIKE '%," . $this->curUserIdst . ",%' OR ca.reviewed_by = " . $this->curUserIdst;
         if(isBaseSuperAdmin()){
             $userFilterQuery = '';
         }

         $query .= $userFilterQuery;

        $res = sql_query($query);
        if ($res && sql_num_rows($res) > 0) {
            while($row = sql_fetch_assoc($res)){
                $result[] = $row;
            }
        }

        return $result;
    }

    public function processContent($selectedIds, $approvalStatus, $approvalComment=''){
        $selectedIdsArr = implode(',', $selectedIds);
        $statusCode = self::STATUS_ARR[$approvalStatus];
        $currentDate = sql_get_current_date();
        $approvalComment = sanitizeData($approvalComment);

        $loUpdateQuery = "UPDATE learning_organization SET isApproved = $statusCode WHERE idOrg IN ($selectedIdsArr)";

        $res1 = sql_query($loUpdateQuery);
        if($res1 && sql_affected_rows() > 0){
            $approvalUpdateQuery = "UPDATE core_content_approvals SET approval_status = '$approvalStatus', reviewed_by = $this->curUserIdst, reviewed_at = $currentDate, updated_at = $currentDate, comment = '$approvalComment' WHERE idOrg IN ($selectedIdsArr)";

            $res2 = sql_query($approvalUpdateQuery);

            if($res2){
                $this->sendReviewedMail($selectedIds);
            }

            return $res2 ? true : false;
        }

        return false;
    }
    
    public function sendReviewedMail_old($selectedIdOrgs){
        if(!empty($selectedIdOrgs)){
            foreach($selectedIdOrgs as $idOrg){
                $objectDet = $this->getObjectById($idOrg);
                if(!empty($objectDet)){
                    $placeholders = [
                        '[course]' => $objectDet['course_name'],
                        '[author_name]' => $objectDet['author_name'],
                        '[content_title]' => ucfirst($objectDet['title']),
                        '[approval_status]' => ucfirst($objectDet['approval_status']),
                        '[reviewed_by]' => $objectDet['reviewed_by_name'],
                        '[reviewed_at]' => \Format::date($objectDet['reviewed_at'], 'datetime', true),
                        '[comment]' => $objectDet['comment']
                    ];

                    $templateCode = "CONTENT_APPROVAL_USER_MAIL";
                    $mailTemplateHandler = new MailTemplateHandler();
                    $templateDet = $mailTemplateHandler->getTemplate($templateCode);
                    $mailbody ='';
                    $subject='Your Content Review Update for [course]';
                    $sender = null;

                    if(!empty($templateDet)){
                        $mailbody = $templateDet['body'];
                        $subject =  $templateDet['subject'];
                    }

                    $subject = shortCodeReplacer($subject, $placeholders);
                    $message = shortCodeReplacer($mailbody, $placeholders);

                    $userid = $objectDet['idAuthor'];
                    $userInfo = $this->acl_man->getUser($userid, false);
                    $recipient = $userInfo['email'];

                    $adminEmails = '';
                    $selectedAdmins = explode(',', $objectDet['admin_ids']);
                    $params = [];
                    if(!empty($selectedAdmins)){
                        $userInfos = $this->acl_man->getUsers($selectedAdmins);
                        foreach($userInfos as $userInfo){
                            $adminEmails .= " {$userInfo['email']}";
                        }
                    }
                    $params['recipientscc'] = !empty($adminEmails) ? trim($adminEmails) : '';
                    $params['use_recipient_aclname'] = true;

                    $this->mailer->SendMail([$recipient], $subject, $message, $sender, [], $params);
                }
            }
        }
    }

    public function getObjectsByIds($selectedIdOrgs) {
        if (empty($selectedIdOrgs)) {
            return [];
        }

        $idOrgsStr = implode("','", array_map('intval', $selectedIdOrgs));

        $query = "SELECT lo.idOrg, lo.title, lo.objectType, lo.idAuthor, lo.description,
                         lo.idCourse, c.name AS course_name, c.code AS course_code,
                         lo.created_at, lo.updated_at,
                         ca.userid, ca.admin_ids, ca.approval_status, ca.comment,
                         ca.reviewed_by, ca.reviewed_at, ca.created_at AS submitted_at
                  FROM learning_organization lo
                  JOIN learning_course c ON lo.idCourse = c.idCourse
                  LEFT JOIN core_content_approvals ca ON lo.idOrg = ca.idOrg
                  WHERE lo.idOrg IN ('$idOrgsStr')";

        $res = sql_query($query);
        $objects = [];

        if ($res && sql_num_rows($res) > 0) {
            while ($objectDet = sql_fetch_assoc($res)) {
                $objectDet['author_name'] = $objectDet['idAuthor'];
                $userInfo = $this->acl_man->getUser($objectDet['idAuthor'], false);
                if (!empty($userInfo)) {
                    $objectDet['author_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                }

                $reviewedById = $objectDet['reviewed_by'];
                $objectDet['reviewed_by_name'] = $reviewedById;
                $userInfo = $this->acl_man->getUser($reviewedById, false);
                if (!empty($userInfo)) {
                    $objectDet['reviewed_by_name'] = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                }

                $objects[] = $objectDet;
            }
        }

        return $objects;
    }

    public function sendReviewedMail($selectedIdOrgs) {
        if (empty($selectedIdOrgs)) {
            return;
        }

        $objects = $this->getObjectsByIds($selectedIdOrgs);
        $authorReviews = [];

        foreach ($objects as $objectDet) {
            $authorId = $objectDet['idAuthor'];
            $authorReviews[$authorId][] = $objectDet;
        }

        // Load the mail template
        $templateCode = "CONTENT_APPROVAL_USER_MAIL_MULTIPLE";
        $mailTemplateHandler = new MailTemplateHandler();
        $templateDet = $mailTemplateHandler->getTemplate($templateCode);

        if (empty($templateDet)) {
            return;
        }

        $mailBodyTemplate = $templateDet['body'];
        $subjectTemplate = $templateDet['subject'];

        foreach ($authorReviews as $authorId => $reviews) {
            $userInfo = $this->acl_man->getUser($authorId, false);
            if (empty($userInfo)) continue;

            $recipient = $userInfo['email'];
            $authorName = ucwords($userInfo['firstname'] . ' ' . $userInfo['lastname']);
                $reviewDetails = '<table border="1" cellspacing="0" cellpadding="5" style="width:100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Reviewed by</th>
                        <th>Reviewed on</th>
                        <th>Comments/Feedback</th>
                    </tr>
                </thead>
                <tbody>';

                foreach ($reviews as $review) {
                    $reviewDetails .= "<tr>
                    <td>{$review['course_name']}</td>
                    <td>" . ucfirst($review['title']) . "</td>
                    <td>" . ucfirst($review['approval_status']) . "</td>
                    <td>{$review['reviewed_by_name']}</td>
                    <td>" . \Format::date($review['reviewed_at'], 'datetime', true) . "</td>
                    <td>{$review['comment']}</td>
                    </tr>";
                }

                $reviewDetails .= '</tbody></table>';


            $placeholders = [
                '[author_name]' => $authorName,
                '[review_details]' => $reviewDetails
            ];

            $subject = shortCodeReplacer($subjectTemplate, $placeholders);
            $message = shortCodeReplacer($mailBodyTemplate, $placeholders);

            // Collect unique admin emails
            $adminEmails = [];
            foreach ($reviews as $review) {
                $selectedAdmins = explode(',', $review['admin_ids']);
                $userInfos = $this->acl_man->getUsers($selectedAdmins);
                foreach ($userInfos as $admin) {
                    $adminEmails[$admin['email']] = true;
                }
            }

            $params = [
                'recipientscc' => !empty($adminEmails) ? implode(' ', array_keys($adminEmails)) : '',
                'use_recipient_aclname' => true
            ];

            $this->mailer->SendMail([$recipient], $subject, $message, null, [], $params);
        }
    }


}



