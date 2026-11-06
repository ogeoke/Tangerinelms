<?php

namespace Plugin\Gamification\Tests\Infrastructure;

use Plugin\Gamification\Infrastructure\SqlValue;
use Plugin\Gamification\Services\BadgeArtworkStorage;
use Plugin\Gamification\Services\BadgeCatalogService;

/**
 * Shared fixture for the M7 suites (achievement runtime, leaderboards): the
 * catalog fixture plus Tangerine365's LMS tables (completions, LO tracking, tests,
 * certificates) and core_user's name / active columns, as in Tangerine365.
 */
abstract class M7IntegrationTestCase extends CatalogIntegrationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (!self::$connection) {
            return;
        }
        $double = self::$connection->kind === 'mssql' ? 'FLOAT' : 'DOUBLE';
        foreach ([
            'ALTER TABLE core_user ADD firstname VARCHAR(255) NULL',
            'ALTER TABLE core_user ADD lastname VARCHAR(255) NULL',
            'ALTER TABLE core_user ADD userid VARCHAR(255) NULL',
            'ALTER TABLE core_user ADD email VARCHAR(255) NULL',
            'ALTER TABLE core_user ADD valid INT NOT NULL DEFAULT 1',
            'CREATE TABLE learning_course (idCourse INT NOT NULL PRIMARY KEY, name VARCHAR(255) NULL)',
            'CREATE TABLE learning_courseuser (idUser INT NOT NULL, idCourse INT NOT NULL, level INT NOT NULL, date_inscr DATETIME NULL, date_complete DATETIME NULL, status INT NOT NULL, waiting INT NOT NULL, PRIMARY KEY (idUser, idCourse))',
            'CREATE TABLE learning_organization (idOrg INT NOT NULL PRIMARY KEY, idCourse INT NOT NULL, objectType VARCHAR(20) NOT NULL)',
            'CREATE TABLE learning_commontrack (idReference INT NOT NULL, idUser INT NOT NULL, idTrack INT NOT NULL, objectType VARCHAR(20) NOT NULL, dateAttempt DATETIME NULL, status VARCHAR(20) NOT NULL, first_complete DATETIME NULL, last_complete DATETIME NULL, PRIMARY KEY (idTrack, objectType))',
            'CREATE TABLE learning_test (idTest INT NOT NULL PRIMARY KEY, point_type INT NOT NULL, point_required ' . $double . ' NULL)',
            'CREATE TABLE learning_testtrack (idTrack INT NOT NULL PRIMARY KEY, idUser INT NOT NULL, idReference INT NOT NULL, idTest INT NOT NULL, date_attempt DATETIME NULL, date_end_attempt DATETIME NULL, number_of_attempt INT NOT NULL, score ' . $double . ' NULL, bonus_score ' . $double . ' NOT NULL DEFAULT 0, score_status VARCHAR(20) NOT NULL)',
            'CREATE TABLE learning_certificate_assign (id_certificate INT NOT NULL, id_course INT NOT NULL, id_user INT NOT NULL, on_date DATETIME NULL)',
            'CREATE TABLE learning_aggregated_cert_assign (idUser INT NOT NULL, idCertificate INT NOT NULL, idAssociation INT NOT NULL, on_date DATETIME NULL)',
        ] as $sql) {
            self::$raw->exec($sql);
        }
    }

    protected static function sql(string $sql): void
    {
        self::$raw->exec($sql);
    }

    /** Sets a fixture learner's name (and e-mail / username, which must never be shown). */
    protected static function learnerName(int $user, string $first, string $last): void
    {
        $q = static fn(string $v): string => "'" . str_replace("'", "''", $v) . "'";
        self::sql('UPDATE core_user SET firstname = ' . $q($first) . ', lastname = ' . $q($last) . ', userid = ' . $q('/user' . $user) . ', email = ' . $q('user' . $user . '@example.test') . ' WHERE idst = ' . $user);
    }

    protected function badgeCatalog(?int $tenant): BadgeCatalogService
    {
        return new BadgeCatalogService(self::db($tenant), new BadgeArtworkStorage(sys_get_temp_dir(), $tenant, static fn() => true));
    }

    protected function newBadge(?int $tenant, string $name, string $category = 'Learning', int $max = 1, int $xp = 0): int
    {
        return $this->badgeCatalog($tenant)->create(['name' => $name, 'description' => 'Badge.', 'icon' => 'award', 'category' => $category, 'rarity' => 'Common', 'criteria' => 'manual', 'xp_reward' => (string)$xp, 'max_obtainable' => (string)$max, 'active' => '1'], null, self::ADMIN);
    }

    /** A gamification quiz row (only what the attempt rows need). */
    protected function quiz(?int $tenant, string $title = 'Quiz'): int
    {
        return self::db($tenant)->insert('quizzes', ['title' => SqlValue::string($title), 'status' => SqlValue::string('active')]);
    }

    /** A completed, server-scored quiz attempt row. */
    protected function attempt(?int $tenant, int $quiz, int $user, int $n, int $pct, bool $passed): void
    {
        $now = SqlValue::dateTime(new \DateTimeImmutable('now'));
        self::db($tenant)->insert('quiz_attempts', [
            'quiz_id' => SqlValue::int($quiz), 'user_id' => SqlValue::int($user), 'attempt_number' => SqlValue::int($n), 'status' => SqlValue::string('completed'),
            'started_at' => $now, 'submitted_at' => $now, 'question_count' => SqlValue::int(4), 'correct_count' => SqlValue::int(intdiv($pct * 4, 100)),
            'score_pct' => SqlValue::int($pct), 'passed' => SqlValue::bool($passed), 'is_perfect' => SqlValue::bool($pct === 100),
        ]);
    }

    protected function pollResponse(?int $tenant, int $user, string $question = 'Poll?'): void
    {
        $db = self::db($tenant);
        $poll = $db->insert('polls', ['question' => SqlValue::string($question . ' ' . bin2hex(random_bytes(3))), 'status' => SqlValue::string('active')]);
        $db->insert('poll_responses', ['poll_id' => SqlValue::int($poll), 'user_id' => SqlValue::int($user)]);
    }
}
