<?php echo getContentHeader(Lang::t('_CONFIGURATION', 'configuration'), [['label' => 'System Configuration'], ['label' => Lang::t('_CONFIGURATION', 'configuration')]]); ?>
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
          echo '<div class="tab-pane' . ($id == $active_tab ? ' active' : '') . '" id="tab_g_' . $id . '">'
                    . '<div class="d-flex flex-column">';

          if ((int) $id === MANUAL_UTILS_GROUP) {
              $twigCacheUrl = htmlspecialchars('index.php?r=adm/setting/clearTwigCache&active_tab=' . $id, ENT_QUOTES);
              $logsUrl = htmlspecialchars('index.php?r=adm/setting/clearApplicationLogs&active_tab=' . $id, ENT_QUOTES);
              $allTenantMenuFixUrl = htmlspecialchars('index.php?r=adm/setting/correctAllTenantCourseMenus&active_tab=' . $id, ENT_QUOTES);
              $allTenantMenuFixDryRunUrl = htmlspecialchars('index.php?r=adm/setting/correctAllTenantCourseMenus&dry_run=1&active_tab=' . $id, ENT_QUOTES);
              $canViewLogs = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserLevelId() === ADMIN_GROUP_GODADMIN;
              ?>
              <div class="ut-main">
                  <section class="ut-group maintenance">
                      <h4 class="ut-group-title"><i data-lucide="settings"></i> System Maintenance</h4>
                      <div class="ut-card">
                          <div class="ut-info">
                              <div class="ut-icon"><i data-lucide="database"></i></div>
                              <div>
                                  <h5>Twig Template Cache</h5>
                                  <p>Remove compiled Twig templates so they are rebuilt on the next request.</p>
                              </div>
                          </div>
                          <div class="ut-actions">
                              <a class="ut-btn clear-action-btn" role="button" href="<?php echo $twigCacheUrl; ?>" data-confirm-message="Are you sure you want to clear the Twig cache?">
                                  <i data-lucide="refresh-cw"></i> Clear Twig Cache
                              </a>
                          </div>
                      </div>
                  </section>

                  <section class="ut-group logs">
                      <h4 class="ut-group-title"><i data-lucide="file-text"></i> Logs &amp; Diagnostics</h4>
                      <div class="ut-card">
                          <div class="ut-info">
                              <div class="ut-icon"><i data-lucide="file-text"></i></div>
                              <div>
                                  <h5>Application Logs</h5>
                                  <p>View and search structured request and error logs (4xx/5xx responses, SSO diagnostics) by day.</p>
                              </div>
                          </div>
                          <div class="ut-actions">
                              <?php if ($canViewLogs) { ?>
                                  <a class="ut-btn primary" role="button" href="index.php?r=adm/setting/applicationLogs">
                                      <i data-lucide="eye"></i> View Application Logs
                                  </a>
                              <?php } ?>
                              <a class="ut-btn danger clear-action-btn" role="button" href="<?php echo $logsUrl; ?>" data-confirm-message="Are you sure you want to clear the application logs?">
                                  <i data-lucide="trash-2"></i> Clear Application Logs
                              </a>
                          </div>
                      </div>
                  </section>

                  <?php if (isCloudInstance()) { ?>
                  <section class="ut-group tenant">
                      <h4 class="ut-group-title"><i data-lucide="building-2"></i> Tenant Maintenance</h4>
                      <div class="ut-card stack">
                          <h5>Correct Tenant Course Menus</h5>
                          <p class="mb-3">Fix tenant courses that currently use a base/admin menu by assigning the tenant menu template.</p>

                          <form method="get" action="index.php">
                              <input type="hidden" name="r" value="adm/setting/correctTenantCourseMenus">
                              <input type="hidden" name="active_tab" value="<?php echo (int) $id; ?>">
                              <label class="fw-semibold mb-1" for="tenant_menu_fix_id">Tenant ID</label>
                              <div class="ut-tenant-row">
                                  <input id="tenant_menu_fix_id" class="form-control" type="number" name="tenant_id" min="1" placeholder="Enter tenant ID" required>
                                  <label class="ut-check" for="tenant_menu_fix_dry_run">
                                      <input id="tenant_menu_fix_dry_run" type="checkbox" name="dry_run" value="1"> Dry run only
                                  </label>
                                  <span class="ut-hint" title="Preview what would change without applying any correction."><i data-lucide="info"></i></span>
                              </div>
                              <div class="ut-actions">
                                  <button class="ut-btn primary" type="submit">Run for Tenant</button>
                                  <a class="ut-btn clear-action-btn" role="button" href="<?php echo $allTenantMenuFixDryRunUrl; ?>" data-confirm-message="Run a dry run for all tenants?">Dry Run All Tenants</a>
                                  <a class="ut-btn clear-action-btn" role="button" href="<?php echo $allTenantMenuFixUrl; ?>" data-confirm-message="Run menu correction for all tenants?">Run for All Tenants</a>
                              </div>
                          </form>
                      </div>
                  </section>
                  <?php } ?>
              </div>
              <script>if (window.lucide && window.lucide.createIcons) { window.lucide.createIcons(); }</script>
              <?php

          } else {
              echo Form::openForm('conf_option_' . $id, 'index.php?r=adm/setting/save', false, false, 'multipart/form-data')
                    . Form::openElementSpace()
                    . Form::getHidden('active_tab_' . $id, 'active_tab', $id);

              switch ($id) {
                    case SMS_GROUP :
                        $this->render('sms_group', []);

                    // no break
                    default:
                        break;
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
	           <img id="layout-preview-img" class="w-p100 h-p90 object-fit-contain" src="<?php echo \Tangerine365\lib\Get::rel_path('base').'/templates/modern/assets/images/preview/split_layout.png'; ?>" />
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

    var split_layout = '<?php echo \Tangerine365\lib\Get::rel_path('base').'/templates/modern/assets/images/preview/split_layout.png'; ?>';
    var card_layout = '<?php echo \Tangerine365\lib\Get::rel_path('base').'/templates/modern/assets/images/preview/card_layout.png'; ?>';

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
