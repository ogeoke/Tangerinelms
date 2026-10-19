<?php

namespace Plugin\Gamification\Services;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\DbException;
use Plugin\Gamification\Repositories\DatabaseClock;
use Plugin\Gamification\Repositories\NotificationRepository;

/**
 * Celebration notification delivery (Notifications, plan §14): the signed-in
 * learner's own queued rows (NotificationRepository, this tenant only) become
 * toasts on their next learner page, each delivered at most once.
 *
 * deliver():
 *   - nothing is claimed while Gamification, the Notifications module or
 *     "Show achievement popups" (show_popups) is off: the rows wait, and
 *     those older than the tenant's notification_expiry_hours (default 48)
 *     are expired unseen first, so switching it back on never floods a
 *     learner with old rewards;
 *   - a row whose kind is switched off (notify_xp / _badge / _achievement /
 *     _level_up), an achievement row while Achievements is off, and every
 *     row while the celebration level is "none" is claimed as not displayed;
 *   - at most BATCH rows per call (the toast stack queues them; the rest
 *     follow on the next poll);
 *   - a row is claimed with a conditional UPDATE before it is returned, so
 *     concurrent requests (two tabs) never both show it; a claim that fails
 *     (a lock conflict) leaves the row for the next poll, and a failed expiry
 *     delivers nothing in that call (an old row is never shown instead).
 * Toast text is built here from the stored payload and the tenant's
 * terminology; nothing in a toast comes from the request.
 */
final class NotificationService
{
    public const BATCH = 8;

    /** Stored kind => [toast type, setting that enables it]. */
    private const KINDS = [
        'xp' => ['xp', 'notify_xp'],
        'level_up' => ['level', 'notify_level_up'],
        'badge' => ['badge', 'notify_badge'],
        'achievement' => ['achievement', 'notify_achievement'],
    ];

    private NotificationRepository $repository;
    private SettingsService $settings;
    private TerminologyService $terminology;
    private DatabaseClock $clock;

    public function __construct(Db $db, ?SettingsService $settings = null, ?TerminologyService $terminology = null)
    {
        $this->repository = new NotificationRepository($db);
        $this->settings = $settings ?? new SettingsService($db);
        $this->terminology = $terminology ?? TerminologyService::fromSettings($this->settings);
        $this->clock = new DatabaseClock($db);
    }

    /**
     * Claims and returns the learner's next toasts.
     *
     * @return list<array{id: int, type: string, title: string, message: string, icon: string}>
     */
    public function deliver(int $userId, ?\DateTimeImmutable $now = null): array
    {
        $s = $this->settings->all();
        if (!self::active($s)) {
            return [];
        }
        $at = $this->clock->toDatabase($now ?? new \DateTimeImmutable('now'));
        try {
            $this->repository->expire($userId, $at->modify('-' . (int)$s['notification_expiry_hours'] . ' hours'), $at);
        } catch (DbException $e) {
            return []; // a lock conflict: nothing this call, so an expired row can never slip through
        }
        $out = [];
        // Suppressed rows do not use up the batch; the scan is still bounded.
        foreach ($this->repository->pending($userId, self::BATCH * 4) as $row) {
            $toast = $this->toast($row, $s);
            try {
                if (!$this->repository->claim($userId, (int)$row['id'], $at, $toast === null)) {
                    continue; // another request delivered it
                }
            } catch (DbException $e) {
                continue; // e.g. a deadlock with a concurrent claim: the row stays pending for the next poll
            }
            if ($toast !== null) {
                $out[] = $toast;
                if (count($out) >= self::BATCH) {
                    break;
                }
            }
        }
        return $out;
    }

    /** Whether celebrations are delivered at all for a tenant's settings (the learner pages poll only then). */
    public static function active(array $s): bool
    {
        return $s['enabled'] && $s['module_notifications'] && $s['show_popups'];
    }

    /** The toast for a stored row, or null when it must not be displayed. */
    private function toast(array $row, array $s): ?array
    {
        $kind = (string)$row['kind'];
        if (!isset(self::KINDS[$kind]) || $s['celebration_level'] === 'none' || !$s[self::KINDS[$kind][1]]) {
            return null;
        }
        if ($kind === 'achievement' && !$s['module_achievements']) {
            return null;
        }
        $p = json_decode((string)$row['payload_json'], true);
        $p = is_array($p) ? $p : [];
        $name = trim((string)($p['name'] ?? ''));
        $reward = (int)($p['xp'] ?? 0);
        $suffix = $reward > 0 ? ' (+' . $this->terminology->formatXp($reward) . ')' : '';
        switch ($kind) {
            case 'xp':
                $amount = (int)($p['amount'] ?? 0);
                if ($amount <= 0) {
                    return null;
                }
                [$title, $message, $icon] = ['+' . $this->terminology->formatXp($amount), 'You earned ' . $this->terminology->formatXp($amount) . '.', ''];
                break;
            case 'level_up':
                $level = (int)($p['level_number'] ?? 0);
                [$title, $message, $icon] = ['Level Up!', 'You reached Level ' . $level . ($name !== '' ? ' — ' . $name : '') . '.', ''];
                break;
            case 'badge':
                [$title, $message, $icon] = ['Badge Unlocked', ($name !== '' ? $name : 'A new badge') . $suffix, (string)($p['icon'] ?? '')];
                break;
            default:
                [$title, $message, $icon] = ['Achievement Unlocked', ($name !== '' ? $name : 'A new achievement') . $suffix, (string)($p['icon'] ?? '')];
        }
        return [
            'id' => (int)$row['id'],
            'type' => self::KINDS[$kind][0],
            'title' => $title,
            'message' => $message,
            // A Lucide icon name only; anything else falls back to the type's icon.
            'icon' => preg_match('/^[a-z0-9-]{1,48}$/', $icon) ? $icon : '',
        ];
    }
}
