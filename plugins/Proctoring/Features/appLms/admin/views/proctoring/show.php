<div class="title_block">
    <h1><a href="index.php?r=alms/proctoring/show">Proctoring Configuration</a></h1>
</div>
<div class="std_block proc-page">
    <?php $active = 'settings'; include __DIR__ . '/tabs.php'; ?>
    <div id="global_conf" class="tabs-wrapper">
        <div class="tab-content app-card_shadow py-5">
            <div class="row">
                <?php echo Form::openForm('proctoring_config_form', 'index.php?r=alms/proctoring/saveconfig') ?>
                <input type="hidden" id="active_tab" name="active_tab" value="<?php echo $regroup;?>">
                <div class="col-md-12">
                    <div class="row">
                        <?php
                            if(!empty($configs)){
                                foreach($configs as $param => $config){
                                    if(!in_array($param, ['Proctoring_rules','Proctoring_violation_interval','Proctoring_violation_action','Proctoring_violation_limit','Proctoring_retention_days','Proctoring_retention_warn_days','Proctoring_storage_limit_mb'])){
                                        echo '
                                        <div class="col-xs-12 col-sm-6">
                                            <div class="form-group d-flex flex-column">
                                                <label for="'.$config['param_name'].'">'.Lang::t('_'.strtoupper($config['param_name']), 'standard').'</label>'
                                            .$model->printSelectBox($config['param_name'],$config['param_value'])
                                        .'</div></div>';
                                    }
                                }
                            }
                        ?>
                        <div class="col-xs-12 col-sm-6">
                            <div class="form-group d-flex flex-column">
                                <label for="Proctoring_violation_interval">Violation Reporting Interval</label>
                                <input type="text" id="Proctoring_violation_interval" name="option[Proctoring_violation_interval]" class="form-control" value="<?php echo isset($configs['Proctoring_violation_interval']['param_value']) ? $configs['Proctoring_violation_interval']['param_value'] : '' ?>" />
                            </div>
                        </div>
                        <div class="col-xs-12 col-sm-6">
                            <div class="form-group d-flex flex-column">
                                <label for="Proctoring_retention_days">Days a recording is kept after the test</label>
                                <input type="number" min="7" max="3650" id="Proctoring_retention_days" name="option[Proctoring_retention_days]" class="form-control" value="<?php echo (int) ($configs['Proctoring_retention_days']['param_value'] ?? 90); ?>" />
                                <small>After this many days the video is deleted (the violations of the attempt stay). You can download a recording first, or keep it, in the Attempts tab. Default 90.</small>
                            </div>
                        </div>
                        <div class="col-xs-12 col-sm-6">
                            <div class="form-group d-flex flex-column">
                                <label for="Proctoring_retention_warn_days">Warn the administrators this many days before</label>
                                <input type="number" min="0" max="90" id="Proctoring_retention_warn_days" name="option[Proctoring_retention_warn_days]" class="form-control" value="<?php echo (int) ($configs['Proctoring_retention_warn_days']['param_value'] ?? 14); ?>" />
                                <small>An e-mail and a notice on the Attempts tab. 0 means no warning.</small>
                            </div>
                        </div>
<?php if (!(function_exists('isCloudInstance') && isCloudInstance())) { ?>
                        <div class="col-xs-12 col-sm-6">
                            <div class="form-group d-flex flex-column">
                                <label for="Proctoring_storage_limit_mb">Space for recordings (megabytes)</label>
                                <input type="number" min="0" id="Proctoring_storage_limit_mb" name="option[Proctoring_storage_limit_mb]" class="form-control" value="<?php echo (int) ($configs['Proctoring_storage_limit_mb']['param_value'] ?? 0); ?>" />
                                <small>When this is full, new recordings are not kept. 0 means no limit.</small>
                            </div>
                        </div>
<?php } ?>
                        <div class="col-xs-12 col-sm-6">
                            <div class="form-group d-flex flex-column">
                                <label for="Proctoring_violation_limit">Violation limit</label>
                                <input type="number" min="0" max="1000" id="Proctoring_violation_limit" name="option[Proctoring_violation_limit]" class="form-control" value="<?php echo (int) ($configs['Proctoring_violation_limit']['param_value'] ?? 10); ?>" />
                                <small>The number of violations in one attempt that triggers the action on the right. 0 means nothing happens by itself.</small>
                            </div>
                        </div>
                        <div class="col-xs-12 col-sm-6">
                            <div class="form-group d-flex flex-column">
                                <label for="Proctoring_violation_action">When the limit is reached</label>
                                <?php $action = $configs['Proctoring_violation_action']['param_value'] ?? 'flag'; ?>
                                <select id="Proctoring_violation_action" name="option[Proctoring_violation_action]" class="form-control">
                                    <option value="flag"<?php echo $action !== 'fail' ? ' selected' : ''; ?>>Flag the attempt for a teacher to review</option>
                                    <option value="fail"<?php echo $action === 'fail' ? ' selected' : ''; ?>>End the test and fail the attempt</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-12">
                    <div class="form-group d-flex flex-column">
                        <?php
                            echo Form::getTextarea('Proctoring Rule', 'Proctoring_rules', 'option[Proctoring_rules]', isset($configs['Proctoring_rules']['param_value']) ? $configs['Proctoring_rules']['param_value'] : '');
                        ?>
                    </div>
                </div>
                <div class="form-group mt-2">
                    <?php
                        echo Form::getButton('save', 'save', Lang::t('_SAVE', 'transaction'), false);
                    ?>
                </div>
                <?php echo Form::closeForm(); ?>
            </div>
        </div>
        <div class="nofloat">&nbsp;</div>
    </div>
</div>
