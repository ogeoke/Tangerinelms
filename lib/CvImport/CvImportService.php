<?php

namespace FormaLms\lib\CvImport;

use FormaLms\lib\Audit\AuditLog;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * CV import: reads an uploaded CV, proposes profile values, and saves what the user confirmed.
 *
 * The CV file itself is never kept: it is read from PHP's upload temp file and discarded.
 * Only values the user reviewed and confirmed are written to the database.
 */
final class CvImportService
{
    public const MAX_BYTES = 5242880; // 5 MB
    public const LEVELS = ['novice' => 'Novice', 'beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced', 'expert' => 'Expert'];
    private const MAX_SKILLS = 60;
    private const ALLOWED_MIME = [
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'pdf' => ['application/pdf'],
    ];

    // ---- reading ----------------------------------------------------------------------------

    /** System variable options used by the profile form, keyed as the Mapper expects. */
    public static function options(): array
    {
        $out = [];
        foreach (['dept' => 1, 'edulevel' => 2, 'discipline' => 3, 'profcert' => 4, 'orggrade' => 5] as $key => $parent) {
            $out[$key] = [];
            foreach (\FormaLms\lib\Helpers\HelperTool::getSysVariable($parent) as $row) {
                $out[$key][] = ['code' => $row['code'], 'description' => $row['description']];
            }
        }

        return $out;
    }

    /**
     * Validates and reads an uploaded CV and returns the proposed values (nothing is saved).
     *
     * @param array $file the entry of $_FILES for the CV
     *
     * @throws CvImportException
     */
    public static function analyseUpload(int $idUser, array $file): array
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new CvImportException('Please choose a CV file to upload.', 'no_file');
        }
        $tmp = $file['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            throw new CvImportException('The upload could not be verified. Please try again.', 'not_uploaded');
        }

        try {
            if (filesize($tmp) > self::MAX_BYTES) {
                throw new CvImportException('The file is too large. The maximum size is 5 MB.', 'too_large');
            }
            $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (!isset(self::ALLOWED_MIME[$ext])) {
                throw new CvImportException('Only PDF and DOCX files are supported.', 'unsupported_type');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!in_array($mime, self::ALLOWED_MIME[$ext], true)) {
                throw new CvImportException('The file content does not match its type. Please upload a real PDF or DOCX.', 'bad_mime');
            }

            $text = TextExtractor::fromFile($tmp, $ext);
        } catch (CvImportException $e) {
            self::audit('CV upload failed', 'cv.upload_failed', $idUser, AuditLog::RESULT_FAILED, ['Reason' => $e->getReason()]);
            throw $e;
        } finally {
            // the CV is never kept
            @unlink($tmp);
        }

        $raw = self::extractRaw($text);
        $proposal = (new Mapper())->map($raw, self::options());
        $proposal['engine'] = $raw['engine'] ?? 'rules';

        self::audit('CV read for profile import', 'cv.extracted', $idUser, AuditLog::RESULT_SUCCESS, [
            'Engine' => $proposal['engine'],
            'Skills found' => count($proposal['skills']),
        ]);

        return $proposal;
    }

    private static function extractRaw(string $text): array
    {
        $raw = (new RulesExtractor())->extract($text);
        $raw['engine'] = 'rules';

        // optional: the Knowledge Assistant's AI provider, when it is active and configured
        $ai = AiExtractor::fromPlugin();
        $aiRaw = $ai !== null ? $ai->extract($text) : null;

        return $aiRaw !== null ? self::mergeRaw($raw, $aiRaw) : $raw;
    }

    /** AI values win where the AI found something; the rules engine fills the gaps. */
    public static function mergeRaw(array $rules, array $ai): array
    {
        $merged = $rules;
        foreach (['current_role', 'degrees', 'skills', 'learning', 'interests'] as $key) {
            if (!empty($ai[$key])) {
                $merged[$key] = $ai[$key];
            }
        }
        $merged['cert_lines'] = array_values(array_unique(array_merge($rules['cert_lines'], $ai['cert_lines'])));
        $merged['ai_certs'] = $ai['ai_certs'] ?? [];
        $merged['engine'] = 'ai';

        return $merged;
    }

    // ---- consent ----------------------------------------------------------------------------

    public static function hasConsent(int $idUser): bool
    {
        $res = sql_query('SELECT 1 FROM core_user_cv_consent WHERE user_idst = ' . $idUser);

        return $res && sql_num_rows($res) > 0;
    }

    public static function recordConsent(int $idUser): void
    {
        if (self::hasConsent($idUser)) {
            return;
        }
        sql_query('INSERT INTO core_user_cv_consent (user_idst, ip_address) VALUES (' . $idUser . ", '" . self::esc(\FormaLms\lib\Get::user_ip()) . "')");
        self::audit('CV consent given', 'cv.consent', $idUser, AuditLog::RESULT_SUCCESS);
    }

    // ---- saving -----------------------------------------------------------------------------

    /**
     * Saves what the user confirmed on the review screen. Every value is checked against the
     * allowed options and escaped; nothing from the request is trusted.
     *
     * @param array $post the review form fields
     */
    public static function saveConfirmed(int $idUser, array $post): bool
    {
        $options = self::options();
        $detail = [
            'department' => self::pickCode($post['department'] ?? '', $options['dept']),
            'education_level' => self::pickCode($post['education_level'] ?? '', $options['edulevel']),
            'discipline' => self::pickCode($post['discipline'] ?? '', $options['discipline']),
            'organization_grade' => self::pickCode($post['organization_grade'] ?? '', $options['orggrade']),
            'professional_cert' => implode('#', self::pickCodes((array) ($post['professional_cert'] ?? []), $options['profcert'])),
            'learning_interest' => self::clean($post['learning_interest'] ?? '', 500),
            'hobby' => self::clean($post['hobby'] ?? '', 255),
            'years_in_org' => in_array($post['years_in_org'] ?? '', Mapper::YEAR_BUCKETS, true) ? $post['years_in_org'] : '',
        ];
        // certifications that are not in the admin's list; only written once the column exists (migration)
        if (self::hasOtherCertColumn()) {
            $detail['other_certifications'] = self::clean($post['other_certifications'] ?? '', 500);
        }

        $skills = self::cleanSkills($post['skill_name'] ?? [], $post['skill_level'] ?? [], (array) ($post['skill_develop'] ?? []));
        $pref = [
            'desired_role' => self::clean($post['desired_role'] ?? '', 255),
            'desired_department' => self::pickCode($post['desired_department'] ?? '', $options['dept']),
            'learning_goals' => self::clean($post['learning_goals'] ?? '', 1000),
        ];

        $db = \FormaLms\db\DbConn::getInstance();
        $db->start_transaction();
        $createdDiscipline = null;
        try {
            // a discipline that is not in the list yet is added to it, but only if the learner ticked
            // "add it" on the review page and did not pick an existing one
            if ($detail['discipline'] === '' && !empty($post['add_discipline'])) {
                $found = self::findOrCreateDiscipline((string) ($post['new_discipline'] ?? ''), $options['discipline'], $idUser);
                if ($found !== null) {
                    $detail['discipline'] = $found['code'];
                    $createdDiscipline = $found['created'] ? $found : null;
                }
            }
            self::saveDetail($idUser, $detail);
            self::replaceCvSkills($idUser, $skills);
            self::savePref($idUser, $pref);
            sql_query('UPDATE core_user_cv_consent SET last_import_at = ' . (isMssql() ? 'GETDATE()' : 'NOW()') . ' WHERE user_idst = ' . $idUser);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            \Log::add('CV import save failed: ' . $e->getMessage());
            self::audit('CV import save failed', 'cv.save_failed', $idUser, AuditLog::RESULT_FAILED);

            return false;
        }

        if ($createdDiscipline !== null) {
            // "added by" audit entry, and tell the administrators it is waiting for approval
            DisciplineApproval::auditAdded((int) $createdDiscipline['id'], $createdDiscipline['code'], $createdDiscipline['description'], $idUser, $createdDiscipline['tenant_id'] ?? null);
            if ($createdDiscipline['pending']) {
                DisciplineApproval::notifyAdmins($createdDiscipline['description'], $idUser, $createdDiscipline['tenant_id'] ?? null);
            }
        }

        self::audit('CV import saved to profile', 'cv.saved', $idUser, AuditLog::RESULT_SUCCESS, [
            'Profile fields filled' => count(array_filter($detail, function ($v) {
                return $v !== '';
            })),
            'Skills saved' => count($skills),
        ]);

        return true;
    }

    /** System variable group (parent_id) that holds the disciplines. */
    private const DISCIPLINE_PARENT = 3;

    /**
     * Finds the option that already covers a field of study, or adds it to the system variables
     * (the same table the admin edits under Settings -> System Variables -> Discipline).
     *
     * The text is cleaned first (no markup, years or sentences). An option that is already in the
     * list, or an equivalent one (Computer Science / Information Technology), is reused instead of
     * creating a duplicate. Must be called inside the save transaction.
     *
     * A new discipline is saved as "pending" with who added it: only that learner sees it until an
     * administrator approves it (see DisciplineApproval). If the approval columns do not exist yet
     * (migration not run) it is added as approved, as before.
     *
     * @param array $options the discipline options the learner can see (code, description)
     * @param int   $idUser  the learner adding it
     *
     * @return array|null ['code', 'description', 'created' => bool, 'pending' => bool, 'id' => int, 'tenant_id' => int|null], or null when the text is not usable
     */
    public static function findOrCreateDiscipline(string $text, array $options, int $idUser = 0): ?array
    {
        $name = Mapper::normalizeDiscipline($text);
        if ($name === null) {
            return null;
        }

        // the discipline belongs to the learner's own tenant (null on the main instance)
        $tenantId = DisciplineApproval::tenantOfLearner($idUser);

        // compare with every discipline the tenant can use (its own and the shared ones), pending ones included, so two learners
        // of a tenant do not add the same field twice and codes stay unique; another tenant's disciplines are not looked at
        $all = $options;
        $res = sql_query('SELECT code, description FROM core_system_variables WHERE parent_id = ' . self::DISCIPLINE_PARENT . ' ' . DisciplineApproval::tenantClause($tenantId));
        while ($res && ($row = sql_fetch_assoc($res))) {
            $all[] = ['code' => $row['code'], 'description' => $row['description']];
        }

        $existing = (new Mapper())->findExistingDiscipline($name, $all);
        if ($existing !== null) {
            return ['code' => $existing, 'description' => $name, 'created' => false, 'pending' => false, 'id' => 0, 'tenant_id' => $tenantId];
        }
        $code = Mapper::codeFor($name, array_column($all, 'code'));

        $pending = DisciplineApproval::isAvailable();
        // the tenant is written with the row, in the same statement: a row without its tenant would not show on the tenant's
        // approval page, and the admins of the tenant could never approve it
        $tenantColumn = $tenantId !== null && DisciplineApproval::hasTenantColumn();
        if ($pending) {
            $now = isMssql() ? 'GETDATE()' : 'NOW()';
            $sql = 'INSERT INTO core_system_variables (parent_id, description, code, status, added_by, added_at' . ($tenantColumn ? ', tenant_id' : '') . ') VALUES ('
                . self::DISCIPLINE_PARENT . ", '" . self::esc($name) . "', '" . self::esc($code) . "', '" . DisciplineApproval::PENDING . "', " . (int) $idUser . ", $now"
                . ($tenantColumn ? ', ' . (int) $tenantId : '') . ')';
        } else {
            $sql = 'INSERT INTO core_system_variables (parent_id, description, code' . ($tenantColumn ? ', tenant_id' : '') . ') VALUES ('
                . self::DISCIPLINE_PARENT . ", '" . self::esc($name) . "', '" . self::esc($code) . "'" . ($tenantColumn ? ', ' . (int) $tenantId : '') . ')';
        }
        if (!sql_query($sql)) {
            throw new \RuntimeException('discipline write failed');
        }
        $id = (int) sql_insert_id();

        return ['code' => $code, 'description' => $name, 'created' => true, 'pending' => $pending, 'id' => $id, 'tenant_id' => $tenantId];
    }

    public static function hasOtherCertColumn(): bool
    {
        return sql_column_exists('core_user_profiledetail', 'other_certifications');
    }

    private static function saveDetail(int $idUser, array $d): void
    {
        $exists = sql_query('SELECT 1 FROM core_user_profiledetail WHERE user_idst = ' . $idUser);
        $has = $exists && sql_num_rows($exists) > 0;
        if ($has) {
            $sets = [];
            foreach ($d as $col => $val) {
                $sets[] = "$col = '" . self::esc($val) . "'";
            }
            $ok = sql_query('UPDATE core_user_profiledetail SET ' . implode(', ', $sets) . ' WHERE user_idst = ' . $idUser);
        } else {
            $cols = implode(', ', array_keys($d));
            $vals = implode(', ', array_map(function ($v) {
                return "'" . self::esc($v) . "'";
            }, array_values($d)));
            $ok = sql_query("INSERT INTO core_user_profiledetail (user_idst, $cols) VALUES ($idUser, $vals)");
        }
        if (!$ok) {
            throw new \RuntimeException('profile detail write failed');
        }
    }

    private static function replaceCvSkills(int $idUser, array $skills): void
    {
        // skills the user added by hand are kept; CV-sourced ones are replaced by the confirmed list
        sql_query("DELETE FROM core_user_skill WHERE user_idst = $idUser AND source = 'cv'");
        foreach ($skills as $s) {
            $name = self::esc($s['name']);
            $dup = sql_query("SELECT 1 FROM core_user_skill WHERE user_idst = $idUser AND skill_name = '$name'");
            if ($dup && sql_num_rows($dup) > 0) {
                sql_query("UPDATE core_user_skill SET skill_level = '" . self::esc($s['level']) . "', want_to_develop = " . (int) $s['develop'] . " WHERE user_idst = $idUser AND skill_name = '$name'");
                continue;
            }
            if (!sql_query("INSERT INTO core_user_skill (user_idst, skill_name, skill_level, want_to_develop, source) VALUES ($idUser, '$name', '" . self::esc($s['level']) . "', " . (int) $s['develop'] . ", 'cv')")) {
                throw new \RuntimeException('skill write failed');
            }
        }
    }

    /**
     * Saves the learner's own edits of their skills and career preferences (no CV involved).
     * The edited list replaces the whole list, so a skill can be removed, renamed, re-levelled or
     * added by hand. Skills that came from a CV keep that origin, new ones are marked as manual.
     *
     * @param array $post the edit form fields (skill_name[], skill_level[], skill_develop[], desired_role ...)
     */
    public static function saveSkillsAndPrefs(int $idUser, array $post): bool
    {
        $options = self::options();
        $skills = self::cleanSkills($post['skill_name'] ?? [], $post['skill_level'] ?? [], (array) ($post['skill_develop'] ?? []));
        $pref = [
            'desired_role' => self::clean($post['desired_role'] ?? '', 255),
            'desired_department' => self::pickCode($post['desired_department'] ?? '', $options['dept']),
            'learning_goals' => self::clean($post['learning_goals'] ?? '', 1000),
        ];
        $sources = self::getSkillSources($idUser);

        $db = \FormaLms\db\DbConn::getInstance();
        $db->start_transaction();
        try {
            if (!sql_query("DELETE FROM core_user_skill WHERE user_idst = $idUser")) {
                throw new \RuntimeException('skill delete failed');
            }
            foreach ($skills as $s) {
                $source = $sources[strtolower($s['name'])] ?? 'manual';
                if (!sql_query("INSERT INTO core_user_skill (user_idst, skill_name, skill_level, want_to_develop, source) VALUES ($idUser, '"
                    . self::esc($s['name']) . "', '" . self::esc($s['level']) . "', " . (int) $s['develop'] . ", '" . self::esc($source) . "')")) {
                    throw new \RuntimeException('skill write failed');
                }
            }
            self::savePref($idUser, $pref, true);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            \Log::add('Skills update failed: ' . $e->getMessage());
            self::audit('Skills update failed', 'skills.update_failed', $idUser, AuditLog::RESULT_FAILED);

            return false;
        }

        self::audit('Skills and career preferences updated by the learner', 'skills.updated', $idUser, AuditLog::RESULT_SUCCESS, [
            'Skills' => count($skills),
            'Marked to develop' => count(array_filter($skills, function ($s) {
                return $s['develop'] === 1;
            })),
        ]);

        return true;
    }

    /** @return array lower-case skill name => 'cv' | 'manual' */
    private static function getSkillSources(int $idUser): array
    {
        $out = [];
        $res = sql_query("SELECT skill_name, source FROM core_user_skill WHERE user_idst = $idUser");
        while ($res && ($r = sql_fetch_assoc($res))) {
            $out[strtolower($r['skill_name'])] = $r['source'];
        }

        return $out;
    }

    private static function savePref(int $idUser, array $p, bool $allowClear = false): void
    {
        if ($p['desired_role'] === '' && $p['desired_department'] === '' && $p['learning_goals'] === '') {
            // the CV flow leaves existing preferences alone; the edit page lets the learner clear them
            if ($allowClear) {
                sql_query('DELETE FROM core_user_career_pref WHERE user_idst = ' . $idUser);
            }

            return;
        }
        $exists = sql_query('SELECT 1 FROM core_user_career_pref WHERE user_idst = ' . $idUser);
        if ($exists && sql_num_rows($exists) > 0) {
            $ok = sql_query("UPDATE core_user_career_pref SET desired_role = '" . self::esc($p['desired_role']) . "', desired_department = '" . self::esc($p['desired_department']) . "', learning_goals = '" . self::esc($p['learning_goals']) . "' WHERE user_idst = $idUser");
        } else {
            $ok = sql_query("INSERT INTO core_user_career_pref (user_idst, desired_role, desired_department, learning_goals) VALUES ($idUser, '" . self::esc($p['desired_role']) . "', '" . self::esc($p['desired_department']) . "', '" . self::esc($p['learning_goals']) . "')");
        }
        if (!$ok) {
            throw new \RuntimeException('career preference write failed');
        }
    }

    // ---- reading back for the profile page -----------------------------------------------------

    public static function getSkills(int $idUser): array
    {
        $rows = [];
        $res = sql_query("SELECT skill_name, skill_level, want_to_develop FROM core_user_skill WHERE user_idst = $idUser ORDER BY skill_name");
        while ($res && ($r = sql_fetch_assoc($res))) {
            $rows[] = ['name' => $r['skill_name'], 'level' => $r['skill_level'], 'develop' => (int) $r['want_to_develop'] === 1];
        }

        return $rows;
    }

    public static function getPref(int $idUser): array
    {
        $res = sql_query("SELECT desired_role, desired_department, learning_goals FROM core_user_career_pref WHERE user_idst = $idUser");
        $r = $res ? sql_fetch_assoc($res) : false;

        return $r ?: ['desired_role' => '', 'desired_department' => '', 'learning_goals' => ''];
    }

    // ---- deleting ---------------------------------------------------------------------------

    /**
     * Deletes everything the CV import stored for the user: skills that came from the CV,
     * career preferences and the consent record. (The CV file itself is never stored.)
     */
    public static function deleteAll(int $idUser): bool
    {
        $ok = true;
        foreach ([
            "DELETE FROM core_user_skill WHERE user_idst = $idUser AND source = 'cv'",
            "DELETE FROM core_user_career_pref WHERE user_idst = $idUser",
            "DELETE FROM core_user_cv_consent WHERE user_idst = $idUser",
        ] as $query) {
            $ok = (bool) sql_query($query) && $ok;
        }
        self::audit('CV data deleted', 'cv.deleted', $idUser, $ok ? AuditLog::RESULT_SUCCESS : AuditLog::RESULT_FAILED);

        return $ok;
    }

    // ---- helpers ----------------------------------------------------------------------------

    private static function esc($value): string
    {
        return (string) sql_escape_string((string) $value);
    }

    private static function clean($value, int $max): string
    {
        $value = trim(strip_tags((string) $value));

        return mb_substr(preg_replace('/\s+/u', ' ', $value) ?? '', 0, $max);
    }

    private static function pickCode($code, array $options): string
    {
        foreach ($options as $o) {
            if ((string) $o['code'] === (string) $code) {
                return $o['code'];
            }
        }

        return '';
    }

    private static function pickCodes(array $codes, array $options): array
    {
        $out = [];
        foreach ($codes as $code) {
            $picked = self::pickCode($code, $options);
            if ($picked !== '') {
                $out[$picked] = $picked;
            }
        }

        return array_values($out);
    }

    private static function cleanSkills($names, $levels, array $develop): array
    {
        $out = [];
        foreach ((array) $names as $i => $name) {
            $name = self::clean($name, 150);
            if ($name === '' || isset($out[strtolower($name)]) || count($out) >= self::MAX_SKILLS) {
                continue;
            }
            $level = ((array) $levels)[$i] ?? 'intermediate';
            $out[strtolower($name)] = [
                'name' => $name,
                'level' => isset(self::LEVELS[$level]) ? $level : 'intermediate',
                'develop' => in_array((string) $i, array_map('strval', $develop), true) ? 1 : 0,
            ];
        }

        return array_values($out);
    }

    private static function audit(string $action, string $eventType, int $idUser, string $result, array $context = []): void
    {
        AuditLog::record($action, [
            'summary' => $action,
            'event_type' => $eventType,
            'category' => 'user',
            'result' => $result,
            'resource' => AuditLog::user($idUser, null, false),
            'context' => $context,
        ]);
    }
}
