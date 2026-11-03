<?php

$provider = isset($provider) ? (string)$provider : '';
$providerData = isset($providerData) && is_array($providerData) ? $providerData : ['enabled' => false, 'config' => [], 'secret_fields_set' => []];

$config = $providerData['config'] ?? [];
$secretsSet = $providerData['secret_fields_set'] ?? [];
$enabled = !empty($providerData['enabled']);

$imagesBase = \Tangerine365\lib\Get::rel_path('base') . '/plugins/Tangerinelive/Features/appLms/admin/views/tangerinelive/images/providers/';

$meta = [
    'jitsimeet' => [
        'label' => 'Jitsi Meet',
        'heading' => 'Jitsi Meet Configuration',
        'subtitle' => 'Configure your Jitsi Meet integration and meeting credentials.',
        'description' => 'Open source video conferencing solution.',
        'icon' => 'jitsi.svg',
        'iconClass' => 'tl-provider-icon--jitsi',
    ],
    'zoom' => [
        'label' => 'Zoom',
        'heading' => 'Zoom Configuration',
        'subtitle' => 'Configure your Zoom integration and meeting credentials.',
        'description' => 'Enterprise video conferencing with advanced features.',
        'icon' => 'zoom.svg',
        'iconClass' => 'tl-provider-icon--zoom',
    ],
    'msteams' => [
        'label' => 'Microsoft Teams',
        'heading' => 'Microsoft Teams Configuration',
        'subtitle' => 'Configure your Microsoft Teams integration and meeting credentials.',
        'description' => 'Microsoft 365 integrated video conferencing.',
        'icon' => 'microsoft-teams.svg',
        'iconClass' => 'tl-provider-icon--msteams',
    ],
][$provider] ?? null;

if ($meta === null) {
    echo getContentHeader('Provider Configuration', [], '');
    echo '<div class="alert alert-danger">Unknown provider.</div>';
    return;
}

$secretPlaceholder = static function (array $secretsSet, string $key): string {
    return !empty($secretsSet[$key]) ? '••••••••••••••••••••  ' : 'Not set';
};

?>

<?php echo getContentHeader(
    $meta['heading'],
    [
        ['label' => 'Tangerine Live Settings', 'url' => 'index.php?r=alms/tangerinelive/show'],
        ['label' => $meta['label'] . ' Configuration'],
    ],
    $meta['subtitle'],
    [
        [
            'label' => 'Back to Providers',
            'url' => 'index.php?r=alms/tangerinelive/show',
            'class' => 'tl-configure-btn',
            'icon' => '<i data-lucide="chevron-left"></i>',
        ],
    ]
); ?>

<?php echo Form::openForm('tangerinelive_provider_form', 'index.php?r=alms/tangerinelive/saveproviderconfig', '', 'post', '', '', ''); ?>
<input type="hidden" name="provider" value="<?= htmlspecialchars($provider) ?>">

<!-- Provider header -->
<div class="tl-provider-card" data-provider-card="<?= htmlspecialchars($provider) ?>">
    <div class="tl-provider-card__body tl-provider-card__body--row">
        <div class="tl-provider-card__identity">
            <span class="tl-provider-icon <?= htmlspecialchars($meta['iconClass']) ?>" aria-hidden="true">
                <img src="<?= htmlspecialchars($imagesBase . $meta['icon']) ?>" alt="" width="26" height="26">
            </span>
            <div>
                <div class="tl-provider-card__title"><?= htmlspecialchars($meta['label']) ?></div>
                <div class="tl-provider-card__description"><?= htmlspecialchars($meta['description']) ?></div>
            </div>
        </div>
        <div class="tl-toggle-col">
            <div class="tl-toggle form-check form-switch">
                <input class="form-check-input" type="checkbox" id="provider_enabled" name="enabled" value="1" data-provider-toggle="<?= htmlspecialchars($provider) ?>" <?= $enabled ? 'checked' : '' ?>>
                <label class="form-check-label" for="provider_enabled" data-toggle-label="<?= htmlspecialchars($provider) ?>"><?= $enabled ? 'Enabled' : 'Disabled' ?></label>
            </div>
            <small class="form-text text-muted">When enabled, <?= htmlspecialchars($meta['label']) ?> will be available for meetings.</small>
        </div>
    </div>
</div>

<?php if ($provider === 'jitsimeet'): ?>

    <div class="tl-provider-card">
        <div class="tl-provider-card__body">
            <div class="tl-section-heading">Jitsi Server Configuration</div>
            <div class="tl-section-subtext">These settings are used to connect to your self-hosted or public Jitsi server.</div>

            <div class="tl-field-grid">
                <div class="tl-field--full">
                    <label class="form-label" for="jitsi_domain">Jitsi Domain</label>
                    <input type="text" class="form-control" id="jitsi_domain" name="config[domain]" value="<?= htmlspecialchars((string)($config['domain'] ?? '')) ?>" placeholder="meet.yourdomain.com">
                    <small class="form-text text-muted">Leave empty to use the default public Jitsi server (meet.jit.si).</small>
                </div>
                <div>
                    <label class="form-label" for="jitsi_app_id">App ID</label>
                    <input type="text" class="form-control" id="jitsi_app_id" name="config[app_id]" value="<?= htmlspecialchars((string)($config['app_id'] ?? '')) ?>" placeholder="Your Jitsi App ID (optional)">
                    <small class="form-text text-muted">The application ID for JWT authentication (if enabled).</small>
                </div>
                <div>
                    <label class="form-label" for="jitsi_api_key_id">API Key ID</label>
                    <input type="text" class="form-control" id="jitsi_api_key_id" name="config[api_key_id]" value="<?= htmlspecialchars((string)($config['api_key_id'] ?? '')) ?>" placeholder="Your Jitsi API Key ID (optional)">
                    <small class="form-text text-muted">The API Key ID for JWT authentication (if enabled).</small>
                </div>
                <div class="tl-field--full">
                    <label class="form-label" for="jitsi_app_secret">App Secret</label>
                    <input type="password" class="form-control" id="jitsi_app_secret" name="secret[app_secret]" value="" placeholder="<?= htmlspecialchars($secretPlaceholder($secretsSet, 'app_secret')) ?>">
                    <small class="form-text text-muted">Your Jitsi App Secret (private key). Leave blank to keep the existing value.</small>
                </div>
            </div>

            <div class="tl-info-box">
                <i data-lucide="info" aria-hidden="true"></i>
                <div>
                    <div class="tl-info-box__title">About Jitsi Configuration</div>
                    <p class="mb-0">Jitsi Meet can be used with the public Jitsi server (meet.jit.si) or your own self-hosted
                    instance. App ID, API Key and App Secret are optional and only required if you have enabled JWT
                    authentication on your Jitsi server.</p>
                </div>
            </div>
        </div>
    </div>

<?php elseif ($provider === 'zoom'): ?>

    <div class="tl-provider-card">
        <div class="tl-provider-card__body">
            <div class="tl-section-heading">Server-to-Server OAuth</div>
            <div class="tl-section-subtext">These credentials are used by TangerineLive to create, update and delete Zoom meetings using the Zoom REST API.</div>

            <div class="tl-field-grid">
                <div>
                    <label class="form-label" for="zoom_account_id">Account ID</label>
                    <input type="text" class="form-control" id="zoom_account_id" name="config[account_id]" value="<?= htmlspecialchars((string)($config['account_id'] ?? '')) ?>" placeholder="Your Zoom Account ID">
                    <small class="form-text text-muted">Your Zoom Account ID from the Zoom Marketplace.</small>
                </div>
                <div>
                    <label class="form-label" for="zoom_client_id">Client ID</label>
                    <input type="text" class="form-control" id="zoom_client_id" name="config[client_id]" value="<?= htmlspecialchars((string)($config['client_id'] ?? '')) ?>" placeholder="Your Zoom Client ID">
                    <small class="form-text text-muted">Your Zoom OAuth Client ID from the Zoom Marketplace.</small>
                </div>
                <div class="tl-field--full">
                    <label class="form-label" for="zoom_client_secret">Client Secret</label>
                    <input type="password" class="form-control" id="zoom_client_secret" name="secret[client_secret]" value="" placeholder="<?= htmlspecialchars($secretPlaceholder($secretsSet, 'client_secret')) ?>">
                    <small class="form-text text-muted">Your Zoom OAuth Client Secret. Leave blank to keep the existing value.</small>
                </div>
            </div>
        </div>
    </div>

    <div class="tl-provider-card">
        <div class="tl-provider-card__body">
            <div class="tl-section-heading">Meeting SDK</div>
            <div class="tl-section-subtext">These credentials are used server-side to generate the signature required by the in-browser Zoom Meeting SDK.</div>

            <div class="tl-field-grid">
                <div>
                    <label class="form-label" for="zoom_sdk_key">Meeting SDK Key</label>
                    <input type="text" class="form-control" id="zoom_sdk_key" name="config[sdk_key]" value="<?= htmlspecialchars((string)($config['sdk_key'] ?? '')) ?>" placeholder="Your Zoom Meeting SDK Key">
                    <small class="form-text text-muted">Your Zoom Meeting SDK Key.</small>
                </div>
                <div>
                    <label class="form-label" for="zoom_sdk_secret">Meeting SDK Secret</label>
                    <input type="password" class="form-control" id="zoom_sdk_secret" name="secret[sdk_secret]" value="" placeholder="<?= htmlspecialchars($secretPlaceholder($secretsSet, 'sdk_secret')) ?>">
                    <small class="form-text text-muted">Your Zoom Meeting SDK Secret. Leave blank to keep the existing value.</small>
                </div>
            </div>

            <div class="tl-info-box">
                <i data-lucide="info" aria-hidden="true"></i>
                <div>
                    <div class="tl-info-box__title">Important</div>
                    <p class="mb-0">Meeting SDK credentials are separate from the Server-to-Server OAuth credentials above.
                    Both sets are required for full functionality. The Meeting SDK Secret is used server-side only — it is
                    never sent to the browser.</p>
                </div>
            </div>
        </div>
    </div>

<?php elseif ($provider === 'msteams'): ?>

    <div class="tl-provider-card">
        <div class="tl-provider-card__body">
            <div class="tl-section-heading">Microsoft Graph Configuration</div>
            <div class="tl-section-subtext">These credentials are used to authenticate TangerineLive with Microsoft Graph to create, update and delete Teams meetings.</div>

            <div class="tl-field-grid">
                <div>
                    <label class="form-label" for="teams_tenant_id">Microsoft Tenant ID</label>
                    <input type="text" class="form-control" id="teams_tenant_id" name="config[ms_tenant_id]" value="<?= htmlspecialchars((string)($config['ms_tenant_id'] ?? '')) ?>" placeholder="your-tenant-id-guid-here">
                    <small class="form-text text-muted">Your Microsoft Entra tenant ID (Directory ID).</small>
                </div>
                <div>
                    <label class="form-label" for="teams_client_id">Client ID</label>
                    <input type="text" class="form-control" id="teams_client_id" name="config[client_id]" value="<?= htmlspecialchars((string)($config['client_id'] ?? '')) ?>" placeholder="your-client-id-guid-here">
                    <small class="form-text text-muted">Your Entra app registration's client ID.</small>
                </div>
                <div class="tl-field--full">
                    <label class="form-label" for="teams_client_secret">Client Secret</label>
                    <input type="password" class="form-control" id="teams_client_secret" name="secret[client_secret]" value="" placeholder="<?= htmlspecialchars($secretPlaceholder($secretsSet, 'client_secret')) ?>">
                    <small class="form-text text-muted">Your Entra app registration's client secret. Leave blank to keep the existing value.</small>
                </div>
            </div>
        </div>
    </div>

    <div class="tl-provider-card">
        <div class="tl-provider-card__body">
            <div class="tl-section-heading">Default Organizer</div>
            <div class="tl-section-subtext">Used when the meeting creator cannot be mapped to an eligible Microsoft 365 user, or when a specific organizer is required.</div>

            <div class="tl-field-grid">
                <div class="tl-field--full">
                    <label class="form-label" for="teams_default_organizer">Default Organizer</label>
                    <input type="text" class="form-control" id="teams_default_organizer" name="config[default_organizer]" value="<?= htmlspecialchars((string)($config['default_organizer'] ?? '')) ?>" placeholder="teams-organizer@yourcompany.com">
                    <small class="form-text text-muted">Use a Microsoft 365 user's email address. This account must have an appropriate Microsoft 365/Teams license and be authorized for application access.</small>
                </div>
            </div>

            <div class="tl-info-box">
                <i data-lucide="info" aria-hidden="true"></i>
                <div>
                    <div class="tl-info-box__title">Important</div>
                    <p class="mb-1">Your Microsoft Entra application must have the following application permission:</p>
                    <ul class="mb-1">
                        <li><code>OnlineMeetings.ReadWrite.All</code></li>
                    </ul>
                    <p class="mb-1">If you plan to use attendance reports, also add:</p>
                    <ul class="mb-1">
                        <li><code>OnlineMeetingArtifact.Read.All</code></li>
                    </ul>
                    <p class="mb-0">Both permissions must be granted tenant-wide admin consent, and the application access
                    policy must authorize this app to act for the organizer.</p>
                </div>
            </div>
        </div>
    </div>

<?php endif; ?>

<?php
$setupGuides = include __DIR__ . '/setup_guides.php';
$guide = $setupGuides[$provider] ?? null;
if ($guide !== null):
    $providerLabel = $meta['label'];
    include __DIR__ . '/setup_instructions.php';
endif;
?>

<!-- Test Connection -->
<div class="tl-provider-card">
    <div class="tl-provider-card__body">
        <div class="tl-section-heading">Test Connection</div>
        <div class="tl-section-subtext">Verify that your <?= htmlspecialchars($meta['label']) ?> settings are correct and that TangerineLive can connect<?= $provider === 'jitsimeet' ? ' to your Jitsi server' : ($provider === 'msteams' ? ' to Microsoft Graph' : ' to Zoom') ?>.</div>

        <div class="tl-test-connection-row">
            <button type="button" class="tl-test-connection" data-provider="<?= htmlspecialchars($provider) ?>">
                <i data-lucide="plug"></i>
                <span class="tl-test-connection__label">Test Connection</span>
            </button>
            <span class="tl-test-result" data-provider-result="<?= htmlspecialchars($provider) ?>"></span>
        </div>
    </div>
</div>

<!-- Footer -->
<div class="d-flex gap-2 justify-content-end mt-4 mb-4">
    <a href="index.php?r=alms/tangerinelive/show" class="forma-button forma-button-v1">Cancel</a>
    <button type="submit" class="forma-button">Save Changes</button>
</div>

<?php echo Form::closeForm(); ?>
