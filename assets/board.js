(function () {
	'use strict';

	var root = document.querySelector('.bx-board');
	if (!root) {
		return;
	}

	var input = root.querySelector('#bx-q');
	var tiles = Array.prototype.slice.call(root.querySelectorAll('.bx-tile'));
	var boxes = Array.prototype.slice.call(root.querySelectorAll('.bx-box'));
	var nothing = root.querySelector('.bx-nothing');
	var timer = null;

	function fold(text) {
		var out = String(text || '').toLowerCase();
		return out.normalize ? out.normalize('NFD').replace(/[̀-ͯ]/g, '') : out;
	}

	function save(data) {
		clearTimeout(timer);
		timer = setTimeout(function () {
			var body = new FormData();
			body.append('action', 'boxedit_prefs');
			body.append('nonce', root.getAttribute('data-nonce'));
			Object.keys(data).forEach(function (k) {
				body.append(k, String(data[k]).replace(/</g, '\\u003c').replace(/>/g, '\\u003e'));
			});
			fetch(root.getAttribute('data-ajax'), { method: 'POST', body: body, credentials: 'same-origin' }).catch(function () {});
		}, 400);
	}

	function closedList() {
		return boxes.filter(function (b) {
			return b.classList.contains('is-closed');
		}).map(function (b) {
			return b.getAttribute('data-box');
		});
	}

	function svgCopy(svg) {
		var copy = svg.cloneNode(true);
		var all = [copy].concat(Array.prototype.slice.call(copy.querySelectorAll('*')));
		all.forEach(function (n) {
			if (/^(script|foreignobject|style)$/i.test(n.nodeName)) {
				if (n.parentNode) {
					n.parentNode.removeChild(n);
				}
				return;
			}
			Array.prototype.slice.call(n.attributes).forEach(function (a) {
				if (/^on/i.test(a.name) || /href$/i.test(a.name)) {
					n.removeAttribute(a.name);
				}
			});
		});
		copy.removeAttribute('class');
		copy.removeAttribute('id');
		copy.setAttribute('aria-hidden', 'true');
		copy.setAttribute('focusable', 'false');
		return copy;
	}

	function glyphFor(id) {
		if (!id || !window.CSS || !CSS.escape) {
			return null;
		}
		var src = document.querySelector('#adminmenu li#' + CSS.escape(id) + ' .wp-menu-image');
		if (!src) {
			return null;
		}
		var before = getComputedStyle(src, '::before');
		var content = before.content || '';
		if (content && content !== 'none' && content !== 'normal' && content.length > 2) {
			return { glyph: content.replace(/^["']|["']$/g, ''), font: before.fontFamily };
		}
		var svg = src.querySelector('svg');
		if (svg) {
			return { svg: svg };
		}
		var bg = getComputedStyle(src).backgroundImage;
		if (bg && bg !== 'none') {
			return { bg: bg };
		}
		return null;
	}

	root.querySelectorAll('.bx-ico-letter[data-clone]').forEach(function (el) {
		var found = glyphFor(el.getAttribute('data-clone'));
		if (!found) {
			return;
		}
		if (found.glyph) {
			el.textContent = found.glyph;
			el.style.fontFamily = found.font;
			el.style.fontWeight = '400';
			el.style.fontSize = '20px';
		} else if (found.svg) {
			el.textContent = '';
			el.classList.remove('bx-ico-letter');
			el.classList.add('bx-ico-svg');
			el.appendChild(svgCopy(found.svg));
		} else {
			el.textContent = '';
			el.classList.add('bx-ico-bg');
			el.style.backgroundImage = found.bg;
		}
	});

	root.addEventListener('click', function (e) {
		var lid = e.target.closest('.bx-lid-btn');
		if (lid) {
			var box = lid.closest('.bx-box');
			var body = box.querySelector('.bx-body');
			var open = box.classList.contains('is-closed');
			box.classList.toggle('is-closed', !open);
			lid.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open) {
				body.removeAttribute('hidden');
			} else {
				body.setAttribute('hidden', '');
			}
			save({ closed: JSON.stringify(closedList()) });
			return;
		}
		var pages = e.target.closest('.bx-pages-toggle');
		if (pages) {
			var on = pages.getAttribute('aria-pressed') !== 'true';
			var label = pages.querySelector('.bx-pages-label');
			var mark = pages.querySelector('.dashicons');
			var said = root.querySelector('.bx-said');
			pages.setAttribute('aria-pressed', on ? 'true' : 'false');
			if (label) {
				label.textContent = pages.getAttribute(on ? 'data-hide' : 'data-show');
			}
			if (mark) {
				mark.classList.toggle('dashicons-hidden', on);
				mark.classList.toggle('dashicons-visibility', !on);
			}
			root.classList.toggle('bx-no-pages', !on);
			masonry(true);
			pages.classList.remove('bx-flash');
			void pages.offsetWidth;
			pages.classList.add('bx-flash');
			if (said) {
				said.textContent = pages.getAttribute(on ? 'data-shown' : 'data-hidden');
			}
			save({ pages: on ? '1' : '0' });
		}
	});

	var grid = root.querySelector('.bx-grid');
	var columns = 0;

	function masonry(force) {
		if (!grid || !boxes.length) {
			return;
		}
		var width = grid.getBoundingClientRect().width;
		var count = Math.max(1, Math.floor((width + 20) / 320));
		if (count === columns && !force) {
			return;
		}
		columns = count;
		grid.classList.add('bx-masonry');
		grid.textContent = '';
		var cols = [];
		var heights = [];
		for (var i = 0; i < count; i++) {
			var col = document.createElement('div');
			col.className = 'bx-col';
			grid.appendChild(col);
			cols.push(col);
			heights.push(0);
		}
		boxes.forEach(function (box) {
			var low = heights.indexOf(Math.min.apply(Math, heights));
			cols[low].appendChild(box);
			heights[low] += box.classList.contains('bx-gone') ? 0 : box.offsetHeight + 20;
		});
	}

	var resizeTimer = null;
	window.addEventListener('resize', function () {
		clearTimeout(resizeTimer);
		resizeTimer = setTimeout(function () {
			masonry(false);
		}, 120);
	});

	function filter() {
		var q = fold(input.value.trim());
		var shown = 0;
		root.classList.toggle('bx-searching', q !== '');
		tiles.forEach(function (tile) {
			var hit = q === '' || fold(tile.getAttribute('data-find')).indexOf(q) !== -1;
			tile.classList.toggle('bx-gone', !hit);
			if (hit) {
				shown++;
			}
			tile.querySelectorAll('.bx-pages a').forEach(function (a) {
				a.classList.toggle('bx-hit', q !== '' && fold(a.getAttribute('data-find')).indexOf(q) !== -1);
			});
		});
		boxes.forEach(function (box) {
			box.classList.toggle('bx-gone', !box.querySelector('.bx-tile:not(.bx-gone)'));
		});
		masonry(true);
		if (nothing) {
			nothing.hidden = shown > 0;
			nothing.textContent = shown > 0 ? '' : nothing.getAttribute('data-template').replace('%s', input.value.trim());
		}
	}

	function firstLink() {
		var q = fold(input.value.trim());
		var hits = Array.prototype.slice.call(root.querySelectorAll('.bx-pages a.bx-hit'));
		var exact = hits.filter(function (a) {
			return fold(a.getAttribute('data-find')).indexOf(q) === 0;
		});
		if (exact.length) {
			return exact[0];
		}
		var tile = root.querySelector('.bx-tile:not(.bx-gone) .bx-tile-main');
		return tile || hits[0] || null;
	}

	masonry(true);

	root.querySelectorAll('select[data-bx-autosubmit]').forEach(function (sel) {
		sel.addEventListener('change', function () {
			sel.form.submit();
		});
		var go = sel.form.querySelector('.bx-as-go');
		if (go) {
			go.hidden = true;
		}
	});

	if (input) {
		input.addEventListener('input', filter);
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				var link = firstLink();
				if (link) {
					e.preventDefault();
					window.location.href = link.href;
				}
			} else if (e.key === 'Escape') {
				input.value = '';
				filter();
			} else if (e.key === 'ArrowDown') {
				var first = root.querySelector('.bx-tile:not(.bx-gone) .bx-tile-main');
				if (first) {
					e.preventDefault();
					first.focus();
				}
			}
		});
		document.addEventListener('keydown', function (e) {
			var tag = (e.target && e.target.tagName) || '';
			if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(tag) && !e.target.isContentEditable) {
				e.preventDefault();
				input.focus();
			}
		});
	}
})();
