<?php echo getContentHeader(Lang::t('_CONFIGURATION', 'configuration'), [['label' => Lang::t('_CONFIGURATION', 'configuration')]]); ?>
<?php

// Fallback to a human-readable label when a translation is missing.
// tabs that plugins add to this page (each: id, label, html), through the event adm.setting.tabs
$pluginTabs = [];
try {
    $tabEvent = Events::trigger('adm.setting.tabs', ['tabs' => []]);
    $pluginTabs = (is_array($tabEvent) || $tabEvent instanceof ArrayAccess) && is_array($tabEvent['tabs'] ?? null) ? $tabEvent['tabs'] : [];
} catch (\Throwable $e) {
    $pluginTabs = [];   // a plugin must never break the Settings page
}
$labelFallback = static function (string $canonicalName): string {
    $translated = Lang::t('_' . strtoupper($canonicalName), 'configuration');

    return $translated !== '' ? ucwords($translated) : ucwords(str_replace('_', ' ', strtolower($canonicalName)));
};

?>
<div class="std_block box">
	<div id="global_conf" class="tabs-wrapper">
		<ul class="<?php echo Layout::getTabClass();?>"><?php
      foreach ($regroup as $id => $canonical_name) {?>
				<li class="<?php echo $id == $active_tab ? ' active' : ''; ?>">
					<a data-toggle="pill" href="#tab_g_<?php echo $id; ?>" class="nav-link">
						<em><?php echo $labelFallback($canonical_name); ?></em>
					</a>
				</li><?php
            }
            reset($regroup);
            foreach ($pluginTabs as $pluginTab) {
                $pluginId = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($pluginTab['id'] ?? ''));
                if ($pluginId === '') {
                    continue;
                } ?>
				<li class="<?php echo (string) $active_tab === $pluginId ? ' active' : ''; ?>">
					<a data-toggle="pill" href="#tab_g_<?php echo $pluginId; ?>" class="nav-link">
						<em><?php echo htmlspecialchars((string) ($pluginTab['label'] ?? $pluginId), ENT_QUOTES); ?></em>
					</a>
				</li><?php
            } ?>
		</ul>
		<div class="tab-content app-card_shadow"><?php
      foreach ($regroup as $id => $canonical_name) {
          $tabLabel = $labelFallback($canonical_name);

          echo '<div class="tab-pane' . ($id == $active_tab ? ' active' : '') . '" id="tab_g_' . $id . '">'
                    . '<div class="box-body d-flex flex-column">'
                    . '<div class="d-flex justify-content-between align-items-center mb-2">'
                    . '<h4 class="card-title mb-0">' . htmlspecialchars($tabLabel, ENT_QUOTES) . '</h4>'
                    . '</div>';

          if ((int) $id === MANUAL_UTILS_GROUP) {
              $twigCacheUrl = htmlspecialchars('index.php?r=adm/setting/clearTwigCache&active_tab=' . $id, ENT_QUOTES);
              $logsUrl = htmlspecialchars('index.php?r=adm/setting/clearApplicationLogs&active_tab=' . $id, ENT_QUOTES);
              $tenantMenuFixUrl = htmlspecialchars('index.php?r=adm/setting/correctTenantCourseMenus&active_tab=' . $id, ENT_QUOTES);
              $allTenantMenuFixUrl = htmlspecialchars('index.php?r=adm/setting/correctAllTenantCourseMenus&active_tab=' . $id, ENT_QUOTES);
              $allTenantMenuFixDryRunUrl = htmlspecialchars('index.php?r=adm/setting/correctAllTenantCourseMenus&dry_run=1&active_tab=' . $id, ENT_QUOTES);

              $clearTwigCacheCard = '
                <div class="col-md-6">
                    <div class="border rounded p-3 h-p100">
                        <h5 class="mb-2">Clear Twig Cache</h5>
                        <p class="text-muted mb-3">Remove compiled Twig templates so they are rebuilt on the next request.</p>
                        <a class="forma-button btn-sm clear-action-btn" role="button" href="' . $twigCacheUrl . '" data-confirm-message="Are you sure you want to clear the Twig cache?">
                            Clear Twig Cache
                        </a>
                    </div>
                </div>';

              $clearLogsCard = '
                <div class="col-md-6">
                    <div class="border rounded p-3 h-p100">
                        <h5 class="mb-2">Clear Application Logs</h5>
                        <p class="text-muted mb-3">Clear structured request and error logs, plus the legacy SQL error log.</p>
                        <a class="forma-button btn-sm clear-action-btn" role="button" href="' . $logsUrl . '" data-confirm-message="Are you sure you want to clear the application logs?">
                            Clear Application Logs
                        </a>
                    </div>
                </div>';

              $correctTenantMenusCard = '
                <div class="col-12">
                    <div class="border rounded p-3 h-p100">
                        <h5 class="mb-2">Correct Tenant Course Menus</h5>
                        <p class="text-muted mb-3">Fix tenant courses that currently use a base/admin menu by assigning the tenant menu template.</p>
                
                        <form method="get" action="index.php" class="row g-2 align-items-end mb-3">
                            <input type="hidden" name="r" value="adm/setting/correctTenantCourseMenus">
                            <input type="hidden" name="active_tab" value="' . (int) $id . '">
                
                            <div class="col-md-3">
                                <label class="form-label mb-1" for="tenant_menu_fix_id">Tenant ID</label>
                                <input id="tenant_menu_fix_id" class="form-control" type="number" name="tenant_id" min="1" required>
                            </div>
                
                            <div class="col-md-3">
                                <div class="form-check mt-4">
                                    <input class="form-check-input" id="tenant_menu_fix_dry_run" type="checkbox" name="dry_run" value="1">
                                    <label class="form-check-label" for="tenant_menu_fix_dry_run">Dry run only</label>
                                </div>
                            </div>
                
                            <div class="col-md-6">
                                <button class="forma-button btn-sm" type="submit">Run for Tenant</button>
                            </div>
                        </form>
                
                        <div class="d-flex flex-wrap gap-2">
                            <a class="forma-button forma-button-v1 btn-sm clear-action-btn" role="button" href="' . $allTenantMenuFixDryRunUrl . '" data-confirm-message="Run a dry run for all tenants?">
                                Dry Run All Tenants
                            </a>
                
                            <a class="forma-button btn-sm clear-action-btn" role="button" href="' . $allTenantMenuFixUrl . '" data-confirm-message="Run menu correction for all tenants?">
                                Run for All Tenants
                            </a>
                        </div>
                    </div>
                </div>';

              $cards = $clearTwigCacheCard . $clearLogsCard;

              if (isCloudInstance()) {
                  $cards .= $correctTenantMenusCard;
              }

              echo '<div class="row g-3">' . $cards . '</div><br><br><br>';

          } else {
              echo Form::openForm('conf_option_' . $id, 'index.php?r=adm/setting/save', false, false, 'multipart/form-data')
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
                    . '<br />';
          }

          echo '</div>'
                    . '</div>';
      }
      foreach ($pluginTabs as $pluginTab) {
          $pluginId = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($pluginTab['id'] ?? ''));
          if ($pluginId === '') {
              continue;
          }
          echo '<div class="tab-pane' . ((string) $active_tab === $pluginId ? ' active' : '') . '" id="tab_g_' . $pluginId . '"><div class="box-body d-flex flex-column">' . (string) ($pluginTab['html'] ?? '') . '</div></div>';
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

    $('.clear-action-btn').on('click', function(e) {
        e.preventDefault();
        var href = $(this).attr('href');
        var message = $(this).data('confirm-message');
        Swal.fire({
            title: 'Are you sure?',
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Confirm',
            cancelButtonText: 'Cancel',
            customClass: {
                confirmButton: 'forma-button btn-sm me-2',
                cancelButton: 'forma-button forma-button-v1 btn-sm'
            },
            buttonsStyling: false
        }).then(function(result) {
            if (result.isConfirmed) {
                window.location.href = href;
            }
        });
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
