

var CourseFolderTree = function(id, oConfig) {

	CourseFolderTree.superclass.constructor.call(this, id, oConfig);

	this.setNodeClickEvent(this.refreshTable, this);
	this.setOptionClickEvent(this.executeOption, this);
	this.setDragDropEvent(this.moveNode, this);

	if (oConfig.addFolderButton) {
		YAHOO.util.Event.addListener(oConfig.addFolderButton, "click", this.insertNewCategoryFolder, this, true);
	}
};

YAHOO.lang.extend(CourseFolderTree, FolderTree, {

	refreshTable: function(oNode) {
		Courses.selectedFolder = this._getNodeId(oNode);
		DataTable_course_table.refresh();
	},

	executeOption: function(node, option) {
		//option == { command: "any command string", node: [node instance] }
		switch (option.command) {

			case "modify": {
				this.renameCategoryFolder(node);
			}break;

			case "delete": {
				this.deleteNodeEvent(node);
			}break;

			default: {}

		}
	},

	insertNewCategoryFolder: function(e) {
		var dialog, idDialog = this.id+"_addfolder_popup", oScope = this;

		YAHOO.util.Event.preventDefault(e);

		var clickYes = function() { //this is the popup
			var node = oScope.getSelectedNodeId();
			var name = YAHOO.util.Dom.get('newfolder_name').value;

			setDialogLoadingMsg(this);

			oScope.createFolder({
				idNode: node,
				nodeName: name,
				popupToClose: this
			});
		};
		var clickNo = function() {
			this.destroy();
		}

		var dialogEl = document.createElement("div");
		dialogEl.id = idDialog;
		document.body.appendChild(dialogEl);

		dialog = new YAHOO.widget.SimpleDialog(idDialog, {
			width: "500px",
			fixedcenter: true,
			visible: false,
			draggable: true,
			close: true,
			constraintoviewport: true,
			modal: true,
			buttons: [{
				text: this._lang.get('_CONFIRM'),
				handler: clickYes,
				isDefault:true
			}, {
				text: this._lang.get('_UNDO'),
				handler: clickNo
			}]
		} );


		dialog.setHeader(this._lang.get('_NEW_FOLDER_NAME'));
		dialog.setBody('<div id="ajax_error_message" style="display:none; color:red; font-weight:bold; margin:8px 0px;"></div>'+this._lang.get('_NAME')+':&nbsp;<input type="text" id="newfolder_name" />');

		dialog.render();
		dialog.show();

		YAHOO.util.Dom.get("newfolder_name").focus();
	},


	renameCategoryFolder: function(nodeToRename) {
		var dialog, idDialog = this.id+"_renamefolder_popup", oScope = this;

		var clickYes = function() { //this is the popup
			var node = oScope._getNodeId(nodeToRename);
			var name = YAHOO.util.Dom.get('changefolder_name').value;
			var status_checkbox = YAHOO.util.Dom.get('changefolder_status');
			var status = status_checkbox.checked ? 1 : 0;

			setDialogLoadingMsg(this);

			oScope.modifyFolder({
				idNode: node,
				nodeName: name,
				popupToClose: this,
				status:status
			});
		};
		var clickNo = function() {
			this.destroy();
		}

		var dialogEl = document.createElement("div");
		dialogEl.id = idDialog;
		document.body.appendChild(dialogEl);

		dialog = new YAHOO.widget.SimpleDialog(idDialog, {
			width: "500px",
			fixedcenter: true,
			visible: false,
			draggable: true,
			close: true,
			constraintoviewport: true,
			modal: true,
			buttons: [{
				text: this._lang.get('_CONFIRM'),
				handler: clickYes,
				isDefault:true
			}, {
				text: this._lang.get('_UNDO'),
				handler: clickNo
			}]
		} );

		var nodetoEdit = this._getNodeById(oScope._getNodeId(nodeToRename));
		dialog.setHeader(this._lang.get('_MOD'));
		var cat_status = nodeToRename.data.status;
		var isChecked = cat_status == 1 ? 'checked' : '';

		dialog.setBody(
			'<div id="ajax_error_message" style="display:none; color:red; font-weight:bold; margin:8px 0px;"></div><label for="changefolder_name">'+this._lang.get('_NAME') + ':</label>&nbsp;<input type="text" id="changefolder_name" value="' + nodeToRename.getLabel() + '"/>' +
			'<br/><br/><label for="changefolder_status" style="display:flex">Visible to users:&nbsp;<input type="checkbox" style="margin:0;" name="changefolder_status" id="changefolder_status" value="1" ' + isChecked + ' /></label>'
		);

		dialog.render();
		dialog.show();

		YAHOO.util.Dom.get("changefolder_name").focus();
	},


	moveNode: function(src, dest, oData) {
		var oScope = this;
		var par_src = this._getNodeId(src);
		var par_dest = this._getNodeId(dest);

		setDialogLoadingMsg(this);

		CreateDialog(this.id+"_move_orgbranch_dialog", {
			width: "500px",
			modal: true,
			close: true,
			visible: false,
			fixedcenter: true,
			constraintoviewport: true,
			draggable: true,
			hideaftersubmit: false,
			isDynamic: false,
			header: this._lang.get('_AREYOUSURE'),
			body: function() {
				var ajaxUrl = this._serverUrl + '&command=move&src='+par_src+'&dest='+par_dest;
				return '<form method="POST" id="move_category_form" action="'+ajaxUrl+'">'
					+'<p>'+this._lang.get('_MOVE')+'</p>'
					+'</form>';
			},
			callback: function(o) {
				unsetDialogLoadingMsg(this);
				this.destroy();
				if (o.success) {
					oScope._tree.popNode(src);
					src.appendTo(dest);
					oScope.refresh();
					oScope._alternateLines();
				}
				DataTable_usertable.refresh();
			}
		}).call(this);

		oData.oDD.backToStart();
	},

	toString: function() {
		return "CourseFolderTree '"+this.id+"'";
	}
});
