(function () {
	'use strict';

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
		var button = e.target.closest('.clipiiumbtn');
		if (!button) {
			return;
		}
		var input = document.getElementById(button.getAttribute('data-copy-target'));
		if (!input) {
			return;
		}

		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(input.value).then(
				function () { flash(button, 'Copied!'); },
				function () { flash(button, fallbackCopy(input) ? 'Copied!' : 'Copy failed'); }
			);
		} else {
			flash(button, fallbackCopy(input) ? 'Copied!' : 'Copy failed');
		}
	});

	// Ask before deleting a shortcode (rendered in the admin only).
	document.addEventListener('submit', function (e) {
		if (e.target.classList && e.target.classList.contains('iium-los-delete-form')) {
			if (!window.confirm('Delete this shortcode? Pages using it will show nothing.')) {
				e.preventDefault();
			}
		}
	});
})();
