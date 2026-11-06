<?php

namespace Plugin\Gamification\Repositories;

use Plugin\Gamification\Infrastructure\Db;

/**
 * READ-ONLY access to the Tangerine365 state an LMS event reports, so the event
 * adapters normalize what is persisted rather than what an event payload
 * claims: the learner's last sign-in, the course enrolment row, the LO
 * tracking row, the test attempt, the certificate assignment and the
 * competency assignment.
 *
 * Only SELECTs on the allow-listed LMS / core tables (Db::LMS_TABLES,
 * Db::CORE_TABLES); Db refuses any write to them. These tables carry no
 * tenant column, so the reads are by id; the learner's tenant is checked
 * by RuleEngine (LearnerRepository) against the event's TenantScope.
 *
 * Rows come back with lower snake case keys; dates as 'Y-m-d H:i:s'
 * strings (null for empty / zero dates).
 */
final class LmsSourceRepository
{
    private Db $db;

    public function __construct(Db $db)
    {
        $this->db = $db;
    }

    /** core_user.lastenter: written by Tangerine365 at sign-in, before core.user.logged_in. */
    public function lastSignIn(int $userId): ?string
    {
        $row = $this->one('SELECT u.lastenter AS last_enter FROM {core_user} u WHERE u.idst = :u', ['u' => $userId]);
        return $row === null ? null : self::date($row['last_enter']);
    }

    /**
     * The learner's enrolment in an existing course.
     *
     * @return array{level: int, waiting: bool, status: int, enrolled_at: ?string, completed_at: ?string}|null
     */
    public function enrollment(int $userId, int $courseId): ?array
    {
        $row = $this->one(
            'SELECT cu.level AS level, cu.waiting AS waiting, cu.status AS status, cu.date_inscr AS enrolled_at, cu.date_complete AS completed_at'
            . ' FROM {lms_courseuser} cu JOIN {lms_course} c ON c.idCourse = cu.idCourse'
            . ' WHERE cu.idUser = :u AND cu.idCourse = :c',
            ['u' => $userId, 'c' => $courseId]
        );
        if ($row === null) {
            return null;
        }
        return [
            'level' => (int)$row['level'],
            'waiting' => (int)$row['waiting'] !== 0,
            'status' => (int)$row['status'],
            'enrolled_at' => self::date($row['enrolled_at']),
            'completed_at' => self::date($row['completed_at']),
        ];
    }

    /**
     * A course learning-object tracking row (learning_commontrack) with its
     * organization entry.
     *
     * @return array{track_id: int, user_id: int, lo_id: int, course_id: int, status: string, object_type: string, completed_at: ?string, last_completed_at: ?string, attempted_at: ?string}|null
     */
    public function learningObjectTrack(int $trackId, string $objectType): ?array
    {
        $row = $this->one(
            'SELECT t.idTrack AS track_id, t.idUser AS user_id, t.idReference AS lo_id, o.idCourse AS course_id, t.status AS status,'
            . ' o.objectType AS object_type, t.first_complete AS completed_at, t.last_complete AS last_completed_at, t.dateAttempt AS attempted_at'
            . ' FROM {lms_commontrack} t JOIN {lms_organization} o ON o.idOrg = t.idReference'
            . ' WHERE t.idTrack = :t AND t.objectType = :o',
            ['t' => $trackId, 'o' => $objectType]
        );
        if ($row === null) {
            return null;
        }
        return [
            'track_id' => (int)$row['track_id'],
            'user_id' => (int)$row['user_id'],
            'lo_id' => (int)$row['lo_id'],
            'course_id' => (int)$row['course_id'],
            'status' => (string)$row['status'],
            'object_type' => (string)$row['object_type'],
            'completed_at' => self::date($row['completed_at']),
            'last_completed_at' => self::date($row['last_completed_at'] ?? null),
            'attempted_at' => self::date($row['attempted_at']),
        ];
    }

    private const ATTEMPT_COLUMNS = 'SELECT tt.idTrack AS track_id, tt.idTest AS test_id, tt.number_of_attempt AS attempt, tt.score AS score, tt.bonus_score AS bonus_score,'
        . ' tt.score_status AS score_status, tt.date_attempt AS started_at, tt.date_end_attempt AS ended_at, t.point_type AS point_type,'
        . ' t.point_required AS point_required, COALESCE(o.idCourse, 0) AS course_id'
        . ' FROM {lms_testtrack} tt JOIN {lms_test} t ON t.idTest = tt.idTest'
        . ' LEFT JOIN {lms_organization} o ON o.idOrg = tt.idReference';

    /**
     * The learner's most recently ended attempt of a test (learning_testtrack
     * keeps one row per learner and test placement; number_of_attempt counts
     * the ended attempts), with the test's pass requirement and the course
     * of the placement.
     *
     * @return array{track_id: int, test_id: int, attempt: int, score: ?float, bonus_score: float, score_status: string, started_at: ?string, ended_at: ?string, point_type: int, point_required: ?float, course_id: int}|null
     */
    public function latestTestAttempt(int $userId, int $testId): ?array
    {
        $rows = $this->db->selectAcrossTenants(
            self::ATTEMPT_COLUMNS . ' WHERE tt.idUser = :u AND tt.idTest = :t AND tt.date_end_attempt IS NOT NULL ORDER BY tt.date_end_attempt DESC, tt.idTrack DESC',
            ['u' => $userId, 't' => $testId],
            1
        );
        return $rows === [] ? null : self::attempt($rows[0]);
    }

    /**
     * A learner's test attempt by its tracking row (a corrected attempt:
     * Track_Test passes this id as the LO tracking id).
     *
     * @return array{track_id: int, test_id: int, attempt: int, score: ?float, bonus_score: float, score_status: string, started_at: ?string, ended_at: ?string, point_type: int, point_required: ?float, course_id: int}|null
     */
    public function testAttemptByTrack(int $trackId, int $userId): ?array
    {
        $row = $this->one(self::ATTEMPT_COLUMNS . ' WHERE tt.idTrack = :t AND tt.idUser = :u', ['t' => $trackId, 'u' => $userId]);
        return $row === null ? null : self::attempt($row);
    }

    private static function attempt(array $row): array
    {
        return [
            'track_id' => (int)$row['track_id'],
            'test_id' => (int)$row['test_id'],
            'attempt' => (int)$row['attempt'],
            'score' => $row['score'] === null ? null : (float)$row['score'],
            'bonus_score' => (float)($row['bonus_score'] ?? 0),
            'score_status' => (string)$row['score_status'],
            'started_at' => self::date($row['started_at']),
            'ended_at' => self::date($row['ended_at']),
            'point_type' => (int)$row['point_type'],
            'point_required' => $row['point_required'] === null ? null : (float)$row['point_required'],
            'course_id' => (int)$row['course_id'],
        ];
    }

    /**
     * A course certificate assignment (learning_certificate_assign). With
     * $issuedAt, the assignment issued at that time; else the latest.
     *
     * @return array{course_id: int, issued_at: ?string}|null
     */
    public function courseCertificate(int $userId, int $certificateId, ?int $courseId = null, ?string $issuedAt = null): ?array
    {
        $where = 'ca.id_user = :u AND ca.id_certificate = :c';
        $params = ['u' => $userId, 'c' => $certificateId];
        if ($courseId !== null) {
            $where .= ' AND ca.id_course = :course';
            $params['course'] = $courseId;
        }
        if ($issuedAt !== null) {
            $where .= ' AND ca.on_date = :at';
            $params['at'] = new \DateTimeImmutable($issuedAt);
        }
        $rows = $this->db->selectAcrossTenants(
            'SELECT ca.id_course AS course_id, ca.on_date AS issued_at FROM {lms_certificate_assign} ca WHERE ' . $where . ' ORDER BY ca.on_date DESC, ca.id_course DESC',
            $params,
            1
        );
        return $rows === [] ? null : ['course_id' => (int)$rows[0]['course_id'], 'issued_at' => self::date($rows[0]['issued_at'])];
    }

    /**
     * An aggregated (course path / association) certificate assignment
     * (learning_aggregated_cert_assign). With $issuedAt, the one issued at
     * that time; else the latest.
     *
     * @return array{association_id: int, issued_at: ?string}|null
     */
    public function aggregatedCertificate(int $userId, int $certificateId, ?string $issuedAt = null): ?array
    {
        $where = 'a.idUser = :u AND a.idCertificate = :c';
        $params = ['u' => $userId, 'c' => $certificateId];
        if ($issuedAt !== null) {
            $where .= ' AND a.on_date = :at';
            $params['at'] = new \DateTimeImmutable($issuedAt);
        }
        $rows = $this->db->selectAcrossTenants(
            'SELECT a.idAssociation AS association_id, a.on_date AS issued_at FROM {lms_aggregated_cert_assign} a WHERE ' . $where . ' ORDER BY a.on_date DESC, a.idAssociation DESC',
            $params,
            1
        );
        return $rows === [] ? null : ['association_id' => (int)$rows[0]['association_id'], 'issued_at' => self::date($rows[0]['issued_at'])];
    }

    /**
     * The learner's assignment of a competency (learning_competence_user).
     *
     * @return array{score: float, assigned_at: ?string}|null
     */
    public function competency(int $userId, int $competencyId): ?array
    {
        $row = $this->one(
            'SELECT cu.score_got AS score, cu.last_assign_date AS assigned_at FROM {lms_competence_user} cu WHERE cu.id_user = :u AND cu.id_competence = :c',
            ['u' => $userId, 'c' => $competencyId]
        );
        return $row === null ? null : ['score' => (float)$row['score'], 'assigned_at' => self::date($row['assigned_at'])];
    }

    /**
     * Courses an admin can pick in a condition (Challenge Builder), by name:
     * this tenant's courses where learning_course has Tangerine365's tenant_id
     * column (the same predicate as core getTenantQuery: = tenant, or IS NULL
     * on the main instance), every course otherwise.
     *
     * @return list<array{id: int, name: string}>
     */
    public function courses(int $limit = 1000): array
    {
        $sql = 'SELECT c.idCourse AS id, c.name AS name FROM {lms_course} c WHERE c.idCourse > 0';
        $rows = $this->db->columnExists('lms_course', 'tenant_id')
            ? $this->db->selectAcrossTenants($sql . ' AND ' . $this->db->scope()->predicate('c') . ' ORDER BY c.name, c.idCourse', [], $limit)
            : $this->db->selectAcrossTenants($sql . ' ORDER BY c.name, c.idCourse', [], $limit);
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $rows);
    }

    private function one(string $sql, array $params): ?array
    {
        $rows = $this->db->selectAcrossTenants($sql, $params);
        return $rows[0] ?? null;
    }

    /** 'Y-m-d H:i:s' (SQL Server's fraction dropped), or null for empty / MySQL zero dates. */
    private static function date($value): ?string
    {
        $value = $value === null ? '' : substr(trim((string)$value), 0, 19);
        if ($value === '' || strncmp($value, '0000-00-00', 10) === 0 || !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', $value)) {
            return null;
        }
        return strlen($value) === 10 ? $value . ' 00:00:00' : $value;
    }
}
