<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';
?>
<?php
$gmfStats = $achievementSummary;
$gmfStatsLabel = 'Achievement summary';
include __DIR__ . '/partials/_stat-cards.php';

$achievementCount = count($achievements);
?>
<section class="gmf-card gmf-manage-card" aria-labelledby="gmf-achievements-title">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-achievements-title">Achievements</h3>
            <p>Milestones learners work towards. A badge can be attached as the collectible.</p>
        </div>
    </div>
    <div class="gmf-toolbar">
        <div class="gmf-toolbar__row">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-achievements-search" placeholder="Search achievements&hellip;" aria-label="Search achievements" autocomplete="off">
            </label>
            <select id="gmf-achievements-status" class="gmf-manage-card__filter" aria-label="Filter by status">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="disabled">Disabled</option>
            </select>
            <button type="button" class="gmf-btn gmf-toolbar__action" data-gmf-open-modal="gmf-modal-achievement"><i data-lucide="plus" aria-hidden="true"></i> Create Achievement</button>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-achievements-wrap>
        <table class="gmf-table gmf-achievements-table" data-gmf-achievements-table data-per-page="<?= (int)$achievementsPerPage ?>">
            <colgroup>
                <col class="gmf-achievements-col--name">
                <col class="gmf-achievements-col--target">
                <col class="gmf-achievements-col--reward">
                <col class="gmf-achievements-col--badge">
                <col class="gmf-achievements-col--unlocked">
                <col class="gmf-achievements-col--status">
                <col class="gmf-table__actions-col">
            </colgroup>
            <thead>
            <tr>
                <th scope="col">Achievement</th>
                <th scope="col">Target</th>
                <th scope="col">Reward</th>
                <th scope="col">Badge</th>
                <th scope="col">Learners Unlocked</th>
                <th scope="col">Status</th>
                <th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($achievements as $a): ?>
                <?php
                $active = $a['status'] === 'Active';
                $badge = $a['badge'] !== null ? ($badgesByName[$a['badge']] ?? null) : null;
                ?>
                <tr data-gmf-achievement-row
                    data-status="<?= $active ? 'active' : 'disabled' ?>"
                    data-search="<?= gmf_e(strtolower(implode(' ', [$a['name'], $a['description'], (string)$a['badge'], $a['target_unit']]))) ?>"
                    data-gmf-achievement-config="<?= gmf_e(json_encode(\Plugin\Gamification\Support\GamificationMockData::achievementEditorConfig($a))) ?>">
                    <td data-label="Achievement">
                        <div class="gmf-icon-cell">
                            <span class="gmf-icon-cell__icon gmf-pastel-<?= gmf_e($a['tone']) ?>"><i data-lucide="<?= gmf_e($a['icon']) ?>" aria-hidden="true"></i></span>
                            <div class="gmf-cell-stack">
                                <strong><?= gmf_e($a['name']) ?></strong>
                                <span><?= gmf_e($a['description']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td data-label="Target"><div class="gmf-cell-stack gmf-cell-stack--figure"><strong><?= number_format($a['target']) ?></strong><span><?= gmf_e($a['target_unit']) ?></span></div></td>
                    <td data-label="Reward" class="gmf-cell-figure">+<?= gmf_e(\Plugin\Gamification\Support\GamificationMockData::formatXp($a['xp_reward'])) ?></td>
                    <td data-label="Badge">
                        <?php if ($badge): ?>
                            <div class="gmf-icon-cell gmf-achievement-badge">
                                <span class="gmf-achievement-badge__icon gmf-pastel-<?= gmf_e($badge['tone']) ?>"><i data-lucide="<?= gmf_e($badge['icon']) ?>" aria-hidden="true"></i></span>
                                <span><?= gmf_e($badge['name']) ?></span>
                            </div>
                        <?php else: ?>
                            <span class="gmf-muted" aria-label="No badge">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Learners Unlocked"><div class="gmf-cell-stack"><strong><?= number_format($a['unlocked_count']) ?></strong><span><?= (int)$a['unlocked_pct'] ?>% of learners</span></div></td>
                    <td data-label="Status"><span class="gmf-chip gmf-chip--dot <?= gmf_status_class($a['status']) ?>" data-gmf-achievement-status-pill><?= gmf_e($a['status']) ?></span></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-open-modal="gmf-modal-achievement" aria-label="Edit <?= gmf_e($a['name']) ?>">Edit</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for <?= gmf_e($a['name']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions for <?= gmf_e($a['name']) ?>">
                                    <li role="none">
                                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-open-modal="gmf-modal-achievement" data-gmf-achievement-duplicate><i data-lucide="copy" aria-hidden="true"></i> <span>Duplicate</span></button>
                                    </li>
                                    <li role="none">
                                        <button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-achievement-action="toggle-status"><i data-lucide="<?= $active ? 'pause' : 'play' ?>" aria-hidden="true"></i> <span><?= $active ? 'Disable' : 'Enable' ?></span></button>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-achievements-empty hidden>
        <?php gmf_empty_state('search-x', 'No achievements found', 'Try a different search or status.'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-achievements-count aria-live="polite">Showing <?= min($achievementCount, (int)$achievementsPerPage) ?> of <?= $achievementCount ?> achievements</span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Achievements pagination" data-gmf-achievements-pager></nav>
    </div>
</section>

<?php
// One editor for Create, Edit and Duplicate (initAchievementForm in
// gamification-admin.js switches the title/subtitle/button and fills the
// form). Progress types, scope options, courses, levels and badges all
// come from the shared mock catalogs.
gmf_modal_open('gmf-modal-achievement', 'Create Achievement', 'Define a milestone learners can progress towards and unlock.', 'xl', 'gmf-modal--editor gmf-modal--achievement-editor');
$badgeData = array_map(static fn($b) => ['name' => $b['name'], 'icon' => $b['icon'], 'tone' => $b['tone'], 'category' => $b['category']], $badges);
$levelData = array_map(static fn($l) => ['number' => $l['number'], 'name' => $l['name']], $levels);
?>
<form class="gmf-achievement-editor" id="gmf-achievement-form" data-gmf-achievement-form novalidate
      data-progress-types="<?= gmf_e(json_encode($progressTypes)) ?>"
      data-badges="<?= gmf_e(json_encode($badgeData)) ?>"
      data-levels="<?= gmf_e(json_encode($levelData)) ?>"
      data-point-label="<?= gmf_e($pointLabel) ?>">
    <section class="gmf-form-section gmf-achievement-editor__basic" aria-labelledby="gmf-ach-sec-basic">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">1</span>
            <div><h4 id="gmf-ach-sec-basic">Basic Information</h4><p>Set the name, icon and description for this achievement.</p></div>
        </div>
        <div class="gmf-achievement-editor__pair">
            <div class="gmf-field">
                <label for="gmf-ach-name">Achievement name <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="text" id="gmf-ach-name" name="name" maxlength="100" placeholder="e.g. Course Explorer" aria-required="true" aria-describedby="gmf-ach-name-error" data-gmf-autofocus>
                <p class="gmf-field-error" id="gmf-ach-name-error" hidden></p>
            </div>
            <?php gmf_icon_field('gmf-ach-icon', 'icon', 'trophy', [
                'label' => 'Icon',
                'required' => true,
                'help' => 'Choose a Lucide icon to represent this achievement.',
                'subtitle' => 'Select a Lucide icon to represent this achievement.',
                'clearable' => true,
                'choose_button' => false,
                'friendly_name' => true,
            ]); ?>
        </div>
        <div class="gmf-field">
            <label for="gmf-ach-description">Description <span class="gmf-required" aria-hidden="true">*</span></label>
            <textarea id="gmf-ach-description" name="description" rows="3" maxlength="<?= (int)$achievementDescriptionMax ?>" placeholder="Describe what learners need to do to unlock this achievement&hellip;" aria-required="true" aria-describedby="gmf-ach-description-count gmf-ach-description-error"></textarea>
            <div class="gmf-field-meta">
                <p class="gmf-field-error" id="gmf-ach-description-error" hidden></p>
                <small class="gmf-char-count" id="gmf-ach-description-count" data-gmf-char-count>0/<?= (int)$achievementDescriptionMax ?></small>
            </div>
        </div>
    </section>

    <section class="gmf-form-section gmf-achievement-editor__preview" aria-labelledby="gmf-ach-sec-preview">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="eye"></i></span>
            <div><h4 id="gmf-ach-sec-preview">Achievement Preview</h4><p>This is how the achievement will appear to learners.</p></div>
        </div>
        <div class="gmf-badge-preview gmf-entity-preview" aria-live="polite">
            <span class="gmf-badge-preview__icon gmf-pastel-blue" data-gmf-ach-preview-icon aria-hidden="true"></span>
            <strong class="gmf-badge-preview__name" data-gmf-ach-preview-name>Achievement name</strong>
            <p class="gmf-badge-preview__desc" data-gmf-ach-preview-desc>Achievement description will appear here.</p>
            <span class="gmf-xp-pill gmf-entity-preview__xp"><i data-lucide="medal" aria-hidden="true"></i> <span data-gmf-ach-preview-xp>+0 <?= gmf_e(\Plugin\Gamification\Services\TerminologyService::current()->xpPlural()) ?></span></span>
            <div class="gmf-entity-preview__badge" data-gmf-ach-preview-badge hidden>
                <span class="gmf-achievement-badge__icon" data-gmf-ach-preview-badge-icon aria-hidden="true"></span>
                <span><strong data-gmf-ach-preview-badge-name></strong><small>Badge reward</small></span>
            </div>
        </div>
    </section>

    <section class="gmf-form-section gmf-achievement-editor__requirement" aria-labelledby="gmf-ach-sec-req">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">2</span>
            <div><h4 id="gmf-ach-sec-req">Completion Requirement</h4><p>Define what learners must accomplish to unlock this achievement.</p></div>
        </div>
        <div class="gmf-achievement-editor__row">
            <div class="gmf-field">
                <label for="gmf-ach-type">Progress type <span class="gmf-required" aria-hidden="true">*</span></label>
                <div class="gmf-select-icon">
                    <span class="gmf-select-icon__icon" data-gmf-ach-type-icon aria-hidden="true"></span>
                    <select id="gmf-ach-type" name="type" aria-required="true" aria-describedby="gmf-ach-type-help gmf-ach-type-error">
                        <option value="">Select a progress type&hellip;</option>
                        <?php foreach ($progressTypes as $key => $type): ?><option value="<?= gmf_e($key) ?>"><?= gmf_e($type['label']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <small id="gmf-ach-type-help">What will be tracked to update progress.</small>
                <p class="gmf-field-error" id="gmf-ach-type-error" hidden></p>
            </div>
            <div class="gmf-field" data-gmf-ach-target-count>
                <label for="gmf-ach-target">Target <span class="gmf-required" aria-hidden="true">*</span></label>
                <div class="gmf-input-group">
                    <input type="number" id="gmf-ach-target" name="target" min="1" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-ach-target-help gmf-ach-target-error">
                    <span class="gmf-input-group__suffix" data-gmf-ach-target-unit>courses</span>
                </div>
                <small id="gmf-ach-target-help" data-gmf-ach-target-help>Number of courses required.</small>
                <p class="gmf-field-error" id="gmf-ach-target-error" hidden></p>
            </div>
            <div class="gmf-field" data-gmf-ach-target-level hidden>
                <label for="gmf-ach-level">Target level <span class="gmf-required" aria-hidden="true">*</span></label>
                <select id="gmf-ach-level" name="level" aria-describedby="gmf-ach-level-help gmf-ach-level-error">
                    <?php foreach ($levels as $level): ?><option value="<?= (int)$level['number'] ?>"><?= gmf_e($level['name']) ?> &mdash; Level <?= (int)$level['number'] ?></option><?php endforeach; ?>
                </select>
                <small id="gmf-ach-level-help">The level learners must reach.</small>
                <p class="gmf-field-error" id="gmf-ach-level-error" hidden></p>
            </div>

            <?php // Contextual scope fields: only the one matching the progress type is shown. ?>
            <div class="gmf-field" data-gmf-ach-scope="course" hidden>
                <label for="gmf-ach-course-scope">Course scope</label>
                <select id="gmf-ach-course-scope" name="course_scope" data-gmf-ach-scope-select aria-describedby="gmf-ach-course-scope-help">
                    <?php foreach ($scopeOptions['course'] as $o): ?><option value="<?= gmf_e($o['value']) ?>"><?= gmf_e($o['label']) ?></option><?php endforeach; ?>
                </select>
                <small id="gmf-ach-course-scope-help">Which courses should be counted.</small>
                <div class="gmf-ach-subfield" data-gmf-ach-sub="specific" hidden>
                    <label class="gmf-sr-only" for="gmf-ach-course">Course</label>
                    <select id="gmf-ach-course" name="course" data-gmf-ach-scope-value><?php foreach ($courses as $c): ?><option><?= gmf_e($c) ?></option><?php endforeach; ?></select>
                </div>
                <div class="gmf-ach-subfield" data-gmf-ach-sub="category" hidden>
                    <label class="gmf-sr-only" for="gmf-ach-course-category">Course category</label>
                    <select id="gmf-ach-course-category" name="course_category" data-gmf-ach-scope-value><?php foreach ($scopeOptions['course_categories'] as $c): ?><option><?= gmf_e($c) ?></option><?php endforeach; ?></select>
                </div>
            </div>
            <div class="gmf-field" data-gmf-ach-scope="object" hidden>
                <label for="gmf-ach-object-scope">Learning object scope</label>
                <select id="gmf-ach-object-scope" name="object_scope" data-gmf-ach-scope-select aria-describedby="gmf-ach-object-scope-help">
                    <?php foreach ($scopeOptions['object'] as $o): ?><option value="<?= gmf_e($o['value']) ?>"><?= gmf_e($o['label']) ?></option><?php endforeach; ?>
                </select>
                <small id="gmf-ach-object-scope-help">Which learning objects should be counted.</small>
                <div class="gmf-ach-subfield" data-gmf-ach-sub="type" hidden>
                    <label class="gmf-sr-only" for="gmf-ach-object-type">Object type</label>
                    <select id="gmf-ach-object-type" name="object_type" data-gmf-ach-scope-value><?php foreach ($scopeOptions['object_types'] as $t): ?><option><?= gmf_e($t) ?></option><?php endforeach; ?></select>
                </div>
                <div class="gmf-ach-subfield" data-gmf-ach-sub="course" hidden>
                    <label class="gmf-sr-only" for="gmf-ach-object-course">Course</label>
                    <select id="gmf-ach-object-course" name="object_course" data-gmf-ach-scope-value><?php foreach ($courses as $c): ?><option><?= gmf_e($c) ?></option><?php endforeach; ?></select>
                </div>
            </div>
            <div class="gmf-field" data-gmf-ach-scope="assessment" hidden>
                <label for="gmf-ach-assessment-scope">Assessment scope</label>
                <select id="gmf-ach-assessment-scope" name="assessment_scope" data-gmf-ach-scope-select>
                    <?php foreach ($scopeOptions['assessment'] as $o): ?><option value="<?= gmf_e($o['value']) ?>"><?= gmf_e($o['label']) ?></option><?php endforeach; ?>
                </select>
                <label class="gmf-ach-subfield-label" for="gmf-ach-min-score">Minimum score (optional)</label>
                <div class="gmf-input-group">
                    <input type="number" id="gmf-ach-min-score" name="min_score" min="1" max="100" step="1" inputmode="numeric" placeholder="e.g. 80" aria-describedby="gmf-ach-min-score-error">
                    <span class="gmf-input-group__suffix">%</span>
                </div>
                <p class="gmf-field-error" id="gmf-ach-min-score-error" hidden></p>
            </div>
            <div class="gmf-field" data-gmf-ach-scope="badge" hidden>
                <label for="gmf-ach-badge-scope">Badge scope</label>
                <select id="gmf-ach-badge-scope" name="badge_scope" data-gmf-ach-scope-select>
                    <?php foreach ($scopeOptions['badge'] as $o): ?><option value="<?= gmf_e($o['value']) ?>"><?= gmf_e($o['label']) ?></option><?php endforeach; ?>
                </select>
                <div class="gmf-ach-subfield" data-gmf-ach-sub="specific" hidden>
                    <label class="gmf-sr-only" for="gmf-ach-scope-badge">Badge</label>
                    <select id="gmf-ach-scope-badge" name="scope_badge" data-gmf-ach-scope-value><?php foreach ($badges as $b): ?><option><?= gmf_e($b['name']) ?></option><?php endforeach; ?></select>
                </div>
                <div class="gmf-ach-subfield" data-gmf-ach-sub="category" hidden>
                    <label class="gmf-sr-only" for="gmf-ach-badge-category">Badge category</label>
                    <select id="gmf-ach-badge-category" name="badge_category" data-gmf-ach-scope-value><?php foreach ($badgeCategories as $c): ?><option><?= gmf_e($c) ?></option><?php endforeach; ?></select>
                </div>
            </div>
            <div class="gmf-field gmf-ach-scope-note" data-gmf-ach-scope="none" hidden>
                <span class="gmf-field-label">Scope</span>
                <p class="gmf-muted" data-gmf-ach-scope-note>No extra settings for this progress type.</p>
            </div>
        </div>
        <div class="gmf-ach-condition">
            <span class="gmf-ach-condition__icon gmf-pastel-blue" aria-hidden="true"><i data-lucide="target"></i></span>
            <div>
                <strong>Achievement condition</strong>
                <p data-gmf-ach-condition aria-live="polite">Choose a progress type to describe the condition.</p>
            </div>
        </div>
    </section>

    <section class="gmf-form-section gmf-achievement-editor__rewards" aria-labelledby="gmf-ach-sec-rewards">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">3</span>
            <div><h4 id="gmf-ach-sec-rewards">Rewards</h4><p>Configure what learners will receive when they unlock this achievement.</p></div>
        </div>
        <div class="gmf-achievement-editor__pair">
            <div class="gmf-field">
                <label for="gmf-ach-xp"><?= gmf_e($pointLabel) ?> reward <span class="gmf-required" aria-hidden="true">*</span></label>
                <input type="number" id="gmf-ach-xp" name="xp_reward" min="0" step="1" inputmode="numeric" aria-required="true" aria-describedby="gmf-ach-xp-help gmf-ach-xp-error">
                <small id="gmf-ach-xp-help">Points awarded when the achievement is unlocked.</small>
                <p class="gmf-field-error" id="gmf-ach-xp-error" hidden></p>
            </div>
            <div class="gmf-field">
                <label for="gmf-ach-badge">Badge reward (optional)</label>
                <div class="gmf-select-icon">
                    <span class="gmf-select-icon__icon" data-gmf-ach-badge-icon aria-hidden="true"></span>
                    <select id="gmf-ach-badge" name="badge" aria-describedby="gmf-ach-badge-help">
                        <option value="">No badge</option>
                        <?php foreach ($badges as $b): ?><option value="<?= gmf_e($b['name']) ?>"><?= gmf_e($b['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <small id="gmf-ach-badge-help">Select a badge to award when this achievement is unlocked.</small>
            </div>
        </div>
    </section>

    <section class="gmf-form-section gmf-achievement-editor__status" aria-labelledby="gmf-ach-sec-status">
        <div class="gmf-form-section__head">
            <span class="gmf-form-section__num" aria-hidden="true">4</span>
            <div><h4 id="gmf-ach-sec-status">Status</h4><p>Control whether this achievement is active and available to learners.</p></div>
        </div>
        <div class="gmf-editor-toggle">
            <label class="gmf-switch"><input type="checkbox" name="active" aria-labelledby="gmf-ach-active-label" aria-describedby="gmf-ach-active-help" checked><span class="gmf-switch__track"></span></label>
            <strong id="gmf-ach-active-label">Active</strong>
            <span id="gmf-ach-active-help">Learners can progress toward and unlock this achievement.</span>
        </div>
    </section>
</form>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Cancel</button><button type="button" class="gmf-btn" data-gmf-achievement-save>Create Achievement</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
