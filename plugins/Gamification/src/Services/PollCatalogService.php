<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Catalog\CatalogException;
use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Polls\PollState;
use Plugin\Gamification\Polls\PollTypes;
use Plugin\Gamification\Repositories\AuditLogRepository;
use Plugin\Gamification\Repositories\PollRepository;
use Plugin\Gamification\Rewards\RewardRequest;

/**
 * Admin side of polls (Phase 5B): validation and persistence of the Poll
 * Builder, Close and Delete. Tenant-scoped through Db (the tenant never
 * comes from the form); every change is audited. Nothing here records a
 * response or pays a reward.
 *
 * Edit policy: once a poll has a response, what learners answered and what
 * they were promised is locked - type, question, options (text and order),
 * maximum selections, rating labels, start date, XP reward and anonymity -
 * so a vote can never come to mean something else. Description, "show
 * results" and the end date stay editable (the end date not into the past).
 *
 * Delete: a poll without responses is removed with its options. A poll with
 * responses is archived instead: hidden from the admin list and learners,
 * its responses, events and rewards kept for audit.
 */
final class PollCatalogService
{
    /** Builder fields that cannot change once the poll has a response. */
    public const LOCKED_AFTER_RESPONSES = ['type', 'question', 'options', 'max_selections', 'low_label', 'high_label', 'start_date', 'xp', 'anonymous'];

    private Db $db;
    private PollRepository $polls;
    private AuditLogRepository $audit;
    /** @var callable(): \DateTimeImmutable */
    private $clock;
    private \DateTimeZone $timezone;

    public function __construct(Db $db, ?callable $clock = null, ?\DateTimeZone $timezone = null)
    {
        $this->db = $db;
        $this->polls = new PollRepository($db);
        $this->audit = new AuditLogRepository($db);
        $this->clock = $clock ?? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now');
        $this->timezone = $timezone ?? new \DateTimeZone(date_default_timezone_get());
    }

    public static function current(): self
    {
        return new self(Db::current());
    }

    public function now(): string
    {
        return ($this->clock)()->setTimezone($this->timezone)->format('Y-m-d H:i:s');
    }

    public function catalog(): array
    {
        return $this->polls->all();
    }

    public function find(int $id): ?array
    {
        $poll = $this->polls->find($id);
        return $poll === null || $poll['archived_at'] !== null ? null : $poll;
    }

    /**
     * Validates Poll Builder input: question, description, type, options (list
     * or JSON list of labels), max_selections, low_label, high_label,
     * start_date, end_date (Y-m-d), xp, anonymous, show_results.
     *
     * @throws CatalogException 422 with per-field messages
     */
    public function validate(array $in): array
    {
        $errors = [];
        $text = static function ($v): ?string {
            if (!is_string($v) && !is_int($v)) {
                return null;
            }
            $v = trim((string)$v);
            return mb_check_encoding($v, 'UTF-8') ? $v : null;
        };
        $question = $text($in['question'] ?? null);
        if ($question === null || $question === '') {
            $errors['question'] = 'Enter the poll question.';
        } elseif (mb_strlen($question) > PollTypes::QUESTION_MAX) {
            $errors['question'] = 'Keep the question to ' . PollTypes::QUESTION_MAX . ' characters or fewer.';
        }
        $description = $text($in['description'] ?? '');
        if ($description === null) {
            $errors['description'] = 'Enter plain text.';
        } elseif (mb_strlen($description) > PollTypes::DESCRIPTION_MAX) {
            $errors['description'] = 'Keep the description to ' . PollTypes::DESCRIPTION_MAX . ' characters or fewer.';
        }
        $type = $text($in['type'] ?? null) ?? '';
        if (!PollTypes::has($type)) {
            $errors['type'] = 'Choose the poll type.';
        }

        $options = [];
        $max = null;
        if (PollTypes::isChoice($type)) {
            $raw = $in['options'] ?? [];
            if (is_string($raw)) {
                $raw = trim($raw) === '' ? [] : json_decode($raw, true);
            }
            if (!is_array($raw) || array_filter($raw, static fn($o) => !is_string($o)) !== []) {
                $errors['options'] = 'The options are invalid.';
            } else {
                $seen = [];
                foreach (array_values($raw) as $i => $label) {
                    $label = $text($label);
                    if ($label === null || $label === '') {
                        $errors['options'] = 'Option ' . ($i + 1) . ' is empty: enter its text or remove it.';
                        break;
                    }
                    if (mb_strlen($label) > PollTypes::OPTION_MAX_LENGTH) {
                        $errors['options'] = 'Keep each option to ' . PollTypes::OPTION_MAX_LENGTH . ' characters or fewer.';
                        break;
                    }
                    $key = mb_strtolower($label);
                    if (isset($seen[$key])) {
                        $errors['options'] = 'Option ' . ($i + 1) . ' is a duplicate of option ' . $seen[$key] . '.';
                        break;
                    }
                    $seen[$key] = $i + 1;
                    $options[] = $label;
                }
                if (!isset($errors['options']) && (count($options) < PollTypes::OPTIONS_MIN || count($options) > PollTypes::OPTIONS_MAX)) {
                    $errors['options'] = 'Add ' . PollTypes::OPTIONS_MIN . ' to ' . PollTypes::OPTIONS_MAX . ' options.';
                }
            }
            $maxRaw = $in['max_selections'] ?? '';
            if ($type === PollTypes::MULTIPLE && $maxRaw !== '' && $maxRaw !== null) {
                $max = is_int($maxRaw) || (is_string($maxRaw) && preg_match('/^\d{1,2}$/', $maxRaw)) ? (int)$maxRaw : 0;
                if ($max < 2 || ($options !== [] && $max > count($options))) {
                    $errors['max_selections'] = 'Choose no limit, or 2 up to the number of options.';
                }
            }
        }
        $low = $high = '';
        if ($type === PollTypes::RATING) {
            foreach (['low_label' => &$low, 'high_label' => &$high] as $field => &$value) {
                $value = $text($in[$field] ?? '') ?? '';
                if (mb_strlen($value) > PollTypes::LABEL_MAX) {
                    $errors[$field] = 'Keep the label to ' . PollTypes::LABEL_MAX . ' characters or fewer.';
                }
            }
            unset($value);
        }

        $start = self::date($in['start_date'] ?? null);
        $end = self::date($in['end_date'] ?? null);
        if ($start === null) {
            $errors['start_date'] = 'Choose a start date.';
        }
        if ($end === null) {
            $errors['end_date'] = 'Choose an end date.';
        } elseif ($start !== null && $end <= $start) {
            $errors['end_date'] = 'The end date must be after the start date.';
        }
        $xpRaw = $in['xp'] ?? $in['xp_reward'] ?? null;
        $xp = is_int($xpRaw) ? $xpRaw : (is_string($xpRaw) && preg_match('/^\d{1,9}$/', trim($xpRaw)) ? (int)trim($xpRaw) : null);
        if ($xp === null || $xp < 0 || $xp > RewardRequest::MAX_AMOUNT) {
            $errors['xp'] = 'Enter a whole number from 0 to ' . number_format(RewardRequest::MAX_AMOUNT) . '.';
        }
        $flag = static fn($v): bool => in_array($v, [true, 1, '1', 'true', 'on'], true);
        if ($errors) {
            throw CatalogException::invalid($errors);
        }
        return [
            'question' => $question, 'description' => $description, 'type' => $type, 'options' => $options,
            'max_selections' => $type === PollTypes::MULTIPLE ? $max : null,
            'scale_min' => PollTypes::RATING_MIN, 'scale_max' => PollTypes::RATING_MAX, 'low_label' => $low, 'high_label' => $high,
            'start_date' => $start, 'end_date' => $end, 'xp' => $xp,
            'anonymous' => $flag($in['anonymous'] ?? false), 'show_results' => $flag($in['show_results'] ?? false),
        ];
    }

    /** New polls are active and open on their start date. @return int the poll id */
    public function create(array $input, int $actorId): int
    {
        $v = $this->validate($input);
        if ($v['end_date'] < substr($this->now(), 0, 10)) {
            throw CatalogException::invalid(['end_date' => 'The end date has already passed.']);
        }
        return $this->db->transaction(function () use ($v, $actorId): int {
            $id = $this->polls->insert($v, $actorId);
            if (PollTypes::isChoice($v['type'])) {
                $this->polls->replaceOptions($id, $v['options']);
            }
            $this->audit->record('poll.created', 'poll', (string)$id, $actorId, null, $v);
            return $id;
        });
    }

    public function update(int $id, array $input, int $actorId): void
    {
        $v = $this->validate($input);
        $this->db->transaction(function () use ($id, $v, $actorId): void {
            $before = $this->polls->lock($id);
            if ($before === null || $before['archived_at'] !== null) {
                throw CatalogException::notFound('poll');
            }
            $options = array_column($this->polls->options($id), 'label');
            if ($this->polls->responseCount($id) > 0) {
                $stored = [
                    'type' => $before['type'], 'question' => $before['question'], 'options' => $options,
                    'max_selections' => $before['max_selections'], 'low_label' => $before['low_label'], 'high_label' => $before['high_label'],
                    'start_date' => substr((string)$before['start_at'], 0, 10), 'xp' => $before['xp_reward'], 'anonymous' => $before['anonymous'],
                ];
                $submitted = ['options' => PollTypes::isChoice($v['type']) ? $v['options'] : []] + $v;
                $changed = array_values(array_filter(self::LOCKED_AFTER_RESPONSES, static fn($f) => $submitted[$f] !== $stored[$f]));
                if ($changed !== []) {
                    throw CatalogException::invalid(array_fill_keys($changed, 'Learners have already responded, so this can no longer be changed.'));
                }
                if ($v['end_date'] !== substr((string)$before['end_at'], 0, 10) && $v['end_date'] < substr($this->now(), 0, 10)) {
                    throw CatalogException::invalid(['end_date' => 'Learners have responded: the end date cannot move into the past.']);
                }
            } elseif (PollTypes::isChoice($v['type']) ? $v['options'] !== $options : $options !== []) {
                $this->polls->replaceOptions($id, PollTypes::isChoice($v['type']) ? $v['options'] : []);
            }
            $this->polls->update($id, $v, $actorId);
            $this->audit->record('poll.updated', 'poll', (string)$id, $actorId, $before + ['options' => $options], $v);
        });
    }

    /** Closes an active or scheduled poll now: responses so far stand, no more are accepted. */
    public function close(int $id, int $actorId): void
    {
        $this->db->transaction(function () use ($id, $actorId): void {
            $poll = $this->polls->lock($id);
            if ($poll === null || $poll['archived_at'] !== null) {
                throw CatalogException::notFound('poll');
            }
            $state = PollState::of($poll, $this->now());
            if ($state !== PollState::ACTIVE && $state !== PollState::SCHEDULED) {
                throw CatalogException::conflict('Only an active or scheduled poll can be closed.');
            }
            $this->polls->close($id, $this->now(), $actorId);
            $this->audit->record('poll.closed', 'poll', (string)$id, $actorId, ['closed_at' => null], ['closed_at' => $this->now()]);
        });
    }

    /** @return string "deleted" (no responses) or "archived" (kept for its history) */
    public function delete(int $id, int $actorId): string
    {
        return $this->db->transaction(function () use ($id, $actorId): string {
            $poll = $this->polls->lock($id);
            if ($poll === null || $poll['archived_at'] !== null) {
                throw CatalogException::notFound('poll');
            }
            $responses = $this->polls->responseCount($id);
            if ($responses > 0) {
                $this->polls->archive($id, $this->now(), $actorId);
                $this->audit->record('poll.archived', 'poll', (string)$id, $actorId, ['responses' => $responses], ['archived_at' => $this->now()]);
                return 'archived';
            }
            $this->polls->delete($id);
            $this->audit->record('poll.deleted', 'poll', (string)$id, $actorId, ['question' => $poll['question']], null);
            return 'deleted';
        });
    }

    private static function date($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value && (int)$d->format('Y') >= 2000 ? $value : null;
    }
}
