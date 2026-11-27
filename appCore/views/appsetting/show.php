<?php echo getContentHeader('Mobile App Settings', [['label' => 'System Configuration'], ['label' => 'Mobile App Settings']]); ?>
<hr>
<?php
  $active_tab = !empty($active_tab) ? $active_tab : 'appsettings';
?>
<ul class="nav nav-tabs">
  <li class="<?php echo $active_tab == 'appsettings' ? 'active' : '' ?>">
      <a data-toggle="tab" href="#tab_appsettings" class="nav-link">
          App Settings
      </a>
  </li>
  <li class="<?php echo $active_tab == 'appbanners' ? 'active' : '' ?>">
      <a data-toggle="tab" href="#tab_appbanners" class="nav-link">
          App Banners
      </a>
  </li>
</ul>
<div class="tab-content app-card_shadow">
  <div class="tab-pane <?php echo $active_tab == 'appsettings' ? 'active' : '' ?>" id="tab_appsettings">
  <?php echo Form::openForm('appsettings_form', 'index.php?r=adm/appsetting/savesettings&active_tab=appsettings',false,false,"multipart/form-data") ?>
          <div class="form_elem mt-3">
              <div class="form-group row">
                  <label for="app_name" class="col-sm-2 col-form-label">App Name</label>
                  <div class="col-sm-8 col-md-6 col-lg-5">
                  <input type="text" name="app_name" class="form-control" id="app_name" placeholder="Banner app_name" value="<?php echo (isset($appSettings['app_name']) ? $appSettings['app_name'] : ''); ?>">
                  </div>
              </div>
              <div class="form-group row">
                  <label for="app_description" class="col-sm-2 col-form-label">App Description</label>
                  <div class="col-sm-8 col-md-6 col-lg-5">
                      <textarea class="form-control" id="app_description" name="app_description" row="5"><?php echo (isset($appSettings['app_description']) ? $appSettings['app_description'] : ''); ?></textarea>
                  </div>
              </div>
              <div class="form-group row">
                  <label for="app_support_email" class="col-sm-2 col-form-label">Support Email</label>
                  <div class="col-sm-8 col-md-6 col-lg-5">
                      <input type="text" class="form-control" id="app_support_email" name="app_support_email" value="<?php echo (isset($appSettings['app_support_email']) ? $appSettings['app_support_email'] : ''); ?>" required>
                  </div>
              </div>
              <div class="form-group row align-items-center">
                  <label for="enable_banner" class="col-sm-2 col-form-label">Enable Banner</label>
                  <div class="col-sm-8 col-md-6 col-lg-5">
                    <label class="switch">
                          <input type="checkbox" value="true" name="enable_banner"
                              <?php echo ($appSettings['enable_banner'] === 'true' ? 'checked' : ''); ?>>
                          <span class="slider round" data-text-on="ON" data-text-off="OFF"></span>
                      </label>
                  </div>
              </div>
              <div class="form-group row align-items-center">
                  <label for="maintenance_mode" class="col-sm-2 col-form-label"><?= help_tip_label('Maintenance Mode', 'While this is on, only the main administrator can use the LMS. Everyone else is blocked.') ?></label>
                  <div class="col-sm-8 col-md-6 col-lg-5">
                    <label class="switch">
                          <input type="checkbox" value="true" name="maintenance_mode"
                              <?php echo ($appSettings['maintenance_mode'] === 'true' ? 'checked' : ''); ?>>
                          <span class="slider round" data-text-on="ON" data-text-off="OFF"></span>
                      </label>
                  </div>
              </div>
              <div class="form-group row">
                  <div class="col-sm-12 col-md-9 col-lg-12">
                      <input type="submit" class="forma-button" name="submit" value="Save Settings">
                  </div>
              </div>
          </div>
    <?php echo Form::closeForm();?>
  </div>
  <div class="tab-pane <?php echo $active_tab == 'appbanners' ? 'active' : '' ?>" id="tab_appbanners">
    <div class="form-group mb-3">
      <a href="index.php?r=adm/appsetting/banner" class="forma-button">Create Banner</a>
    </div>
    <h3 class="primary-color" id="banner-form-title">Banners List</h3>
    <hr/>

        <table class="table table-hover table table-striped display banner-table" id="banner-table">
            <thead>
                <tr>
                    <th class="w-25">Banner Image</th>
                    <th>Title</th>
                    <th>Link</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                    foreach($banners as $banner){
                        echo '<tr>
                                <td><a data-fslightbox="banner" href="'.$banner['banner_url'].'" target="_blank"><img src="'.$banner['banner_url'].'" alt="'.$banner['title'].'" class="w-50"></a></td>
                                <td>'.$banner['title'].'</td>
                                <td>'.(!empty($banner['link']) ? '<a href="'.$banner['link'].'" target="_blank">'.$banner['link'].'</a>' : '') . '</td>
                                <td><label class="label label-'.($banner['status']=='active' ? 'success' : 'danger').'">'.ucfirst($banner['status']).'</label></td>
                                <td>
                                    <a class="forma-button__action forma-edit btn-edit" title="Edit" href="index.php?r=adm/appsetting/banner&bannerid='.$banner['id'].'"><i data-lucide="pencil"></i> Edit</a>

                                    <a class="forma-button__action forma-delete btn-delete-confirm" title="Delete" href="index.php?r=adm/appsetting/delete_banner&bannerid='.$banner['id'].'" onclick="return confirm(\'Are you sure you want to delete this banner?\');"><i data-lucide="trash-2"></i> Delete</a>
                                </td>
                            </tr>';
                    }
                ?>
            </tbody>
        </table>
    </div>
</div>
<script>
  refreshFsLightbox();
    $('.banner-table').dataTable({
        "sort": false,
        "aLengthMenu": [[10, 20, 25, 50, 100 , -1], [10, 20, 25, 50, 100, "All"]],
        "iDisplayLength" : 10,
    });
</script>

