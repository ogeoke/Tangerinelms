/**
 * "Apply to all" controls for the course waiting users page (alms/subscription/waitinguser).
 * The header radios only change the existing per-user waiting_user[<id>] radios client-side;
 * saving still happens through the regular form submit.
 */
(function () {
  function init() {
    var table = document.getElementById('tb_wait');
    if (!table) {
      return;
    }

    var bulk = table.querySelectorAll('thead input[name="waiting_user_bulk"]');
    if (!bulk.length) {
      return;
    }

    // group the per-user radios by name: { 'waiting_user[12]': { '0': input, '1': input, '2': input } }
    var groups = [];
    var byName = {};
    var radios = table.querySelectorAll('tbody input[type="radio"][name^="waiting_user["]');
    for (var i = 0; i < radios.length; i++) {
      var radio = radios[i];
      if (!byName[radio.name]) {
        byName[radio.name] = {};
        groups.push(byName[radio.name]);
      }
      byName[radio.name][radio.value] = radio;
    }

    // a user is actionable only if the chosen option exists and is enabled
    function isActionable(group, value) {
      return group[value] && !group[value].disabled;
    }

    function syncHeader() {
      var common = null;
      for (var g = 0; g < groups.length; g++) {
        var current = null;
        for (var v in groups[g]) {
          if (groups[g][v].checked) {
            current = v;
            break;
          }
        }
        if (common === null) {
          common = current;
        } else if (common !== current) {
          common = false;
          break;
        }
      }
      for (var b = 0; b < bulk.length; b++) {
        bulk[b].checked = common !== null && common !== false && bulk[b].value === common;
      }
    }

    function applyToAll(value) {
      for (var g = 0; g < groups.length; g++) {
        if (isActionable(groups[g], value)) {
          groups[g][value].checked = true;
        }
      }
      syncHeader();
    }

    if (!groups.length) {
      for (var d = 0; d < bulk.length; d++) {
        bulk[d].disabled = true;
      }
      return;
    }

    for (var b = 0; b < bulk.length; b++) {
      bulk[b].addEventListener('change', function () {
        if (this.checked) {
          applyToAll(this.value);
        }
      });
    }

    // one delegated listener for all rows, so manual overrides update the header state
    table.querySelector('tbody').addEventListener('change', function (e) {
      if (e.target && e.target.name && e.target.name.indexOf('waiting_user[') === 0) {
        syncHeader();
      }
    });

    syncHeader();
    // browsers may restore radio state on back/forward navigation
    window.addEventListener('pageshow', syncHeader);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
