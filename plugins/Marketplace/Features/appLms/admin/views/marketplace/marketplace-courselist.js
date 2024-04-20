var CourseListManagement = {
  filterText: "",
  oLangs: new LanguageManager(),
  link: "alms/marketplace",
  parentName: "",
  parentPath: "",
  topParentName: "",
  topParentPath: "",

  requestBuilder: function (oState, oSelf) {
    var sort, dir, startIndex, results;
    oState = oState || { pagination: null, sortedBy: null };
    startIndex = oState.pagination ? oState.pagination.recordOffset : 0;
    results = oState.pagination ? oState.pagination.rowsPerPage : null;
    sort = oState.sortedBy
      ? oState.sortedBy.key
      : oSelf.getColumnSet().keys[0].getKey();
    dir =
      oState.sortedBy &&
      oState.sortedBy.dir === YAHOO.widget.DataTable.CLASS_DESC
        ? "desc"
        : "asc";
    return (
      "&results=" +
      results +
      "&startIndex=" +
      startIndex +
      "&sort=" +
      sort +
      "&dir=" +
      dir +
      "&filter=" +
      CourseListManagement.filterText
    );
  },

  initEvent: function () {
    var updateSelected = function () {
      var num = this.num_selected;
      var prefix = "num_users_selected_",
        D = YAHOO.util.Dom;
      D.get(prefix + "top").innerHTML = num;
      D.get(prefix + "bottom").innerHTML = num;
    };
    var ds = DataTableSelector_marketplace_courselist;
    ds.subscribe("add", updateSelected);
    ds.subscribe("remove", updateSelected);
    ds.subscribe("reset", updateSelected);
  },

  beforeRenderEvent: function () {},

  postRenderEvent: function () {},

  labelFormatter: function (elLiner, oRecord, oColumn, oData) {
    elLiner.innerHTML =
      '<label for="marketplace_courselist_sel_' +
      oRecord.getData("id") +
      '">' +
      oData +
      "</label>";
  },

  linkFormatter: function (elLiner, oRecord, oColumn, oData) {
    var url =
      '<a href="index.php?r=alms/marketplace/showCoursePreview&courseID=' +
      oRecord.getData("courseid") +
      "&parentName=" +
      CourseListManagement.parentName +
      "&parentPath=" +
      CourseListManagement.parentPath +
      "&topParentPath=" +
      CourseListManagement.topParentPath +
      "&topParentName=" +
      CourseListManagement.topParentName +
      '">' +
      oData +
      "</a>";

    elLiner.innerHTML = url;
  },

  selectAllAdditionalFilter: function () {
    return "&filter=" + CourseListManagement.filterText;
  },

  init: function (oConfig) {
    this.filterText = oConfig.filterText || "";
    this.link = oConfig.link || "alms/marketplace";
    this.oLangs.set(oConfig.langs || {});
    var oLangs = this.oLangs;
    this.parentName= oConfig.parentName;
    this.parentPath= oConfig.parentPath;
    this.topParentName= oConfig.topParentName;
    this.topParentPath= oConfig.topParentPath;

    YAHOO.util.Event.onDOMReady(function (e) {
      YAHOO.util.Event.addListener("filter_text", "keypress", function (e) {
        switch (YAHOO.util.Event.getCharCode(e)) {
          case 13:
            {
              YAHOO.util.Event.preventDefault(e);
              CourseListManagement.filterText = this.value;
              DataTable_marketplace_courselist.refresh();
            }
            break;
        }
      });

      YAHOO.util.Event.addListener("filter_set", "click", function (e) {
        YAHOO.util.Event.preventDefault(e);
        CourseListManagement.filterText =
          YAHOO.util.Dom.get("filter_text").value;
        DataTable_marketplace_courselist.refresh();
      });

      YAHOO.util.Event.addListener("filter_reset", "click", function (e) {
        YAHOO.util.Event.preventDefault(e);
        YAHOO.util.Dom.get("filter_text").value = "";
        CourseListManagement.filterText = "";
        DataTable_marketplace_courselist.refresh();
      });

      // var elListConfirm = ["remind_multi_over", "remind_multi_bottom"];

      // YAHOO.util.Event.addListener(elListConfirm, "click", function (e) {
      //   var body,
      //     o = DataTableSelector_marketplace_courselist;
      //   if (o.num_selected > 0) {
      //     body =
      //       '<form method="POST" id="remind_dialog_form" action="' +
      //       this.href +
      //       '">' +
      //       "<p>Remind: " +
      //       o.num_selected +
      //       " incomplete profile users</p>" +
      //       '<input type="hidden" value="' +
      //       o.toString() +
      //       '" name="users" />' +
      //       "</form>";
      //   } else {
      //     body = "<p>" + oLangs.get("_EMPTY_SELECTION") + "</p>";
      //   }
      //   CreateDialog("remind_dialog", {
      //     width: "500px",
      //     modal: true,
      //     close: true,
      //     visible: false,
      //     fixedcenter: true,
      //     constraintoviewport: true,
      //     draggable: true,
      //     hideaftersubmit: false,
      //     isDynamic: false,
      //     confirmOnly: o.num_selected > 0 ? false : true,
      //     header: oLangs.get("_AREYOUSURE"),
      //     body: body,
      //     callback: function (d) {
      //       YAHOO.util.Dom.get("ui_feedback_box").innerHTML = d.message;
      //       this.destroy();
      //       DataTable_marketplace_courselist.refresh();
      //     },
      //   }).call(this, e);
      // });
    });
  },
};
