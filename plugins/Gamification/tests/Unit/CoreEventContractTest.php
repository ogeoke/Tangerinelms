<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The Tangerine365 domain-event contract the LMS integration relies on, checked on
 * the core source (Phase 4B made Tangerine365 raise its own events consistently;
 * see Docs/gamification-plan.md, "Tangerine365 core event changes"). These are
 * plain Tangerine365 events - nothing here may name Gamification.
 *
 *  - every INSERT of a course-user row raises lms.course_user.created, with
 *    the payload subscribeUserToCourse() uses;
 *  - lms.course_user.approved is raised after the approval is saved
 *    (waiting list, e-commerce activation);
 *  - core.user.logged_in is raised once per complete sign-in: password /
 *    social login (with "authenticated"), verified OTP, new SSO session -
 *    never for a failed OTP, a pending second factor or an existing session;
 *  - certificates, competencies and course completion keep their emitters.
 */
final class CoreEventContractTest extends TestCase
{
    /** A core file without its line comments (commented-out code is not code). */
    private static function core(string $relative): string
    {
        return (string)preg_replace('#^[ \t]*//.*$#m', '', (string)file_get_contents(dirname(__DIR__, 4) . '/' . $relative));
    }

    /** The body of a function / method, from its signature to the next declaration at the same or lower indentation. */
    private static function body(string $code, string $name): string
    {
        $this_ = preg_match('/^([ \t]*)(?:(?:public|private|protected|static|final)\s+)*function\s+&?' . preg_quote($name, '/') . '\s*\(/m', $code, $m, PREG_OFFSET_CAPTURE);
        self::assertSame(1, $this_, "function $name exists");
        $start = $m[0][1];
        $indent = strlen($m[1][0]);
        if (preg_match('/^[ \t]{0,' . $indent . '}(?:(?:public|private|protected|static|final)\s+)*function\s/m', $code, $n, PREG_OFFSET_CAPTURE, $start + strlen($m[0][0]))) {
            return substr($code, $start, $n[0][1] - $start);
        }
        return substr($code, $start);
    }

    /** For every match of $insert in $code, $after must follow within $lines lines. */
    private function assertFollowedBy(string $code, string $insert, string $after, int $lines, string $where): void
    {
        preg_match_all($insert, $code, $m, PREG_OFFSET_CAPTURE);
        $this->assertNotEmpty($m[0], "$where: the INSERT exists");
        foreach ($m[0] as [, $offset]) {
            $window = implode("\n", array_slice(explode("\n", substr($code, $offset)), 0, $lines));
            $this->assertStringContainsString($after, $window, "$where: INSERT at offset $offset is followed by $after");
        }
    }

    public function testEveryCourseUserInsertRaisesTheCreatedEvent(): void
    {
        $subscribe = self::core('appLms/lib/lib.subscribe.php');
        $created = self::body($subscribe, 'subscribeUserToCourse');
        $this->assertStringContainsString("Events::trigger('lms.course_user.created'", $created, 'the canonical emitter');
        foreach (['multipleUserSubscribe', 'subscribeUsers', 'subscribeEditionUsers', 'subscribeUserWithConnection', 'subscribeToCourse'] as $method) {
            $this->assertFollowedBy(self::body($subscribe, $method), "/INSERT INTO ' \\. \\\$GLOBALS\\['prefix_lms'\\] \\. \"_courseuser/", 'CourseSubscribe_Manager::triggerCourseUserCreated(', 12, "CourseSubscribe_Management::$method");
        }
        $catalogue = self::body(self::core('appLms/modules/coursecatalogue/coursecatalogue.php'), 'subscribeToCourse');
        $this->assertFollowedBy($catalogue, '/INSERT INTO \' \\. \\$GLOBALS\\[\'prefix_lms\'\\] \\. "_courseuser/', 'CourseSubscribe_Manager::triggerCourseUserCreated(', 12, 'legacy catalogue module');
        $this->assertFollowedBy(self::body(self::core('appLms/admin/models/CourseAlms.php'), 'autoUserRegister'), '/INSERT INTO %lms_courseuser/', 'CourseSubscribe_Manager::triggerCourseUserCreated(', 6, 'course admin auto-registration');
    }

    public function testTheCreatedPayloadIsTheCanonicalOne(): void
    {
        $subscribe = self::core('appLms/lib/lib.subscribe.php');
        $keys = static function (string $body): array {
            preg_match("/Events::trigger\\('lms\\.course_user\\.created', \\[(.*?)\\]\\);/s", $body, $m);
            preg_match_all("/'(\\w+)' =>/", $m[1] ?? '', $k);
            return $k[1];
        };
        $canonical = $keys(self::body($subscribe, 'subscribeUserToCourse'));
        $this->assertSame(['id_user', 'id_course', 'level', 'waiting', 'date_begin_validity', 'date_expire_validity'], $canonical);
        $this->assertSame($canonical, $keys(self::body($subscribe, 'triggerCourseUserCreated')));
    }

    public function testApprovalIsAnnouncedAfterItIsSaved(): void
    {
        $approve = self::body(self::core('appLms/admin/controllers/SubscriptionAlmsController.php'), 'approveusers');
        $this->assertSame(1, substr_count($approve, "Events::trigger('lms.course_user.approved'"));
        $this->assertMatchesRegularExpression("/\\\$result = sql_query\\(\\\$text_query\\);\\s*if \\(\\\$result\\) \\{[^}]*Events::trigger\\('lms\\.course_user\\.approved'/s", $approve, 'inside if ($result), after the UPDATE');
        $save = self::body(self::core('appLms/admin/models/TransactionAlms.php'), 'saveTransaction');
        $this->assertSame(1, substr_count($save, "Events::trigger('lms.course_user.approved'"));
        $this->assertMatchesRegularExpression("/' waiting = 0'.*?if \\(sql_query\\(\\\$query\\)\\) \\{\\s*(\\/\\/[^\\n]*\\s*)?Events::trigger\\('lms\\.course_user\\.approved'/s", $save, 'after the activation UPDATE succeeded');
    }

    public function testOneSignInEventPerCompleteAuthentication(): void
    {
        $login = self::body(self::core('lib/lib.authenticationmanager.php'), 'login');
        $this->assertSame(1, substr_count($login, "Events::trigger('core.user.logged_in'"));
        $this->assertStringContainsString("'authenticated' => !\$user->required2FA()", $login);

        $controller = self::core('appCore/controllers/HomepageAdmController.php');
        $otp = self::body($controller, 'validateotp');
        $this->assertSame(2, substr_count($otp, "Events::trigger('core.user.logged_in'"), 'setup + validate, once each');
        $this->assertMatchesRegularExpression("/if \\(\\\$setupRes\\['success'\\]\\) \\{\\s*(\\/\\/[^\\n]*\\s*)?Events::trigger\\('core\\.user\\.logged_in', \\['user' => \\\$curUser, 'authenticated' => true/s", $otp);
        $this->assertMatchesRegularExpression("/if \\(\\\$otpres\\['success'\\]\\) \\{\\s*Tangerine2FA::deleteOtp\\([^;]*\\);\\s*(\\/\\/[^\\n]*\\s*)?Events::trigger\\('core\\.user\\.logged_in', \\['user' => \\\$curUser, 'authenticated' => true/s", $otp);
        $resend = substr($otp, (int)strpos($otp, "case 'resend':"), (int)strpos($otp, "case 'cancel':") - (int)strpos($otp, "case 'resend':"));
        $cancel = substr($otp, (int)strpos($otp, "case 'cancel':"), 700);
        $this->assertSame(1, preg_match("/\\} else \\{[^}]*INVALID_OTP/s", $otp, $failed), 'the failed-OTP branch');
        foreach (['resend' => $resend, 'cancel' => $cancel, 'failed OTP' => $failed[0]] as $branch => $code) {
            $this->assertStringNotContainsString('core.user.logged_in', $code, "no sign-in on $branch");
        }

        $sso = self::body($controller, 'sso');
        $this->assertSame(1, substr_count($sso, "Events::trigger('core.user.logged_in'"));
        $this->assertLessThan(strpos($sso, 'saveUser('), strpos($sso, '$alreadySignedIn = '), 'the existing session is read before saveUser');
        $this->assertMatchesRegularExpression("/if \\(!\\\$alreadySignedIn\\) \\{\\s*Events::trigger\\('core\\.user\\.logged_in'/", $sso);
    }

    public function testCertificateCompetencyAndCompletionEmittersStay(): void
    {
        $this->assertSame(2, substr_count(self::core('appLms/lib/lib.certificate.php'), "Events::trigger('lms.certificate_user.assigned'"), 'the two issue sites, once each');
        $competences = self::core('appCore/models/CompetencesAdm.php');
        $this->assertStringContainsString("Events::trigger('core.competence_user.assigned'", self::body($competences, 'assignCompetenceUsers'));
        $this->assertStringContainsString('$this->assignCompetenceUsers(', self::body($competences, 'assignCourseCompetencesToUser'), 'a new course competence goes through assignCompetenceUsers');
        $this->assertStringContainsString("Events::trigger('lms.course_user.updated'", self::body(self::core('appLms/lib/lib.stats.php'), 'saveTrackStatusChange'));
        $subscribe = self::core('appLms/lib/lib.subscribe.php');
        foreach (['updateUserStatusInCourse', 'saveTrackStatusChange'] as $method) {
            $this->assertStringContainsString("Events::trigger('lms.course_user.updated'", self::body($subscribe, $method), $method);
        }
        $track = self::core('appLms/class.module/track.object.php');
        $this->assertStringContainsString("Events::trigger('lms.lo_user.created'", self::body($track, 'createTrack'));
        $this->assertStringContainsString("Events::trigger('lms.lo_user.updated'", self::body($track, 'update'));
    }

    public function testCoreChangesNeverNameGamification(): void
    {
        foreach ([
            'appLms/lib/lib.subscribe.php', 'appLms/modules/coursecatalogue/coursecatalogue.php', 'appLms/admin/models/CourseAlms.php',
            'appLms/admin/controllers/SubscriptionAlmsController.php', 'appLms/admin/models/TransactionAlms.php',
            'appCore/controllers/HomepageAdmController.php', 'lib/lib.authenticationmanager.php',
        ] as $file) {
            $this->assertDoesNotMatchRegularExpression('/Gamification|RuleEngine|RewardEngine|NormalizedEvent|BadgeService/', self::core($file), $file);
        }
    }
}
