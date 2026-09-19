<?php
/**
 * Renders the collapsible "Setup Instructions" section for a provider's
 * Configure page. Reusable across providers — pass in $provider, a
 * human-readable $providerLabel, and a $guide array shaped as documented in
 * setup_guides.php. Include from provider_config.php (or any future
 * provider's config view) after its configuration fields and before the
 * Test Connection section.
 *
 * Expects the following to already be defined by the including view:
 *   string $provider
 *   string $providerLabel
 *   array  $guide
 */

$setupPanelId = 'tl-setup-instructions-' . preg_replace('/[^a-z0-9_-]/i', '', $provider);
?>
<div class="tl-provider-card tl-setup-guide">
    <div class="tl-provider-card__body">
        <button type="button" class="tl-setup-guide__header" data-bs-toggle="collapse" data-bs-target="#<?= htmlspecialchars($setupPanelId) ?>" aria-expanded="false" aria-controls="<?= htmlspecialchars($setupPanelId) ?>">
            <span class="tl-setup-guide__header-text">
                <span class="tl-setup-guide__title"><i data-lucide="circle-help" aria-hidden="true"></i> Setup Instructions</span>
                <span class="tl-section-subtext mb-0">Follow these steps to configure <?= htmlspecialchars($providerLabel) ?> for Tangerine Live.</span>
            </span>
            <i data-lucide="chevron-down" class="tl-setup-guide__chevron" aria-hidden="true"></i>
        </button>

        <div class="collapse" id="<?= htmlspecialchars($setupPanelId) ?>">
            <div class="tl-setup-guide__body">
                <?php if (!empty($guide['intro'])): ?>
                    <p class="tl-setup-guide__intro"><?= htmlspecialchars($guide['intro']) ?></p>
                <?php endif; ?>

                <ol class="tl-setup-steps">
                    <?php foreach (($guide['steps'] ?? []) as $index => $step): ?>
                        <li class="tl-setup-step">
                            <span class="tl-setup-step__number"><?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?></span>
                            <div class="tl-setup-step__content">
                                <div class="tl-setup-step__title"><?= htmlspecialchars($step['title'] ?? '') ?></div>

                                <?php foreach (($step['body'] ?? []) as $paragraph): ?>
                                    <p class="tl-setup-step__text"><?= htmlspecialchars($paragraph) ?></p>
                                <?php endforeach; ?>

                                <?php if (!empty($step['mapping']['rows'])): ?>
                                    <div class="tl-setup-mapping">
                                        <div class="tl-setup-mapping__row tl-setup-mapping__row--head">
                                            <span><?= htmlspecialchars($step['mapping']['source_label'] ?? '') ?></span>
                                            <span aria-hidden="true"></span>
                                            <span><?= htmlspecialchars($step['mapping']['target_label'] ?? '') ?></span>
                                        </div>
                                        <?php foreach ($step['mapping']['rows'] as $row): ?>
                                            <div class="tl-setup-mapping__row">
                                                <span><?= htmlspecialchars($row[0] ?? '') ?></span>
                                                <i data-lucide="arrow-right" aria-hidden="true"></i>
                                                <span><?= htmlspecialchars($row[1] ?? '') ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($step['code'])): ?>
                                    <div class="tl-setup-code">
                                        <button type="button" class="tl-setup-code__copy" data-copy-text="<?= htmlspecialchars($step['code']) ?>" aria-label="Copy to clipboard">
                                            <i data-lucide="copy" aria-hidden="true"></i>
                                        </button>
                                        <pre><code><?= htmlspecialchars($step['code']) ?></code></pre>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($step['list'])): ?>
                                    <ul class="tl-setup-step__list">
                                        <?php foreach ($step['list'] as $item): ?>
                                            <li><?= htmlspecialchars($item) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>

                                <?php if (!empty($step['warning'])): ?>
                                    <div class="tl-setup-warning">
                                        <i data-lucide="triangle-alert" aria-hidden="true"></i>
                                        <p class="mb-0"><?= htmlspecialchars($step['warning']) ?></p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($step['externalLink']['url'])): ?>
                                    <a href="<?= htmlspecialchars($step['externalLink']['url']) ?>" target="_blank" rel="noopener noreferrer" class="tl-setup-external-link">
                                        <?= htmlspecialchars($step['externalLink']['label'] ?? 'Open link') ?>
                                        <i data-lucide="external-link" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>

                <?php if (!empty($guide['docs'])): ?>
                    <div class="tl-setup-guide__docs">
                        <span class="tl-setup-guide__docs-label"><i data-lucide="book-open" aria-hidden="true"></i> Official Documentation</span>
                        <?php foreach ($guide['docs'] as $doc): ?>
                            <a href="<?= htmlspecialchars($doc['url']) ?>" target="_blank" rel="noopener noreferrer">
                                <?= htmlspecialchars($doc['label']) ?> <i data-lucide="external-link" aria-hidden="true"></i>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
