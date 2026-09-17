<?php

$configs = isset($configs) && is_array($configs) ? $configs : [];
$model = isset($model) ? $model : null;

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
                <div class="fw-bold fs-5 mt-4">Microsoft Teams Configuration</div>
            </div>

            <div class="col-md-6">
                <label class="form-label">Tenant ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_msteams_tenant_id]" value="<?= htmlspecialchars($configs['tangerinelive_msteams_tenant_id']['param_value'] ?? '') ?>" placeholder="Your Azure tenant ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">Client ID</label>
                <input type="text" class="form-control" name="option[tangerinelive_msteams_client_id]" value="<?= htmlspecialchars($configs['tangerinelive_msteams_client_id']['param_value'] ?? '') ?>" placeholder="Your Azure client ID">
            </div>

            <div class="col-md-6">
                <label class="form-label">Client Secret</label>
                <input type="password" class="form-control" name="option[tangerinelive_msteams_client_secret]" value="<?= htmlspecialchars($configs['tangerinelive_msteams_client_secret']['param_value'] ?? '') ?>" placeholder="Your Azure client secret">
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

