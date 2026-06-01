<?php echo getContentHeader(Lang::t('_CONFIGURATION', 'configuration'), [['label' => Lang::t('_CONFIGURATION', 'configuration')]]); ?>
<div class="std_block box">
	<div id="global_conf" class="tabs-wrapper">
		<ul class="nav nav-pills"><?php
      foreach ($regroup as $id => $canonical_name) {?>
				<li class="<?php echo $id == $active_tab ? ' active' : ''; ?>">
					<a data-toggle="pill" href="#tab_g_<?php echo $id; ?>" class="nav-link">
						<em><?php echo Lang::t('_' . strtoupper($canonical_name), 'configuration'); ?></em>
					</a>
				</li><?php
            }
            reset($regroup); ?>
		</ul>
		<div class="tab-content app-card_shadow"><?php
      foreach ($regroup as $id => $canonical_name) {
          // print the tab content
          echo '<div class="tab-pane' . ($id == $active_tab ? ' active' : '') . '" id="tab_g_' . $id . '">'
                    . '<div class="box-body d-flex flex-column">'
                    . '<div class="d-flex justify-content-between align-items-center mb-2">'
                    . '<h4 class="card-title mb-0">' . Lang::t('_' . strtoupper($canonical_name), 'configuration') . '</h4>'
                    . '</div>'

                    . Form::openForm('conf_option_' . $id, 'index.php?r=adm/setting/save',false,false,'multipart/form-data')
                    . Form::openElementSpace()
                    . Form::getHidden('active_tab_' . $id, 'active_tab', $id);
          switch ($id) {
                    case SMS_GROUP :
                        $this->render('sms_group', []);

                    // no break
                    default: echo '<br />';
                }

          $model->printPageWithElement($id);

          echo Form::closeElementSpace()
                    . Form::openButtonSpace()
                    . Form::getButton('save_config_' . $id, 'save_config', Lang::t('_SAVE', 'configuration'))
                    . Form::getButton('undo_' . $id, 'undo', Lang::t('_UNDO', 'configuration'), 'forma-button forma-button-v1')
                    . Form::closeButtonSpace()
                    . Form::CloseForm()
                    . '<br />'
                    . '</div>'
                    . '</div>';
      }?>
		</div>
		<div class="nofloat">&nbsp;</div>
	</div>
</div>

<!-- Modal -->
  <div class="modal modal-fill welcome-layout fade" data-backdrop="false" id="welcome_layout_modal" tabindex="-1">
	  <div class="modal-dialog modal-lg">
		<div class="modal-content">
		  <div class="modal-header">
			<h5 class="modal-title">Welcome Layout Preview</h5>
			<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
		  </div>
		  <div class="modal-body">
	           <img id="layout-preview-img" class="w-p100 h-p90 object-fit-contain" src="<?php echo \FormaLms\lib\Get::rel_path('base').'/templates/modern/assets/images/preview/split_layout.png'; ?>" />
		  </div>
		</div>
	  </div>
	</div>
  <!-- /.modal -->

<script type="text/javascript">
$(function(){
    // check on page reload
    if ($("#home_page_option").val() == 'catalogue'){
        $("#on_usercourse_empty_on").attr("disabled", true);
    }

    var split_layout = '<?php echo \FormaLms\lib\Get::rel_path('base').'/templates/modern/assets/images/preview/split_layout.png'; ?>';
    var card_layout = '<?php echo \FormaLms\lib\Get::rel_path('base').'/templates/modern/assets/images/preview/card_layout.png'; ?>';

    if ($("#welcome_layout").val() == 'split'){
        $("#layout-preview-img").attr('src',split_layout );
    }else{
        $("#layout-preview-img").attr('src',card_layout );
    }
    $( "#welcome_layout" ).change(function() {
        if ($( this ).val() == 'split') {
           $("#layout-preview-img").attr('src',split_layout );
        } else {
            $("#layout-preview-img").attr('src',card_layout );
        }
    });
})

$( "#home_page_option" ).change(function() {
   if ($( this ).val() == 'catalogue') {
      $("#on_usercourse_empty_on").prop('checked', false)
      $("#on_usercourse_empty_on").attr("disabled", true);
   } else {
       $("#on_usercourse_empty_on").attr("disabled", false);
   }
});



</script>
