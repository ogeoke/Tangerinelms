<?php

/*
 * ProctorPro settings page: Admin > E-Learning > ProctorPro (alms/proctorpro/show).
 * Values are stored as the plugin's core settings and saved through SettingAdm, which
 * applies the tenant scope and writes the settings audit log.
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once _plugins_ . '/ProctorPro/Features/lib/lib.proctorpro.php';

use Plugin\ProctorPro\ProctorPro;

class ProctorproAlmsController extends AlmsController
{
    public const mod_name = 'proctorpro';

    public function viewPath()
    {
        return _plugins_ . '/ProctorPro/Features/appLms/admin/views';
    }

    /** Administrator Profile permission /lms/admin/proctorpro/<token>; super admins always pass. */
    private function can(string $token): bool
    {
        return checkPerm($token, true, self::mod_name, 'lms');
    }

    public function show()
    {
        if (!$this->can('view')) {
            echo getErrorUi(Lang::t('_OPERATION_FAILURE', 'standard'));

            return;
        }
        switch (\Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '')) {
            case 'ok': UIFeedback::info(Lang::t('_OPERATION_SUCCESSFUL', 'standard')); break;
            case 'err': UIFeedback::error(Lang::t('_OPERATION_FAILURE', 'standard')); break;
        }

        [$tests, $custom] = sql_fetch_row(sql_query('SELECT COUNT(*), SUM(CASE WHEN use_defaults = 0 THEN 1 ELSE 0 END) FROM proctorpro_test WHERE enabled = 1')) ?: [0, 0];
        $since = date('Y-m-d H:i:s', time() - 30 * 86400);
        [$sessions, $flagged] = sql_fetch_row(sql_query("SELECT COUNT(*), SUM(CASE WHEN violation_count > 0 THEN 1 ELSE 0 END) FROM proctorpro_session WHERE started_at >= '$since'")) ?: [0, 0];

        $this->render('show', [
            'rules' => (string) ProctorPro::setting('rules', ''),
            'defaults' => ProctorPro::globalDefaults(),
            'faceMatchThreshold' => (string) ProctorPro::setting('face_match_threshold', '0.5'),
            'noiseThresholdDb' => (string) ProctorPro::setting('noise_threshold_db', '-35'),
            'ffmpegPath' => (string) ProctorPro::setting('ffmpeg_path', ''),
            'privacyNotice' => (string) ProctorPro::setting('privacy_notice', ProctorPro::DEFAULT_PRIVACY_NOTICE),
            'retentionDays' => (int) ProctorPro::setting('retention_days', 0),
            'maxAwaySeconds' => (int) ProctorPro::setting('max_away_seconds', 0),
            'breakMinutes' => (int) ProctorPro::setting('break_minutes', 0),
            'notifyMin' => (int) ProctorPro::setting('notify_min_violations', 1),
            'canEdit' => $this->can('mod'),
            'stats' => ['tests' => (int) $tests, 'custom' => (int) $custom, 'sessions' => (int) $sessions, 'flagged' => (int) $flagged],
        ]);
    }

    public function save()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->can('mod')) {
            Util::jump_to('index.php?r=alms/proctorpro/show&res=err');
        }
        require_once _adm_ . '/models/SettingAdm.php';

        // every ProctorPro setting is posted, validated, as the option[] array SettingAdm expects
        $_POST['option'] = ProctorPro::normaliseGlobalSettings((array) ($_POST['pp'] ?? []));
        [$regroup] = sql_fetch_row(sql_query("SELECT regroup FROM %adm_setting WHERE param_name = 'ProctorPro_rules'")) ?: [null];
        $_POST['plugin'] = 'ProctorPro'; // names the plugin in the settings audit entry

        $saved = $regroup !== null && (new SettingAdm())->saveElement($regroup);
        Util::jump_to('index.php?r=alms/proctorpro/show&res=' . ($saved ? 'ok' : 'err'));
    }
}
