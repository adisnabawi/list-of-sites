(function () {
	'use strict';

	// Live search over the cards of one list. Nothing leaves the page.
	function init(root) {
		var input = root.querySelector('[data-los-search]');
		if (!input) {
			return;
		}
		var items = Array.prototype.slice.call(root.querySelectorAll('.los__item'));
		var count = root.querySelector('[data-los-count]');
		var none = root.querySelector('[data-los-none]');
		var clearButtons = root.querySelectorAll('[data-los-clear]');
		var box = root.querySelector('.los-clear');

		function format(template, n, total) {
			return (template || '').replace('{n}', n).replace('{total}', total);
		}

		function update() {
			var q = input.value.trim().toLowerCase();
			var shown = 0;
			items.forEach(function (item) {
				var match = !q || (item.getAttribute('data-los-text') || '').indexOf(q) !== -1;
				item.hidden = !match;
				if (match) {
					shown++;
				}
			});

			if (count) {
				var total = items.length;
				count.textContent = q
					? format(count.getAttribute('data-fmt-some'), shown, total)
					: format(count.getAttribute('data-fmt-all'), total, total);
			}
			if (none) {
				none.hidden = shown !== 0;
			}
			if (box) {
				box.hidden = !q;
			}
		}

		input.addEventListener('input', update);
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && input.value) {
				input.value = '';
				update();
			}
		});

		Array.prototype.forEach.call(clearButtons, function (button) {
			button.addEventListener('click', function () {
				input.value = '';
				update();
				input.focus();
			});
		});
	}

	function ready() {
		Array.prototype.forEach.call(document.querySelectorAll('.los'), init);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', ready);
	} else {
		ready();
	}
})();
