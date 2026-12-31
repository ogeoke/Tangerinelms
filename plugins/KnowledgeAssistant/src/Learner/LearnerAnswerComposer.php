<?php

namespace Plugin\KnowledgeAssistant\Learner;

/**
 * Turns a LearnerSnapshot into an answer, without any AI: the facts (which courses, which dates, which numbers) always
 * come from here. The AI, when it is switched on, only words the same facts more naturally (see dataBlock()).
 *
 * The text is plain: the chat window shows line breaks and no formatting, and the course links go with the answer as
 * "sources" (title, link, short label), not inside the text.
 */
final class LearnerAnswerComposer
{
    public const MAX_LISTED = 8;

    /**
     * @param array  $snapshot LearnerSnapshot::build()
     * @param string $topic    LearnerQuestionMatcher::* or null for a general question
     *
     * @return array text, sources (title, url, type, section), has_data (false when the learner has no courses at all)
     */
    public static function compose(array $snapshot, ?string $topic): array
    {
        $courses = $snapshot['courses'];
        $summary = $snapshot['summary'];
        if (!$courses && $topic !== LearnerQuestionMatcher::CERTIFICATES) {
            return ['text' => "You are not enrolled in any course yet. You can browse the catalogue to find courses and enrol.", 'sources' => [], 'has_data' => false];
        }

        switch ($topic) {
            case LearnerQuestionMatcher::OVERDUE:
                return self::overdue($snapshot);
            case LearnerQuestionMatcher::DUE:
                return self::due($snapshot);
            case LearnerQuestionMatcher::PROGRESS:
                return self::progress($snapshot);
            case LearnerQuestionMatcher::CERTIFICATES:
                return self::certificates($snapshot);
            case LearnerQuestionMatcher::NEXT:
                return self::next($snapshot);
            case LearnerQuestionMatcher::COMPLETED:
                return self::completed($snapshot);
            case LearnerQuestionMatcher::OPEN:
                return self::open($snapshot);
            case LearnerQuestionMatcher::SCORES:
                return self::scores($snapshot);
            default:
                return self::overview($snapshot);
        }
    }

    /**
     * The facts for the AI to word, one line per course. Contains the learner's own courses and nothing about who they are.
     */
    public static function dataBlock(array $snapshot): string
    {
        $lines = ['Today: ' . $snapshot['today']];
        $s = $snapshot['summary'];
        $lines[] = sprintf('Courses: %d overdue, %d due within %d days, %d in progress, %d not started, %d completed.', $s['overdue'], $s['due_soon'], LearnerSnapshot::DUE_SOON_DAYS, $s['in_progress'], $s['not_started'], $s['completed']);
        $n = 0;
        foreach ($snapshot['courses'] as $course) {
            if (++$n > 25) {
                $lines[] = '(more courses not listed)';
                break;
            }
            $lines[] = '- ' . $course['name'] . ' | ' . str_replace('_', ' ', $course['state'])
                . ($course['state'] === LearnerSnapshot::STATE_COMPLETED ? ' on ' . ($course['completed_on'] ?? 'unknown date') : '')
                . ($course['due'] !== null && $course['state'] !== LearnerSnapshot::STATE_COMPLETED ? ' | due ' . $course['due'] . ' (' . self::relative($course['days_left']) . ')' : '')
                . ($course['progress'] !== null && $course['state'] !== LearnerSnapshot::STATE_COMPLETED ? ' | ' . $course['progress'] . '% done' : '');
        }
        if ($snapshot['certificates']) {
            $lines[] = 'Certificates:';
            foreach (array_slice($snapshot['certificates'], 0, 15) as $certificate) {
                $lines[] = '- ' . $certificate['name'] . ($certificate['issued_on'] !== null ? ' | issued ' . $certificate['issued_on'] : '');
            }
        } else {
            $lines[] = 'Certificates: none.';
        }

        if (!empty($snapshot['tests'])) {
            $lines[] = 'Finished tests (results only):';
            foreach (array_slice($snapshot['tests'], 0, 10) as $test) {
                $lines[] = self::testLine($test);
            }
        }

        return implode("\n", $lines);
    }

    public static function systemPrompt(string $dataBlock): string
    {
        return "You are the learner's personal learning assistant inside the LMS. Answer using ONLY the LEARNER DATA below, which belongs to the person asking. "
            . 'Do not invent courses, dates, scores, progress or certificates, and do not guess what is not in the data. '
            . 'Refer to courses by their exact titles. Do not write links or URLs: the interface shows links separately. '
            . 'Put the most urgent things first, be brief, friendly and practical, and use short plain lines. '
            . 'Answer only about this person\'s learning and about using this platform; politely decline anything else. '
            . 'Never help with a test, quiz or exam question, never give or hint at an answer, and do not teach the answer to a question the learner quotes. '
            . "If the data does not answer the question, say so.\n\nLEARNER DATA:\n" . $dataBlock;
    }

    // ---- topics -----------------------------------------------------------------------------------------

    private static function overdue(array $snapshot): array
    {
        $rows = self::pick($snapshot, [LearnerSnapshot::STATE_OVERDUE]);
        if (!$rows) {
            $soon = $snapshot['summary']['due_soon'];

            return ['text' => 'None of your courses is overdue.' . ($soon > 0 ? ' ' . $soon . ' ' . ($soon === 1 ? 'is' : 'are') . ' due in the next ' . LearnerSnapshot::DUE_SOON_DAYS . ' days, just ask me "what is due soon?".' : ''),
                'sources' => [], 'has_data' => true];
        }
        $n = count($rows);

        return self::withList($n === 1 ? 'You have 1 overdue course:' : 'You have ' . $n . ' overdue courses:', $rows);
    }

    private static function due(array $snapshot): array
    {
        $rows = self::pick($snapshot, [LearnerSnapshot::STATE_OVERDUE, LearnerSnapshot::STATE_DUE_SOON]);
        if (!$rows) {
            $next = self::nextDeadline($snapshot);

            return ['text' => 'Nothing is overdue or due in the next ' . LearnerSnapshot::DUE_SOON_DAYS . ' days.'
                . ($next ? ' Your next deadline is ' . $next['name'] . ', ' . self::dateLabel($next['due']) . ' (' . self::relative($next['days_left']) . ').' : ''),
                'sources' => $next ? [self::source($next)] : [], 'has_data' => true];
        }
        $overdue = $snapshot['summary']['overdue'];
        $soon = $snapshot['summary']['due_soon'];
        $parts = [];
        if ($overdue > 0) {
            $parts[] = $overdue . ' overdue';
        }
        if ($soon > 0) {
            $parts[] = $soon . ' due in the next ' . LearnerSnapshot::DUE_SOON_DAYS . ' days';
        }

        return self::withList('You have ' . implode(' and ', $parts) . ':', $rows);
    }

    private static function progress(array $snapshot): array
    {
        $rows = self::pick($snapshot, [LearnerSnapshot::STATE_OVERDUE, LearnerSnapshot::STATE_DUE_SOON, LearnerSnapshot::STATE_IN_PROGRESS]);
        $s = $snapshot['summary'];
        if (!$rows) {
            return ['text' => 'You have no course in progress right now.' . ($s['completed'] > 0 ? ' You have completed ' . $s['completed'] . '.' : '')
                . ($s['not_started'] > 0 ? ' ' . $s['not_started'] . ' not started yet.' : ''), 'sources' => self::sources(self::pick($snapshot, [LearnerSnapshot::STATE_NOT_STARTED])), 'has_data' => true];
        }
        $started = array_values(array_filter($rows, static function (array $c): bool { return $c['progress'] !== null || $c['state'] === LearnerSnapshot::STATE_IN_PROGRESS; }));

        return self::withList('Here is where you are in the courses you have started:', $started ?: $rows,
            $s['completed'] > 0 ? 'You have completed ' . $s['completed'] . ' ' . ($s['completed'] === 1 ? 'course' : 'courses') . ' so far.' : '');
    }

    private static function overview(array $snapshot): array
    {
        $s = $snapshot['summary'];
        $bits = [];
        foreach ([LearnerSnapshot::STATE_OVERDUE => 'overdue', LearnerSnapshot::STATE_DUE_SOON => 'due soon', LearnerSnapshot::STATE_IN_PROGRESS => 'in progress', LearnerSnapshot::STATE_NOT_STARTED => 'not started', LearnerSnapshot::STATE_COMPLETED => 'completed'] as $state => $label) {
            if ($s[$state] > 0) {
                $bits[] = $s[$state] . ' ' . $label;
            }
        }
        $active = self::pick($snapshot, [LearnerSnapshot::STATE_OVERDUE, LearnerSnapshot::STATE_DUE_SOON, LearnerSnapshot::STATE_IN_PROGRESS, LearnerSnapshot::STATE_NOT_STARTED]);
        $head = 'You are enrolled in ' . $s['total'] . ' ' . ($s['total'] === 1 ? 'course' : 'courses') . ' (' . implode(', ', $bits) . ').';
        if (!$active) {
            return ['text' => $head . ' You have no open courses.', 'sources' => [], 'has_data' => true];
        }

        return self::withList($head . ' Open courses, most urgent first:', $active);
    }

    private static function certificates(array $snapshot): array
    {
        $certificates = $snapshot['certificates'];
        if (!$certificates) {
            $s = $snapshot['summary'];

            return ['text' => 'You have not earned any certificate yet.' . ($s['in_progress'] + $s['due_soon'] + $s['overdue'] > 0 ? ' Finish your open courses to get one, if the course gives a certificate.' : ''), 'sources' => [], 'has_data' => true];
        }
        $lines = [];
        $sources = [];
        foreach (array_slice($certificates, 0, self::MAX_LISTED) as $certificate) {
            $lines[] = '- ' . $certificate['name'] . ($certificate['issued_on'] !== null ? ' (issued ' . self::dateLabel($certificate['issued_on']) . ')' : '');
        }
        $sources[] = ['title' => 'My certificates', 'url' => $certificates[0]['url'], 'type' => 'certificate', 'section' => count($certificates) . ' ' . (count($certificates) === 1 ? 'certificate' : 'certificates')];
        $n = count($certificates);
        $more = $n > self::MAX_LISTED ? "\n...and " . ($n - self::MAX_LISTED) . ' more.' : '';

        return ['text' => ($n === 1 ? 'You have 1 certificate:' : 'You have ' . $n . ' certificates:') . "\n" . implode("\n", $lines) . $more, 'sources' => $sources, 'has_data' => true];
    }

    private static function next(array $snapshot): array
    {
        $open = self::pick($snapshot, [LearnerSnapshot::STATE_OVERDUE, LearnerSnapshot::STATE_DUE_SOON, LearnerSnapshot::STATE_IN_PROGRESS, LearnerSnapshot::STATE_NOT_STARTED]);
        if (!$open) {
            return ['text' => 'You have no open courses, so you are all caught up. You can browse the catalogue for something new.', 'sources' => [], 'has_data' => true];
        }
        $first = $open[0];
        $reason = $first['state'] === LearnerSnapshot::STATE_OVERDUE ? 'it is overdue' : ($first['state'] === LearnerSnapshot::STATE_DUE_SOON ? 'it is due soon' : ($first['state'] === LearnerSnapshot::STATE_IN_PROGRESS ? 'you have already started it' : 'it is next in your list'));
        $text = 'I would start with ' . $first['name'] . ' because ' . $reason . ': ' . self::describe($first) . '.';
        if (count($open) > 1) {
            $text .= ' After that, you have ' . (count($open) - 1) . ' more open ' . (count($open) === 2 ? 'course' : 'courses') . ':';
            $rest = array_slice($open, 1, 4);

            return ['text' => $text . "\n" . implode("\n", array_map(static function (array $c): string { return '- ' . $c['name'] . ' — ' . self::describe($c); }, $rest)), 'sources' => self::sources(array_merge([$first], $rest)), 'has_data' => true];
        }

        return ['text' => $text, 'sources' => [self::source($first)], 'has_data' => true];
    }

    private static function open(array $snapshot): array
    {
        $rows = self::pick($snapshot, [LearnerSnapshot::STATE_OVERDUE, LearnerSnapshot::STATE_DUE_SOON, LearnerSnapshot::STATE_IN_PROGRESS, LearnerSnapshot::STATE_NOT_STARTED]);
        if (!$rows) {
            return ['text' => 'You have completed all your courses.', 'sources' => [], 'has_data' => true];
        }
        $n = count($rows);

        return self::withList($n === 1 ? 'You have 1 course not yet completed:' : 'You have ' . $n . ' courses not yet completed:', $rows);
    }

    private static function scores(array $snapshot): array
    {
        $tests = $snapshot['tests'] ?? [];
        if (!$tests) {
            return ['text' => 'I cannot find a finished test result for you yet.', 'sources' => [], 'has_data' => true];
        }
        $lines = array_map([self::class, 'testLine'], array_slice($tests, 0, self::MAX_LISTED));

        return ['text' => "Your latest test results:\n" . implode("\n", $lines), 'sources' => [], 'has_data' => true];
    }

    private static function testLine(array $test): string
    {
        return '- ' . $test['title'] . ' (' . $test['course'] . '): ' . ($test['passed'] ? 'passed' : 'not passed') . ', score ' . $test['score'];
    }

    private static function completed(array $snapshot): array
    {
        $rows = self::pick($snapshot, [LearnerSnapshot::STATE_COMPLETED]);
        if (!$rows) {
            return ['text' => 'You have not completed any course yet.', 'sources' => [], 'has_data' => true];
        }
        $n = count($rows);

        return self::withList($n === 1 ? 'You have completed 1 course:' : 'You have completed ' . $n . ' courses:', $rows);
    }

    // ---- pieces -----------------------------------------------------------------------------------------

    private static function pick(array $snapshot, array $states): array
    {
        return array_values(array_filter($snapshot['courses'], static function (array $c) use ($states): bool { return in_array($c['state'], $states, true); }));
    }

    private static function nextDeadline(array $snapshot): ?array
    {
        $open = array_filter(self::pick($snapshot, [LearnerSnapshot::STATE_IN_PROGRESS, LearnerSnapshot::STATE_NOT_STARTED]), static function (array $c): bool { return $c['due'] !== null; });

        return $open ? array_values($open)[0] : null;
    }

    /**
     * @return array text (heading, one line per course, "and N more", a closing note), sources
     */
    private static function withList(string $heading, array $rows, string $note = ''): array
    {
        $shown = array_slice($rows, 0, self::MAX_LISTED);
        $lines = array_map(static function (array $c): string { return '- ' . $c['name'] . ' — ' . self::describe($c); }, $shown);
        $more = count($rows) > count($shown) ? "\n...and " . (count($rows) - count($shown)) . ' more.' : '';

        return ['text' => $heading . "\n" . implode("\n", $lines) . $more . ($note !== '' ? "\n" . $note : ''), 'sources' => self::sources($shown), 'has_data' => true];
    }

    /**
     * "was due 3 Oct 2026 (5 days overdue), 40% done"
     */
    public static function describe(array $c): string
    {
        $done = $c['progress'] !== null ? ', ' . $c['progress'] . '% done' : '';
        switch ($c['state']) {
            case LearnerSnapshot::STATE_OVERDUE:
                return 'was due ' . self::dateLabel($c['due']) . ' (' . self::relative($c['days_left']) . ')' . $done;
            case LearnerSnapshot::STATE_DUE_SOON:
                return 'due ' . self::dateLabel($c['due']) . ' (' . self::relative($c['days_left']) . ')' . $done;
            case LearnerSnapshot::STATE_IN_PROGRESS:
                return ($c['progress'] !== null ? $c['progress'] . '% done' : 'in progress') . ($c['due'] !== null ? ', due ' . self::dateLabel($c['due']) . ' (' . self::relative($c['days_left']) . ')' : '');
            case LearnerSnapshot::STATE_NOT_STARTED:
                return 'not started' . ($c['due'] !== null ? ', due ' . self::dateLabel($c['due']) . ' (' . self::relative($c['days_left']) . ')' : '');
            default:
                return 'completed' . ($c['completed_on'] !== null ? ' ' . self::dateLabel($c['completed_on']) : '');
        }
    }

    private static function sources(array $courses): array
    {
        return array_map([self::class, 'source'], array_slice($courses, 0, self::MAX_LISTED));
    }

    private static function source(array $c): array
    {
        return ['title' => $c['name'], 'url' => $c['url'], 'type' => 'course', 'section' => ucfirst(self::describe($c))];
    }

    public static function relative(?int $days): string
    {
        if ($days === null) {
            return 'no due date';
        }
        if ($days === 0) {
            return 'today';
        }
        if ($days === 1) {
            return 'tomorrow';
        }
        if ($days === -1) {
            return '1 day overdue';
        }

        return $days > 0 ? 'in ' . $days . ' days' : abs($days) . ' days overdue';
    }

    public static function dateLabel(?string $date): string
    {
        return $date === null ? '' : (new \DateTimeImmutable($date))->format('j M Y');
    }
}
