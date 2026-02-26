<div class="content-header">
    <div class="row align-items-center mb-3">
        <div class="col-md-6">
            <h2 class="mb-0 header-title">
                <i class="fa fa-cog"></i>
                AI Settings
            </h2>
        </div>

        <div class="col-md-6 text-right">
            <a href="index.php?r=alms/aichatbot/show"
               class="forma-button forma-button-v1">
                <i class="fa fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>
    </div>
</div>

<hr>

<div class="box">
    <div class="box-body">

        <?php echo Form::openForm('ai_settings_form', 'index.php?r=alms/aichatbot/savesettings', false, false) ?>
            <div class="mb-3">
                <label class="form-label">API Key</label>

                <div class="input-group">
                    <input type="password"
                           name="option[aichatbot_api_key]"
                           id="apiKeyField"
                           value="<?php echo htmlspecialchars($api_key); ?>"
                           class="form-control"
                           placeholder="Enter API key">

                    <button type="button"
                            class="forma-button"
                            id="toggleApiKey"
                            title="Show/Hide API Key">
                        <i class="fa fa-eye"></i>
                    </button>
                </div>

                <small class="text-muted">
                    Leave blank if using local AI endpoint without authentication.
                </small>
            </div>

            <div class="mb-3">
                <label class="form-label">API Endpoint</label>
                <input type="text"
                       name="option[aichatbot_api_endpoint]"
                       value="<?php echo htmlspecialchars($endpoint); ?>"
                       class="form-control"
                       placeholder="https://api.openai.com/v1">
            </div>

            <div class="mb-3">
                <label class="form-label">Model</label>
                <input type="text"
                       name="option[aichatbot_model]"
                       value="<?php echo htmlspecialchars($model); ?>"
                       class="form-control"
                       placeholder="gpt-4o-mini or text-embedding-3-small">
            </div>

            <div class="mt-4">
                <button type="submit" class="forma-button">
                    <i class="fa fa-save"></i> Save Settings
                </button>

                <a href="index.php?r=alms/aichatbot/testconnection"
                   class="forma-button forma-button-v1">
                    <i class="fa fa-plug"></i> Test Connection
                </a>
            </div>

            <?php echo Form::closeForm(); ?>

    </div>
</div>

<script>
    document.getElementById('toggleApiKey').addEventListener('click', function () {

        const input = document.getElementById('apiKeyField');
        const icon = this.querySelector('i');

        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }

    });
</script>