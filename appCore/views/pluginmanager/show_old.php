<h1> Plugin List </h1>

<hr>

<?php
// echo '<h1>' . getTitleArea(Lang::t('_PLUGIN_LIST', 'configuration')) . ' </h1>';
echo Form::openForm('plugin_upload', 'index.php?r=adm/pluginmanager/upload', false, false, 'multipart/form-data');
echo '
    <label>
      <p style="text-transform: capitalize; margin-bottom: 10px">' . Lang::t('_UPLOAD_PLUGIN', 'configuration') . '</p>
      <input id="plugin_file_upload" name="plugin_file_upload" type="file" data-hover-effect="none" style="margin: 10px 0"/>
    </label>
    <br/>
    <input type="submit" id="" name="submit_upload" value="Upload plugin" class="forma-button"/>
  ';
// echo Form::getInputFilefield('forma-button forma-button-v1', 'plugin_file_upload', 'plugin_file_upload', '', '', '');
echo Form::closeForm();
?>

<hr>

<?php include \FormaLms\lib\Forma::inc(_lib_ . '/formatable/include.php'); ?>
<p class="feedback-<?php echo $res; ?>"><?php echo $feedback; ?></p>
<table class="table table-striped table-bordered display" style="width:100%" id="plugins"></table>
<script>
  function askUninstall(link) {
    if (typeof confirmAction === 'function') {
      confirmAction({
        isUninstall: true,
        title: <?php echo json_encode(Lang::t('_PLUGIN_UNINSTALL_CONFIRMATION', 'configuration')); ?>,
        text: 'Are you sure you want to uninstall this plugin? This action cannot be reversed.',
        confirmText: 'Uninstall',
        onConfirm: function() {
          location.href = link;
        }
      });
    } else if (confirm("<?php echo Lang::t('_PLUGIN_UNINSTALL_CONFIRMATION', 'configuration'); ?>")) {
      location.href = link;
    }
  }

  function askPurge(link) {
    if (typeof confirmAction === 'function') {
      confirmAction({
        isDelete: true,
        title: <?php echo json_encode(Lang::t('_PLUGIN_PURGE_CONFIRMATION', 'configuration')); ?>,
        text: 'Are you sure you want to delete this plugin? This action cannot be reversed.',
        confirmText: 'Delete',
        onConfirm: function() {
          location.href = link;
        }
      });
    } else if (confirm("<?php echo Lang::t('_PLUGIN_PURGE_CONFIRMATION', 'configuration'); ?>")) {
      location.href = link;
    }
  }
  $(function() {
    var table = $('#plugins').FormaTable({
      rowId: "plugin_id", // cambia
      processing: true,
      serverSide: false,
      paging: false,
      columns: [ // definisco le colonne
        {
          data: 'title',
          title: '<?php echo Lang::t('_PLUGIN_NAME', 'configuration'); ?>',
          sortable: true,
          width: '15%'
        },
        {
          data: 'version',
          title: '<?php echo Lang::t('_PLUGIN_VERSION', 'configuration'); ?>',
          sortable: true,
          width: 0
        },
        {
          data: 'author',
          title: '<?php echo Lang::t('_PLUGIN_AUTHOR', 'configuration'); ?>',
          sortable: true,
          width: '10%'
        },
        {
          data: 'category',
          title: '<?php echo Lang::t('_PLUGIN_CATEGORY', 'configuration'); ?>',
          sortable: true,
          width: '10%'
        },
        {
          data: 'description',
          title: '<?php echo Lang::t('_PLUGIN_DESCRIPTION', 'configuration'); ?>',
          sortable: false
        },
        {
          title: '<?php echo Lang::t('_PLUGIN_SETTINGS', 'configuration'); ?>',
          width: '5%',
          sortable: false,
          searchable: false,
          render: function(data, type, row, meta) {
            if (row['plugin_id']) {
              return ' <a href="index.php?r=adm/pluginmanager/showSettings' + '&plugin=' + row['name'] + '"><?php echo Lang::t('_PLUGIN_SETTINGS', 'configuration'); ?></a>';
            }
          }
        },
        {
          title: '<?php echo Lang::t('_PLUGIN_INSTALL', 'configuration'); ?>',
          width: '5%',
          sortable: false,
          searchable: false,
          render: function(data, type, row, meta) {
            $info = row
            $install = ""
            $errors = "";
            if ($info['plugin_id']) {
              if ($info['core'] === "0") {
                if (!$info['version_error']) {

                  $install += '<a href="javascript:askUninstall(\'index.php?r=adm/pluginmanager/uninstall' + '&plugin=' + $info['name'] + '\');"><?php echo Lang::t('_PLUGIN_UNINSTALL', 'configuration'); ?></a>';
                  if ($info['update']) {
                    $error = "";
                    <?php if (!class_exists('ZipArchive')) { ?>
                      $error += '<?php echo Lang::t('_PLUGIN_ERROR_NOT_ONLINE_UPDATE', 'configuration'); ?><br>';
                    <?php } ?>
                    $install += ' <a title="' + $error + '" style="color: #006d07;" href="index.php?r=adm/pluginmanager/update' + '&plugin=' + $info['name'] + ($info['online'] ? "&online=true" : "") + '"><?php echo Lang::t('_PLUGIN_UPDATE', 'configuration'); ?></a>';
                  }
                } else {
                  $errors += '<a style="color: #c80014;" href="javascript:;"><?php echo Lang::t('_PLUGIN_ERROR_OLD_VERSION', 'configuration'); ?></a>';
                }
              }
            } else {
              if (!$info['dependencies_unsatisfied']) {
                $install += '<a href="index.php?r=adm/pluginmanager/install&plugin=' + $info['name'] + '"><?php echo Lang::t('_PLUGIN_INSTALL', 'configuration'); ?></a>';
              } else {
                $dependencies = "";
                for (var $k = 0; $k < $info['dependencies_unsatisfied'].length; $k++) {
                  $dependencies += "\n" + $k + ": " + $info['dependencies_unsatisfied'][$k];
                }
                $install += '<div style="color: grey;cursor: help;" title="<?php echo Lang::t('_PLUGIN_ERROR_NO_DEPENDENCIES', 'configuration'); ?>:' + $dependencies + '"><?php echo Lang::t('_PLUGIN_INSTALL', 'configuration'); ?></div>';
              }
            }
            return $install + $errors
          }
        },
        {
          title: '<?php echo Lang::t('_PLUGIN_PURGE', 'configuration'); ?>',
          width: '80',
          sortable: false,
          searchable: false,
          render: function(data, type, row, meta) {
            if (!row['plugin_id']) {
              return '<a href="javascript:askPurge(\'index.php?r=adm/pluginmanager/purge' + '&plugin=' + $info['name'] + '\');">Delete</a>';
            }
          }
        },
        {
          title: '<?php echo Lang::t('_PLUGIN_ACTIVATE', 'configuration'); ?>',
          width: '5%',
          sortable: false,
          searchable: false,
          render: function(data, type, row, meta) {
            $info = row
            $activate = "";
            $dependencies = "";

            if ($info['plugin_id']) {
              if ($info['core'] === "0") {
                if (!$info['version_error']) {

                  if ($info['unsuitable_forma']) {
                    $activate = '<div style="color: grey;cursor: help;" title="<?php echo Lang::t('_PLUGIN_ERROR_ACTIVATE_UNSUITABLE_FORMA', 'configuration'); ?>"><?php echo Lang::t('_PLUGIN_ACTIVATE', 'configuration'); ?></div>';
                    return $activate;
                  }

                  if ($info['dependence_of']) {
                    var k = 1;
                    for (const dependency in $info['dependence_of']) {
                      $dependencies += '\n' + k + ' : ' + dependency;
                      k++;
                    }

                  }
                  if ($info['active'] == '1') {
                    $activate = ' <a href="index.php?r=adm/pluginmanager/deactivate' + '&plugin=' + $info['name'] + '"><?php echo Lang::t('_PLUGIN_DEACTIVATE', 'configuration'); ?></a>';

                    if ($dependencies != "") {
                      $activate = '<div style="color: grey;cursor: help;" title="<?php echo Lang::t('_PLUGIN_ERROR_DEACTIVATE_DEPENDENCE', 'configuration'); ?> ' + $dependencies + '"><?php echo Lang::t('_PLUGIN_DEACTIVATE', 'configuration'); ?></div>';

                    }


                  } else {
                    $activate = ' <a  href="index.php?r=adm/pluginmanager/activate' + '&plugin=' + $info['name'] + '"><?php echo Lang::t('_PLUGIN_ACTIVATE', 'configuration'); ?></a>';

                    if ($dependencies != "") {
                      $activate = '<div style="color: grey;cursor: help;" title="<?php echo Lang::t('_PLUGIN_ERROR_ACTIVATE_DEPENDENCE', 'configuration'); ?> ' + $dependencies + '"><?php echo Lang::t('_PLUGIN_ACTIVATE', 'configuration'); ?></div>';

                    }

                  }

                }
              }
            }


            return $activate;
          }
        },
        {
          title: '<?php echo Lang::t('_PRIORITY', 'configuration'); ?>',
          width: '150px',
          sortable: false,
          searchable: false,
          render: function(data, type, row, meta) {
            $info = row
            if ($info['plugin_id']) {
              return '' +
                '<form>' +
                '<input type="hidden" name="r" value="adm/pluginmanager/set_priority"/>' +
                '<input type="hidden" name="plugin" value="' + $info['name'] + '"/>' +
                '<div class="auth-page__input-group auth-page__input-container">' +
                '<input style="outline-width: 1px; border-width: 1px" type="number" name="priority" value="' + $info['priority'] + '"/>' +
                '<button class="forma-button forma-button-v1" submit><?php echo Lang::t('_SET', 'configuration'); ?></button>' +
                '</div>' +
                '</form>' +
                '';
            }
          }
        },
      ],
      ajax: {
        url: "<?php echo FormaLms\lib\Get::rel_path() . '/ajax.adm_server.php?r=pluginmanager/getTableData'; ?>",
        type: "GET"
      },
      order: [
        [0, "asc"]
      ],
    });
  });
</script>

<style>
  #plugins tr td .forma-button:hover {
    color: var(--color-secondary-text);
  }

  #plugins tr td .purge-button:hover {
    background: transparent;
  }

  #plugins tr td {
    position: relative;
  }

  #plugins tr td>* {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    vertical-align: middle;
  }

  .feedback-err {
    background-color: #900;
    color: white;
    font-weight: bold;
    padding: 20px;
  }

  #plugins tr td .forma-button, #plugins tr td input{
  #plugins tr td input {
    height: 25px;
  }

  #plugins tr td input {
    width: 50px;
  }
</style>
