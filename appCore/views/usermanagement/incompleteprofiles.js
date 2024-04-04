

var ProfileManagement = {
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
				"&filter=" + ProfileManagement.filterText;
	},

	initEvent: function() {
		var updateSelected = function() {
			var num = this.num_selected;
			var prefix = "num_users_selected_", D = YAHOO.util.Dom;
			D.get(prefix+"top").innerHTML = num;
			D.get(prefix+"bottom").innerHTML = num;
		};
		var ds = DataTableSelector_incompleteprofileusers;
		ds.subscribe("add", updateSelected);
		ds.subscribe("remove", updateSelected);
		ds.subscribe("reset", updateSelected);
	},

	beforeRenderEvent: function() {
		var elList = YAHOO.util.Selector.query('a[id^=user_details_]');
		YAHOO.util.Event.purgeElement(elList);

		var elList = YAHOO.util.Selector.query('a[id^=user_remind_]');
		YAHOO.util.Event.purgeElement(elList);

		var elList = YAHOO.util.Selector.query('a[id^=user_mod_]');
		YAHOO.util.Event.purgeElement(elList);
	},

	postRenderEvent: function() {
		var elList = YAHOO.util.Selector.query('a[id^=user_remind_]');
		YAHOO.util.Event.addListener(elList, "click", CreateDialog("incompleteprofileusers_remind_dialog", {
			width: "500px",
			modal: true,
			close: true,
			visible: false,
			fixedcenter: true,
			constraintoviewport: true,
			draggable: true,
			hideaftersubmit: false,
			isDynamic: false,
			header: ProfileManagement.oLangs.get('_AREYOUSURE'),
			body: function() {
				var oRecord = DataTable_incompleteprofileusers.getRecord(this);
				return '<form method="POST" id="incompleteprofileusers_remind_dialog_form" action="'+this.href+'">'
					+'<p>Remind User: <b>'+oRecord.getData("userid")+'</b></p>'
					+'</form>';
			},
			callback: function(o) {
				YAHOO.util.Dom.get('ui_feedback_box').innerHTML =o.message;
				this.destroy();
				DataTable_incompleteprofileusers.refresh();
			}
		}));
	},

	remindFormatter: function(elLiner, oRecord, oColumn, oData) {
		elLiner.innerHTML = '<a id="user_remind_'+oRecord.getData("id")+'" style="color:black;"'
				+' href="ajax.adm_server.php?r=' + ProfileManagement.link + '/remind_incompleteuser&id_user='+oRecord.getData("id")+'" '
				+' title="Remind: '+oRecord.getData("userid")+'">'
				+'<span class="fa fa-envelope-o"></span></a>';
	},


	labelFormatter: function(elLiner, oRecord, oColumn, oData) {
		elLiner.innerHTML = '<label for="incompleteprofileusers_sel_'+oRecord.getData("id")+'">'+oData+'</label>';
	},

	selectAllAdditionalFilter: function() {
		return "&filter=" + ProfileManagement.filterText;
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
						ProfileManagement.filterText = this.value;
						DataTable_incompleteprofileusers.refresh();
					} break;
				}
			});

			YAHOO.util.Event.addListener("filter_set", "click", function(e) {
				YAHOO.util.Event.preventDefault(e);
				ProfileManagement.filterText = YAHOO.util.Dom.get("filter_text").value;
				DataTable_incompleteprofileusers.refresh();
			});

			YAHOO.util.Event.addListener("filter_reset", "click", function(e) {
				YAHOO.util.Event.preventDefault(e);
				YAHOO.util.Dom.get("filter_text").value = "";
				ProfileManagement.filterText = "";
				DataTable_incompleteprofileusers.refresh();
			});

			var elListConfirm = ["remind_multi_over", "remind_multi_bottom"];

			YAHOO.util.Event.addListener(elListConfirm, "click", function(e) {
				var body, o = DataTableSelector_incompleteprofileusers;
				if (o.num_selected > 0) {
					body = '<form method="POST" id="remind_dialog_form" action="'+this.href+'">'
						+'<p>Remind: '+o.num_selected+' incomplete profile users</p>'
						+'<input type="hidden" value="'+o.toString()+'" name="users" />'
						+'</form>';
				} else {
					body = '<p>'+oLangs.get('_EMPTY_SELECTION')+'</p>';
				}
				CreateDialog("remind_dialog", {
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
					callback: function(d) {
						YAHOO.util.Dom.get('ui_feedback_box').innerHTML =d.message;
						this.destroy();
						DataTable_incompleteprofileusers.refresh();
					}
				}).call(this, e);
			});

		});
	}
}