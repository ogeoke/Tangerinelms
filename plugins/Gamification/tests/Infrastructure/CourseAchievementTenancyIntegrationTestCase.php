<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Repositories\AchievementSourceRepository;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\AchievementEvaluator;

/**
 * Course-Achievement Tenancy: with Tangerine365 multitenancy's tenant_id column on
 * learning_course / learning_test / learning_certificate, the achievement
 * sources (course completions, LO completions, course tests, certificates)
 * count only the evaluating tenant's courses, tests and certificates - the
 * core getTenantQuery() predicate (= tenant on a Cloud tenant, IS NULL on the
 * main instance). Without the column nothing is filtered: that case is the
 * unchanged AchievementRuntimeIntegrationTestCase fixture.
 */
abstract class CourseAchievementTenancyIntegrationTestCase extends M7IntegrationTestCase
{
    private const UA = 1001;
    private const UE = 11;

    private static int $seq = 500;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!self::$connection) {
            return;
        }
        self::sql('ALTER TABLE learning_course ADD tenant_id INT NULL');
        self::sql('ALTER TABLE learning_test ADD tenant_id INT NULL');
        self::sql('CREATE TABLE learning_certificate (id_certificate INT NOT NULL PRIMARY KEY, name VARCHAR(255) NULL, tenant_id INT NULL)');
    }

    private static function id(): int
    {
        return self::$seq++;
    }

    private static function owner(?int $tenant): string
    {
        return $tenant === null ? 'NULL' : (string)$tenant;
    }

    private function source(?int $tenant, int $user, string $type, ?string $ref = null): ?int
    {
        return (new AchievementSourceRepository(self::db($tenant)))->count($user, ['type' => $type, 'scope_ref' => $ref, 'config' => []]);
    }

    /** A completed course of $tenant for $user, with one completed LO, one passed test and one course certificate. */
    private function completedCourse(?int $tenant, int $user): int
    {
        $course = self::id();
        self::sql("INSERT INTO learning_course (idCourse, name, tenant_id) VALUES ($course, 'C$course', " . self::owner($tenant) . ')');
        // Completion times as Tangerine365 persists them (historical completion protection reads them).
        self::sql("INSERT INTO learning_courseuser (idUser, idCourse, level, status, waiting, date_complete) VALUES ($user, $course, 3, 2, 0, '2026-02-01 09:00:00')");
        $org = self::id();
        self::sql("INSERT INTO learning_organization (idOrg, idCourse, objectType) VALUES ($org, $course, 'scormorg')");
        self::sql("INSERT INTO learning_commontrack (idReference, idUser, idTrack, objectType, status, first_complete) VALUES ($org, $user, " . self::id() . ", 'scormorg', 'completed', '2026-02-01 09:00:00')");
        $test = self::id();
        self::sql("INSERT INTO learning_test (idTest, point_type, point_required, tenant_id) VALUES ($test, 1, 50, " . self::owner($tenant) . ')');
        self::sql("INSERT INTO learning_testtrack (idTrack, idUser, idReference, idTest, number_of_attempt, score, bonus_score, score_status, date_end_attempt) VALUES (" . self::id() . ", $user, $org, $test, 1, 80, 0, 'passed', '2026-02-01 09:00:00')");
        $certificate = self::id();
        self::sql("INSERT INTO learning_certificate (id_certificate, name, tenant_id) VALUES ($certificate, 'Cert', " . self::owner($tenant) . ')');
        self::sql("INSERT INTO learning_certificate_assign (id_certificate, id_course, id_user, on_date) VALUES ($certificate, $course, $user, '2026-02-01 09:00:00')");
        self::sql("INSERT INTO learning_aggregated_cert_assign (idUser, idCertificate, idAssociation, on_date) VALUES ($user, $certificate, " . self::id() . ", '2026-02-01 09:00:00')");
        return $course;
    }

    /** [course, lo, course tests, certificates] as $tenant's achievement sources see $user. */
    private function counts(?int $tenant, int $user): array
    {
        return [
            $this->source($tenant, $user, 'course_completion'),
            $this->source($tenant, $user, 'lo_completion'),
            $this->source($tenant, $user, 'quiz_passed', 'course_tests'),
            $this->source($tenant, $user, 'certificate_earned'),
        ];
    }

    public function testOnlyTheTenantsOwnCoursesTestsAndCertificatesCount(): void
    {
        // One learner with completions in A's, B's and a main-instance (NULL) course.
        foreach ([self::A, self::B, null] as $owner) {
            $this->completedCourse($owner, self::UA);
        }
        $this->assertSame([1, 1, 1, 2], $this->counts(self::A, self::UA), 'A counts only its own course, LO, test and certificates (course + aggregated)');
        $this->assertSame([1, 1, 1, 2], $this->counts(self::B, self::UA), 'B likewise');
        $this->assertSame([1, 1, 1, 2], $this->counts(null, self::UA), 'the main instance counts only NULL-tenant rows, as getTenantQuery does');
        // A second course of A raises A only.
        $this->completedCourse(self::A, self::UA);
        $this->assertSame([2, 2, 2, 4], $this->counts(self::A, self::UA));
        $this->assertSame([1, 1, 1, 2], $this->counts(self::B, self::UA));
        // A foreign tenant's course never counts, even when the learner has nothing else.
        $this->completedCourse(self::B, self::UE);
        $this->assertSame([0, 0, 0, 0], $this->counts(null, self::UE), 'Enterprise never counts a Cloud tenant course');
        // Another learner's rows never count.
        $this->assertSame([0, 0, 0, 0], $this->counts(self::A, 1002));
    }

    public function testUnlockNeedsTheTenantsOwnCompletions(): void
    {
        $user = 1003;
        $create = static fn(?int $tenant, string $type): int => (new AchievementCatalogService(self::db($tenant)))->create([
            'name' => $type . ' ' . self::id(), 'description' => 'Goal.', 'icon' => 'trophy', 'type' => $type, 'target' => '2',
            'xp_reward' => '5', 'badge' => '', 'active' => '1',
        ], self::ADMIN);
        $courses = $create(self::A, 'course_completion');
        $certificates = $create(self::A, 'certificate_earned');
        $at = new \DateTimeImmutable('2026-02-03 10:00:00', new \DateTimeZone('UTC'));
        // Two courses of B and one of A: A's "2 courses" must not unlock (it did before Course-Achievement Tenancy).
        $this->completedCourse(self::B, $user);
        $this->completedCourse(self::B, $user);
        $this->completedCourse(self::A, $user);
        $this->assertSame([$certificates], (new AchievementEvaluator(self::db(self::A)))->evaluate($user, $at), 'one A course = 2 A certificates; B courses never count');
        $this->assertSame(1, (int)self::db(self::A)->scalar('SELECT current_progress FROM {user_achievements} WHERE {tenant} AND achievement_id = :a AND user_id = :u', ['a' => $courses, 'u' => $user]));
        $this->completedCourse(self::A, $user);
        $this->assertSame([$courses], (new AchievementEvaluator(self::db(self::A)))->evaluate($user, $at));
        $this->assertSame(0, $this->rows('user_achievements', 'tenant_id = :t', ['t' => self::B]), 'nothing written for B');
    }
}
