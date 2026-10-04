<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Catalog\AchievementOptions;
use Plugin\Gamification\Catalog\BadgeOptions;
use Plugin\Gamification\Repositories\AchievementSourceRepository;
use Plugin\Gamification\Services\AchievementCatalogService;
use Plugin\Gamification\Services\BadgeCatalogService;
use Plugin\Gamification\Services\LevelCatalogService;
use Plugin\Gamification\Services\TerminologyService;

/**
 * Turns stored achievements into what the admin Achievements page renders:
 * table rows (with the attached badge), the editor's config and summary
 * cards - real data only.
 */
final class AchievementPresenter
{
    private AchievementCatalogService $achievements;
    private BadgeCatalogService $badges;
    private LevelCatalogService $levels;
    private string $filesBaseUrl;
    private string $points;

    public function __construct(AchievementCatalogService $achievements, BadgeCatalogService $badges, LevelCatalogService $levels, string $filesBaseUrl, ?string $points = null)
    {
        $this->achievements = $achievements;
        $this->badges = $badges;
        $this->levels = $levels;
        $this->filesBaseUrl = $filesBaseUrl;
        $this->points = $points ?? TerminologyService::current()->xpPlural();
    }

    public function rows(): array
    {
        $badges = [];
        foreach ($this->badges->catalog() as $b) {
            $badges[$b['id']] = $b;
        }
        $levels = array_column($this->levels->ladder(), null, 'id');
        return array_map(fn($a) => $this->row($a, $badges, $levels), $this->achievements->catalog());
    }

    private function row(array $a, array $badges, array $levels): array
    {
        $badge = $a['badge_id'] !== null ? ($badges[$a['badge_id']] ?? null) : null;
        if (AchievementOptions::isLevelTarget($a['type'])) {
            $level = $levels[(int)substr((string)$a['scope_ref'], 6)] ?? null;
            [$target, $unit] = $level ? ['Level ' . $level['level_number'], $level['name']] : ['—', 'level removed'];
        } else {
            [$target, $unit] = [number_format($a['target']), AchievementOptions::unit($a['type'], $a['target'], $this->points)];
        }
        if (in_array($a['type'], AchievementSourceRepository::UNTRACKED, true)) {
            $unit .= ' · not tracked yet'; // no trusted source: learners cannot unlock it automatically (M7)
        }
        return [
            'id' => $a['id'], 'name' => $a['name'], 'description' => $a['description'], 'icon' => $a['icon'],
            'tone' => AchievementOptions::tone($a['type']), 'target' => $target, 'target_unit' => $unit,
            'xp_reward' => $a['xp_reward'], 'unlocked_count' => $a['unlocked_count'], 'status' => $a['active'] ? 'Active' : 'Disabled',
            'badge' => $badge ? ['name' => $badge['name'], 'icon' => $badge['icon'], 'tone' => BadgeOptions::tone($badge['rarity']), 'artwork_url' => $this->badges->artwork()->url($badge['image_path'], $this->filesBaseUrl)] : null,
            'config' => $this->config($a),
        ];
    }

    /** The editor's shape for Edit / Duplicate. */
    public function config(array $a): array
    {
        [$scope, $value] = ['', ''];
        $ref = (string)$a['scope_ref'];
        switch ($a['scope_type']) {
            case 'object':
                [$scope, $value] = str_starts_with($ref, 'type:') ? ['type', substr($ref, 5)] : ['any', ''];
                break;
            case 'assessment':
                $scope = $ref;
                break;
            case 'badge':
                [$scope, $value] = str_starts_with($ref, 'badge:') ? ['specific', substr($ref, 6)] : (str_starts_with($ref, 'category:') ? ['category', substr($ref, 9)] : ['any', '']);
                break;
            case 'course':
                $scope = 'all';
                break;
        }
        return [
            'id' => $a['id'], 'name' => $a['name'], 'description' => $a['description'], 'icon' => $a['icon'], 'tone' => AchievementOptions::tone($a['type']),
            'type' => $a['type'], 'target' => $a['target'], 'level' => $a['scope_type'] === 'level' ? substr($ref, 6) : '',
            'scope' => $scope, 'scope_value' => $value, 'min_score' => $a['config']['min_score'] ?? null,
            'xp_reward' => $a['xp_reward'], 'badge' => $a['badge_id'] === null ? '' : (string)$a['badge_id'], 'active' => $a['active'],
        ];
    }

    public function summary(): array
    {
        $s = $this->achievements->stats();
        $top = $s['top'];
        return [
            ['key' => 'total_achievements', 'value' => number_format($s['achievements']), 'label' => 'Total achievements', 'context' => 'In the catalog', 'icon' => 'trophy', 'tone' => 'blue', 'value_first' => true],
            ['key' => 'learners_with_achievements', 'value' => number_format($s['learners']), 'label' => 'Learners with achievements', 'context' => 'Unlocked at least one', 'icon' => 'users', 'tone' => 'green', 'value_first' => true],
            ['key' => 'most_common_achievement', 'value' => $top ? $top['name'] : '—', 'label' => 'Most common achievement', 'context' => $top ? number_format($top['unlocked']) . ' learner' . ($top['unlocked'] === 1 ? '' : 's') : 'Nothing unlocked yet', 'icon' => 'target', 'tone' => 'yellow', 'value_first' => true],
            ['key' => 'unlocked_30d', 'value' => number_format($s['unlocked_30d']), 'label' => 'Unlocked in the last 30 days', 'context' => 'Achievement unlocks', 'icon' => 'chart-no-axes-column-increasing', 'tone' => 'purple', 'value_first' => true],
        ];
    }
}
