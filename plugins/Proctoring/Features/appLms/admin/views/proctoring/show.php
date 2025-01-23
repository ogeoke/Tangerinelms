<div class="title_block">
    <h1><a href="index.php?r=alms/proctoring/show">Proctoring Configuration</a></h1>
</div>
<hr>
<div class="std_block">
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
                                    if(!in_array($param, ['Proctoring_rules','Proctoring_violation_interval'])){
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
