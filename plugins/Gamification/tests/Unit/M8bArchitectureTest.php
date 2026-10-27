<?php

namespace Plugin\Gamification\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * M8b invariants, checked on the source:
 *  - the admin Learners write path is controller -> LearnerActionHandler
 *    (RequestGuard::adminWrite: POST + manage + CSRF, forged fields refused,
 *    the actor from the session) -> LearnerAdministrationService -> the
 *    domain services; nothing on that path writes a table itself;
 *  - every operation is followed by an achievement evaluation;
 *  - revokes keep history (no DELETE; only an active row changes);
 *  - learner-facing Activity never reads admin internals (reason, actor);
 *  - the dialog sends one request at a time with a submission token.
 */
final class M8bArchitectureTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function code(string $relative): string
    {
        $out = '';
        foreach (token_get_all((string)file_get_contents(self::root() . '/' . $relative)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }
        return $out;
    }

    private static function method(string $code, string $name): string
    {
        $start = strpos($code, 'function ' . $name . '(');
        self::assertNotFalse($start, $name . ' exists');
        $ends = array_filter([strpos($code, "\n    public function ", $start + 10), strpos($code, "\n    private function ", $start + 10), strpos($code, "\n    protected function ", $start + 10), strlen($code)], static fn($p) => $p !== false);
        return substr($code, $start, min($ends) - $start);
    }

    public function testTheWritePathIsGuardedAndDelegated(): void
    {
        $learners = self::method(self::code('Features/appCore/controllers/GamificationAdmController.php'), 'learners');
        $this->assertMatchesRegularExpression('/if \(\$this->isPost\(\)\) \{.*new \\\\Plugin\\\\Gamification\\\\Admin\\\\LearnerActionHandler\(RequestGuard::current\(\), \$admin, \$service\)\)->handle\(\);.*\$this->json\(\$status, \$payload\);\s*\}/s', $learners, 'POST goes through the guarded handler and ends the request');
        $this->assertDoesNotMatchRegularExpression('/RewardEngine|BadgeService|AchievementService|->insert\(|->update\(|->execute\(/', $learners, 'the controller never writes');
        $handler = self::code('src/Admin/LearnerActionHandler.php');
        $this->assertStringContainsString('final class LearnerActionHandler extends CatalogActionHandler', $handler, 'adminWrite + forged-field refusal + op allow-list');
        $this->assertDoesNotMatchRegularExpression("/input->[a-zA-Z]+\('(actor|admin|tenant|tenant_id|created_by)'/", $handler, 'the actor and tenant never come from the request');
        $this->assertSame(['award_xp', 'deduct_xp', 'award_badge', 'revoke_badge', 'award_achievement', 'revoke_achievement'], \Plugin\Gamification\Admin\LearnerActionHandler::OPERATIONS, 'exactly the six approved UI actions (no reversal, no speculative operation)');
        foreach (\Plugin\Gamification\Admin\LearnerActionHandler::OPERATIONS as $op) {
            $this->assertStringContainsString("case '" . $op . "':", $handler, 'each operation is an explicit case');
        }
        $this->assertMatchesRegularExpression('/default:\s*(\/\/[^\n]*\s*)?throw new GuardException\(/', self::code('src/Admin/LearnerActionHandler.php') . '', 'an unknown operation is refused, never routed to another one');
        $base = self::code('src/Admin/CatalogActionHandler.php');
        $this->assertStringContainsString('$input = $this->guard->adminWrite();', $base);
        $this->assertStringContainsString("'tenant_id', 'tenant', 'created_by', 'updated_by', 'actor_id'", $base);
        $this->assertStringContainsString('$this->perform($op, $input, $this->guard->actorId())', $base);
        $guard = self::code('src/Infrastructure/RequestGuard.php');
        $this->assertMatchesRegularExpression("/function adminWrite\(\): GuardedInput\s*\{\s*\\\$this->requireMethod\('POST'\);\s*\\\$this->requireAuthenticated\(\);\s*\\\$this->requirePermission\(self::MANAGE\);\s*\\\$this->requireCsrf\(\);/", $guard);
    }

    public function testTheCommandServiceUsesTheDomainServicesOnly(): void
    {
        $svc = self::code('src/Services/LearnerAdministrationService.php');
        $this->assertDoesNotMatchRegularExpression('/->(insert|update|execute|transaction|select|selectOne|scalar)\(|xp_total|\{xp_ledger\}|\{user_badges\}|\{user_achievements\}/', $svc, 'no table access');
        $calls = [
            'awardXp' => '$this->rewards->award(RewardRequest::manualAward(', 'deductXp' => '$this->rewards->deduct(RewardRequest::manualDeduction(',
            'awardBadge' => '$this->badges->grantManual(', 'revokeBadge' => '$this->badges->revokeManual(',
            'awardAchievement' => '$this->achievements->unlockManual(', 'revokeAchievement' => '$this->achievements->revokeManual(',
        ];
        foreach ($calls as $method => $call) {
            $body = self::method($svc, $method);
            $this->assertStringContainsString('$learner = $this->learner($userId);', $body, $method . ' resolves the target in the trusted tenant first');
            $this->assertStringContainsString($call, $body, $method);
            $this->assertStringContainsString('$this->evaluate($userId);', $body, $method . ' re-evaluates achievements after the change');
        }
        $this->assertStringContainsString('(new AchievementEvaluator($this->db, $this->rewards))->evaluate($userId,', self::method($svc, 'evaluate'));
        $this->assertStringContainsString('(new LearnerDirectoryRepository($this->db))->find($userId)', self::method($svc, 'learner'));
        $this->assertStringContainsString('if ($amount < 1 || $amount > self::MAX_AMOUNT)', self::method($svc, 'amount'));
    }

    public function testRevokesKeepHistory(): void
    {
        foreach (['src/Repositories/UserBadgeRepository.php' => 'revoke', 'src/Repositories/AchievementRepository.php' => 'revokeUnlock'] as $file => $method) {
            $body = self::method(self::code($file), $method);
            $this->assertStringContainsString("->update('", $body, $file);
            $this->assertStringContainsString('revoked_at IS NULL', $body, 'only an active row changes');
            $this->assertStringNotContainsString('DELETE', strtoupper($body));
        }
        foreach (['src/Services/BadgeService.php' => 'revokeManual', 'src/Services/AchievementService.php' => 'revokeManual'] as $file => $method) {
            $body = self::method(self::code($file), $method);
            $this->assertMatchesRegularExpression('/->lock\(\$(badgeId|achievementId)\)/', $body, 'serialised on the catalog row');
            $this->assertMatchesRegularExpression("/audit->record\('(badge|achievement)\.revoked'/", $body, 'audited');
            $this->assertDoesNotMatchRegularExpression('/rewards->|reverse\(/', $body, 'a revoke never takes rewards back');
        }
        $this->assertContains('xp_ledger', \Plugin\Gamification\Infrastructure\Db::IMMUTABLE_TABLES, 'the ledger stays append-only');
    }

    public function testLearnerActivityNeverReadsAdminInternals(): void
    {
        $repo = self::code('src/Repositories/ActivityRepository.php');
        $this->assertDoesNotMatchRegularExpression('/l\.reason|created_by|awarded_by|revoked_by|revoke_reason|unlocked_by/', $repo);
    }

    public function testTheDialogSubmitsOnceWithASubmissionToken(): void
    {
        $js = (string)file_get_contents(self::root() . '/assets/js/gamification-admin.js');
        $start = strpos($js, 'function initLearnersAdmin()');
        $section = substr($js, $start, strpos($js, 'function pagerPages(', $start) - $start);
        $this->assertStringContainsString("if (!current || busy) return;", $section, 'one request at a time');
        $this->assertStringContainsString('confirmBtn.disabled = true;', $section);
        $this->assertStringContainsString('submission = newToken();', $section, 'one token per opened dialog');
        $this->assertStringContainsString("token: submission", $section);
        $this->assertStringContainsString('catalogPost(profileCard, fields)', $section, 'the server decides');
        $this->assertStringNotContainsString('demoSave(', $section, 'no fake success');
    }
}
