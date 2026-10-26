<script type="text/javascript">
	YAHOO.util.Event.onDOMReady(function() {
		var assignDelEvents = function(form_prefix, del_prefix, title_prefix) {
			var elList = YAHOO.util.Selector.query('a[id^='+del_prefix+']');
			YAHOO.util.Event.addListener(elList, "click", function(e) {
				YAHOO.util.Event.preventDefault(e);

				var confirm = function() { this.submit(); };
				var undo = function() { this.destroy(); };

				var setDialogErrorMessage = function(message) {
					var el = YAHOO.util.Dom.get("<?php echo $id; ?>_del_dialog_message");
					if (el) el.innerHTML = message;
				}

				var delDialog = new YAHOO.widget.Dialog("usertable_delDialog", {
					width: "500px",
					modal: true,
					close: true,
					visible: false,
					fixedcenter: true,
					constraintoviewport: true,
					draggable: true,
					hideaftersubmit: false,
					buttons: [
						{text:"<?php echo Lang::t('_CONFIRM', 'standard'); ?>", handler: confirm, isDefault: true},
						{text:"<?php echo Lang::t('_UNDO', 'standard'); ?>", handler: undo}
					]
				});

				delDialog.hideEvent.subscribe(function(e, args) {
					YAHOO.util.Event.stopEvent(args[0]);
					this.destroy();
				}, delDialog);

				delDialog.callback = {
					success: function(oResponse) {
						var x, o = YAHOO.lang.JSON.parse(oResponse.responseText);
						if (o.success) {
							delDialog.destroy();
							YAHOO.util.Dom.get(form_prefix+'tab_advice').submit();
						} else {
							setDialogErrorMessage(o.message ? o.message : "<?php echo Lang::t('_OPERATION_FAILURE'); ?>");
						}
					},
					failure: function() { setDialogErrorMessage("<?php echo Lang::t('_CONNECTION_ERROR', 'standard'); ?>"); },
					scope: delDialog
				};

				var el_name = YAHOO.util.Dom.get(title_prefix+this.id.replace(del_prefix, ''));
				delDialog.setHeader("<?php echo Lang::t('_AREYOUSURE'); ?>");
				delDialog.setBody(
					'<div id="<?php echo $id; ?>_del_dialog_message"></div>'
					+'<form method="POST" id="<?php echo $id; ?>_del_dialog_form" action="'+this.href+'">'
					+'<p><?php echo Lang::t('_DEL', 'standard'); ?>:&nbsp;<b>'+(el_name ? el_name.innerHTML : '')+'</b></p>'
					+'</form>'
				);

				delDialog.render(document.body);
				delDialog.show();

				// the dialog in the new look (the same as the one of the calendar): an icon, a title, a line of explanation, and a red Delete button
				YAHOO.util.Dom.addClass(delDialog.element, 'ev-dialog');
				YAHOO.util.Dom.addClass(delDialog.element, 'ev-dialog-confirm');
				delDialog.setHeader('<div class="ev-head"><span class="ev-head-icon"><i data-lucide="trash-2" aria-hidden="true"></i></span>'
					+ '<div class="ev-head-text"><h3>Delete this message?</h3><p>It is removed from your list.</p></div></div>');
				var ftButtons = delDialog.element.querySelectorAll('.ft button');
				if (ftButtons.length > 1) {
					ftButtons[0].textContent = "<?php echo Lang::t('_DEL', 'standard'); ?>";
				}
				var closeLink = delDialog.element.querySelector('.container-close');
				if (closeLink && !closeLink.querySelector('i')) {
					closeLink.innerHTML = '<i data-lucide="x" aria-hidden="true"></i>';
					closeLink.setAttribute('aria-label', 'Close');
				}
				if (window.lucide && window.lucide.createIcons) {
					window.lucide.createIcons();
				}
				if (delDialog.center) { delDialog.center(); }
			});
		};

		assignDelEvents('inbox_', '_del_inbox_', '_title_inbox_');
		assignDelEvents('outbox_', '_del_outbox_', '_title_outbox_');
	});
</script>
