<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * Turns stored badges into what the admin Badges page (and the Overview's
 * "Most earned badges") render: tile data, the editor's config and the
 * summary cards. Only real data; nothing is invented.
 */
final class BadgePresenter
{
    private BadgeCatalogService $badges;
    private string $filesBaseUrl;

    public function __construct(BadgeCatalogService $badges, string $filesBaseUrl)
    {
        $this->badges = $badges;
        $this->filesBaseUrl = $filesBaseUrl;
    }

    /** Public URL of an LMS files-folder path (Tangerine365 serves files/ statically). */
    public static function filesBaseUrl(): string
    {
        return rtrim((string)\Tangerine365\lib\Get::rel_path('base'), '/') . '/' . _folder_files_;
    }

    public function tiles(): array
    {
        $rules = $this->badges->ruleNames();
        return array_map(fn($b) => $this->tile($b, $rules), $this->badges->catalog());
    }

    public function tile(array $b, ?array $ruleNames = null): array
    {
        $criteriaText = $this->badges->criteriaText($b, $ruleNames);
        $artwork = $this->badges->artwork()->url($b['image_path'], $this->filesBaseUrl);
        return [
            'id' => $b['id'], 'name' => $b['name'], 'description' => $b['description'], 'icon' => $b['icon'],
            'tone' => BadgeOptions::tone($b['rarity']), 'category' => $b['category'], 'rarity' => $b['rarity'],
            'criteria' => $criteriaText, 'xp_reward' => $b['xp_reward'], 'status' => $b['active'] ? 'Active' : 'Disabled',
            'earned_count' => $b['earned_count'], 'artwork_url' => $artwork,
            'config' => [
                'id' => $b['id'], 'name' => $b['name'], 'description' => $b['description'], 'icon' => $b['icon'],
                'tone' => BadgeOptions::tone($b['rarity']), 'category' => $b['category'], 'rarity' => $b['rarity'],
                'criteria' => $b['criteria_rule_id'] === null ? 'manual' : 'rule:' . $b['criteria_rule_id'],
                'criteria_text' => $criteriaText, 'xp_reward' => $b['xp_reward'], 'max_obtainable' => $b['max_obtainable'],
                'active' => $b['active'], 'artwork_url' => $artwork,
            ],
        ];
    }

    /** The four summary cards above the catalog, from real grants. */
    public function summary(): array
    {
        $s = $this->badges->stats();
        $top = $s['top'][0] ?? null;
        return [
            ['key' => 'total_badges', 'value' => number_format($s['badges']), 'label' => 'Total badges', 'context' => 'In the catalog', 'icon' => 'award', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'learners_with_badge', 'value' => number_format($s['holders']), 'label' => 'Learners earned a badge', 'context' => $s['holders'] === 1 ? 'Holds at least one badge' : 'Hold at least one badge', 'icon' => 'users', 'tone' => 'green', 'value_first' => true],
            ['key' => 'most_earned_badge', 'value' => $top ? $top['name'] : '—', 'label' => 'Most earned badge', 'context' => $top ? number_format($top['holders']) . ' learner' . ($top['holders'] === 1 ? '' : 's') : 'No badges awarded yet', 'icon' => 'trophy', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'badges_awarded_30d', 'value' => number_format($s['awarded_30d']), 'label' => 'Awarded in the last 30 days', 'context' => 'Badge grants', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => true],
        ];
    }

    /** Overview "Most earned badges" chips (up to five, by holders). */
    public function mostEarned(): array
    {
        return array_map(static fn($b) => ['name' => $b['name'], 'icon' => $b['icon'], 'color' => BadgeOptions::tone($b['rarity'])], $this->badges->stats()['top']);
    }

    public static function pointLabel(): string
    {
        return TerminologyService::current()->xpPlural();
    }
}
