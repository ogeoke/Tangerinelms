/*
 * Course calendar: restyles the "New event" / "Edit event" / event details dialogs.
 *
 * The dialogs are still built by calendar_helper.js from the server's form description and
 * sendEvent() still reads the original start_*, end_* selects, so those selects stay in the page
 * (hidden). Native date and time fields drive them and show the value in a readable form.
 */
(function () {
	var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

	function byId(id) {
		return document.getElementById(id);
	}

	function pad(n) {
		n = parseInt(n, 10) || 0;
		return (n < 10 ? '0' : '') + n;
	}

	function icon(name) {
		return '<i data-lucide="' + name + '"></i>';
	}

	function setSelect(id, value) {
		var el = byId(id);
		if (!el) {
			return;
		}
		value = String(parseInt(value, 10));
		var found = false;
		for (var i = 0; i < el.options.length; i++) {
			if (el.options[i].value === value) {
				found = true;
				break;
			}
		}
		if (!found) {
			var opt = document.createElement('option');
			opt.value = value;
			opt.text = value;
			el.appendChild(opt);
		}
		el.value = value;
	}

	function getDate(prefix) {
		return byId(prefix + '_year').value + '-' + pad(byId(prefix + '_month').value) + '-' + pad(byId(prefix + '_day').value);
	}

	function getTime(prefix) {
		return pad(byId(prefix + '_hour').value) + ':' + pad(byId(prefix + '_min').value);
	}

	function dateLabel(value) {
		var p = value.split('-');
		if (p.length !== 3) {
			return '';
		}
		return parseInt(p[2], 10) + ' ' + MONTHS[parseInt(p[1], 10) - 1] + ' ' + p[0];
	}

	function field(label, content, extra) {
		return '<div class="ev-field' + (extra ? ' ' + extra : '') + '"><label>' + label + '</label>' + content + '</div>';
	}

	function picker(kind, prefix, iconName) {
		return '<div class="ev-input ev-input-' + kind + '" data-prefix="' + prefix + '">' + icon(iconName)
			+ '<span class="ev-value"></span><input type="' + kind + '" class="ev-native" tabindex="0" /></div>';
	}

	function refresh(root) {
		var inputs = root.querySelectorAll('.ev-input');
		for (var i = 0; i < inputs.length; i++) {
			var wrap = inputs[i];
			var prefix = wrap.getAttribute('data-prefix');
			var native = wrap.querySelector('.ev-native');
			var shown = wrap.querySelector('.ev-value');
			if (native.type === 'date') {
				native.value = getDate(prefix);
				shown.textContent = dateLabel(native.value);
			} else {
				native.value = getTime(prefix);
				shown.textContent = native.value;
			}
		}
	}

	function bind(root) {
		var inputs = root.querySelectorAll('.ev-input');
		Array.prototype.forEach.call(inputs, function (wrap) {
			var prefix = wrap.getAttribute('data-prefix');
			var native = wrap.querySelector('.ev-native');
			native.addEventListener('click', function () {
				try {
					if (native.showPicker) {
						native.showPicker();
					}
				} catch (e) { /* the browser has no picker: the field still accepts typing */ }
			});
			native.addEventListener('change', function () {
				if (!native.value) {
					refresh(root);
					return;
				}
				if (native.type === 'date') {
					var p = native.value.split('-');
					setSelect(prefix + '_year', p[0]);
					setSelect(prefix + '_month', p[1]);
					setSelect(prefix + '_day', p[2]);
					// the end can never be before the start
					if (prefix === 'start' && getDate('end') < getDate('start')) {
						setSelect('end_year', p[0]);
						setSelect('end_month', p[1]);
						setSelect('end_day', p[2]);
					}
					if (prefix === 'end' && getDate('end') < getDate('start')) {
						setSelect('start_year', p[0]);
						setSelect('start_month', p[1]);
						setSelect('start_day', p[2]);
					}
				} else {
					var t = native.value.split(':');
					setSelect(prefix + '_hour', t[0]);
					setSelect(prefix + '_min', t[1]);
					setSelect(prefix + '_sec', 0);
				}
				refresh(root);
			});
		});
	}

	function headerHtml(iconName, title, subtitle) {
		return '<div class="ev-head"><span class="ev-head-icon">' + icon(iconName) + '</span>'
			+ '<div class="ev-head-text"><h3>' + title + '</h3><p>' + subtitle + '</p></div></div>';
	}

	function finish(w) {
		var close = w.close || (w.element && w.element.querySelector('.container-close'));
		if (close && !close.querySelector('i')) {
			close.innerHTML = icon('x');
			close.setAttribute('aria-label', 'Close');
		}
		if (window.lucide && window.lucide.createIcons) {
			window.lucide.createIcons();
		}
	}

	function relabelButtons(w, saveText, closeText) {
		var buttons = w.element.querySelectorAll('.ft button');
		if (!buttons.length) {
			return;
		}
		buttons[buttons.length - 1].textContent = closeText;
		if (saveText) {
			buttons[0].textContent = saveText;
		}
	}

	/** Called by editEvent() once the dialog is in the page. */
	window.modernizeEventDialog = function (w, isEdit) {
		if (!w || !w.body || !byId('start_day')) {
			return;
		}
		YAHOO.util.Dom.addClass(w.element, 'ev-dialog');
		var tt = window._TT || {};
		var table = w.body.querySelector('table.eventForm');

		w.setHeader(isEdit
			? headerHtml('calendar-cog', 'Edit event', 'Update the details of this event.')
			: headerHtml('calendar-plus', tt._NEW_EVENT || 'New event', 'Add an event to your course calendar.'));

		var privateBox = byId('private');
		var title = byId('title');
		var description = byId('description');
		var category = byId('category');

		var form = document.createElement('div');
		form.className = 'ev-form';
		form.innerHTML =
			(privateBox ? '<label class="ev-private" for="private"><span class="ev-check"></span><span class="ev-private-text"><strong>'
				+ (tt._PRIVATE || 'Private') + ' event</strong><small>Only visible to you.</small></span></label>' : '')
			+ '<div class="ev-grid">'
			+ field('Start date', picker('date', 'start', 'calendar'))
			+ field('Start time', picker('time', 'start', 'clock'))
			+ field('End date', picker('date', 'end', 'calendar'))
			+ field('End time', picker('time', 'end', 'clock'))
			+ '</div>'
			+ field(tt._CATEGORY || 'Category', '<div class="ev-slot" data-slot="category"></div>')
			+ field(tt._SUBJECT || 'Title', '<div class="ev-slot" data-slot="title"></div>')
			+ field((tt._DESCR || 'Description') + ' <span class="ev-pill">Optional</span>', '<div class="ev-slot" data-slot="description"></div>')
			+ '<div class="ev-original" style="display:none"></div>';

		var original = form.querySelector('.ev-original');
		var slots = {};
		Array.prototype.forEach.call(form.querySelectorAll('.ev-slot'), function (s) {
			slots[s.getAttribute('data-slot')] = s;
		});

		// the original controls move into the new layout so their ids (and the saving code) are unchanged
		if (privateBox) {
			form.querySelector('.ev-check').appendChild(privateBox);
		}
		['start', 'end'].forEach(function (p) {
			['day', 'month', 'year', 'hour', 'min', 'sec'].forEach(function (part) {
				var el = byId(p + '_' + part);
				if (el) {
					original.appendChild(el);
				}
			});
		});
		if (category) {
			category.className = 'ev-control';
			category.removeAttribute('style');
			slots.category.appendChild(category);
		}
		if (title) {
			title.className = 'ev-control';
			title.removeAttribute('style');
			title.setAttribute('placeholder', 'Enter an event title');
			title.setAttribute('autocomplete', 'off');
			slots.title.appendChild(title);
		}
		if (description) {
			description.className = 'ev-control';
			description.removeAttribute('style');
			description.setAttribute('placeholder', 'Add details for attendees...');
			description.setAttribute('rows', '4');
			slots.description.appendChild(description);
		}

		if (table) {
			w.body.insertBefore(form, table);
			table.parentNode.removeChild(table);
		} else {
			w.body.insertBefore(form, w.body.firstChild);
		}

		// selecting the text in the fields on focus is the old behaviour and clashes with the placeholders
		[title, description].forEach(function (el) {
			if (el) {
				el.onfocus = null;
			}
		});

		bind(form);
		refresh(form);
		relabelButtons(w, 'Save changes', 'Cancel');
		finish(w);
		if (title) {
			try {
				title.focus();
			} catch (e) { /* ignore */ }
		}
		w.center && w.center();
	};

	/** Called by delEvent() once the "Are you sure?" dialog is in the page. */
	window.modernizeEventConfirm = function (w) {
		if (!w || !w.element) {
			return;
		}
		YAHOO.util.Dom.addClass(w.element, 'ev-dialog');
		YAHOO.util.Dom.addClass(w.element, 'ev-dialog-confirm');
		w.setHeader(headerHtml('trash-2', (window._TT && window._TT._DEL_EVENT) || 'Delete', 'This event will be removed from the calendar.'));
		finish(w);
		w.center && w.center();
	};

	/** Called by viewEvent() once the details dialog is in the page. */
	window.modernizeEventDetails = function (w) {
		if (!w || !w.element) {
			return;
		}
		YAHOO.util.Dom.addClass(w.element, 'ev-dialog');
		YAHOO.util.Dom.addClass(w.element, 'ev-dialog-view');
		w.setHeader(headerHtml('calendar-days', (window._TT && window._TT._EVENT) || 'Event', 'Details of this event.'));
		finish(w);
		w.center && w.center();
	};
}());
