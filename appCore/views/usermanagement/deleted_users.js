

var DeletedManagement = {
	filterText: "",
	oLangs: new LanguageManager(),
	link: '',

	requestBuilder: function (oState, oSelf) {
		var sort, dir, startIndex, results;
		oState = oState || {pagination: null, sortedBy: null};
		startIndex = (oState.pagination) ? oState.pagination.recordOffset : 0;
		results = (oState.pagination) ? oState.pagination.rowsPerPage : null;
		sort = (oState.sortedBy) ? oState.sortedBy.key : oSelf.getColumnSet().keys[0].getKey();
		dir = (oState.sortedBy && oState.sortedBy.dir === YAHOO.widget.DataTable.CLASS_DESC) ? "desc" : "asc";
		return  "&results=" 	+ results +
				"&startIndex=" 	+ startIndex +
				"&sort="		+ sort +
				"&dir="			+ dir +
				"&filter=" + DeletedManagement.filterText;
	},

	initEvent: function() {
		var updateSelected = function() {
			var num = this.num_selected;
			var prefix = "num_users_selected_", D = YAHOO.util.Dom;
			D.get(prefix+"top").innerHTML = num;
			D.get(prefix+"bottom").innerHTML = num;
		};
		var ds = DataTableSelector_deletedtable;
		ds.subscribe("add", updateSelected);
		ds.subscribe("remove", updateSelected);
		ds.subscribe("reset", updateSelected);
	},

	beforeRenderEvent: function() {		var elList = YAHOO.util.Selector.query('a[id^=user_restore_]');
		YAHOO.util.Event.purgeElement(elList);
	},

	postRenderEvent: function() {
		var elList = YAHOO.util.Selector.query('a[id^=user_restore_]');
		YAHOO.util.Event.addListener(elList, "click", CreateDialog("deletedtable_restore_dialog", {
			width: "500px",
			modal: true,
			close: true,
			visible: false,
			fixedcenter: true,
			constraintoviewport: true,
			draggable: true,
			hideaftersubmit: false,
			isDynamic: false,
			header: DeletedManagement.oLangs.get('_AREYOUSURE'),
			body: function() {
				var oRecord = DataTable_deletedtable.getRecord(this);
				return '<form method="POST" id="deletedtable_restore_dialog_form" action="'+this.href+'">'
					+'<p>Restore: <b>'+oRecord.getData("userid")+'</b></p>'
					+'</form>';
			},
			callback: function(o) {
				//if (o.message) YAHOO.util.Dom.get('ui_feedback_box').innerHTML = o.message;
				this.destroy();
				DataTable_deletedtable.refresh();
			}
		}));
	},

	restoreFormatter: function(elLiner, oRecord, oColumn, oData) {
		var userId = oRecord.getData("id");
		var userName = oRecord.getData("userid");

		elLiner.innerHTML =
			'<a id="user_restore_' + encodeURIComponent(userId) + '"' +
			' href="ajax.adm_server.php?r=' + DeletedManagement.link + '/restore_deleted&id_user=' + encodeURIComponent(userId) + '"' +
			' title="Restore: ' + String(userName).replace(/"/g, '&quot;') + '">' +
			'<i data-lucide="refresh-cw" class="fs-3 me-2"></i>' +
			'</a>';
	},

	labelFormatter: function(elLiner, oRecord, oColumn, oData) {
		elLiner.innerHTML = '<label for="deletedtable_sel_'+oRecord.getData("id")+'">'+oData+'</label>';
	},

	selectAllAdditionalFilter: function() {
		return "&filter=" + DeletedManagement.filterText;
	},

	init: function(oConfig) {
		this.filterText = oConfig.filterText || "";
		this.link = oConfig.link || "adm/usermanagement";
		this.oLangs.set(oConfig.langs || {});
		var oLangs = this.oLangs;

		YAHOO.util.Event.onDOMReady(function(e) {
			YAHOO.util.Event.addListener('filter_text', "keypress", function(e) {
				switch (YAHOO.util.Event.getCharCode(e)) {
					case 13: {
						YAHOO.util.Event.preventDefault(e);
						DeletedManagement.filterText = this.value;
						DataTable_deletedtable.refresh();
					} break;
				}
			});

			YAHOO.util.Event.addListener("filter_set", "click", function(e) {
				YAHOO.util.Event.preventDefault(e);
				DeletedManagement.filterText = YAHOO.util.Dom.get("filter_text").value;
				DataTable_deletedtable.refresh();
			});

			YAHOO.util.Event.addListener("filter_reset", "click", function(e) {
				YAHOO.util.Event.preventDefault(e);
				YAHOO.util.Dom.get("filter_text").value = "";
				DeletedManagement.filterText = "";
				DataTable_deletedtable.refresh();
			});

			var elListRestore = ["restore_multi_bottom", "restore_multi_over"];
			YAHOO.util.Event.addListener(elListRestore, "click", function(e) {
				var body, o = DataTableSelector_deletedtable;
				if (o.num_selected > 0) {
					body = '<form method="POST" id="restore_dialog_form" action="'+this.href+'">'
						+'<p>Restore: '+o.num_selected+' '+oLangs.get('_USERS')+'</p>'
						+'<input type="hidden" value="'+o.toString()+'" name="users" />'
						+'</form>';
				} else {
					body = '<p>'+oLangs.get('_EMPTY_SELECTION')+'</p>';
				}
				CreateDialog("restore_dialog", {
					width: "500px",
					modal: true,
					close: true,
					visible: false,
					fixedcenter: true,
					constraintoviewport: true,
					draggable: true,
					hideaftersubmit: false,
					isDynamic: false,
					confirmOnly: (o.num_selected > 0 ? false : true),
					header: oLangs.get('_AREYOUSURE'),
					body: body,
					callback: function() {
						this.destroy();
						DataTable_deletedtable.refresh();
					}
				}).call(this, e);
			});
		});
	}
}