<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class PrecompileLms extends Model
{
    protected $db;
    protected $error;
    protected $pmodel;

    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        $this->error = false;
        $this->pmodel = new PrivacypolicyAdm();
        parent::__construct();
    }

    public function compileRequired()
    {
        // get privacy_policy --> con questo non funziona -->setting FormaLms\lib\Get::sett('privacy_policy', 'off')
        $query = ' SELECT param_value FROM %adm_setting'
        . " WHERE param_name = 'privacy_policy'"
        . ' ORDER BY pack, sequence';
        $privacy_policy = $this->db->fetch_row(sql_query($query))[0];


        if (FormaLms\lib\Get::sett('request_mandatory_fields_compilation', 'off') == 'off' && $privacy_policy == 'off') {
            return false;
        }

        $id_user = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $policy_checked = $this->getAcceptingPolicy($id_user);

        if ($privacy_policy == 'off') {
            $policy_checked = true;
        }

        $fields_checked = true;
        if (FormaLms\lib\Get::sett('request_mandatory_fields_compilation', 'on') == 'on') {
            require_once _adm_ . '/lib/lib.field.php';
            $fieldlist = new FieldList();

            $fields_checked = $fieldlist->checkUserMandatoryFields($id_user);
        }

        return !$policy_checked || !$fields_checked;
    }

    /**
     * Retrieve the privacy policy text for the current user, given a specific language code.
     *
     * @param string $language the language code to use, current language by default
     *
     * @return string
     */
    public function getPrivacyPolicyText($language = false)
    {
        //initialize output
        $output = false;
        if (!$language) {
            $language = Lang::get();
        }
        $id_user = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();

        //retrieve the translation from DB
        $pmodel = new PrivacypolicyAdm();
        $policies = $pmodel->getUserPolicy($id_user);
        if (!empty($policies)) {
            $output = '';
            $id_policy = $policies[0]; //the user may have more than one policy, get the first one
            $pinfo = $pmodel->getPolicyInfo($id_policy);
            if (isset($pinfo->translations[Lang::get()])) {
                $output = $pinfo->translations[Lang::get()];
            }
        } else {
            // default policy text
            $pinfo = $pmodel->getDefaultPolicyInfo();
            if (isset($pinfo->translations[Lang::get()])) {
                $output = $pinfo->translations[Lang::get()];
            } else {
                $output = Lang::t('_REG_PRIVACY_POLICY', 'login');
            }
        }

        return $output;
    }

    /**
     * Retrieve the privacy policy text for the current user, given a specific language code.
     *
     * @param string $language the language code to use, current language by default
     *
     * @return int
     */
    public function getPrivacyPolicyId()
    {
        //initialize output
        $output = -1;
        $id_user = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();

        $pmodel = new PrivacypolicyAdm();
        $policies = $pmodel->getUserPolicy($id_user);
        if (!empty($policies)) {
            $output = $policies[0]; //the user may have more than one policy, get the first one
        } else {
            $pinfo = $pmodel->getDefaultPolicyInfo();
            $output = $pinfo->id_policy;
        }

        return $output;
    }

    /**
     * Set if the user has accepted the privacy policy or not.
     *
     * @param int  $id_user  the idst of the user who is accepting/refusing privacy policy
     * @param bool $accepted true if the policy has been accepted by the user, false otherwise
     *
     * @return bool
     */
    public function setAcceptingPolicy($id_user, $id_policy, $accepted = true)
    {
        //check input values
        if ((int) $id_user <= 0) {
            return false;
        }

        //set value in DB - old method
        //$query = "UPDATE %adm_user SET privacy_policy = ".($accepted ? "1" : "0")
        //	." WHERE idst = ".(int)$id_user;
        //$res = sql_query($query);

        if ($accepted) {
            // set value in DB - new method
            $query = 'INSERT INTO %adm_privacypolicy_user (id_policy, idst, accept_date) VALUES (' . (int) $id_policy . ', ' . (int) $id_user . ", '" . date('Y-m-d H:i:s') . "' ) ";
            $res = sql_query($query);
            \FormaLms\lib\Audit\AuditLog::record('Privacy Policy Accepted', [
                'summary' => $res ? 'User accepted the privacy policy' : 'Privacy policy acceptance could not be saved',
                'event_type' => 'privacy.policy_accepted',
                'category' => 'privacy',
                'result' => $res ? \FormaLms\lib\Audit\AuditLog::RESULT_SUCCESS : \FormaLms\lib\Audit\AuditLog::RESULT_FAILED,
                'resource' => \FormaLms\lib\Audit\AuditLog::resource('privacy_policy', (int) $id_policy, null, ['label' => 'Privacy Policy']),
                'related' => [\FormaLms\lib\Audit\AuditLog::user((int) $id_user)],
                'related_label' => 'User',
            ]);
        }

        return $res ? true : false;
    }

    private function rejectPresent(): bool
    {
        static $present = null;
        if ($present === null) {
            $present = false;
            try {
                $r = sql_query('SELECT reject_date FROM core_privacypolicy_user WHERE 1 = 0');
                $present = (bool) $r;
            } catch (\Throwable $e) {
                $present = false;
            }
        }

        return $present;
    }

    /**
     * The privacy policies this person has accepted (newest first), with the date they withdrew the consent when they did.
     *
     * @return array [['id' => row, 'name' => policy name, 'accept_date' => ..., 'reject_date' => ... or null], ...]
     */
    public function getUserPrivacy($id_user): array
    {
        if ((int) $id_user <= 0) {
            return [];
        }
        $reject = $this->rejectPresent() ? 'ppu.reject_date' : 'NULL AS reject_date';
        $res = sql_query('SELECT ppu.id, pp.name, ppu.accept_date, ' . $reject
            . ' FROM core_privacypolicy_user AS ppu JOIN core_privacypolicy AS pp ON ppu.id_policy = pp.id_policy'
            . ' WHERE ppu.idst = ' . (int) $id_user . ' ORDER BY ppu.accept_date DESC');
        $rows = [];
        while ($res && ($row = sql_fetch_assoc($res))) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Withdraw the consent a person gave to a privacy policy. $id is the row of core_privacypolicy_user shown in the profile; it must be the person's
     * own. Every open acceptance of that policy by that person is closed, so that they have to accept it again at their next sign-in.
     */
    public function revokePolicy($id, $id_user): bool
    {
        if (!$this->rejectPresent() || (int) $id_user <= 0) {
            return false;
        }
        $res = sql_query('SELECT id_policy FROM core_privacypolicy_user WHERE id = ' . (int) $id . ' AND idst = ' . (int) $id_user);
        $row = $res ? sql_fetch_assoc($res) : null;
        if (!$row) {
            return false;
        }
        $done = sql_query("UPDATE core_privacypolicy_user SET reject_date = '" . date('Y-m-d H:i:s') . "' WHERE idst = " . (int) $id_user
            . ' AND id_policy = ' . (int) $row['id_policy'] . ' AND reject_date IS NULL');
        \FormaLms\lib\Audit\AuditLog::record('Privacy Consent Withdrawn', [
            'summary' => $done ? 'User withdrew the consent to the privacy policy' : 'Withdrawing the consent to the privacy policy failed',
            'event_type' => 'privacy.policy_revoked',
            'category' => 'privacy',
            'result' => $done ? \FormaLms\lib\Audit\AuditLog::RESULT_SUCCESS : \FormaLms\lib\Audit\AuditLog::RESULT_FAILED,
            'resource' => \FormaLms\lib\Audit\AuditLog::resource('privacy_policy', (int) $row['id_policy'], null, ['label' => 'Privacy Policy']),
            'related' => [\FormaLms\lib\Audit\AuditLog::user((int) $id_user)],
            'related_label' => 'User',
        ]);

        return (bool) $done;
    }

    /**
     * Check if the user has accepted the privacy policy or not yet.
     *
     * @param int $id_user the idst of the user to check
     *
     * @return bool
     */
    public function getAcceptingPolicy($id_user)
    {
        //check input values
        if ((int) $id_user <= 0) {
            return false;
        }

        //retrieve id_policy from DB
        $pmodel = new PrivacypolicyAdm();
        $policies = $pmodel->getUserPolicy($id_user);
        if (!empty($policies)) {
            $id_policy = $policies[0]; //the user may have more than one policy, get the first one
        } else {
            $pinfo = $pmodel->getDefaultPolicyInfo();
            $id_policy = $pinfo->id_policy;
        }

        //read value in DB
        $output = false;
        //$query = "SELECT privacy_policy FROM %adm_user WHERE idst = ".(int)$id_user; // Old Method
        $query = 'SELECT ppu.id_policy, ppu.accept_date, pp.validity_date
				FROM core_privacypolicy_user AS ppu, core_privacypolicy AS pp
				WHERE ppu.id_policy = pp.id_policy
                AND (ppu.accept_date > pp.validity_date OR pp.validity_date IS NULL)
				AND ppu.idst = ' . (int) $id_user . '
				AND ppu.id_policy= ' . (int) $id_policy;
        // a consent the person has withdrawn does not count (only when the column exists: a site that was not updated yet must still let people in)
        if ($this->rejectPresent()) {
            $query .= ' AND ppu.reject_date IS NULL';
        }

        $res = sql_query($query);
        if ($res && $this->db->num_rows($res) > 0) {
            list($value) = $this->db->fetch_row($res);
            if ($value > 0) {
                $output = true;
            }
        }

        return $output;
    }

    public function getHomeUrl()
    {
        $array_tab['tb_classroom'] = 'classroom/show';
        $array_tab['tb_communication'] = 'communication/show';
        $array_tab['tb_coursepath'] = 'coursepath/show';
        $array_tab['tb_elearning'] = 'elearning/show';
        $array_tab['tb_games'] = 'games/show';
        $array_tab['tb_home'] = 'home/show';
        $array_tab['tb_welcome'] = 'home/welcome';
        $array_tab['tb_kb'] = 'kb/show';
        $array_tab['tb_label'] = 'label/show';

        $plmgr = new PluginManager('Jitsimeet');
        $plmgr::is_plugin_active("Jitsimeet") ? $array_tab['tb_videoconference'] = 'jitsimeet/show' : $array_tab['tb_videoconference'] = 'videoconference/show';

        $query = ' SELECT obj_index from %lms_middlearea where is_home=1';
        list($tb_home) = sql_fetch_row(sql_query($query));

        require_once _lms_ . '/lib/lib.middlearea.php';
        $ma = new Man_MiddleArea();
        $userCanAccessMenu = $ma->currentCanAccessObj($tb_home);
        if(!$userCanAccessMenu){
            $tb_home = 'tb_elearning';
        }

        if (FormaLms\lib\Get::sett('home_page_option') == 'catalogue') {
            $url = 'lms/catalog/show';
        } else {
            if (FormaLms\lib\Get::sett('on_usercourse_empty') == 'off') {
                $url = $array_tab[$tb_home];
            } else {
                $a = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
                $q = 'Select count(*) from learning_courseuser where idUser =' . $a;
                list($n) = sql_fetch_row(sql_query($q));
                if ($n == 0) { //showing catalogue if no enrollment
                    $url = 'lms/catalog/show';
                } else {
                    $url = $array_tab[$tb_home];
                }
            }
        }

        return $url;
    }

    public function getForceChangeUser()
    {
        $a = \FormaLms\lib\FormaUser::getCurrentUser()->getIdSt();
        $q = 'Select force_change from core_user where idst=' . $a;
        list($n) = sql_fetch_row(sql_query($q));

        return $n;
    }
}
