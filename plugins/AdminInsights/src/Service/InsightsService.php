<?php

namespace Plugin\AdminInsights\Service;

use Plugin\AdminInsights\Plan\CourseResolver;
use Plugin\AdminInsights\Plan\Planner;
use Plugin\AdminInsights\Report\Catalogue;
use Plugin\AdminInsights\Report\Reports;
use Plugin\AdminInsights\Report\ResultCsv;
use Plugin\AdminInsights\Scope\AdminScope;
use Plugin\AdminInsights\Scope\Scope;
use Plugin\AdminInsights\Support\Settings;
use Plugin\KnowledgeAssistant\Core\Ai\ProviderFactory;
use Plugin\KnowledgeAssistant\Core\Limit\RateLimiter;

/**
 * Answers an administrator's question about their learning data. The AI only chooses a ready-made report and its options (and sees
 * neither the data nor the course list); the report is then run inside the administrator's scope. What is audited is which report
 * ran, how and how many rows: never the question, the names or the results.
 */
final class InsightsService
{
    public const MAX_QUESTION = 300;
    public const CSV_ROWS = 5000;

    /** words that name the whole of the compliance report, not a course called so */
    private const GENERAL_WORDS = ['compliance', 'mandatory', 'required', 'all courses', 'all'];

    private $scope;
    private $reports;
    private $planner;
    private $providers;
    private $aiLimiter;
    private $runLimiter;
    private $today;

    /** @param callable|null $today fn(): string Y-m-d, for tests */
    public function __construct(?Scope $scope = null, ?Reports $reports = null, ?Planner $planner = null, ?ProviderFactory $providers = null, ?RateLimiter $aiLimiter = null, ?RateLimiter $runLimiter = null, ?callable $today = null)
    {
        $this->scope = $scope ?: new AdminScope();
        $this->reports = $reports ?: new Reports($this->scope);
        $this->planner = $planner ?: new Planner();
        $this->providers = $providers ?: new ProviderFactory('admininsights');
        $this->aiLimiter = $aiLimiter ?: new RateLimiter('admininsights');
        $this->runLimiter = $runLimiter ?: new RateLimiter('admininsights_run');
        $this->today = $today;
    }

    /** @return array[] the courses the administrator can see, for the course lists on the screen */
    public function courses(): array
    {
        return $this->scope->courseList();
    }

    /** Whether the question box can work: the AI has a key. The report list works without it. */
    public function aiReady(): bool
    {
        try {
            return $this->providers->create()->isConfigured();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return array one of:
     *               ['status' => 'result', 'result' => report, 'params' => options]
     *               ['status' => 'choose', 'report' => id, 'days' => int|null, 'period' => string|null, 'course_text' => string, 'matches' => [['id', 'name']]]
     *               ['status' => 'declined', 'message' => string]
     *
     * @throws \InvalidArgumentException for a question that is empty or too long
     * @throws \RuntimeException         when the AI cannot be used right now
     */
    public function ask(int $userId, string $question): array
    {
        $question = trim((string)preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $question));
        if ($question === '') {
            throw new \InvalidArgumentException('Type a question first.');
        }
        if (mb_strlen($question, 'UTF-8') > self::MAX_QUESTION) {
            throw new \InvalidArgumentException('Please keep the question under ' . self::MAX_QUESTION . ' characters.');
        }
        if (!$this->aiLimiter->consume($userId, Settings::int('hourly_limit', 30, 1, 1000), 3600)) {
            throw new \RuntimeException('Too many questions were asked. Please try again later, or pick a report below.');
        }

        $plan = $this->planner->plan($this->providers->create(), $question, $this->today());
        if ($plan['report'] === null) {
            $this->audit('Admin Insights Question Declined', 'A question could not be answered by any report', 'admin_insights.declined', ['Question length' => (string)mb_strlen($question, 'UTF-8')]);

            return ['status' => 'declined', 'message' => 'I cannot answer that yet. I can only answer questions that one of the reports below covers.'];
        }

        $input = ['days' => $plan['days'], 'period' => $plan['period']];
        if ($plan['course'] !== null && Catalogue::REPORTS[$plan['report']]['course']) {
            $found = CourseResolver::resolve($plan['course'], $this->scope->courseList());
            // "compliance" and the like mean every course with a due date, unless a course is really named so
            $general = in_array(strtolower(trim($plan['course'])), self::GENERAL_WORDS, true) && !$found['exact'];
            if ($general) {
                $found = ['status' => 'none'];
            }
            if ($found['status'] === 'one') {
                $input['course'] = $found['id'];
            } elseif ($found['status'] === 'many') {
                return ['status' => 'choose', 'report' => $plan['report'], 'days' => $plan['days'], 'period' => $plan['period'], 'course_text' => $plan['course'], 'matches' => $found['matches']];
            } elseif (!$general) {
                return ['status' => 'declined', 'message' => 'I could not find a course called "' . $plan['course'] . '" among the courses you can see.'];
            }
        }

        return $this->execute($userId, $plan['report'], $input, 'ai');
    }

    /**
     * Runs a report chosen from the list (no AI is used), or one the AI chose.
     *
     * @param array $input course (id), days, period
     *
     * @throws \InvalidArgumentException for a report that does not exist or a course that is not allowed
     */
    public function run(int $userId, string $report, array $input): array
    {
        return $this->execute($userId, $report, $input, 'menu');
    }

    /** @return array [file name, CSV text] */
    public function csv(int $userId, string $report, array $input): array
    {
        $params = Catalogue::params($report, $input, array_column($this->scope->courseList(), 'id'));
        $this->consumeRun($userId);
        $result = $this->reports->run($report, $params, $this->today(), self::CSV_ROWS);
        $this->audit('Admin Insights Report Downloaded', 'A report was downloaded', 'admin_insights.report_downloaded', $this->context($report, $params, $result, 'download'));

        return [ResultCsv::fileName($report, $this->today()), ResultCsv::render($result)];
    }

    private function execute(int $userId, string $report, array $input, string $source): array
    {
        $params = Catalogue::params($report, $input, array_column($this->scope->courseList(), 'id'));
        $this->consumeRun($userId);
        $result = $this->reports->run($report, $params, $this->today(), Settings::int('max_rows', 200, 10, 1000));
        $this->audit('Admin Insights Report Run', 'A report was run', 'admin_insights.report_run', $this->context($report, $params, $result, $source));

        return ['status' => 'result', 'result' => $result, 'params' => $params];
    }

    private function consumeRun(int $userId): void
    {
        if (!$this->runLimiter->consume($userId, 300, 3600)) {
            throw new \RuntimeException('Too many reports were run. Please try again later.');
        }
    }

    private function today(): string
    {
        return $this->today !== null ? (string)($this->today)() : date('Y-m-d');
    }

    private function context(string $report, array $params, array $result, string $source): array
    {
        $course = 'All';
        foreach ($this->scope->courseList() as $one) {
            if ((int)$one['id'] === (int)$params['course'] && $params['course'] > 0) {
                $course = (string)$one['name'];
            }
        }

        return ['Report' => $report, 'Source' => $source, 'Course' => $course, 'Days' => $params['days'] === null ? '' : (string)$params['days'], 'Period' => (string)$params['period'], 'Rows' => (string)$result['total']];
    }

    /** A question the AI or a limit refused or could not answer: the feature and the reason as a code, never the question or the provider's words. */
    public function auditFailure(\Throwable $e, string $feature): void
    {
        \Plugin\KnowledgeAssistant\Core\Audit\AiAudit::failed('Admin Insights Request Failed', 'admin_insights.request_failed', $feature, $e, [], ['admin_insights', null, 'Admin Insights', 'Admin Insights']);
    }

    private function audit(string $action, string $summary, string $eventType, array $context): void
    {
        if (!class_exists('Tangerine365\\lib\\Audit\\AuditLog')) {
            return;
        }
        \Tangerine365\lib\Audit\AuditLog::record($action, ['summary' => $summary, 'event_type' => $eventType, 'category' => 'report', 'context' => $context]);
    }
}
