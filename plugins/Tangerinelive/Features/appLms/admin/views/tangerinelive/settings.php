<?php

$configs = isset($configs) && is_array($configs) ? $configs : [];
$model = isset($model) ? $model : null;
$isCloudInstance = !empty($isCloudInstance);

?>

<?php echo getContentHeader('Tangerine Live Settings', [], 'Manage video conference provider configurations'); ?>

<div class="box">
    <div class="box-body">
        <?php echo Form::openForm('tangerinelive_settings_form', 'index.php?r=alms/tangerinelive/savesettings','','post','','','row g-4'); ?>

            <!-- General Settings -->
            <div class="col-12">
                <div class="fw-bold fs-5">General Settings</div>
            </div>

            <div class="col-md-6">
                <label class="form-label">Default Provider</label>
                <select class="form-select" name="option[tangerinelive_default_provider]">
                    <option value="">-- Select Provider --</option>
                    <option value="jitsimeet" <?= ($configs['tangerinelive_default_provider']['param_value'] ?? '') === 'jitsimeet' ? 'selected' : '' ?>>Jitsi Meet</option>
                    <option value="zoom" <?= ($configs['tangerinelive_default_provider']['param_value'] ?? '') === 'zoom' ? 'selected' : '' ?>>Zoom</option>
                    <option value="msteams" <?= ($configs['tangerinelive_default_provider']['param_value'] ?? '') === 'msteams' ? 'selected' : '' ?>>Microsoft Teams</option>
                </select>
                <small class="form-text text-muted">Default video conference provider for new meetings</small>
            </div>

            <?php if (!empty($isCloudInstance)): ?>
            <div class="col-md-6">
                <div class="form-check form-switch mt-4">
                    <input class="form-check-input" type="checkbox" id="allow_tenant_provider_fallback" name="option[tangerinelive_allow_tenant_provider_fallback]" value="on" <?= ($configs['tangerinelive_allow_tenant_provider_fallback']['param_value'] ?? 'off') === 'on' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="allow_tenant_provider_fallback">Allow tenants without their own configuration to use this default configuration</label>
                </div>
                <small class="form-text text-muted">
                    <strong>Off by default for security.</strong> When off, a cloud tenant that hasn't
                    configured its own Zoom/Teams credentials on the
                    <a href="index.php?r=alms/tangerinelive/providerconfig">Provider Configuration</a> page
                    simply has that provider unavailable — it never inherits this default configuration or
                    another tenant's. Only turn this on if you intend every tenant without its own
                    credentials to share this one.
                </small>
            </div>
            <?php endif; ?>

            <!-- Provider Toggles -->
            <div class="col-12">
                <div class="fw-bold fs-5 mt-4">Provider Status</div>
            </div>

            <div class="col-md-4">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="jitsimeet_enabled" name="option[tangerinelive_jitsimeet_enabled]" value="on" <?= ($configs['tangerinelive_jitsimeet_enabled']['param_value'] ?? 'on') === 'on' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="jitsimeet_enabled">Enable Jitsi Meet</label>
                </div>
            </div>

            <div class="col-md-4">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="zoom_enabled" name="option[tangerinelive_zoom_enabled]" value="on" <?= ($configs['tangerinelive_zoom_enabled']['param_value'] ?? 'on') === 'on' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="zoom_enabled">Enable Zoom</label>
                </div>
            </div>

            <div class="col-md-4">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="msteams_enabled" name="option[tangerinelive_msteams_enabled]" value="on" <?= ($configs['tangerinelive_msteams_enabled']['param_value'] ?? 'off') === 'on' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="msteams_enabled">Enable Microsoft Teams</label>
                </div>
            </div>

            <!-- Jitsi Meet Settings -->
            <div class="col-12">
                <div class="fw-bold fs-5 mt-4">Jitsi Meet Configuration</div>
            </div>

            <div class="col-md-6">
                <label class="form-label">Jitsi Domain</label>
                <input type="text" class="form-control" name="option[tangerinelive_jitsimeet_domain]" value="<?= htmlspecialchars($configs['tangerinelive_jitsimeet_domain']['param_value'] ?? '') ?>" placeholder="meet.jit.si">
                <small class="form-text text-muted">Leave empty to use default public Jitsi server</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">App ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_jitsimeet_app_id]" value="<?= htmlspecialchars($configs['tangerinelive_jitsimeet_app_id']['param_value'] ?? '') ?>" placeholder="Your app ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">API Key ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_jitsimeet_api_key_id]" value="<?= htmlspecialchars($configs['tangerinelive_jitsimeet_api_key_id']['param_value'] ?? '') ?>" placeholder="Your API key ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">App Secret</label>
                <textarea class="form-control" name="option[tangerinelive_jitsimeet_app_secret]" rows="3" placeholder="Your app secret"><?= htmlspecialchars($configs['tangerinelive_jitsimeet_app_secret']['param_value'] ?? '') ?></textarea>
            </div>

            <!-- Zoom Settings -->
            <div class="col-12">
                <div class="fw-bold fs-5 mt-4">Zoom Configuration</div>
            </div>

            <div class="col-md-6">
                <label class="form-label">Account ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_zoom_account_id]" value="<?= htmlspecialchars($configs['tangerinelive_zoom_account_id']['param_value'] ?? '') ?>" placeholder="Your Zoom account ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">Client ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_zoom_client_id]" value="<?= htmlspecialchars($configs['tangerinelive_zoom_client_id']['param_value'] ?? '') ?>" placeholder="Your Zoom client ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">Client Secret</label>
                <input type="password" class="form-control" name="option[tangerinelive_zoom_client_secret]" value="<?= htmlspecialchars($configs['tangerinelive_zoom_client_secret']['param_value'] ?? '') ?>" placeholder="Your Zoom client secret">
                <small class="form-text text-muted">Server-to-Server OAuth credential, used only for the Zoom REST API (creating/updating/deleting meetings).</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Meeting SDK Key</label>
                <input type="text" class="form-control" name="option[tangerinelive_zoom_sdk_key]" value="<?= htmlspecialchars($configs['tangerinelive_zoom_sdk_key']['param_value'] ?? '') ?>" placeholder="Your Zoom Meeting SDK key">
                <small class="form-text text-muted">Separate from the Client ID above. Used only to build the in-browser meeting join signature.</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Meeting SDK Secret</label>
                <input type="password" class="form-control" name="option[tangerinelive_zoom_sdk_secret]" value="<?= htmlspecialchars($configs['tangerinelive_zoom_sdk_secret']['param_value'] ?? '') ?>" placeholder="Your Zoom Meeting SDK secret">
                <small class="form-text text-muted">Never sent to the browser. Used server-side only to compute the HMAC signature.</small>
            </div>

            <!-- Microsoft Teams Settings -->
            <div class="col-12">
                <div class="fw-bold fs-5 mt-4">Microsoft Teams Configuration (Default / Enterprise)</div>
                <small class="form-text text-muted mb-2">
                    This is the default Microsoft Teams configuration, used when a cloud tenant
                    hasn't configured its own credentials, and as the only configuration on a
                    standard (non-cloud) install. Cloud tenants can configure their own Teams
                    credentials, isolated from other tenants, on the
                    <a href="index.php?r=alms/tangerinelive/providerconfig">Provider Configuration</a> page.
                </small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Microsoft Tenant ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_msteams_tenant_id]" value="<?= htmlspecialchars($configs['tangerinelive_msteams_tenant_id']['param_value'] ?? '') ?>" placeholder="Your Microsoft Entra tenant ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">Client ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_msteams_client_id]" value="<?= htmlspecialchars($configs['tangerinelive_msteams_client_id']['param_value'] ?? '') ?>" placeholder="Your Entra app registration's client ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">Client Secret</label>
                <input type="password" class="form-control" name="option[tangerinelive_msteams_client_secret]" value="<?= htmlspecialchars($configs['tangerinelive_msteams_client_secret']['param_value'] ?? '') ?>" placeholder="Your Entra app registration's client secret">
                <small class="form-text text-muted">Used for the OAuth2 client-credentials grant against Microsoft Graph.</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">Default Organizer</label>
                <input type="text" class="form-control" name="option[tangerinelive_msteams_default_organizer]" value="<?= htmlspecialchars($configs['tangerinelive_msteams_default_organizer']['param_value'] ?? '') ?>" placeholder="e.g. teams-organizer@yourcompany.com">
                <small class="form-text text-muted">
                    Used when a meeting's creator has no matching Microsoft 365 account. A Microsoft 365
                    user's email/UPN; this account must be covered by the Graph application access policy
                    your Microsoft 365 admin grants (see the Phase 2 report for details).
                </small>
            </div>

            <!-- Form Footer -->
            <div class="col-12 d-flex gap-2 justify-content-end mt-4">
                <a href="index.php?r=alms/dashboard/show" class="forma-button forma-button-v1">Cancel</a>
                <button type="submit" class="forma-button">Save Settings</button>
            </div>
        <?php echo Form::closeForm(); ?>
    </div>
</div>

<style>
    .form-text {
        display: block;
        margin-top: 0.25rem;
        font-size: 0.875em;
    }
</style>

