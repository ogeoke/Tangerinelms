<?php

/*
 * Attestation rules and storage.
 *
 * An attestation belongs to a course and has numbered versions of its wording. What a learner submitted is
 * copied into attestation_submission together with the exact wording; that table is only ever inserted into.
 * A learner's status is worked out from those rows each time, never stored.
 */

namespace Plugin\Attestation;

use Tangerine365\lib\Audit\AuditLog;
use Tangerine365\lib\Get;
use Tangerine365\lib\Session\SessionManager;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/lib/lib.course.php'; // _CUS_END

class Attestation
{
    public const TYPES = [
        'understanding' => 'Course understanding',
        'policy' => 'Policy acknowledgement',
        'compliance' => 'Compliance declaration',
        'terms' => 'Terms and conditions',
        'confidentiality' => 'Confidentiality agreement',
        'custom' => 'Custom attestation',
    ];
    public const PLACEMENTS = ['start' => 'Beginning of course', 'end' => 'End of course',
        'before_lo' => 'Before a learning object or assessment', 'after_lo' => 'After a learning object or assessment'];
    public const RESPONSES = ['checkbox' => 'Tick a checkbox, then accept', 'decision' => 'Accept or decline buttons'];

    /** state => [label, badge] */
    public const STATES = [
        'pending' => ['Pending', 'warning'],
        'accepted' => ['Accepted', 'success'],
        'declined' => ['Declined', 'danger'],
        'expired' => ['Expired', 'warning'],
        'renew' => ['Re-attestation required', 'warning'],
        'exempted' => ['Exempted', 'info'],
        'not_required' => ['Not required', 'muted'],
    ];
    private const SATISFIED = ['accepted', 'exempted', 'not_required'];

    /** Wording: a change to any of these is a new version once someone has answered the current one. */
    private const CONTENT = ['title', 'statement', 'response_type', 'accept_label', 'decline_label', 'require_full_name'];
    private const SETTINGS = ['type', 'placement', 'id_org', 'enabled', 'mandatory', 'block_progress', 'block_completion', 'block_certificate',
        'allow_resubmission', 'notify_decline', 'valid_from', 'valid_months', 'renew_on'];

    private const STUDENT = 3;

    // ---------------------------------------------------------------- database

    /** Every row first: the MSSQL driver cannot run another query while a result set is open. */
    public static function rows(string $sql): array
    {
        $rows = [];
        $res = sql_query($sql);
        while ($res && ($row = sql_fetch_assoc($res))) {
            $rows[] = $row;
        }

        return $rows;
    }

    private static function value($value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value)) {
            return (string) $value;
        }

        return (isMssql() ? 'N' : '') . "'" . sql_escape_string((string) $value) . "'";
    }

    private static function insert(string $table, array $row): bool
    {
        return (bool) sql_query("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_map([self::class, 'value'], $row)) . ')');
    }

    private static function update(int $id, array $row): bool
    {
        $set = [];
        foreach ($row as $column => $value) {
            $set[] = $column . ' = ' . self::value($value);
        }

        return (bool) sql_query('UPDATE attestation SET ' . implode(', ', $set) . " WHERE id = $id");
    }

    private static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** Names and titles are stored entity-encoded by the LMS; records keep the plain text. */
    public static function plain($value): string
    {
        return trim(html_entity_decode(strip_tags(stripslashes((string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    // ------------------------------------------------------------ attestations

    private const SELECT = 'SELECT a.*, v.title, v.statement, v.response_type, v.accept_label, v.decline_label, v.require_full_name, v.content_hash,
        o.title AS lo_title, o.path AS lo_path
        FROM attestation a JOIN attestation_version v ON v.id_attestation = a.id AND v.version = a.version
        LEFT JOIN %lms_organization o ON o.idOrg = a.id_org AND o.idCourse = a.id_course';

    /** The course's attestations with their current wording, beginning of course first. */
    public static function forCourse(int $idCourse, bool $applicableOnly = false): array
    {
        $rows = self::rows(self::SELECT . " WHERE a.id_course = $idCourse ORDER BY a.placement DESC, a.id");

        return $applicableOnly ? array_values(array_filter($rows, [self::class, 'applies'])) : $rows;
    }

    public static function find(int $id, int $idCourse): ?array
    {
        return self::rows(self::SELECT . " WHERE a.id = $id AND a.id_course = $idCourse")[0] ?? null;
    }

    /** Whether it belongs to one learning object rather than to the whole course. */
    public static function forObject(array $attestation): bool
    {
        return in_array($attestation['placement'], ['before_lo', 'after_lo'], true);
    }

    /** The course's learning objects in course order, id => title; folders are left out. */
    public static function objects(int $idCourse): array
    {
        $objects = [];
        foreach (self::rows("SELECT idOrg, title, objectType FROM %lms_organization WHERE idCourse = $idCourse AND objectType <> '' ORDER BY path") as $row) {
            $objects[(int) $row['idOrg']] = self::plain($row['title']) . ($row['objectType'] === 'test' ? ' (assessment)' : '');
        }

        return $objects;
    }

    /** "End of course", "After Final test" */
    public static function placementLabel(array $attestation): string
    {
        return self::forObject($attestation)
            ? ($attestation['placement'] === 'before_lo' ? 'Before ' : 'After ') . (self::plain($attestation['lo_title'] ?? '') ?: 'an object removed from the course')
            : (self::PLACEMENTS[$attestation['placement']] ?? '');
    }

    public static function applies(array $attestation, ?string $today = null): bool
    {
        $from = substr((string) $attestation['valid_from'], 0, 10);

        return (int) $attestation['enabled'] === 1 && ($from === '' || $from <= ($today ?? date('Y-m-d')));
    }

    /** Whether learners who completed the course before it was switched on are asked too: then no switch-on time is kept. */
    public static function asksCompleted(array $attestation): bool
    {
        return (string) $attestation['active_since'] === '';
    }

    public static function versionLabel($version): string
    {
        return (int) $version . '.0';
    }

    public static function contentHash(array $content): string
    {
        return hash('sha256', json_encode(array_map(static fn ($key) => (string) $content[$key], self::CONTENT), JSON_UNESCAPED_UNICODE));
    }

    /** The statement keeps text formatting only. */
    public static function cleanStatement(string $html): string
    {
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', 'p,br,strong,b,em,i,u,ul,ol,li,h2,h3,h4,blockquote,a[href|title]');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('Cache.DefinitionImpl', null);

        return trim((new \HTMLPurifier($config))->purify($html));
    }

    /**
     * @param array $objects the course's learning objects, see objects()
     *
     * @return string[] messages; empty when $data can be saved
     */
    public static function validate(array $data, array $objects = []): array
    {
        $errors = [];
        if ($data['title'] === '' || mb_strlen($data['title']) > 255) {
            $errors[] = 'Enter a title of up to 255 characters.';
        }
        if (trim(html_entity_decode(strip_tags($data['statement'])), " \t\n\r\0\x0B\u{a0}") === '') {
            $errors[] = 'Enter the statement learners will attest to.';
        }
        foreach (['accept_label' => 'acceptance', 'decline_label' => 'decline'] as $field => $name) {
            if ($data[$field] === '' || mb_strlen($data[$field]) > 100) {
                $errors[] = "Enter a label of up to 100 characters for the $name button.";
            }
        }
        if (!isset(self::TYPES[$data['type']]) || !isset(self::PLACEMENTS[$data['placement']]) || !isset(self::RESPONSES[$data['response_type']])) {
            $errors[] = 'Choose a type, a placement and a response type from the lists.';
        }
        if (self::forObject($data) && !isset($objects[$data['id_org']])) {
            $errors[] = 'Choose the learning object or assessment this attestation belongs to.';
        }
        foreach (['valid_from' => 'effective date', 'renew_on' => 'renewal date'] as $field => $name) {
            $date = $data[$field] === null ? false : \DateTime::createFromFormat('!Y-m-d', $data[$field]);
            if ($data[$field] !== null && (!$date || $date->format('Y-m-d') !== $data[$field])) {
                $errors[] = "The $name is not a valid date.";
            }
        }
        if ($data['valid_months'] < 0 || $data['valid_months'] > 120) {
            $errors[] = 'The validity must be between 0 and 120 months.';
        }

        return $errors;
    }

    /**
     * Creates or updates an attestation. $data holds SETTINGS and CONTENT, already validated. Changed wording overwrites
     * the current version only while nobody has answered it; after that it becomes a new version.
     *
     * @return int the attestation's id, 0 on failure
     */
    public static function save(int $idCourse, ?array $current, array $data, bool $reattest, int $idUser): int
    {
        $settings = array_intersect_key($data, array_flip(self::SETTINGS));
        if (!$settings['mandatory']) {
            $settings['block_progress'] = $settings['block_completion'] = $settings['block_certificate'] = 0;
        }
        if ($settings['placement'] === 'end') {
            $settings['block_progress'] = 0; // nothing is left to block at the end
        }
        if (!self::forObject($settings)) {
            $settings['id_org'] = null;
        }
        $content = array_intersect_key($data, array_flip(self::CONTENT));
        $content['content_hash'] = self::contentHash($content);
        $now = self::now();
        $settings['updated_at'] = $now;
        $asksCompleted = $current !== null && self::asksCompleted($current);
        if (!empty($data['ask_completed'])) {
            $settings['active_since'] = null;
        } elseif (!$current || $asksCompleted || ($settings['enabled'] && !(int) $current['enabled'])) {
            // learners who completed the course before this are not asked. Compared with date_complete, which is
            // written with the database's clock; PHP's may be in another time zone
            $settings['active_since'] = substr((string) self::rows('SELECT NOW() AS t')[0]['t'], 0, 19);
        }

        sql_start_transaction();
        if (!$current) {
            $ok = self::insert('attestation', ['id_course' => $idCourse] + $settings + ['created_by' => $idUser, 'created_at' => $now]);
            $id = $ok ? (int) (self::rows("SELECT MAX(id) AS id FROM attestation WHERE id_course = $idCourse AND created_by = $idUser")[0]['id'] ?? 0) : 0;
            $ok = $ok && $id > 0 && self::insert('attestation_version', ['id_attestation' => $id, 'version' => 1] + $content + ['created_by' => $idUser, 'created_at' => $now]);
            $version = 1;
        } else {
            $id = (int) $current['id'];
            $version = (int) $current['version'];
            $ok = true;
            if ($content['content_hash'] !== $current['content_hash']) {
                if (self::hasSubmissions($id, $version)) {
                    ++$version;
                    $settings['version'] = $version;
                    if ($reattest) {
                        $settings['min_version'] = $version;
                    }
                } else {
                    $ok = (bool) sql_query("DELETE FROM attestation_version WHERE id_attestation = $id AND version = $version");
                }
                $ok = $ok && self::insert('attestation_version', ['id_attestation' => $id, 'version' => $version] + $content + ['created_by' => $idUser, 'created_at' => $now]);
            }
            $ok = $ok && self::update($id, $settings);
        }
        if (!$ok) {
            sql_rollback();

            return 0;
        }
        sql_commit();

        $labels = ['version' => $version, 'ask_completed' => empty($data['ask_completed']) ? 0 : 1] + $settings + $content;
        $before = $current ? $current + ['ask_completed' => (int) $asksCompleted] : [];
        unset($labels['updated_at'], $labels['content_hash'], $labels['statement'], $labels['active_since']);
        self::audit($current ? 'Attestation Update' : 'Attestation Creation', $current ? 'attestation.updated' : 'attestation.created', $idCourse,
            ($current ? 'Attestation updated: ' : 'Attestation created: ') . $content['title'],
            ['context' => ['Version' => self::versionLabel($version)]] + ($current ? ['changes' => AuditLog::diff(array_intersect_key($before, $labels), $labels)] : []));

        // a relaxed or disabled attestation may have been the last thing holding some learners
        foreach (self::rows("SELECT id_user FROM attestation_hold WHERE id_course = $idCourse") as $hold) {
            self::release($idCourse, (int) $hold['id_user']);
        }

        return $id;
    }

    public static function hasSubmissions(int $id, ?int $version = null): bool
    {
        return (int) self::rows("SELECT COUNT(*) AS n FROM attestation_submission WHERE id_attestation = $id" . ($version !== null ? " AND version = $version" : ''))[0]['n'] > 0;
    }

    /** Only an attestation nobody has answered can be deleted; others are switched off. */
    public static function delete(array $attestation): bool
    {
        $id = (int) $attestation['id'];
        if (self::hasSubmissions($id) || self::rows("SELECT id FROM attestation_exemption WHERE id_attestation = $id")) {
            return false;
        }
        sql_query("DELETE FROM attestation_version WHERE id_attestation = $id");
        sql_query("DELETE FROM attestation WHERE id = $id");
        self::audit('Attestation Deletion', 'attestation.deleted', (int) $attestation['id_course'], 'Attestation deleted: ' . $attestation['title']);
        foreach (self::rows('SELECT id_user FROM attestation_hold WHERE id_course = ' . (int) $attestation['id_course']) as $hold) {
            self::release((int) $attestation['id_course'], (int) $hold['id_user']);
        }

        return true;
    }

    // ------------------------------------------------------------------ status

    /**
     * Status of one learner for one attestation. No database access.
     *
     * @param array      $enrolment  level, status, date_complete of the course enrolment
     * @param array|null $submission the learner's latest submission
     */
    public static function state(array $attestation, array $enrolment, ?array $submission, bool $exempted, ?int $now = null): string
    {
        $now = $now ?? time();
        if ($exempted) {
            return 'exempted';
        }
        if (!$submission) {
            if (self::asksCompleted($attestation)) {
                return 'pending';
            }
            $since = max((string) $attestation['active_since'], substr((string) $attestation['valid_from'], 0, 10));

            return (int) $enrolment['status'] === _CUS_END && !empty($enrolment['date_complete'])
                && strtotime((string) $enrolment['date_complete']) < strtotime($since) ? 'not_required' : 'pending';
        }
        if ($submission['decision'] !== 'accepted') {
            return 'declined';
        }
        if ((int) $submission['version'] < (int) $attestation['min_version']) {
            return 'renew';
        }
        $until = self::validUntil($attestation, (string) $submission['submitted_at']);

        return $until !== null && $until <= $now ? 'expired' : 'accepted';
    }

    /** When an acceptance stops being valid; null when it does not expire. */
    public static function validUntil(array $attestation, string $acceptedAt): ?int
    {
        $accepted = new \DateTimeImmutable($acceptedAt);
        $ends = [];
        $months = (int) $attestation['valid_months'];
        if ($months > 0) {
            // the same day N months later, or the last day of that month (31 January + 1 month is not 3 March)
            $first = $accepted->modify('first day of this month')->modify("+$months months");
            $ends[] = $first->setDate((int) $first->format('Y'), (int) $first->format('n'), min((int) $accepted->format('j'), (int) $first->format('t')))->getTimestamp();
        }
        $renewOn = substr((string) $attestation['renew_on'], 0, 10);
        if ($renewOn !== '' && $accepted->format('Y-m-d') < $renewOn) {
            $ends[] = strtotime($renewOn);
        }

        return $ends ? min($ends) : null;
    }

    public static function enrolment(int $idCourse, int $idUser): ?array
    {
        return self::rows('SELECT level, status, waiting, date_complete FROM %lms_courseuser' . " WHERE idCourse = $idCourse AND idUser = $idUser")[0] ?? null;
    }

    /**
     * The attestations that apply to a learner, each with 'state', 'submission' and 'due' (time to ask for it on the
     * course's pages). One that belongs to a learning object the learner cannot open is left out. Empty for teachers, tutors, observers and people not enrolled.
     */
    public static function forLearner(int $idCourse, int $idUser): array
    {
        $attestations = self::forCourse($idCourse, true);
        $enrolment = $attestations ? self::enrolment($idCourse, $idUser) : null;
        if (!$enrolment || (int) $enrolment['level'] !== self::STUDENT) {
            return [];
        }
        $done = [];
        if ($objects = array_map('intval', array_column(array_filter($attestations, [self::class, 'forObject']), 'id_org'))) {
            require_once _lms_ . '/lib/lib.coursecompletion.php';
            $open = \CourseCompletion::getRequiredObjects($idCourse, $idUser);
            $attestations = array_values(array_filter($attestations, static fn ($a) => !self::forObject($a) || in_array((int) $a['id_org'], $open, true)));
            $done = array_map('intval', array_column(self::rows("SELECT DISTINCT idReference FROM %lms_commontrack WHERE idUser = $idUser AND idReference IN ("
                . implode(',', $objects) . ') AND status IN (' . \CourseCompletion::DONE_STATUSES . ')'), 'idReference'));
            if (!$attestations) {
                return [];
            }
        }
        $ids = implode(',', array_map(static fn ($a) => (int) $a['id'], $attestations));
        $latest = [];
        foreach (self::rows("SELECT * FROM attestation_submission WHERE id_user = $idUser AND id_attestation IN ($ids) ORDER BY id") as $row) {
            $latest[(int) $row['id_attestation']] = $row;
        }
        $exempted = array_map('intval', array_column(self::rows("SELECT id_attestation FROM attestation_exemption WHERE id_user = $idUser AND id_attestation IN ($ids) AND revoked_at IS NULL"), 'id_attestation'));

        $ended = null;
        foreach ($attestations as &$a) {
            $a['submission'] = $latest[(int) $a['id']] ?? null;
            $a['state'] = self::state($a, $enrolment, $a['submission'], in_array((int) $a['id'], $exempted, true));
            $a['satisfied'] = in_array($a['state'], self::SATISFIED, true);
            $a['course_status'] = (int) $enrolment['status'];
            if ($a['placement'] !== 'start' && !$a['satisfied'] && $ended === null) {
                $ended = (int) $enrolment['status'] === _CUS_END || self::hold($idCourse, $idUser) !== null || self::activitiesDone($idCourse, $idUser);
            }
            // one of a learning object is also asked for at the end, or a learner who skips the object would never be
            // told what holds their completion
            $a['lo_done'] = self::forObject($a) && in_array((int) $a['id_org'], $done, true);
            $a['due'] = $a['placement'] === 'start' || $a['lo_done'] || (bool) $ended;
        }

        return $attestations;
    }

    /** The first attestation the learner has still to answer, the ones that block the course first. */
    public static function nextDue(array $learnerAttestations): ?array
    {
        $open = array_filter($learnerAttestations, static fn ($a) => $a['due'] && !$a['satisfied']);
        $rank = static fn ($a) => [(int) self::blocksProgress($a), (int) $a['block_progress'], (int) $a['mandatory']];
        usort($open, static fn ($x, $y) => $rank($y) <=> $rank($x));

        return $open[0] ?? null;
    }

    /**
     * What to remind a learner of outside their courses: attestations left to answer in courses they finished, where
     * nothing else would bring them back. One they declined is not repeated.
     *
     * @return array[] attestations with 'course_name'
     */
    public static function toPrompt(int $idUser): array
    {
        $prompts = [];
        foreach (self::rows('SELECT DISTINCT a.id_course, c.name FROM attestation a JOIN %lms_courseuser cu ON cu.idCourse = a.id_course JOIN %lms_course c ON c.idCourse = a.id_course'
            . " WHERE a.enabled = 1 AND cu.idUser = $idUser AND cu.waiting = 0 AND cu.level = " . self::STUDENT) as $row) {
            foreach (self::forLearner((int) $row['id_course'], $idUser) as $a) {
                if ($a['due'] && !$a['satisfied'] && $a['state'] !== 'declined' && ($a['course_status'] === _CUS_END || $a['placement'] !== 'start')) {
                    $prompts[] = $a + ['course_name' => self::plain($row['name'])];
                }
            }
        }

        return $prompts;
    }

    /** Whether it keeps something closed for this learner. A learner who already completed the course may always come back. */
    public static function blocks(array $a): bool
    {
        return !empty($a['mandatory']) && !empty($a['block_progress']) && !$a['satisfied'] && $a['course_status'] !== _CUS_END;
    }

    /** Whether this learner must answer before opening the course. */
    public static function blocksProgress(array $a): bool
    {
        return $a['placement'] === 'start' && self::blocks($a);
    }

    /**
     * The attestation to show instead of a learning object: one that must be accepted before it, or one left open by
     * an object that comes earlier in the course. $optional: the first one of this object that does not block it.
     */
    public static function beforeObject(array $learnerAttestations, int $idOrg, bool $optional = false): ?array
    {
        $path = null;
        foreach ($learnerAttestations as $a) {
            if (!self::forObject($a) || $a['satisfied'] || self::blocks($a) === $optional) {
                continue;
            }
            if ($a['placement'] === 'before_lo') {
                if ((int) $a['id_org'] === $idOrg) {
                    return $a;
                }
            } elseif (!$optional && $a['lo_done']) {
                $path = $path ?? (string) (self::rows("SELECT path FROM %lms_organization WHERE idOrg = $idOrg")[0]['path'] ?? '');
                if (strcmp($path, (string) $a['lo_path']) > 0) {
                    return $a;
                }
            }
        }

        return null;
    }

    public static function blocksCompletion(int $idCourse, int $idUser): bool
    {
        foreach (self::forLearner($idCourse, $idUser) as $a) {
            if (!empty($a['mandatory']) && !empty($a['block_completion']) && !$a['satisfied']) {
                return true;
            }
        }

        return false;
    }

    /** A completed learner who once accepted keeps their right to the certificate when a renewal is due. */
    public static function blocksCertificate(int $idCourse, int $idUser): bool
    {
        foreach (self::forLearner($idCourse, $idUser) as $a) {
            $renewal = in_array($a['state'], ['renew', 'expired'], true) && $a['course_status'] === _CUS_END;
            if (!empty($a['mandatory']) && !empty($a['block_certificate']) && !$a['satisfied'] && !$renewal) {
                return true;
            }
        }

        return false;
    }

    // -------------------------------------------------------------- completion

    private static function activitiesDone(int $idCourse, int $idUser): bool
    {
        require_once _lms_ . '/lib/lib.coursecompletion.php';

        return \CourseCompletion::hasEndObject($idCourse)
            ? \CourseCompletion::hasCompletedEndObject($idCourse, $idUser) && !\CourseCompletion::hasPendingNewObjects($idCourse, $idUser)
            : \CourseCompletion::hasCompletedAllObjects($idCourse, $idUser);
    }

    private static function hold(int $idCourse, int $idUser): ?array
    {
        return self::rows("SELECT * FROM attestation_hold WHERE id_course = $idCourse AND id_user = $idUser")[0] ?? null;
    }

    /**
     * Called before a course is marked completed. When a mandatory attestation is still open the completion is
     * remembered instead, and carried out by release() once nothing holds it.
     */
    public static function holdCompletion(int $idCourse, int $idUser): bool
    {
        $enrolment = self::enrolment($idCourse, $idUser);
        // "already completed" also covers the second event the LMS fires after saving the status
        if (!$enrolment || (int) $enrolment['status'] === _CUS_END || !self::blocksCompletion($idCourse, $idUser)) {
            return false;
        }
        if (self::hold($idCourse, $idUser) === null) {
            self::insert('attestation_hold', ['id_course' => $idCourse, 'id_user' => $idUser,
                'by_activity' => (int) self::activitiesDone($idCourse, $idUser), 'held_at' => self::now()]);
        }

        return true;
    }

    /** Completes the course for a learner whose completion was held, when nothing holds it any more. */
    public static function release(int $idCourse, int $idUser): void
    {
        $hold = self::hold($idCourse, $idUser);
        if ($hold === null || self::blocksCompletion($idCourse, $idUser)) {
            return;
        }
        self::forgetHold($idCourse, $idUser);
        // the learner's progress may have been reset while the completion was waiting
        if (!(int) $hold['by_activity'] || self::activitiesDone($idCourse, $idUser)) {
            \CourseCompletion::completeCourse($idUser, $idCourse);
        }
    }

    public static function forgetHold(int $idCourse, int $idUser): void
    {
        require_once _lms_ . '/lib/lib.coursecompletion.php';
        sql_query("DELETE FROM attestation_hold WHERE id_course = $idCourse AND id_user = $idUser");
    }

    // ------------------------------------------------------------- submissions

    /** Every word of the learner's name must be in what they typed, in any order and any case. */
    public static function nameMatches(string $typed, string $fullName): bool
    {
        $words = static fn (string $s) => preg_split('/[\s,.]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
        $typedWords = $words($typed);

        return $typedWords && !array_diff($words($fullName), $typedWords);
    }

    public static function person(int $idUser): array
    {
        $extra = sql_column_exists('core_user', 'employee_id') ? ', employee_id, job_role' : '';
        $row = self::rows("SELECT userid, firstname, lastname, email$extra FROM %adm_user WHERE idst = $idUser")[0] ?? [];
        $username = ltrim(self::plain($row['userid'] ?? ''), '/');

        return [
            'username' => $username,
            'full_name' => self::plain(($row['firstname'] ?? '') . ' ' . ($row['lastname'] ?? '')) ?: $username,
            'email' => (string) ($row['email'] ?? ''),
            'employee_id' => self::plain($row['employee_id'] ?? ''),
            'job_role' => self::plain($row['job_role'] ?? ''),
        ];
    }

    public static function course(int $idCourse): array
    {
        $row = self::rows("SELECT code, name FROM %lms_course WHERE idCourse = $idCourse")[0] ?? [];

        return ['code' => self::plain($row['code'] ?? ''), 'name' => self::plain($row['name'] ?? '')];
    }

    /** Whether the learner may answer: it is open, or it is accepted and may be submitted again. */
    public static function canAnswer(array $a): bool
    {
        return ($a['due'] || $a['placement'] === 'before_lo') && (in_array($a['state'], ['pending', 'declined', 'expired', 'renew'], true)
            || ($a['state'] === 'accepted' && !empty($a['allow_resubmission'])));
    }

    /**
     * Records a learner's answer.
     *
     * @param string $hash content hash of the wording the learner had on screen
     *
     * @return string error message, '' when recorded
     */
    public static function submit(int $idCourse, int $idAttestation, int $idUser, string $decision, string $hash, bool $ticked, string $typedName): string
    {
        $a = null;
        foreach (self::forLearner($idCourse, $idUser) as $candidate) {
            $a = (int) $candidate['id'] === $idAttestation ? $candidate : $a;
        }
        if (!$a || !self::canAnswer($a) || !in_array($decision, ['accepted', 'declined'], true)) {
            return 'This attestation is not open for an answer.';
        }
        if (!hash_equals((string) $a['content_hash'], $hash)) {
            return 'The statement was changed while you were reading it. Please read the current one below.';
        }
        $person = self::person($idUser);
        if ($decision === 'accepted') {
            if ($a['response_type'] === 'checkbox' && !$ticked) {
                return 'Tick the box to confirm the statement before you accept it.';
            }
            if (!empty($a['require_full_name']) && !self::nameMatches($typedName, $person['full_name'])) {
                return 'Type your full name as it appears on your profile: ' . $person['full_name'] . '.';
            }
        }
        $course = self::course($idCourse);
        $saved = self::insert('attestation_submission', [
            'id_attestation' => $idAttestation,
            'version' => (int) $a['version'],
            'id_course' => $idCourse,
            'id_user' => $idUser,
            'decision' => $decision,
            'submitted_at' => self::now(),
            'typed_name' => $decision === 'accepted' && !empty($a['require_full_name']) ? mb_substr($typedName, 0, 255) : null,
            'ip_address' => Get::sett('Attestation_capture_ip', 'off') === 'on' ? \Tangerine365\lib\Auth\LoginDeviceNotifier::clientIp() : null,
            'username' => $person['username'],
            'full_name' => mb_substr($person['full_name'], 0, 255),
            'employee_id' => $person['employee_id'] ?: null,
            'job_role' => $person['job_role'] ?: null,
            'course_code' => $course['code'] ?: null,
            'course_name' => $course['name'],
            'type' => $a['type'],
            'placement' => $a['placement'],
            'title' => $a['title'],
            'statement' => $a['statement'],
            'response_label' => $decision === 'accepted' ? $a['accept_label'] : $a['decline_label'],
            'content_hash' => $a['content_hash'],
        ] + (self::forObject($a) ? ['id_org' => (int) $a['id_org'], 'lo_title' => mb_substr(self::plain($a['lo_title']), 0, 255)] : []));
        if (!$saved) {
            return 'Your answer could not be saved. Please try again.';
        }

        self::audit('Attestation Submission', 'attestation.' . $decision, $idCourse, "Attestation $decision: " . $a['title'],
            ['related' => [AuditLog::user($idUser)], 'related_label' => 'User', 'context' => ['Version' => self::versionLabel($a['version'])]]);
        if ($decision === 'accepted') {
            self::release($idCourse, $idUser);
        } elseif (!empty($a['notify_decline'])) {
            self::notifyDecline($a, $person, $course);
        }

        return '';
    }

    /** One email per course teacher, so they do not see each other's addresses. A mail failure never undoes the answer. */
    private static function notifyDecline(array $a, array $person, array $course): void
    {
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $body = '<p>' . $e($person['full_name']) . ' (' . $e($person['username']) . ') declined an attestation.</p>'
            . '<p><strong>Course:</strong> ' . $e($course['name']) . '<br><strong>Attestation:</strong> ' . $e($a['title'])
            . ' (version ' . self::versionLabel($a['version']) . ')<br><strong>Date:</strong> ' . $e(self::now()) . '</p>'
            . '<p>Open the course and go to Teacher Area &gt; Attestations to see the record.</p>';
        foreach (self::rows('SELECT DISTINCT u.email FROM %lms_courseuser cu JOIN %adm_user u ON u.idst = cu.idUser WHERE cu.idCourse = ' . (int) $a['id_course'] . ' AND cu.level >= 6') as $row) {
            self::email((string) $row['email'], 'Attestation declined: ' . $a['title'], $body);
        }
    }

    /** @return bool whether it was sent, or queued when the EmailQueue plugin is on */
    private static function email(string $to, string $subject, string $body): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        try {
            $sent = \Tangerine365\lib\Mailer\Tangerine365Mailer::getInstance()->SendMail([$to], $subject, $body);

            return $sent === true || (is_array($sent) && !empty($sent[$to]));
        } catch (\Throwable $error) {
            error_log('Attestation: email failed: ' . $error->getMessage());

            return false;
        }
    }

    /**
     * Emails the learners who completed the course and still have to answer; one who declined is left alone.
     * ponytail: sent within the request unless the EmailQueue plugin is on; a scheduled task if courses outgrow that.
     *
     * @return int[] [sent, not sent]
     */
    public static function emailCompleted(array $a): array
    {
        $count = [0, 0];
        if (!self::applies($a)) {
            return $count;
        }
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $idCourse = (int) $a['id_course'];
        $url = Get::site_url() . 'appLms/index.php?r=lms/attestation/show&id_course=' . $idCourse . '&id=' . (int) $a['id'];
        $course = self::course($idCourse)['name'];
        $contacts = array_column(self::rows('SELECT u.idst, u.email FROM %lms_courseuser cu JOIN %adm_user u ON u.idst = cu.idUser'
            . " WHERE cu.idCourse = $idCourse AND cu.waiting = 0 AND cu.status = " . _CUS_END . ' AND u.valid = 1'), 'email', 'idst');
        ignore_user_abort(true);
        foreach (self::learners($a) as $learner) {
            if (!isset($contacts[$learner['id_user']]) || !in_array($learner['state'], ['pending', 'renew', 'expired'], true)) {
                continue;
            }
            set_time_limit(60);
            $sent = self::email((string) $contacts[$learner['id_user']], 'Your attestation is needed: ' . $a['title'],
                '<p>Hello ' . $e($learner['name']) . ',</p><p>You completed <strong>' . $e($course) . '</strong>. Please read and respond to this attestation for the course: <strong>'
                . $e($a['title']) . '</strong>.</p><p><a href="' . $e($url) . '">Read and respond</a></p><p>Your course completion is not affected.</p>');
            ++$count[$sent ? 0 : 1];
        }
        self::audit('Attestation Email', 'attestation.emailed', $idCourse, 'Attestation emailed to learners who completed the course: ' . $a['title'],
            ['context' => ['Sent' => $count[0], 'Not sent' => $count[1]]]);

        return $count;
    }

    /** Submissions of one learner for one attestation, newest first. */
    public static function history(int $idAttestation, int $idUser): array
    {
        return self::rows("SELECT * FROM attestation_submission WHERE id_attestation = $idAttestation AND id_user = $idUser ORDER BY id DESC");
    }

    // -------------------------------------------------------------- exemptions

    public static function canExempt(): bool
    {
        return in_array(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId(), [ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN], true);
    }

    /** @return string error message, '' when granted */
    public static function exempt(array $attestation, int $idUser, string $reason, int $grantedBy): string
    {
        $id = (int) $attestation['id'];
        $idCourse = (int) $attestation['id_course'];
        $enrolment = self::enrolment($idCourse, $idUser);
        if (!$enrolment || (int) $enrolment['level'] !== self::STUDENT) {
            return 'This person is not a learner of the course.';
        }
        if ($idUser === $grantedBy) {
            return 'You cannot exempt yourself.';
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 1000) {
            return 'Give the reason for the exemption (5 to 1000 characters).';
        }
        if (self::rows("SELECT id FROM attestation_exemption WHERE id_attestation = $id AND id_user = $idUser AND revoked_at IS NULL")) {
            return 'This learner is already exempted.';
        }
        if (!self::insert('attestation_exemption', ['id_attestation' => $id, 'id_user' => $idUser, 'reason' => $reason, 'granted_by' => $grantedBy, 'granted_at' => self::now()])) {
            return 'The exemption could not be saved. Please try again.';
        }
        self::audit('Attestation Exemption', 'attestation.exempted', $idCourse, 'Learner exempted from attestation: ' . $attestation['title'],
            ['related' => [AuditLog::user($idUser)], 'related_label' => 'User', 'context' => ['Reason' => $reason]]);
        self::release($idCourse, $idUser);

        return '';
    }

    public static function revokeExemption(array $attestation, int $idUser, int $revokedBy): void
    {
        $id = (int) $attestation['id'];
        sql_query("UPDATE attestation_exemption SET revoked_by = $revokedBy, revoked_at = " . self::value(self::now()) . " WHERE id_attestation = $id AND id_user = $idUser AND revoked_at IS NULL");
        self::audit('Attestation Exemption Revocation', 'attestation.exemption_revoked', (int) $attestation['id_course'], 'Attestation exemption revoked: ' . $attestation['title'],
            ['related' => [AuditLog::user($idUser)], 'related_label' => 'User']);
    }

    // ------------------------------------------------------------- staff pages

    /** Every learner of the course with their status for one attestation. */
    public static function learners(array $attestation): array
    {
        $id = (int) $attestation['id'];
        $idCourse = (int) $attestation['id_course'];
        $latest = [];
        foreach (self::rows("SELECT id_user, decision, version, submitted_at FROM attestation_submission WHERE id_attestation = $id ORDER BY id") as $row) {
            $latest[(int) $row['id_user']] = $row;
        }
        $exemptions = array_column(self::rows("SELECT id_user, reason FROM attestation_exemption WHERE id_attestation = $id AND revoked_at IS NULL"), 'reason', 'id_user');
        $held = array_map('intval', array_column(self::rows("SELECT id_user FROM attestation_hold WHERE id_course = $idCourse"), 'id_user'));

        // an object hidden, removed or limited to some users or groups: the others have nothing to attest
        $mayOpen = null;
        if (self::forObject($attestation)) {
            require_once _lms_ . '/lib/lib.coursecompletion.php';
            $idOrg = (int) $attestation['id_org'];
            $mayOpen = static fn (int $idUser) => in_array($idOrg, \CourseCompletion::getRequiredObjects($idCourse, $idUser), true);
            if (!self::rows("SELECT idOrgAccess FROM %lms_organization_access WHERE idOrgAccess = $idOrg")) {
                $everyone = $mayOpen(0);
                $mayOpen = static fn () => $everyone;
            }
        }

        $learners = [];
        foreach (self::rows('SELECT u.idst, u.userid, u.firstname, u.lastname, cu.status, cu.date_complete FROM %lms_courseuser cu JOIN %adm_user u ON u.idst = cu.idUser'
            . " WHERE cu.idCourse = $idCourse AND cu.level = " . self::STUDENT . ' ORDER BY u.lastname, u.firstname, u.userid') as $row) {
            $idUser = (int) $row['idst'];
            $username = ltrim(self::plain($row['userid']), '/');
            $submission = $latest[$idUser] ?? null;
            $state = self::state($attestation, $row, $submission, isset($exemptions[$idUser]));
            if ($mayOpen && $state === 'pending' && !$mayOpen($idUser)) {
                $state = 'not_required';
            }
            $learners[] = [
                'id_user' => $idUser,
                'name' => self::plain($row['firstname'] . ' ' . $row['lastname']) ?: $username,
                'username' => $username,
                'state' => $state,
                'submission' => $submission,
                'reason' => $exemptions[$idUser] ?? '',
                'held' => in_array($idUser, $held, true),
            ];
        }

        return $learners;
    }

    // --------------------------------------------------------------- downloads

    /** The learners table as HTML: the source of the Excel, PDF and HTML downloads alike. */
    public static function learnersTable(array $attestation, array $learners): string
    {
        $h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $course = self::course((int) $attestation['id_course']);
        $totals = [];
        foreach (array_count_values(array_column($learners, 'state')) as $state => $number) {
            $totals[] = self::STATES[$state][0] . ': ' . $number;
        }
        $html = '<table><caption>' . $h($attestation['title'] . ' | ' . trim($course['code'] . ' ' . $course['name']) . ' | ' . self::placementLabel($attestation) . ' | Version ' . self::versionLabel($attestation['version'])
            . ' | Exported ' . self::now() . ' | ' . implode(', ', $totals)) . '</caption><thead><tr>';
        foreach (['Learner', 'Username', 'Status', 'Completion on hold', 'Last answer', 'Answered', 'Version answered', 'Exemption reason'] as $title) {
            $html .= "<th>$title</th>";
        }
        $html .= '</tr></thead><tbody>';
        foreach ($learners as $l) {
            $s = $l['submission'];
            $html .= '<tr>';
            foreach ([$l['name'], $l['username'], self::STATES[$l['state']][0], $l['held'] ? 'Yes' : 'No', $s ? ucfirst($s['decision']) : '',
                $s['submitted_at'] ?? '', $s ? 'v' . self::versionLabel($s['version']) : '', $l['reason']] as $value) {
                $html .= '<td>' . $h($value) . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }

    /** @return array label => value, of one submission as it was recorded */
    public static function recordDetails(array $s): array
    {
        return array_filter([
            'Learner' => $s['full_name'], 'Username' => $s['username'], 'Employee ID' => $s['employee_id'], 'Job role' => $s['job_role'],
            'Course' => trim($s['course_code'] . ' ' . $s['course_name']), 'Learning object' => $s['lo_title'] ?? '', 'Answered' => $s['submitted_at'], 'Button pressed' => $s['response_label'],
            'Name typed' => $s['typed_name'], 'IP address' => $s['ip_address'],
        ]);
    }

    /** One learner's answers as a PDF, newest first, with the wording they were shown. */
    public static function recordPdf(array $history): string
    {
        $h = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Tangerine365');
        $pdf->SetTitle('Attestation record');
        $pdf->setPrintHeader(false);
        $pdf->SetMargins(18, 18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetFont('dejavusans', '', 10);
        foreach ($history as $s) {
            $rows = '';
            foreach (['Decision' => ucfirst($s['decision'])] + self::recordDetails($s) as $label => $value) {
                $rows .= '<tr><td width="30%" style="color:#64748b">' . $label . '</td><td width="70%"><b>' . $h($value) . '</b></td></tr>';
            }
            $pdf->AddPage();
            $pdf->writeHTML('<h2>' . $h($s['title']) . '</h2><p style="color:#64748b">Attestation record, version ' . self::versionLabel($s['version']) . '</p>'
                . $s['statement'] . '<br><table border="0" cellpadding="4">' . $rows . '</table>');
        }

        return $pdf->Output('', 'S');
    }

    /**
     * Adds the Teacher Area item to a course that does not have it, once. A course whose role exists was set up
     * already: if the item is missing there, somebody removed it.
     */
    public static function ensureCourseMenu(int $idCourse): void
    {
        $acl = \Tangerine365\lib\Tangerine365::getAclManager();
        if ($acl->getRole(false, "/lms/course/private/$idCourse/attestation/view") !== false) {
            return;
        }
        require_once __DIR__ . '/../../Plugin.php';
        if (Plugin::moduleManager()->addModuleToCourseMenu($idCourse, 'Teacher Area')) {
            $user = \Tangerine365\lib\Tangerine365User::getCurrentUser();
            $user->loadUserSectionST('/lms/course/private/' . SessionManager::getInstance()->getSession()->get('levelCourse') . '/');
            $user->saveInSession();
        }
    }

    // -------------------------------------------------------------- page access

    /**
     * The learning objects a request opens, by item or by player parameter (the glossary calls it idParams).
     *
     * @return int[] id of the object => id of its course
     */
    public static function requestedObjects(string $modname): array
    {
        $items = [(int) ($_REQUEST['id_item'] ?? 0)];
        if ($modname === 'scorm') {
            $items[] = (int) ($_REQUEST['idReference'] ?? 0);
        } elseif ($modname === 'pdf') {
            $items[] = (int) ($_REQUEST['id_ref'] ?? 0);
        }
        foreach (['id_param', 'idParams'] as $name) {
            $idParam = (int) ($_REQUEST[$name] ?? 0);
            if ($idParam > 0) {
                $items[] = (int) (self::rows("SELECT param_value FROM %lms_lo_param WHERE idParam = $idParam AND param_name = 'idReference'")[0]['param_value'] ?? 0);
            }
        }
        $items = array_filter($items, static fn ($id) => $id > 0);

        return $items ? array_map('intval', array_column(self::rows('SELECT idOrg, idCourse FROM %lms_organization WHERE idOrg IN (' . implode(',', $items) . ')'), 'idCourse', 'idOrg')) : [];
    }

    /** Whether the request opens a page of a course: one of its menu items, its materials or a content player. */
    public static function isCoursePage(int $idCourse, string $route, string $modname): bool
    {
        $name = $route !== '' ? strtolower(explode('/', preg_replace('#^/?lms/#i', '', $route))[0]) : strtolower($modname);
        if ($name === '' || $name === 'attestation') {
            return false;
        }
        if (in_array($name, ['lo', 'organization', 'question'], true)) {
            return true;
        }
        foreach (self::rows("SELECT m.module_name, m.mvc_path FROM %lms_module m JOIN %lms_menucourse_under u ON u.idModule = m.idModule WHERE u.idCourse = $idCourse") as $row) {
            $controller = explode('/', preg_replace('#^/?lms/#i', '', (string) $row['mvc_path']))[0];
            if ($name === strtolower((string) $row['module_name']) || ($controller !== '' && $name === strtolower($controller))) {
                return true;
            }
        }

        // a SCORM object's type is scormorg, its player module scorm
        return in_array($name, array_map(static fn ($r) => str_replace('scormorg', 'scorm', strtolower((string) $r['t'])), self::rows('SELECT objectType AS t FROM %lms_lo_types')), true);
    }

    private static function audit(string $action, string $eventType, int $idCourse, string $summary, array $event = []): void
    {
        AuditLog::record($action, $event + ['summary' => $summary, 'event_type' => $eventType, 'category' => 'course', 'resource' => AuditLog::course($idCourse)]);
    }
}
