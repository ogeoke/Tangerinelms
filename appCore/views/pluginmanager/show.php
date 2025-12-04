<h1>Plugin List</h1>
<hr>
<?php
// Upload form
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
echo Form::closeForm();
?>
<hr>
<?php include \FormaLms\lib\Forma::inc(_lib_ . '/formatable/include.php'); ?>
<p class="feedback-<?php echo $res; ?>"><?php echo $feedback; ?></p>

<!-- Search Input -->
<div class="row mb-3">
  <div class="col-md-6 mx-auto">
    <input type="text" id="plugin-search" class="form-control" placeholder="<?php echo Lang::t('_SEARCH_PLUGINS', 'configuration'); ?>" />
  </div>
</div>

<!-- Card Grid Container -->
<div class="row" id="plugin-card-grid">
  <div class="col-12 text-center py-5">
    <div class="spinner-border text-primary" role="status">
      <span class="visually-hidden">Loading...</span>
    </div>
  </div>
</div>

<script>
// sort plugins alphabetically by title 
function sortPlugins(list) {
  if (!Array.isArray(list)) return list;
  return list.sort(function(a, b) {
    const A = (a.title || a.name || '').toLowerCase();
    const B = (b.title || b.name || '').toLowerCase();
    return A.localeCompare(B);
  });
}
function askUninstall(link) {
  if (confirm("<?php echo Lang::t('_PLUGIN_UNINSTALL_CONFIRMATION', 'configuration'); ?>")) {
    location.href = link;
  }
}
function askPurge(link) {
  if (confirm("<?php echo Lang::t('_PLUGIN_PURGE_CONFIRMATION', 'configuration'); ?>")) {
    location.href = link;
  }
}

function renderPluginCard(plugin) {
  // Card outer
  const col = document.createElement('div');
  col.className = 'col-12 col-md-6 col-lg-4 mb-4 plugin-card-item';
  col.setAttribute('data-title', (plugin.title || '').toLowerCase());
  col.setAttribute('data-author', (plugin.author || '').toLowerCase());
  col.setAttribute('data-category', (plugin.category || '').toLowerCase());
  col.setAttribute('data-description', (plugin.description || '').toLowerCase());

  // Card
  const card = document.createElement('div');
  card.className = 'box min-h-250';

  // Card body
  let html = '';
  html += `<div class="box-body d-flex flex-column">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h4 class="card-title mb-0">${plugin.title}</h4>
      <span class="badge bg-primary">v${plugin.version}</span>
    </div>
    <div class="mb-2">
      <small class="text-muted me-2"><i class="fas fa-user"></i> ${plugin.author}</small>
      <small class="text-muted"><i class="fas fa-tag"></i> ${plugin.category}</small>
    </div>
    <div class="my-2">
      <p class="card-text small">${plugin.description || ''}</p>
    </div>
    <div class="mt-auto">
      <div class="d-flex flex-wrap gap-1 mb-2">`;
 
  
  if (plugin.plugin_id) {
    html += `<a href="index.php?r=adm/pluginmanager/showSettings&plugin=${plugin.name}" class="btn forma-button btn-sm">Settings</a>`;
  }
  
  
  if (plugin.plugin_id) {
    if (plugin.core === "0") {
      if (!plugin.version_error) {
        html += `<button onclick="askUninstall('index.php?r=adm/pluginmanager/uninstall&plugin=${plugin.name}')" class="btn btn-danger btn-sm">Uninstall</button>`;
        if (plugin.update) {
          const updateUrl = `index.php?r=adm/pluginmanager/update&plugin=${plugin.name}${plugin.online ? "&online=true" : ""}`;
          html += `<a href="${updateUrl}" class="btn btn-outline-success btn-sm">Update</a>`;
        }
      } else {
        html += `<span class="badge bg-danger">Version Error</span>`;
      }
    }
  } else {
    if (!plugin.dependencies_unsatisfied || plugin.dependencies_unsatisfied.length === 0) {
      html += `<a href="index.php?r=adm/pluginmanager/install&plugin=${plugin.name}" class="btn forma-button btn-sm">Install</a>`;
    } else {
      html += `<span class="badge bg-secondary" title="Missing dependencies">Install</span>`;
    }
  }
  // Activate/Deactivate
  if (plugin.plugin_id && plugin.core === "0" && !plugin.version_error) {
    const hasDependencies = plugin.dependence_of && Object.keys(plugin.dependence_of).length > 0;
    if (plugin.active == '1') {
      if (hasDependencies) {
        html += `<span class="badge bg-secondary" title="Required by other plugins">Deactivate</span>`;
      } else {
        html += `<a href="index.php?r=adm/pluginmanager/deactivate&plugin=${plugin.name}" class="btn btn-warning btn-sm">Deactivate</a>`;
      }
    } else {
      if (hasDependencies) {
        html += `<span class="badge bg-secondary" title="Dependencies required">Activate</span>`;
      } else {
        html += `<a href="index.php?r=adm/pluginmanager/activate&plugin=${plugin.name}" class="btn btn-outline-success btn-sm">Activate</a>`;
      }
    }
  }
  // Delete Plugin (or Purge)
  if (!plugin.plugin_id) {
    html += `<button onclick="askPurge('index.php?r=adm/pluginmanager/purge&plugin=${plugin.name}')" class="btn btn-danger btn-sm">Delete</button>`;
  }

  html += `</div>`;
  if (plugin.plugin_id) {
    html += `<form class="d-flex align-items-center gap-2 mt-3" action="index.php" method="get">
      <input type="hidden" name="r" value="adm/pluginmanager/set_priority"/>
      <input type="hidden" name="plugin" value="${plugin.name}"/>
      <label class="small text-muted mb-0 me-2">Priority:</label>
      <input type="number" name="priority" value="${plugin.priority}" class="form-control form-control-sm" style="width: 80px;"/>
      <button type="submit" class="btn btn-secondary btn-sm">Set</button>
    </form>`;
  }
  html += `</div></div>`;
  card.innerHTML = html;
  col.appendChild(card);
  return col;
}

let allPlugins = [];

$(function() {
  $.ajax({
    url: "<?php echo FormaLms\lib\Get::rel_path() . '/ajax.adm_server.php?r=pluginmanager/getTableData'; ?>",
    type: "GET",
    success: function(response) {
      const pluginsData = JSON.parse(response);
      allPlugins = pluginsData.data || [];
      sortPlugins(allPlugins);
      renderPluginCards(allPlugins);
    },
    error: function() {
      document.getElementById('plugin-card-grid').innerHTML = '<div class="col-12 text-center py-5 text-danger">Error loading plugins</div>';
    }
  });

  $('#plugin-search').on('input', function() {
    const val = $(this).val().toLowerCase();
    const filtered = allPlugins.filter(function(plugin) {
      return (
        (plugin.title && plugin.title.toLowerCase().includes(val)) ||
        (plugin.author && plugin.author.toLowerCase().includes(val)) ||
        (plugin.category && plugin.category.toLowerCase().includes(val)) ||
        (plugin.description && plugin.description.toLowerCase().includes(val))
      );
    });
    sortPlugins(filtered);
    renderPluginCards(filtered);
  });
});

function renderPluginCards(pluginList) {
  const grid = document.getElementById('plugin-card-grid');
  grid.innerHTML = '';
  if (!pluginList || pluginList.length === 0) {
    grid.innerHTML = '<div class="col-12 text-center py-5 text-muted">No plugins found</div>';
    return;
  }
  pluginList.forEach(plugin => {
    grid.appendChild(renderPluginCard(plugin));
  });
}
</script>

<style>
#plugin-card-grid .box:hover {
  box-shadow: 0 6px 24px rgba(0,0,0,0.16);
}
#plugin-card-grid .badge {
  font-size: 0.85em;
}
#plugin-card-grid .btn {
  font-size: 0.85em;
  padding: 0.25em 0.75em;
}
</style>
