(function () {
	'use strict';

	var i18n = window.iiumLosAdmin || {};

	/* Copy shortcode ------------------------------------------------------ */

	function fallbackCopy(input) {
		input.focus();
		input.select();
		try {
			return document.execCommand('copy');
		} catch (err) {
			return false;
		}
	}

	function flash(button, text) {
		var original = button.getAttribute('data-label') || button.textContent;
		button.setAttribute('data-label', original);
		button.textContent = text;
		setTimeout(function () {
			button.textContent = original;
		}, 1500);
	}

	document.addEventListener('click', function (e) {
		var copy = e.target.closest('.los-copy');
		if (copy) {
			var input = document.getElementById(copy.getAttribute('data-copy-target'));
			if (!input) {
				return;
			}
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(input.value).then(
					function () { flash(copy, i18n.copied); },
					function () { flash(copy, fallbackCopy(input) ? i18n.copied : i18n.copyFailed); }
				);
			} else {
				flash(copy, fallbackCopy(input) ? i18n.copied : i18n.copyFailed);
			}
			return;
		}

		var fill = e.target.closest('[data-fill]');
		if (fill) {
			var target = document.getElementById(fill.getAttribute('data-fill'));
			if (target) {
				target.value = fill.getAttribute('data-value');
				target.focus();
			}
		}
	});

	document.addEventListener('submit', function (e) {
		if (e.target.classList && e.target.classList.contains('los-delete-form')) {
			if (!window.confirm(i18n.confirmDel)) {
				e.preventDefault();
			}
		}
	});

	/* Media library picker ------------------------------------------------ */

	var frame;

	function openPicker(onSelect) {
		if (!window.wp || !wp.media) {
			return;
		}
		frame = wp.media({
			title: i18n.chooseImage,
			button: { text: i18n.useImage },
			library: { type: 'image' },
			multiple: false
		});
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			var sizes = att.sizes || {};
			var thumb = (sizes.medium || sizes.thumbnail || sizes.full || {}).url || att.url;
			onSelect(att.id, thumb);
		});
		frame.open();
	}

	function setPickerState(root, id, thumbUrl) {
		var input = root.querySelector('[data-picker-input]');
		var thumb = root.querySelector('[data-picker-thumb]');
		var choose = root.querySelector('[data-picker-choose]');
		var remove = root.querySelector('[data-picker-remove]');

		input.value = id || '';
		if (remove) {
			remove.hidden = !id;
		}
		if (choose) {
			choose.textContent = id ? i18n.changeImage : i18n.chooseImage;
		}
		if (thumb) {
			var fallback = thumb.getAttribute('data-fallback');
			var url = id ? thumbUrl : fallback;
			thumb.textContent = '';
			if (url) {
				var img = document.createElement('img');
				img.src = url;
				img.alt = '';
				thumb.appendChild(img);
			} else {
				var icon = document.createElement('span');
				icon.className = 'dashicons dashicons-format-image';
				thumb.appendChild(icon);
			}
		}
		root.dispatchEvent(new CustomEvent('los:picker', { bubbles: true, detail: { id: id, url: thumbUrl } }));
	}

	document.addEventListener('click', function (e) {
		var root = e.target.closest('[data-picker]');
		if (!root) {
			return;
		}
		if (e.target.closest('[data-picker-choose]')) {
			e.preventDefault();
			openPicker(function (id, url) { setPickerState(root, id, url); });
		} else if (e.target.closest('[data-picker-remove]')) {
			e.preventDefault();
			setPickerState(root, 0, '');
		}
	});

	/* Live preview -------------------------------------------------------- */

	var form = document.getElementById('los-settings-form');
	var preview = document.getElementById('los-preview');
	if (!form || !preview) {
		return;
	}

	var list = preview.querySelector('.los');
	if (!list) {
		return;
	}

	function field(name) {
		return form.querySelector('[name="iium_los[' + name + ']"]');
	}

	function radio(name) {
		var checked = form.querySelector('[name="iium_los[' + name + ']"]:checked');
		return checked ? checked.value : '';
	}

	function checkbox(name) {
		var box = form.querySelector('input[type="checkbox"][name="iium_los[' + name + ']"]');
		return box && box.checked ? '1' : '0';
	}

	// Same contrast rule as iium_los_on_color() in PHP.
	function onColor(hex) {
		var h = hex.replace('#', '');
		if (h.length === 3) {
			h = h.charAt(0) + h.charAt(0) + h.charAt(1) + h.charAt(1) + h.charAt(2) + h.charAt(2);
		}
		var lum = 0;
		[0.2126, 0.7152, 0.0722].forEach(function (w, i) {
			var c = parseInt(h.substr(i * 2, 2), 16) / 255;
			c = c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
			lum += w * c;
		});
		return 1.05 / (lum + 0.05) >= (lum + 0.05) / 0.06 ? '#ffffff' : '#111827';
	}

	function apply() {
		list.setAttribute('data-layout', radio('layout'));
		list.setAttribute('data-columns', radio('columns'));
		list.setAttribute('data-style', radio('card_style'));
		list.setAttribute('data-ratio', radio('image_ratio'));
		list.setAttribute('data-fit', radio('image_fit'));

		['image', 'host', 'updated', 'button', 'search'].forEach(function (key) {
			list.setAttribute('data-show-' + key, checkbox('show_' + key));
		});

		var accent = field('accent').value;
		list.style.setProperty('--los-accent', accent);
		list.style.setProperty('--los-on-accent', onColor(accent));

		var radius = field('radius').value;
		list.style.setProperty('--los-radius', radius + 'px');
		var out = form.querySelector('.los-range output');
		if (out) {
			out.textContent = radius + 'px';
		}

		list.setAttribute('data-show-contact', checkbox('show_contact'));
		list.setAttribute('data-show-description', radio('show_description'));

		var heading = field('heading').value.trim();
		var intro = field('intro').value.trim();
		var headEl = list.querySelector('[data-los-heading]');
		var introEl = list.querySelector('[data-los-intro]');
		if (headEl && introEl) {
			headEl.textContent = heading;
			headEl.hidden = !heading;
			introEl.textContent = intro;
			introEl.hidden = !intro;
		}

		var search = list.querySelector('[data-los-search]');
		if (search) {
			search.placeholder = field('search_placeholder').value.trim() || field('search_placeholder').getAttribute('data-default');
		}
		var noneText = list.querySelector('[data-los-none-text]');
		if (noneText) {
			noneText.textContent = field('no_results').value.trim() || field('no_results').getAttribute('data-default');
		}
		var label = field('updated_label').value.trim() || field('updated_label').getAttribute('data-default');
		Array.prototype.forEach.call(list.querySelectorAll('[data-los-date-label]'), function (el) {
			el.textContent = label;
		});

		var text = field('button_text').value.trim() || preview.getAttribute('data-default-label');
		Array.prototype.forEach.call(list.querySelectorAll('.los-btn__label'), function (el) {
			el.textContent = text;
		});
	}

	form.addEventListener('input', apply);
	form.addEventListener('change', apply);

	Array.prototype.forEach.call(form.querySelectorAll('.los-swatch'), function (btn) {
		btn.addEventListener('click', function () {
			field('accent').value = btn.getAttribute('data-color');
			apply();
		});
	});

	// Show the chosen default picture in the preview cards that have no picture.
	var originals = new Map();
	form.addEventListener('los:picker', function (e) {
		var cards = list.querySelectorAll('.los-card__media');
		Array.prototype.forEach.call(cards, function (media) {
			if (!originals.has(media)) {
				originals.set(media, media.innerHTML);
			}
			if (e.detail.id) {
				media.textContent = '';
				var img = document.createElement('img');
				img.className = 'los-card__img';
				img.src = e.detail.url;
				img.alt = '';
				media.appendChild(img);
			} else {
				media.innerHTML = originals.get(media);
			}
		});
	});

	apply();
})();
