<?php

$overview = isset($overview) && is_array($overview) ? $overview : [];
$defaultProvider = (string)($overview['default_provider'] ?? 'jitsimeet');
$allowTenantFallback = !empty($overview['allow_tenant_provider_fallback']);
$providers = isset($overview['providers']) && is_array($overview['providers']) ? $overview['providers'] : [];

$isCloud = isCloudInstance();
$canModify = !empty($canModify);

$providerMeta = [
    'jitsimeet' => [
        'label' => 'Jitsi Meet',
        'description' => 'Open source video conferencing solution.',
        'icon' => 'jitsi.svg',
        'iconClass' => 'tl-provider-icon--jitsi',
    ],
    'zoom' => [
        'label' => 'Zoom',
        'description' => 'Enterprise video conferencing with advanced features.',
        'icon' => 'zoom.svg',
        'iconClass' => 'tl-provider-icon--zoom',
    ],
    'msteams' => [
        'label' => 'Microsoft Teams',
        'description' => 'Microsoft 365 integrated video conferencing.',
        'icon' => 'microsoft-teams.svg',
        'iconClass' => 'tl-provider-icon--msteams',
    ],
];

$imagesBase = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/images/providers/';

?>

<?php
$breadcrumbs = [['label' => 'Tangerine Live']];
echo getContentHeader('Tangerine Live Settings', $breadcrumbs, 'Manage video conference providers and default settings'); ?>

<!-- General Settings -->
<div class="tl-provider-card">
    <div class="tl-provider-card__body">
        <div class="tl-general-row">
            <span class="tl-provider-icon tl-provider-icon--neutral" aria-hidden="true"><i data-lucide="settings"></i></span>
            <div class="tl-general-row__text">
                <div class="tl-section-heading" style="margin-bottom:0;">Default Provider</div>
                <div class="tl-section-subtext" style="margin-bottom:0;">Select the default video conference provider for new meetings.</div>
            </div>
            <div class="tl-general-row__control" id="tl-general-settings" data-savegeneral-url="index.php?r=alms/tangerinelive/savegeneral" data-authentic-request="<?= htmlspecialchars(Util::getSignature()) ?>">
                <label class="form-label" for="default_provider" style="margin-bottom:.25rem;">Default Provider</label>
                <div class="tl-autosave-field">
                    <select class="form-select" id="default_provider" data-autosave-field="default_provider" <?= $canModify ? '' : 'disabled' ?>>
                        <?php foreach ($providerMeta as $key => $meta): ?>
                            <?php $ready = !empty($providers[$key]['enabled']) && !empty($providers[$key]['configured']); ?>
                            <option value="<?= htmlspecialchars($key) ?>" <?= $defaultProvider === $key ? 'selected' : '' ?> <?= (!$ready && $defaultProvider !== $key) ? 'disabled' : '' ?>>
                                <?= htmlspecialchars($meta['label']) ?><?= $ready ? '' : ' (not available)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="tl-autosave-status" data-autosave-status="default_provider"></span>
                </div>

                <?php if ($isCloud): ?>
                <div class="tl-toggle form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" id="allow_tenant_provider_fallback" data-autosave-field="allow_tenant_provider_fallback" data-provider-toggle="tenant_fallback" <?= $allowTenantFallback ? 'checked' : '' ?> <?= $canModify ? '' : 'disabled' ?>>
                    <label class="form-check-label" for="allow_tenant_provider_fallback" data-toggle-label="tenant_fallback"><?= $allowTenantFallback ? 'Enabled' : 'Disabled' ?></label>
                    <span class="tl-autosave-status" data-autosave-status="allow_tenant_provider_fallback"></span>
                </div>
                <small class="form-text text-muted">
                    <strong>Off by default for security.</strong> When off, a cloud tenant without its own Zoom/Teams
                    configuration simply has that provider unavailable — it never inherits the default configuration.
                </small>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Providers -->
<div class="mb-2 mt-4">
    <div class="tl-section-heading">Video Conference Providers</div>
    <div class="tl-section-subtext">Configure each provider and enable the ones you want to make available to users.</div>
</div>

<?php foreach ($providerMeta as $key => $meta): ?>
    <?php
    $status = $providers[$key] ?? ['enabled' => false, 'configured' => false];
    $enabled = !empty($status['enabled']);
    $configured = !empty($status['configured']);
    ?>
    <div class="tl-provider-card tl-provider-card--overview">
        <div class="tl-provider-card__body tl-provider-card__body--row">
            <div class="tl-provider-card__identity">
                <span class="tl-provider-icon <?= htmlspecialchars($meta['iconClass']) ?>" aria-hidden="true">
                    <img src="<?= htmlspecialchars($imagesBase . $meta['icon']) ?>" alt="" width="32" height="32">
                </span>
                <div>
                    <div class="tl-provider-card__title"><?= htmlspecialchars($meta['label']) ?></div>
                    <div class="tl-provider-card__description"><?= htmlspecialchars($meta['description']) ?></div>
                    <div class="tl-badge-row">
                        <span class="tl-status-badge <?= $enabled ? 'tl-status-badge--on' : 'tl-status-badge--off' ?>">
                            <i data-lucide="<?= $enabled ? 'circle-check' : 'circle-minus' ?>"></i><?= $enabled ? 'Enabled' : 'Disabled' ?>
                        </span>
                        <span class="tl-status-badge <?= $configured ? 'tl-status-badge--info' : 'tl-status-badge--off' ?>">
                            <i data-lucide="settings"></i><?= $configured ? 'Configured' : 'Not configured' ?>
                        </span>
                    </div>
                </div>
            </div>
            <?php if ($canModify): ?>
            <a href="index.php?r=alms/tangerinelive/providerconfig&provider=<?= htmlspecialchars($key) ?>" class="tl-configure-btn">
                <i data-lucide="settings"></i>
                Configure
                <i data-lucide="arrow-right"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>

<div class="tl-about-panel">
    <span class="tl-about-panel__icon" aria-hidden="true"><i data-lucide="info"></i></span>
    <div>
        <div class="tl-about-panel__title">About Provider Configuration</div>
        <div class="tl-about-panel__text">Each provider can be configured individually. Click Configure to manage credentials, test the connection, and enable or disable the provider.</div>
    </div>
</div>
