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

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

class TransactionAlms extends Model
{
    protected $acl_man;

    public function __construct()
    {
        $this->acl_man = \Tangerine365\lib\Tangerine365::getAclManager();
        parent::__construct();
    }

    public function getPerm()
    {
        return ['view' => 'standard/view.png',
                        'mod' => 'standard/edit.png',
                        'del' => 'standard/rem.png',
        ];
    }

    public function getTotalTransaction($filter = false)
    {
        $query = 'SELECT COUNT(*)'
                    . ' FROM %adm_transaction'
                    . ' WHERE 1';

        list($res) = sql_fetch_row(sql_query($query));

        return $res;
    }

    public function getTransaction($start_index, $results, $sort, $dir, $filter = false)
    {
        $query = 'SELECT t.id_trans, t.date_creation, t.date_activated, t.paid, SUM(CONVERT(decimal, ti.price)) as price, u.userid, u.firstname, u.lastname'
                    . ' FROM %adm_transaction as t'
                    . ' JOIN %adm_transaction_info as ti ON t.id_trans = ti.id_trans'
                    . ' JOIN %adm_user as u ON t.id_user = u.idst'
                    . ' WHERE 1';

        $query .= ' GROUP BY t.id_trans, t.date_creation, t.date_activated, t.paid, price, u.userid, u.firstname, u.lastname';

        switch ($sort) {
            case 'userid':
                $query .= ' ORDER BY u.userid ' . $dir;
            break;
            case 'firstname':
                $query .= ' ORDER BY u.firstname ' . $dir;
            break;
            case 'lastname':
                $query .= ' ORDER BY u.lastname ' . $dir;
            break;
            case 'date_creation':
                $query .= ' ORDER BY t.date_creation ' . $dir;
            break;
            case 'date_activated':
                $query .= ' ORDER BY t.date_activated ' . $dir;
            break;
        }

        ($start_index === false ? '' : $query .= ' LIMIT ' . $start_index . ', ' . $results);

        $result = sql_query($query);
        $res = [];

        while ($row = sql_fetch_assoc($result)) {
            $row['userid'] = $this->acl_man->relativeId($row['userid']);
            $row['date_creation'] = Format::date($row['date_creation'], 'datetime');
            $row['date_activated'] = Format::date($row['date_activated'], 'datetime');
            $row['paid'] = ($row['paid'] == 1 ? Tangerine365\lib\Get::img('standard/status_active.png', Lang::t('_ACTIVATED', 'transaction')) : Tangerine365\lib\Get::img('standard/status_deactive.png', Lang::t('_NOT_ACTIVATED', 'transaction')));
            $row['edit'] = '<a href="index.php?r=alms/transaction/mod&amp;id_trans=' . $row['id_trans'] . '" title="' . Lang::t('_MOD', 'transaction') . '">' . Tangerine365\lib\Get::img('standard/edit.png', Lang::t('_MOD', 'transaction')) . '</a>';

            $res[] = $row;
        }

        return $res;
    }

    public function getTransactionInfo($id_trans)
    {
        $query = 'SELECT *'
                    . ' FROM %adm_transaction'
                    . ' WHERE id_trans = ' . (int) $id_trans;

        $trans = sql_fetch_assoc(sql_query($query));

        $query = 'SELECT *'
                    . ' FROM %adm_transaction_info'
                    . ' WHERE id_trans = ' . (int) $id_trans
                    . ' ORDER BY code, name';

        $res = sql_query($query);
        $trans['product'] = [];
        $price = 0;

        while ($row = sql_fetch_assoc($res)) {
            $trans['product'][] = $row;
            $price += $row['price'];
        }

        $trans['price'] = $price;

        return $trans;
    }

    public function controlActivation($id_trans, $set_not_paid = false)
    {
        $query = 'SELECT COUNT(*), SUM(activated)'
                    . ' FROM %adm_transaction_info'
                    . ' WHERE id_trans = ' . (int) $id_trans
                    . ' GROUP BY id_trans';

        list($num_course, $course_activated) = sql_fetch_row(sql_query($query));

        if ($num_course == $course_activated && !$set_not_paid) {
            $query = 'UPDATE %adm_transaction'
                        . " SET paid = '1',"
                        . " date_activated = '" . date('Y-m-d H:i:s') . "'"
                        . ' WHERE id_trans = ' . (int) $id_trans;

            return sql_query($query);
        }

        if ($set_not_paid) {
            $query = 'UPDATE %adm_transaction'
                        . " SET paid = '0',"
                        . " date_activated = ''"
                        . ' WHERE id_trans = ' . (int) $id_trans;

            sql_query($query);

            $query = 'UPDATE %adm_transaction_info'
                        . " SET activated = '0'"
                        . ' WHERE id_trans = ' . (int) $id_trans;

            sql_query($query);

            $query = 'SELECT ti.*, t.id_user'
                        . ' FROM %adm_transaction_info ti JOIN %adm_transaction t ON ti.id_trans = id_trans '
                        . ' WHERE id_trans = ' . (int) $id_trans
                        . ' ORDER BY code, name';

            $res = sql_query($query);

            while ($row = sql_fetch_assoc($res)) {
                $query = 'UPDATE %lms_courseuser'
                            . ' SET waiting = 1,'
                            . ' status = -2'
                            . ' WHERE idCourse = ' . (int) $row['id_course']
                            . ' AND idUser = ' . (int) $row['id_user'];

                sql_query($query);
            }
        }

        return true;
    }

    /**
     * @param bool $audit false when the caller audits the operation itself (e.g. the activation is reverted right after)
     */
    public function saveTransaction($product, $id_trans, $id_user, $paid = false, $audit = true)
    {
        if (!is_array($product) || $id_user == 0) {
            return false;
        }

        if (count($product) == 0) {
            return true;
        }

        $res = true;

        require_once _lms_ . '/lib/lib.course.php';

        foreach ($product as $key => $i) {
            $course_data = explode('_', $key);

            $query = 'UPDATE %lms_courseuser'
                        . ' SET status = ' . _CUS_SUBSCRIBED . ','
                        . ' waiting = 0'
                        . ' WHERE idCourse = ' . (int) $course_data[0]
                        . ' AND idUser = ' . (int) $id_user;

            if (sql_query($query)) {
                // the paid subscription is now active (same event as a waiting-list approval)
                Events::trigger('lms.course_user.approved', [
                    'id_user' => (int) $id_user,
                    'id_course' => (int) $course_data[0],
                    'approved_by' => \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(),
                ]);

                $query = 'UPDATE %adm_transaction_info'
                            . " SET activated = '1'"
                            . ' WHERE id_trans = ' . (int) $id_trans
                            . ' AND id_course = ' . (int) $course_data[0]
                            . ' AND id_date = ' . (int) $course_data[1]
                            . ' AND id_edition = ' . (int) $course_data[2];

                $res = sql_query($query);
            } else {
                $res = false;
            }

            if (!$res) {
                return false;
            }
        }

        if ($res && $paid) {
            $query = 'UPDATE %adm_transaction'
                            . " SET paid = '1'"
                            . ' WHERE id_trans = ' . (int) $id_trans;
            $q = sql_query($query);
        }

        if (!$audit) {
            return true;
        }

        $courses = [];
        foreach ($product as $key => $i) {
            $courses[] = \Tangerine365\lib\Audit\AuditLog::course((int) explode('_', (string) $key)[0]);
        }
        \Tangerine365\lib\Audit\AuditLog::record('Transaction Payment Update', [
            'summary' => 'Transaction products activated and user enrollments confirmed',
            'event_type' => 'transaction.products_activated',
            'category' => 'enrollment',
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('transaction', $id_trans),
            'related' => array_merge([\Tangerine365\lib\Audit\AuditLog::user((int) $id_user)], $courses),
            'related_label' => 'Buyer and courses',
            'context' => array_filter(['Marked as paid' => $paid ? 'Yes' : '']),
        ]);

        return true;
    }

    /**
     * deleteTransaction.
     *
     * @param <int> $id_trans
     * @param <boolean> $rem_user_subscription
     *
     * @return bool
     */
    public function deleteTransaction($id_trans, $rem_user_subscription = false)
    {
        $res = false;

        $transaction_info = $this->getTransactionInfo($id_trans);
        $id_user = $transaction_info['id_user'];

        if ($rem_user_subscription) {
            foreach ($transaction_info['product'] as $prod) { // remove subscription request
                //require_once (_lms_.'/admin/modules/subscribe/subscribe.php');
                $man_course = new Man_Course();

                if ($prod['activated'] == 0) {
                    $id_course = $prod['id_course'];
                    $edition_id = $prod['id_edition'];

                    $formaCourse = new Tangerine365Course($id_course);
                    $group_levels = $formaCourse->getCourseLevel($id_course);
                    $waiting_users = $man_course->getWaitingSubscribed($id_course);

                    $level = $waiting_users['users_info'][$id_user]['level'];
                    $s = new SubscriptionAlmsController();
                    $result = $s->removeSubscription($id_course, $id_user, $group_levels[$level], $edition_id);
                }
            }
        }

        $qtxt = 'DELETE FROM %adm_transaction_info WHERE id_trans = ' . (int) $id_trans;
        $q1 = sql_query($qtxt);

        $qtxt = 'DELETE FROM %adm_transaction WHERE id_trans = ' . (int) $id_trans;
        $q2 = sql_query($qtxt);

        if ($q1 && $q2) {
            $res = true;
        }
        \Tangerine365\lib\Audit\AuditLog::record('Transaction Deletion', [
            'summary' => $res ? 'Transaction deleted' : 'Transaction deleted (operation failed)',
            'event_type' => 'transaction.deleted',
            'category' => 'enrollment',
            'result' => $res ? \Tangerine365\lib\Audit\AuditLog::RESULT_SUCCESS : \Tangerine365\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \Tangerine365\lib\Audit\AuditLog::resource('transaction', $id_trans),
            'related' => [\Tangerine365\lib\Audit\AuditLog::user((int) $id_user)],
            'related_label' => 'Buyer',
            'context' => array_filter(['Pending enrollments removed' => $rem_user_subscription ? 'Yes' : '']),
        ]);

        return $res;
    }
}
