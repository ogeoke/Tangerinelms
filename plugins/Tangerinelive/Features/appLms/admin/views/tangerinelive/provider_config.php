<?php

$zoomConfig = isset($zoomConfig) && is_array($zoomConfig) ? $zoomConfig : ['enabled' => false, 'config' => [], 'secret_fields_set' => []];
$teamsConfig = isset($teamsConfig) && is_array($teamsConfig) ? $teamsConfig : ['enabled' => false, 'config' => [], 'secret_fields_set' => []];
$isCloudInstance = !empty($isCloudInstance);

$zc = $zoomConfig['config'] ?? [];
$zs = $zoomConfig['secret_fields_set'] ?? [];
$tc = $teamsConfig['config'] ?? [];
$ts = $teamsConfig['secret_fields_set'] ?? [];

$secretPlaceholder = static function (array $secretFieldsSet, string $key): string {
    return !empty($secretFieldsSet[$key]) ? '••••••••  (leave blank to keep)' : 'Not set';
};

?>

<?php echo getContentHeader('Provider Configuration', [
    ['label' => 'Tangerine Live Settings', 'url' => 'index.php?r=alms/tangerinelive/settings'],
    ['label' => 'Provider Configuration'],
], 'Tenant-scoped Zoom and Microsoft Teams credentials'); ?>

<div class="alert alert-info mb-4">
    <i data-lucide="info" class="me-2"></i>
    <?php if ($isCloudInstance): ?>
        This page manages <strong>your tenant's own</strong> Zoom and Microsoft Teams credentials,
        isolated from every other tenant on this platform. If a provider isn't configured here, it is
        simply unavailable for your tenant's meetings — it does <strong>not</strong> fall back to the
        platform's default configuration or another tenant's, unless a platform administrator has
        explicitly enabled that on the
        <a href="index.php?r=alms/tangerinelive/settings">Tangerine Live Settings</a> page.
    <?php else: ?>
        This is a standard (non-cloud) install, so this page manages the same default/enterprise
        configuration as the Zoom section of the
        <a href="index.php?r=alms/tangerinelive/settings">Tangerine Live Settings</a> page. Values saved
        here take precedence over that page's Zoom fields when both are set.
    <?php endif; ?>
</div>

<?php echo Form::openForm('tangerinelive_provider_config_form', 'index.php?r=alms/tangerinelive/saveproviderconfig', '', 'post', '', '', 'row g-4'); ?>

    <!-- Zoom -->
    <div class="col-12">
        <div class="box mb-0">
            <div class="box-header with-border d-flex justify-content-between align-items-center">
                <h3 class="box-title">Zoom</h3>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="provider_enabled_zoom" name="provider_enabled[zoom]" value="1" <?= !empty($zoomConfig['enabled']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="provider_enabled_zoom">Enabled</label>
                </div>
            </div>
            <div class="box-body row g-3">

                <div class="col-md-6">
                    <label class="form-label">Account ID</label>
                    <input type="text" class="form-control" name="provider_config[zoom][account_id]" value="<?= htmlspecialchars((string)($zc['account_id'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Client ID</label>
                    <input type="text" class="form-control" name="provider_config[zoom][client_id]" value="<?= htmlspecialchars((string)($zc['client_id'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Client Secret</label>
                    <input type="password" class="form-control" name="provider_secret[zoom][client_secret]" value="" placeholder="<?= htmlspecialchars($secretPlaceholder($zs, 'client_secret')) ?>">
                    <small class="form-text text-muted">Server-to-Server OAuth credential.</small>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Meeting SDK Key</label>
                    <input type="text" class="form-control" name="provider_config[zoom][sdk_key]" value="<?= htmlspecialchars((string)($zc['sdk_key'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Meeting SDK Secret</label>
                    <input type="password" class="form-control" name="provider_secret[zoom][sdk_secret]" value="" placeholder="<?= htmlspecialchars($secretPlaceholder($zs, 'sdk_secret')) ?>">
                    <small class="form-text text-muted">Used server-side only to compute the join signature.</small>
                </div>

                <div class="col-12 d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary tl-test-connection" data-provider="zoom">
                        <i data-lucide="plug-zap" class="me-1"></i>
                        Test Connection
                    </button>
                    <span class="tl-test-result" data-provider-result="zoom"></span>
                </div>

            </div>
        </div>
    </div>

    <!-- Microsoft Teams -->
    <div class="col-12">
        <div class="box mb-0">
            <div class="box-header with-border d-flex justify-content-between align-items-center">
                <h3 class="box-title">Microsoft Teams</h3>
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="provider_enabled_msteams" name="provider_enabled[msteams]" value="1" <?= !empty($teamsConfig['enabled']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="provider_enabled_msteams">Enabled</label>
                </div>
            </div>
            <div class="box-body row g-3">

                <div class="col-md-6">
                    <label class="form-label">Microsoft Tenant ID</label>
                    <input type="text" class="form-control" name="provider_config[msteams][ms_tenant_id]" value="<?= htmlspecialchars((string)($tc['ms_tenant_id'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Client ID</label>
                    <input type="text" class="form-control" name="provider_config[msteams][client_id]" value="<?= htmlspecialchars((string)($tc['client_id'] ?? '')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Client Secret</label>
                    <input type="password" class="form-control" name="provider_secret[msteams][client_secret]" value="" placeholder="<?= htmlspecialchars($secretPlaceholder($ts, 'client_secret')) ?>">
                    <small class="form-text text-muted">Used for the OAuth2 client-credentials grant against Microsoft Graph.</small>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Default Organizer</label>
                    <input type="text" class="form-control" name="provider_config[msteams][default_organizer]" value="<?= htmlspecialchars((string)($tc['default_organizer'] ?? '')) ?>" placeholder="e.g. teams-organizer@yourcompany.com">
                    <small class="form-text text-muted">Used when a meeting's creator has no matching Microsoft 365 account.</small>
                </div>

                <div class="col-12 d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary tl-test-connection" data-provider="msteams">
                        <i data-lucide="plug-zap" class="me-1"></i>
                        Test Connection
                    </button>
                    <span class="tl-test-result" data-provider-result="msteams"></span>
                </div>

            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2 justify-content-end">
        <a href="index.php?r=alms/tangerinelive/settings" class="forma-button forma-button-v1">Cancel</a>
        <button type="submit" class="forma-button">Save Provider Configuration</button>
    </div>

<?php echo Form::closeForm(); ?>

<style>
    .tl-test-result[data-status="connected"] { color: var(--color-success, #2e7d32); }
    .tl-test-result[data-status="error"],
    .tl-test-result[data-status="authentication_failed"],
    .tl-test-result[data-status="application_access_policy_missing_or_insufficient_permissions"],
    .tl-test-result[data-status="organizer_not_found"],
    .tl-test-result[data-status="graph_unavailable"] { color: var(--color-danger, #c62828); }
    .tl-test-result[data-status="configuration_missing"],
    .tl-test-result[data-status="rate_limited"] { color: var(--color-warning, #b26a00); }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var buttons = document.querySelectorAll('.tl-test-connection');

    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            var provider = button.getAttribute('data-provider');
            var resultEl = document.querySelector('.tl-test-result[data-provider-result="' + provider + '"]');
            var form = document.getElementById('tangerinelive_provider_config_form');
            if (!form || !resultEl) {
                return;
            }

            button.disabled = true;
            resultEl.removeAttribute('data-status');
            resultEl.textContent = 'Testing...';

            var formData = new FormData(form);
            formData.append('provider', provider);

            fetch('index.php?r=alms/tangerinelive/testconnection', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    var status = data && data.status ? data.status : 'error';
                    var message = data && data.message ? data.message : 'Unexpected response.';
                    resultEl.setAttribute('data-status', status);
                    resultEl.textContent = (status === 'connected' ? 'Connected: ' : 'Failed: ') + message;
                })
                .catch(function () {
                    resultEl.setAttribute('data-status', 'error');
                    resultEl.textContent = 'Failed: network error while testing the connection.';
                })
                .finally(function () {
                    button.disabled = false;
                });
        });
    });
});
</script>
