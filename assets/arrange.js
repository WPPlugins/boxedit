(function () {
	'use strict';

	var app = document.getElementById('boxedit-app');
	if (!app || !window.boxeditData) {
		return;
	}

	var P = window.boxeditData;
	var sees = P.sees || {};

	function wire(v) {
		return String(v).replace(/</g, '\\u003c').replace(/>/g, '\\u003e');
	}

	var parser = window.DOMParser ? new window.DOMParser() : null;

	function plain(v) {
		v = String(v === null || v === undefined ? '' : v);
		if (!parser || v.indexOf('&') === -1) {
			return v;
		}
		return parser.parseFromString(v, 'text/html').documentElement.textContent;
	}

	function served(st) {
		st = st || {};
		var copy = Object.assign({}, st);
		copy.boxes = (st.boxes || []).map(function (b) {
			return Object.assign({}, b, { label: plain(b && b.label) });
		});
		var items = st.items && typeof st.items === 'object' && !Array.isArray(st.items) ? st.items : {};
		copy.items = {};
		Object.keys(items).forEach(function (k) {
			copy.items[k] = Object.assign({}, items[k]);
			if (items[k] && typeof items[k].label === 'string') {
				copy.items[k].label = plain(items[k].label);
			}
		});
		return copy;
	}

	function viewable(id) {
		return P.roles.some(function (r) {
			return r.id === id && r.view;
		});
	}
	var arrangers = new Set(P.arrange || []);
	var T = P.t;
	var N = P.nodes || {};
	(P.roles || []).forEach(function (r) {
		r.name = plain(r.name);
	});
	(P.versions || []).forEach(function (v) {
		v.who = plain(v.who);
	});
	var LOCKED = new Set(P.locked || []);
	var S = norm(served(P.state));
	var fresh = new Set(P.fresh || []);
	var forget = new Set();
	var past = [];
	var future = [];
	var dirty = false;
	var drag = null;
	var menu = null;
	var lastFocus = '';
	var glyphs = {};
	var ui = {
		open: new Set(),
		editing: '',
		focus: '',
		note: '',
		noteKind: 'info',
		saving: false,
		role: (P.myRoles && P.myRoles[0]) || (P.roles && P.roles[0] ? P.roles[0].id : ''),
		why: {}
	};

	var live = document.createElement('div');
	live.className = 'screen-reader-text';
	live.setAttribute('aria-live', 'assertive');
	app.parentNode.appendChild(live);

	try {
		var flash = window.sessionStorage.getItem('boxedit-flash');
		if (flash) {
			ui.note = flash;
			ui.noteKind = 'ok';
			window.sessionStorage.removeItem('boxedit-flash');
		}
	} catch (err) {}

	function norm(st) {
		st = st || {};
		var out = {
			boxes: [],
			items: {},
			new: typeof st.new === 'string' ? st.new : 'auto',
			tint: st.tint !== false,
			bar: st.bar !== false,
			land: !!st.land
		};
		(st.boxes || []).forEach(function (b, i) {
			out.boxes.push({
				id: String(b.id || 'b' + (i + 1)),
				label: String(b.label || ''),
				color: String(b.color || ''),
				icon: String(b.icon || ''),
				mode: ['section', 'plain', 'fold'].indexOf(b.mode) !== -1 ? b.mode : 'section',
				roles: Array.isArray(b.roles) ? b.roles.slice() : [],
				items: (b.items || []).map(function (it) {
					return { key: typeof it === 'string' ? it : String(it.key), children: (it.children || []).slice() };
				})
			});
		});
		var items = st.items && typeof st.items === 'object' && !Array.isArray(st.items) ? st.items : {};
		Object.keys(items).forEach(function (k) {
			out.items[k] = Object.assign({}, items[k]);
		});
		return out;
	}

	function h(tag, props, kids) {
		var el = document.createElement(tag);
		if (props) {
			Object.keys(props).forEach(function (k) {
				var v = props[k];
				if (v === null || v === undefined || v === false) {
					return;
				}
				if (k === 'class') {
					el.className = v;
				} else if (k === 'text') {
					el.textContent = v;
				} else if (k.indexOf('on') === 0) {
					el.addEventListener(k.slice(2), v);
				} else if (k === 'vars') {
					Object.keys(v).forEach(function (n) {
						el.style.setProperty(n, v[n]);
					});
				} else if (k === 'value') {
					el.value = v;
				} else {
					el.setAttribute(k, v === true ? '' : v);
				}
			});
		}
		(kids || []).forEach(function (c) {
			if (c === null || c === undefined || c === false) {
				return;
			}
			el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
		});
		return el;
	}

	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(s).replace(/%(\d)\$s|%s/g, function (m, n) {
			return String(n ? args[parseInt(n, 10) - 1] : args[i++]);
		});
	}

	function rgb(hex) {
		hex = String(hex || '').replace('#', '');
		if (hex.length === 3) {
			hex = hex.split('').map(function (c) { return c + c; }).join('');
		}
		if (!/^[0-9a-f]{6}$/i.test(hex)) {
			return [71, 85, 105];
		}
		return [0, 2, 4].map(function (i) { return parseInt(hex.substr(i, 2), 16); });
	}

	function lum(hex) {
		var w = [0.2126, 0.7152, 0.0722];
		return rgb(hex).reduce(function (sum, v, i) {
			v = v / 255;
			return sum + w[i] * (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4));
		}, 0);
	}

	function ink(hex) {
		var l = lum(hex);
		return 1.05 / (l + 0.05) >= (l + 0.05) / (lum('#111827') + 0.05) ? '#ffffff' : '#111827';
	}

	function mix(hex, other, share) {
		var a = rgb(hex);
		var b = rgb(other);
		return '#' + a.map(function (v, i) {
			var c = Math.round(v * (1 - share) + b[i] * share).toString(16);
			return c.length < 2 ? '0' + c : c;
		}).join('');
	}

	function vars(color) {
		color = color || '#475569';
		return {
			'--bx': color,
			'--bx-rgb': rgb(color).join(','),
			'--bx-ink': ink(color),
			'--bx-deep': mix(color, '#000000', 0.42),
			'--bx-soft': mix(color, '#ffffff', 0.42)
		};
	}

	function node(key) {
		return N[key] || { type: key.indexOf('m:') === 0 ? 'top' : 'sub', label: key.replace(/^[ms]:/, ''), icon: '', sid: '', url: '', parent: '', kids: [], live: false, count: 0 };
	}

	function setOf(key) {
		return S.items[key] || {};
	}

	function nameOf(key) {
		return setOf(key).label || node(key).label || T.noName;
	}

	function iconOf(key) {
		var s = setOf(key);
		var n = node(key);
		if (s.icon) {
			return s.icon;
		}
		if (n.type === 'top') {
			return n.icon;
		}
		if (n.parent && N[n.parent]) {
			return N[n.parent].icon || 'dashicons-admin-generic';
		}
		return 'dashicons-admin-generic';
	}

	function sidOf(key) {
		var n = node(key);
		if (setOf(key).icon) {
			return '';
		}
		if (n.type === 'top') {
			return n.sid;
		}
		return n.parent && N[n.parent] ? N[n.parent].sid : '';
	}

	function patch(key, changes) {
		var cur = Object.assign({}, S.items[key] || {});
		Object.keys(changes).forEach(function (k) {
			var v = changes[k];
			if (v === '' || v === null || v === undefined || v === false || (Array.isArray(v) && !v.length)) {
				delete cur[k];
			} else {
				cur[k] = v;
			}
		});
		if (Object.keys(cur).length) {
			S.items[key] = cur;
		} else {
			delete S.items[key];
		}
	}

	function boxById(id) {
		for (var i = 0; i < S.boxes.length; i++) {
			if (S.boxes[i].id === id) {
				return S.boxes[i];
			}
		}
		return null;
	}

	function find(key) {
		for (var bi = 0; bi < S.boxes.length; bi++) {
			var items = S.boxes[bi].items;
			for (var ii = 0; ii < items.length; ii++) {
				if (items[ii].key === key) {
					return { bi: bi, ii: ii, ci: -1 };
				}
				var ci = items[ii].children.indexOf(key);
				if (ci !== -1) {
					return { bi: bi, ii: ii, ci: ci };
				}
			}
		}
		return null;
	}

	function take(key) {
		var at = find(key);
		if (!at) {
			return { key: key, children: [], wasItem: false };
		}
		if (at.ci === -1) {
			var it = S.boxes[at.bi].items.splice(at.ii, 1)[0];
			return { key: key, children: it.children, wasItem: true };
		}
		S.boxes[at.bi].items[at.ii].children.splice(at.ci, 1);
		return { key: key, children: [], wasItem: false };
	}

	function boxName(b) {
		return (b && b.label.trim()) || T.boxName;
	}

	function snapshot() {
		return JSON.stringify({ s: S, f: Array.from(forget) });
	}

	function restore(snap) {
		var o = JSON.parse(snap);
		S = norm(o.s);
		forget = new Set(o.f);
	}

	function announce(msg) {
		live.textContent = '';
		window.setTimeout(function () {
			live.textContent = msg;
		}, 40);
	}

	function note(text, kind) {
		ui.note = text || '';
		ui.noteKind = kind || 'info';
	}

	function commit(fn, say, noteText) {
		var before = snapshot();
		fn();
		if (snapshot() === before) {
			render();
			return;
		}
		past.push(before);
		if (past.length > 80) {
			past.shift();
		}
		future = [];
		dirty = true;
		note(noteText || '', 'info');
		render();
		wantPreview();
		if (say) {
			announce(say);
		}
	}

	function quiet(fn) {
		var before = snapshot();
		fn();
		if (snapshot() === before) {
			return;
		}
		past.push(before);
		future = [];
		dirty = true;
		refreshChrome();
		wantPreview();
	}

	function undo() {
		if (!past.length) {
			return;
		}
		future.push(snapshot());
		restore(past.pop());
		dirty = true;
		render();
		wantPreview();
		announce(T.undo);
	}

	function redo() {
		if (!future.length) {
			return;
		}
		past.push(snapshot());
		restore(future.pop());
		dirty = true;
		render();
		wantPreview();
		announce(T.redo);
	}

	function icon(cls) {
		return h('span', { class: 'dashicons ' + cls, 'aria-hidden': 'true' });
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

	function glyph(sid) {
		if (!sid) {
			return null;
		}
		if (Object.prototype.hasOwnProperty.call(glyphs, sid)) {
			return glyphs[sid];
		}
		var out = null;
		try {
			var src = document.querySelector('#adminmenu li#' + window.CSS.escape(sid) + ' .wp-menu-image');
			if (src) {
				var b = window.getComputedStyle(src, '::before');
				var c = b.content || '';
				if (c && c !== 'none' && c !== 'normal' && c.length > 2) {
					out = { glyph: c.replace(/^["']|["']$/g, ''), font: b.fontFamily };
				} else if (src.querySelector('svg')) {
					out = { svg: src.querySelector('svg') };
				} else {
					var bg = window.getComputedStyle(src).backgroundImage;
					if (bg && bg !== 'none') {
						out = { bg: bg };
					}
				}
			}
		} catch (err) {}
		glyphs[sid] = out;
		return out;
	}

	function iconEl(ic, sid, label) {
		ic = ic || '';
		if (ic.indexOf('dashicons-') === 0) {
			return h('span', { class: 'bx-ico dashicons ' + ic, 'aria-hidden': 'true' });
		}
		if (/^data:image\/svg\+xml;base64,[A-Za-z0-9+\/]+={0,2}$/.test(ic)) {
			var inner = h('span');
			inner.style.setProperty('-webkit-mask-image', 'url("' + ic + '")');
			inner.style.setProperty('mask-image', 'url("' + ic + '")');
			return h('span', { class: 'bx-ico bx-ico-mask', 'aria-hidden': 'true' }, [inner]);
		}
		if (/^https?:\/\//i.test(ic)) {
			return h('span', { class: 'bx-ico bx-ico-img', 'aria-hidden': 'true' }, [h('img', { src: ic, alt: '' })]);
		}
		var g = glyph(sid);
		if (g && g.glyph) {
			var el = h('span', { class: 'bx-ico bx-ico-letter', 'aria-hidden': 'true', text: g.glyph });
			el.style.fontFamily = g.font;
			el.style.fontWeight = '400';
			el.style.fontSize = '20px';
			return el;
		}
		if (g && g.svg) {
			return h('span', { class: 'bx-ico bx-ico-svg', 'aria-hidden': 'true' }, [svgCopy(g.svg)]);
		}
		if (g && g.bg) {
			var bgEl = h('span', { class: 'bx-ico bx-ico-bg', 'aria-hidden': 'true' });
			bgEl.style.backgroundImage = g.bg;
			return bgEl;
		}
		return h('span', { class: 'bx-ico bx-ico-letter', 'aria-hidden': 'true', text: String(label || '?').trim().charAt(0).toUpperCase() });
	}

	function rolesText(roles) {
		return roles.map(function (id) {
			for (var i = 0; i < P.roles.length; i++) {
				if (P.roles[i].id === id) {
					return P.roles[i].name;
				}
			}
			return id;
		}).join(', ');
	}

	function refocus(id) {
		if (!id) {
			return;
		}
		var all = app.querySelectorAll('[data-focus]');
		for (var i = 0; i < all.length; i++) {
			if (all[i].getAttribute('data-focus') === id) {
				all[i].focus({ preventScroll: false });
				return;
			}
		}
	}

	function toolbar() {
		var canSave = (dirty || !P.saved) && !ui.saving;
		return h('div', { class: 'bx-bar', role: 'toolbar', 'aria-label': T.save }, [
			h('button', { type: 'button', class: 'bx-btn bx-btn--primary bx-save', disabled: !canSave, 'data-focus': 'save', 'aria-keyshortcuts': 'Control+S', onclick: save }, [ui.saving ? T.saving : T.save]),
			h('button', { type: 'button', class: 'bx-btn bx-tool', disabled: !past.length, 'data-focus': 'undo', 'aria-keyshortcuts': 'Control+Z', onclick: undo }, [icon('dashicons-undo'), h('span', { text: T.undo })]),
			h('button', { type: 'button', class: 'bx-btn bx-tool', disabled: !future.length, 'data-focus': 'redo', 'aria-keyshortcuts': 'Control+Shift+Z', onclick: redo }, [icon('dashicons-redo'), h('span', { text: T.redo })]),
			h('span', { class: 'bx-bar-gap', 'aria-hidden': 'true' }),
			h('button', { type: 'button', class: 'bx-btn bx-tool', 'data-focus': 'sort', onclick: sortForMe }, [icon('dashicons-randomize'), h('span', { text: T.sort })]),
			h('button', { type: 'button', class: 'bx-btn bx-tool', 'data-focus': 'add', onclick: addBox }, [icon('dashicons-plus-alt2'), h('span', { text: T.addBox })]),
			h('button', { type: 'button', class: 'bx-btn bx-tool', 'data-focus': 'more', 'aria-haspopup': 'menu', 'aria-expanded': 'false', onclick: function (e) { moreMenu(e.currentTarget); } }, [icon('dashicons-ellipsis'), h('span', { text: T.more })]),
			h('span', { class: 'bx-status', role: 'status' }, [dirty ? T.unsaved : (P.saved ? T.allSaved : '')])
		]);
	}

	function card(b) {
		var lid = h('div', { class: 'bx-card-lid' }, [
			h('button', { type: 'button', class: 'bx-handle', 'data-drag': 'box', 'data-id': b.id, 'data-focus': 'hb:' + b.id, 'aria-label': fmt(T.moveHandle, boxName(b)), 'aria-describedby': 'bx-keys' }),
			h('button', { type: 'button', class: 'bx-boxicon', title: T.icon, 'aria-label': T.icon, 'data-focus': 'bi:' + b.id, onclick: function () { lastFocus = 'bi:' + b.id; iconDialog({ box: b.id }); } }, [iconEl(b.icon || 'dashicons-screenoptions', '', b.label)]),
			h('input', {
				type: 'text',
				class: 'bx-boxname',
				value: b.label,
				maxlength: '60',
				'aria-label': T.boxName,
				'data-focus': 'bn:' + b.id,
				onkeydown: function (e) {
					if (e.key === 'Enter') {
						e.preventDefault();
						e.target.blur();
					}
				},
				onchange: function (e) {
					var v = e.target.value.trim();
					quiet(function () {
						var box = boxById(b.id);
						if (box) {
							box.label = v;
						}
					});
				}
			}),
			h('span', { class: 'bx-card-count', text: String(b.items.length) }),
			h('button', { type: 'button', class: 'bx-more bx-iconbtn', 'aria-haspopup': 'menu', 'aria-expanded': 'false', 'data-focus': 'bm:' + b.id, 'aria-label': fmt(T.options, boxName(b)), onclick: function (e) { boxMenu(b.id, e.currentTarget); } }, [icon('dashicons-ellipsis')])
		]);
		var chips = [];
		if (b.mode === 'plain') {
			chips.push(T.stylePlain);
		}
		if (b.mode === 'fold') {
			chips.push(T.styleFold);
		}
		if (b.roles.length) {
			chips.push(rolesText(b.roles));
		}
		var list = h('ol', { class: 'bx-items', 'data-list': 'items', 'data-box': b.id });
		b.items.forEach(function (it) {
			list.appendChild(row(it.key, it.children, false, false));
		});
		if (!b.items.length) {
			list.appendChild(h('li', { class: 'bx-empty', text: T.emptyBox }));
		}
		return h('section', { class: 'bx-card', 'data-box': b.id, vars: vars(b.color) }, [
			lid,
			chips.length ? h('p', { class: 'bx-card-meta' }, chips.map(function (c) { return h('span', { class: 'bx-chip', text: c }); })) : null,
			list
		]);
	}

	function finishRename(key, value) {
		if (ui.editing !== key) {
			return;
		}
		ui.editing = '';
		ui.focus = 'l:' + key;
		var v = String(value || '').trim();
		var orig = node(key).label;
		commit(function () {
			patch(key, { label: v && v !== orig ? v : '' });
		});
	}

	function row(key, children, isChild, underHidden) {
		var n = node(key);
		var s = setOf(key);
		var label = nameOf(key);
		var hidden = !!s.hide || underHidden;
		var open = ui.open.has(key);
		var tags = [];
		if (fresh.has(key)) {
			tags.push(['new', T.tagNew]);
		}
		if (s.hide) {
			tags.push(['hidden', T.tagHidden]);
		}
		if (s.roles && s.roles.length) {
			tags.push(['some', T.tagSome]);
		}
		if (!n.live) {
			tags.push(['gone', T.tagGone]);
		}
		var labelEl;
		if (ui.editing === key) {
			labelEl = h('input', {
				type: 'text',
				class: 'bx-rename',
				value: label,
				maxlength: '80',
				'aria-label': T.name,
				onkeydown: function (e) {
					if (e.key === 'Enter') {
						e.preventDefault();
						finishRename(key, e.target.value);
					} else if (e.key === 'Escape') {
						e.preventDefault();
						ui.editing = '';
						ui.focus = 'l:' + key;
						render();
					}
				},
				onblur: function (e) {
					finishRename(key, e.target.value);
				}
			});
		} else {
			labelEl = h('button', { type: 'button', class: 'bx-label', title: T.rename, 'data-focus': 'l:' + key, onclick: function () { ui.editing = key; render(); } }, [label]);
		}
		var was = s.label && n.label && s.label !== n.label ? h('span', { class: 'bx-was', text: fmt(T.renamedFrom, n.label) }) : null;
		var why = !isChild && ui.why[key] ? h('span', { class: 'bx-why', text: fmt(T.why, ui.why[key]) }) : null;
		var main = h('div', { class: 'bx-row-main' }, [
			h('button', { type: 'button', class: 'bx-handle', 'data-drag': isChild ? 'child' : 'item', 'data-id': key, 'data-focus': 'h:' + key, 'aria-label': fmt(T.moveHandle, label), 'aria-describedby': 'bx-keys' }),
			iconEl(iconOf(key), sidOf(key), label),
			h('span', { class: 'bx-label-wrap' }, [labelEl, was, why]),
			tags.length ? h('span', { class: 'bx-tags' }, tags.map(function (t) { return h('span', { class: 'bx-tag bx-tag-' + t[0], text: t[1] }); })) : null,
			n.count ? h('span', { class: 'bx-count', text: String(n.count) }) : null,
			!isChild && children.length ? h('button', {
				type: 'button',
				class: 'bx-kids-toggle',
				'aria-expanded': open ? 'true' : 'false',
				'aria-label': fmt(T.showPages, label),
				'data-focus': 'k:' + key,
				onclick: function () {
					if (open) {
						ui.open.delete(key);
					} else {
						ui.open.add(key);
					}
					ui.focus = 'k:' + key;
					render();
				}
			}, [h('span', { text: String(children.length) }), icon('dashicons-arrow-down-alt2')]) : null,
			h('button', { type: 'button', class: 'bx-more bx-iconbtn', 'aria-haspopup': 'menu', 'aria-expanded': 'false', 'data-focus': 'm:' + key, 'aria-label': fmt(T.options, label), onclick: function (e) { itemMenu(key, e.currentTarget); } }, [icon('dashicons-ellipsis')])
		]);
		var li = h('li', {
			class: 'bx-row' + (isChild ? ' bx-child' : '') + (hidden ? ' is-hidden' : '') + (n.live ? '' : ' is-gone'),
			'data-key': key,
			'data-kind': isChild ? 'child' : 'item',
			vars: s.color ? vars(s.color) : null
		}, [main]);
		if (!isChild) {
			var kids = h('ol', { class: 'bx-kids', 'data-list': 'kids', 'data-parent': key });
			kids.hidden = !open || !children.length;
			children.forEach(function (ck) {
				kids.appendChild(row(ck, [], true, hidden));
			});
			li.appendChild(kids);
		}
		return li;
	}

	function placedKeys() {
		var out = new Set();
		S.boxes.forEach(function (b) {
			b.items.forEach(function (it) {
				out.add(it.key);
				it.children.forEach(function (c) { out.add(c); });
			});
		});
		return out;
	}

	function goneTray() {
		var placed = placedKeys();
		var gone = Object.keys(N).filter(function (k) {
			return !N[k].live && N[k].type === 'top' && !placed.has(k) && !forget.has(k);
		});
		if (!gone.length) {
			return null;
		}
		return h('section', { class: 'bx-gone' }, [
			h('h2', { text: T.goneTitle }),
			h('p', { text: T.goneNote }),
			h('ul', { class: 'bx-gone-list' }, gone.map(function (k) {
				return h('li', {}, [iconEl(iconOf(k), '', nameOf(k)), h('span', { text: nameOf(k) })]);
			})),
			h('button', {
				type: 'button',
				class: 'bx-btn',
				onclick: function () {
					commit(function () {
						gone.forEach(function (k) {
							forget.add(k);
							(N[k].kids || []).forEach(function (c) { forget.add(c); });
						});
					}, T.forgotten, T.forgotten);
				}
			}, [T.forget])
		]);
	}

	function settingsCard() {
		var sel = h('select', { id: 'bx-new', class: 'bx-select', onchange: function (e) { var v = e.target.value; quiet(function () { S.new = v; }); } },
			[h('option', { value: 'auto', text: T.newAuto }), h('option', { value: 'near', text: T.newNear })].concat(S.boxes.map(function (b) {
				return h('option', { value: b.id, text: fmt(T.newIn, boxName(b)) });
			})));
		sel.value = boxById(S.new) || S.new === 'near' ? S.new : 'auto';
		function check(k, text) {
			return h('label', { class: 'bx-check' }, [
				h('input', { type: 'checkbox', checked: !!S[k], onchange: function (e) { var on = e.target.checked; quiet(function () { S[k] = on; }); } }),
				h('span', { text: text })
			]);
		}
		var who = null;
		if (P.grant && P.roles.length) {
			who = h('fieldset', { class: 'bx-arrangers' }, [h('legend', { text: T.arrangers })].concat(P.roles.map(function (r) {
				var locked = r.id === 'administrator';
				return h('label', { class: 'bx-check' }, [
					h('input', {
						type: 'checkbox',
						value: r.id,
						checked: locked || arrangers.has(r.id),
						disabled: locked,
						onchange: function (e) {
							if (e.target.checked) {
								arrangers.add(r.id);
							} else {
								arrangers.delete(r.id);
							}
							ui.arrangersDirty = true;
							dirty = true;
							refreshChrome();
						}
					}),
					h('span', { text: r.name })
				]);
			})).concat([h('p', { class: 'description', text: T.arrangersNote })]));
		}
		return h('section', { class: 'bx-settings' }, [
			h('h2', { text: T.settings }),
			h('div', { class: 'bx-field' }, [h('label', { for: 'bx-new', text: T.newGo }), sel]),
			check('tint', T.tint),
			check('bar', T.bar),
			check('land', T.land),
			who
		]);
	}

	function allow(roles) {
		return !roles || !roles.length || (ui.role !== '' && roles.indexOf(ui.role) !== -1);
	}

	function canOpen(key) {
		if (!P.roles.length || ui.role === '' || !sees[ui.role]) {
			return true;
		}
		return sees[ui.role].indexOf(key) !== -1;
	}

	function rolesThatOpen(key) {
		return P.roles.filter(function (r) {
			return (exact.keys[r.id] || sees[r.id] || []).indexOf(key) !== -1;
		}).map(function (r) {
			return r.name;
		});
	}

	var exact = { rows: {}, keys: {}, seq: 0, timer: 0 };

	function asUrl(role, preview) {
		return P.asUrl + '?page=boxedit&boxedit_as=' + encodeURIComponent(role) + '&boxedit_as_nonce=' + encodeURIComponent(P.asNonce) + (preview ? '&boxedit_preview=1' : '');
	}

	function askRole(role, stamp) {
		var body = new FormData();
		if (stamp) {
			body.append('boxedit_layout', wire(stamp));
		}
		return fetch(asUrl(role, true), { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) {
			return r.json();
		}).then(function (j) {
			if (!j || !j.success) {
				throw new Error('preview');
			}
			exact.keys[role] = j.data.keys || [];
			return j.data;
		});
	}

	function fetchPreview() {
		if (!P.asUrl || !ui.role || !viewable(ui.role)) {
			return;
		}
		var role = ui.role;
		var stamp = JSON.stringify(exportState());
		var seq = ++exact.seq;
		askRole(role, stamp).then(function (data) {
			if (seq !== exact.seq) {
				return;
			}
			exact.rows[role] = {
				stamp: stamp,
				rows: (data.rows || []).map(function (r) {
					return Object.assign({}, r, { label: plain(r && r.label) });
				}),
				away: data.away || ''
			};
			var aside = app.querySelector('.bx-side');
			if (aside) {
				aside.replaceWith(side());
			}
		}).catch(function () {});
	}

	function wantPreview() {
		window.clearTimeout(exact.timer);
		exact.timer = window.setTimeout(fetchPreview, 350);
	}

	function learnRoles() {
		if (!P.asUrl) {
			return;
		}
		P.roles.reduce(function (chain, r) {
			return chain.then(function () {
				return exact.keys[r.id] || !r.view ? null : askRole(r.id, '').catch(function () {});
			});
		}, Promise.resolve());
	}

	function exactList(rows) {
		var list = h('ul', { class: 'bx-pv' });
		rows.forEach(function (r) {
			var b = r.box ? boxById(r.box) : null;
			var tint = S.tint && b && b.color ? mix(b.color, '#ffffff', 0.42) : '';
			if (r.kind === 'sep') {
				list.appendChild(h('li', { class: 'bx-pv-sep', 'aria-hidden': 'true' }));
				return;
			}
			if (r.kind === 'head') {
				list.appendChild(h('li', { class: 'bx-pv-head', vars: tint ? { '--pv': tint } : null }, [h('span', { class: 'bx-pv-dot', 'aria-hidden': 'true' }), h('span', { text: r.label })]));
				return;
			}
			var kids = r.fold && r.kids && r.kids.length ? h('ul', { class: 'bx-pv-sub' }, r.kids.map(function (k) { return h('li', { text: k }); })) : null;
			list.appendChild(h('li', { class: 'bx-pv-item' + (r.fold ? ' bx-pv-fold' : ''), vars: tint ? { '--pv': tint } : null }, [
				iconEl(r.icon, r.id, r.label),
				h('span', { class: 'bx-pv-name', text: r.label }),
				r.count ? h('span', { class: 'bx-pv-count', text: String(r.count) }) : null,
				kids
			]));
		});
		return list;
	}

	function side() {
		var sel = null;
		if (P.roles.length) {
			sel = h('select', { id: 'bx-as', class: 'bx-select', onchange: function (e) { ui.role = e.target.value; refreshChrome(); wantPreview(); } },
				P.roles.map(function (r) {
					return h('option', { value: r.id, text: r.name });
				}));
			sel.value = ui.role;
		}
		var known = exact.rows[ui.role];
		var fresh = !!known && known.stamp === JSON.stringify(exportState());
		var list = fresh ? (known.away ? h('ul', { class: 'bx-pv' }, [h('li', { class: 'bx-pv-away', text: fmt(T.away, known.away) })]) : exactList(known.rows)) : h('ul', { class: 'bx-pv' });
		var first = true;
		(fresh ? [] : S.boxes).forEach(function (b) {
			if (!allow(b.roles)) {
				return;
			}
			var shown = b.items.filter(function (it) {
				var s = setOf(it.key);
				return node(it.key).live && !s.hide && allow(s.roles) && canOpen(it.key);
			});
			if (!shown.length) {
				return;
			}
			var tint = S.tint && b.color ? mix(b.color, '#ffffff', 0.42) : '';
			if (b.mode === 'fold') {
				var sub = h('ul', { class: 'bx-pv-sub' }, shown.map(function (it) {
					return h('li', { text: nameOf(it.key) });
				}));
				list.appendChild(h('li', { class: 'bx-pv-item bx-pv-fold', vars: tint ? { '--pv': tint } : null }, [iconEl(b.icon || 'dashicons-category', '', b.label), h('span', { class: 'bx-pv-name', text: b.label || T.boxName }), sub]));
				first = false;
				return;
			}
			if (b.mode === 'section' && b.label.trim()) {
				list.appendChild(h('li', { class: 'bx-pv-head', vars: tint ? { '--pv': tint } : null }, [h('span', { class: 'bx-pv-dot', 'aria-hidden': 'true' }), h('span', { text: b.label })]));
			} else if (!first) {
				list.appendChild(h('li', { class: 'bx-pv-sep', 'aria-hidden': 'true' }));
			}
			first = false;
			shown.forEach(function (it) {
				var own = setOf(it.key).color;
				var color = own ? mix(own, '#ffffff', 0.42) : tint;
				list.appendChild(h('li', { class: 'bx-pv-item', vars: color ? { '--pv': color } : null }, [
					iconEl(iconOf(it.key), sidOf(it.key), nameOf(it.key)),
					h('span', { class: 'bx-pv-name', text: nameOf(it.key) }),
					node(it.key).count ? h('span', { class: 'bx-pv-count', text: String(node(it.key).count) }) : null
				]));
			});
		});
		return h('aside', { class: 'bx-side', 'aria-label': T.preview }, [
			h('div', { class: 'bx-side-head' }, [
				h('h2', { text: T.preview }),
				sel ? h('label', { class: 'bx-as' }, [h('span', { text: T.previewAs }), sel]) : null
			]),
			P.roles.length ? h('p', { class: 'bx-keys', text: T.seesNote }) : null,
			h('div', { class: 'bx-pv-wrap' }, [list]),
			h('p', { class: 'bx-keys', id: 'bx-keys', text: T.keys }),
			h('p', { class: 'bx-board-link' }, [h('a', { href: P.boardUrl, text: T.board })])
		]);
	}

	function refreshChrome() {
		var bar = app.querySelector('.bx-bar');
		if (bar) {
			bar.replaceWith(toolbar());
		}
		var aside = app.querySelector('.bx-side');
		if (aside) {
			aside.replaceWith(side());
		}
		var settings = app.querySelector('.bx-settings');
		if (settings && document.activeElement && !settings.contains(document.activeElement)) {
			settings.replaceWith(settingsCard());
		}
	}

	function render() {
		closeMenu();
		var active = document.activeElement;
		var focusId = ui.focus || (active && active.getAttribute && app.contains(active) ? active.getAttribute('data-focus') : '');
		ui.focus = '';
		app.textContent = '';
		app.appendChild(toolbar());
		var main = h('div', { class: 'bx-main' });
		if (ui.note) {
			main.appendChild(h('div', { class: 'bx-callout bx-note' + (ui.noteKind === 'error' ? ' bx-callout--error' : (ui.noteKind === 'ok' ? ' bx-callout--ok' : '')) }, [h('p', { text: ui.note })]));
		} else if (!P.saved && !dirty) {
			main.appendChild(h('div', { class: 'bx-callout bx-note' }, [h('p', { text: T.notYet })]));
		}
		var boxes = h('div', { class: 'bx-boxes', 'data-list': 'boxes' });
		S.boxes.forEach(function (b) {
			boxes.appendChild(card(b));
		});
		main.appendChild(boxes);
		var gone = goneTray();
		if (gone) {
			main.appendChild(gone);
		}
		main.appendChild(settingsCard());
		app.appendChild(h('div', { class: 'bx-layout' }, [main, side()]));
		if (ui.editing) {
			var input = app.querySelector('.bx-rename');
			if (input) {
				input.focus();
				input.select();
				return;
			}
		}
		refocus(focusId);
	}

	function openMenu(anchor, entries) {
		closeMenu();
		lastFocus = anchor.getAttribute('data-focus') || '';
		var box = h('div', { class: 'bx-pop bx-ui', role: 'menu' });
		entries.forEach(function (e) {
			if (!e) {
				return;
			}
			if (e.sep) {
				box.appendChild(h('div', { class: 'bx-pop-sep', role: 'separator' }));
				return;
			}
			if (e.info) {
				box.appendChild(h('p', { class: 'bx-pop-info', text: e.text }));
				return;
			}
			var el = h(e.href ? 'a' : 'button', {
				type: e.href ? null : 'button',
				href: e.href || null,
				target: e.href ? '_blank' : null,
				rel: e.href ? 'noopener' : null,
				class: 'bx-pop-item' + (e.danger ? ' is-danger' : ''),
				role: 'menuitem',
				disabled: e.disabled || null,
				onclick: function (ev) {
					if (e.href) {
						closeMenu();
						return;
					}
					ev.preventDefault();
					closeMenu();
					e.run();
				}
			}, [e.icon ? icon(e.icon) : null, h('span', { text: e.text })]);
			box.appendChild(el);
		});
		document.body.appendChild(box);
		var r = anchor.getBoundingClientRect();
		var left = r.right + window.scrollX - box.offsetWidth;
		box.style.left = Math.max(8, Math.min(left, window.scrollX + document.documentElement.clientWidth - box.offsetWidth - 8)) + 'px';
		var top = r.bottom + window.scrollY + 4;
		if (r.bottom + box.offsetHeight + 8 > window.innerHeight && r.top - box.offsetHeight - 4 > 0) {
			top = r.top + window.scrollY - box.offsetHeight - 4;
		}
		box.style.top = top + 'px';
		anchor.setAttribute('aria-expanded', 'true');
		menu = { box: box, anchor: anchor };
		var firstItem = box.querySelector('.bx-pop-item:not([disabled])');
		if (firstItem) {
			firstItem.focus();
		}
		box.addEventListener('keydown', function (e) {
			var list = Array.prototype.slice.call(box.querySelectorAll('.bx-pop-item:not([disabled])'));
			var i = list.indexOf(document.activeElement);
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				list[(i + 1) % list.length].focus();
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				list[(i - 1 + list.length) % list.length].focus();
			} else if (e.key === 'Escape') {
				e.preventDefault();
				var a = closeMenu();
				if (a) {
					a.focus();
				}
			} else if (e.key === 'Tab') {
				closeMenu();
			}
		});
	}

	function closeMenu() {
		if (!menu) {
			return null;
		}
		var a = menu.anchor;
		a.setAttribute('aria-expanded', 'false');
		menu.box.remove();
		menu = null;
		return a;
	}

	document.addEventListener('pointerdown', function (e) {
		if (menu && !menu.box.contains(e.target) && !menu.anchor.contains(e.target)) {
			closeMenu();
		}
	}, true);

	function dialog(title, body, actions, opener) {
		var dlg = h('dialog', { class: 'bx-dialog bx-ui', 'aria-labelledby': 'bx-dlg-title' });
		function close() {
			if (dlg.open) {
				dlg.close();
			}
		}
		dlg.addEventListener('close', function () {
			dlg.remove();
			refocus(opener);
		});
		dlg.appendChild(h('div', { class: 'bx-dlg-head' }, [
			h('h2', { id: 'bx-dlg-title', text: title }),
			h('button', { type: 'button', class: 'bx-dlg-x bx-iconbtn', 'aria-label': T.close, onclick: close }, [icon('dashicons-no-alt')])
		]));
		dlg.appendChild(h('div', { class: 'bx-dlg-body' }, [body]));
		if (actions && actions.length) {
			dlg.appendChild(h('div', { class: 'bx-dlg-foot' }, actions.map(function (a) {
				return h('button', {
					type: 'button',
					class: 'bx-btn' + (a.primary ? ' bx-btn--primary' : '') + (a.danger ? ' bx-btn--danger' : ''),
					onclick: function () {
						if (a.run() !== false) {
							close();
						}
					}
				}, [a.text]);
			})));
		}
		document.body.appendChild(dlg);
		if (typeof dlg.showModal === 'function') {
			dlg.showModal();
		} else {
			dlg.setAttribute('open', '');
		}
		return { el: dlg, close: close };
	}

	function confirmBox(title, text, yes, run) {
		dialog(title, h('p', { text: text }), [
			{ text: T.cancel, run: function () { return true; } },
			{ text: yes, primary: true, run: run }
		], lastFocus);
	}

	function iconDialog(target) {
		var isKey = !!target.key;
		var current = isKey ? (setOf(target.key).icon || '') : ((boxById(target.box) || {}).icon || '');
		var dlg = null;
		function apply(val) {
			commit(function () {
				if (isKey) {
					patch(target.key, { icon: val });
				} else {
					boxById(target.box).icon = val;
				}
			});
		}
		var search = h('input', { type: 'search', class: 'bx-input bx-icon-find', placeholder: T.iconFind, 'aria-label': T.iconFind });
		var grid = h('div', { class: 'bx-icon-grid' });
		function fill() {
			var q = search.value.trim().toLowerCase().replace(/\s+/g, '-');
			grid.textContent = '';
			P.icons.filter(function (name) {
				return !q || name.indexOf(q) !== -1;
			}).forEach(function (name) {
				var words = name.replace('dashicons-', '').replace(/-/g, ' ');
				grid.appendChild(h('button', {
					type: 'button',
					class: 'bx-icon-pick' + (name === current ? ' is-on' : ''),
					title: words,
					'aria-label': words,
					'aria-pressed': name === current ? 'true' : 'false',
					onclick: function () {
						dlg.close();
						apply(name);
					}
				}, [icon(name)]));
			});
		}
		search.addEventListener('input', fill);
		fill();
		var custom = h('textarea', { id: 'bx-icon-custom', class: 'bx-input bx-icon-custom', rows: '2', placeholder: 'https://…  <svg …>' });
		var err = h('p', { class: 'bx-error', hidden: true });
		function useCustom() {
			var v = custom.value.trim();
			var out = '';
			if (/^https:\/\/\S+$/i.test(v)) {
				out = v;
			} else if (/^<svg[\s>]/i.test(v) && v.length < 30000 && !/<script|<foreignobject|\son[a-z]+\s*=|javascript:/i.test(v)) {
				try {
					out = 'data:image/svg+xml;base64,' + window.btoa(unescape(encodeURIComponent(v)));
				} catch (e) {
					out = '';
				}
			}
			if (!out) {
				err.textContent = T.iconBad;
				err.hidden = false;
				return false;
			}
			apply(out);
			return true;
		}
		var actions = [{ text: T.iconUse, primary: true, run: useCustom }];
		if (isKey) {
			actions.unshift({ text: T.iconOriginal, run: function () { apply(''); } });
		}
		dlg = dialog(T.icon, h('div', {}, [search, grid, h('label', { for: 'bx-icon-custom', class: 'bx-field-label', text: T.iconImage }), custom, err]), actions, lastFocus);
		search.focus();
	}

	function colorDialog(target) {
		var isKey = !!target.key;
		var current = isKey ? (setOf(target.key).color || '') : ((boxById(target.box) || {}).color || '');
		var dlg = null;
		function apply(val) {
			commit(function () {
				if (isKey) {
					patch(target.key, { color: val });
				} else {
					boxById(target.box).color = val;
				}
			});
		}
		var swatches = h('div', { class: 'bx-swatches' }, P.palette.map(function (c) {
			var b = h('button', {
				type: 'button',
				class: 'bx-swatch-pick' + (c === current ? ' is-on' : ''),
				'aria-label': c,
				'aria-pressed': c === current ? 'true' : 'false',
				onclick: function () {
					dlg.close();
					apply(c);
				}
			});
			b.style.background = c;
			return b;
		}));
		var touched = false;
		var picker = h('input', { type: 'color', id: 'bx-any', value: current || P.palette[0], oninput: function () { touched = true; } });
		var actions = [{ text: T.done, primary: true, run: function () { if (touched) { apply(picker.value); } } }];
		if (isKey) {
			actions.unshift({ text: T.colorBox, run: function () { apply(''); } });
		}
		dlg = dialog(T.color, h('div', {}, [swatches, h('label', { class: 'bx-any', for: 'bx-any' }, [h('span', { text: T.colorAny }), picker])]), actions, lastFocus);
	}

	function whoDialog(target) {
		var isKey = !!target.key;
		var cur = isKey ? setOf(target.key) : (boxById(target.box) || {});
		var mode = isKey && cur.hide ? 'none' : ((cur.roles || []).length ? 'some' : 'all');
		var choices = [['all', T.whoAll]];
		if (P.roles.length) {
			choices.push(['some', T.whoSome]);
		}
		if (isKey) {
			choices.push(['none', T.whoNone]);
		}
		var checks = h('div', { class: 'bx-roles' }, P.roles.map(function (r) {
			return h('label', { class: 'bx-check' }, [
				h('input', { type: 'checkbox', value: r.id, checked: (cur.roles || []).indexOf(r.id) !== -1 }),
				h('span', { text: r.name })
			]);
		}));
		function sync() {
			checks.hidden = mode !== 'some';
		}
		var group = h('fieldset', { class: 'bx-radios' }, [h('legend', { class: 'screen-reader-text', text: T.who })].concat(choices.map(function (c) {
			return h('label', { class: 'bx-radio' }, [
				h('input', { type: 'radio', name: 'bx-who', value: c[0], checked: c[0] === mode, onchange: function () { mode = c[0]; sync(); } }),
				h('span', { text: c[1] })
			]);
		})));
		sync();
		var now = isKey && P.roles.length ? rolesThatOpen(target.key) : null;
		var nowNote = now ? h('p', { class: 'bx-can-open', text: now.length ? fmt(T.canOpen, now.join(', ')) : T.nobodyOpen }) : null;
		dialog(T.who, h('div', {}, [group, checks, nowNote, h('p', { class: 'description', text: T.whoNote })]), [
			{ text: T.cancel, run: function () { return true; } },
			{
				text: T.done,
				primary: true,
				run: function () {
					var roles = mode === 'some' ? Array.prototype.map.call(checks.querySelectorAll('input:checked'), function (i) { return i.value; }) : [];
					commit(function () {
						if (isKey) {
							patch(target.key, { roles: roles, hide: mode === 'none' });
						} else {
							boxById(target.box).roles = roles;
						}
					});
				}
			}
		], lastFocus);
	}

	function styleDialog(id) {
		var b = boxById(id);
		var mode = b.mode;
		var options = [['section', T.styleSection, T.styleSecNote], ['plain', T.stylePlain, T.stylePlNote], ['fold', T.styleFold, T.styleFdNote]];
		var group = h('fieldset', { class: 'bx-radios bx-styles' }, [h('legend', { class: 'screen-reader-text', text: T.style })].concat(options.map(function (o) {
			return h('label', { class: 'bx-radio bx-style-card' }, [
				h('input', { type: 'radio', name: 'bx-style', value: o[0], checked: o[0] === mode, onchange: function () { mode = o[0]; } }),
				h('span', { class: 'bx-style-text' }, [h('strong', { text: o[1] }), h('span', { text: o[2] })])
			]);
		})));
		dialog(T.style, group, [
			{ text: T.cancel, run: function () { return true; } },
			{ text: T.done, primary: true, run: function () { commit(function () { boxById(id).mode = mode; }); } }
		], lastFocus);
	}

	function moveToBox(key, boxId) {
		var target = boxById(boxId);
		commit(function () {
			var t = take(key);
			boxById(boxId).items.push({ key: t.key, children: t.wasItem ? t.children : [] });
		}, fmt(T.movedTo, nameOf(key), boxName(target)));
	}

	function moveInto(key, parent) {
		if (!parent || parent === key) {
			return;
		}
		commit(function () {
			var t = take(key);
			var at = find(parent);
			if (!at || at.ci !== -1) {
				return;
			}
			var list = S.boxes[at.bi].items[at.ii].children;
			list.push.apply(list, [t.key].concat(t.children));
			ui.open.add(parent);
		}, fmt(T.nestedIn, nameOf(key), nameOf(parent)));
	}

	function moveDialog(key) {
		var dlg = null;
		var buttons = h('div', { class: 'bx-move-boxes' }, S.boxes.map(function (b) {
			return h('button', { type: 'button', class: 'bx-btn bx-move-box', vars: vars(b.color), onclick: function () { dlg.close(); moveToBox(key, b.id); } }, [h('span', { class: 'bx-dot', 'aria-hidden': 'true' }), boxName(b)]);
		}));
		var options = [h('option', { value: '', text: '' })];
		S.boxes.forEach(function (b) {
			b.items.forEach(function (it) {
				if (it.key !== key) {
					options.push(h('option', { value: it.key, text: nameOf(it.key) + ' · ' + boxName(b) }));
				}
			});
		});
		var sel = h('select', { id: 'bx-move-into', class: 'bx-select' }, options);
		dlg = dialog(T.moveTo, h('div', {}, [
			h('h3', { text: T.moveBoxes }),
			buttons,
			h('h3', {}, [h('label', { for: 'bx-move-into', text: T.moveInside })]),
			sel
		]), [
			{ text: T.cancel, run: function () { return true; } },
			{ text: T.done, primary: true, run: function () { if (sel.value) { moveInto(key, sel.value); } } }
		], lastFocus);
	}

	function resetItem(key) {
		var n = node(key);
		delete S.items[key];
		if (n.type !== 'sub' || !n.parent) {
			return;
		}
		var at = find(key);
		var home = find(n.parent);
		if (!home || home.ci !== -1 || (at && at.ci !== -1 && at.bi === home.bi && at.ii === home.ii)) {
			return;
		}
		take(key);
		home = find(n.parent);
		var list = S.boxes[home.bi].items[home.ii].children;
		var order = (N[n.parent] && N[n.parent].kids) || [];
		var mine = order.indexOf(key);
		var pos = list.length;
		for (var i = 0; i < list.length; i++) {
			var o = order.indexOf(list[i]);
			if (o !== -1 && o > mine) {
				pos = i;
				break;
			}
		}
		list.splice(pos, 0, key);
	}

	function itemMenu(key, anchor) {
		var n = node(key);
		var s = setOf(key);
		var locked = LOCKED.has(key);
		openMenu(anchor, [
			{ text: T.rename, icon: 'dashicons-edit', run: function () { ui.editing = key; render(); } },
			{ text: T.icon, icon: 'dashicons-format-image', run: function () { iconDialog({ key: key }); } },
			{ text: T.color, icon: 'dashicons-art', run: function () { colorDialog({ key: key }); } },
			locked ? null : { text: T.who, icon: 'dashicons-groups', run: function () { whoDialog({ key: key }); } },
			locked ? null : { text: s.hide ? T.show : T.hide, icon: s.hide ? 'dashicons-visibility' : 'dashicons-hidden', run: function () { ui.focus = 'm:' + key; commit(function () { patch(key, { hide: !s.hide }); }); } },
			{ text: T.moveTo, icon: 'dashicons-move', run: function () { moveDialog(key); } },
			{ sep: true },
			{ text: T.reset, icon: 'dashicons-image-rotate', run: function () { commit(function () { resetItem(key); }); } },
			n.live ? { text: T.open, icon: 'dashicons-external', href: n.url } : {
				text: T.forget,
				icon: 'dashicons-trash',
				danger: true,
				run: function () {
					commit(function () {
						var t = take(key);
						forget.add(key);
						t.children.forEach(function (c) {
							if (!N[c] || !N[c].live) {
								forget.add(c);
							} else {
								var home = S.boxes[0];
								home.items.push({ key: c, children: [] });
							}
						});
					}, T.forgotten);
				}
			},
			locked ? { info: true, text: T.locked } : null
		]);
	}

	function removeBox(id) {
		if (S.boxes.length < 2) {
			note(T.lastBox, 'error');
			render();
			return;
		}
		var i = S.boxes.findIndex(function (b) { return b.id === id; });
		var target = i > 0 ? S.boxes[i - 1] : S.boxes[1];
		var msg = fmt(T.removedBox, boxName(target));
		commit(function () {
			var gone = S.boxes.splice(i, 1)[0];
			var dest = boxById(target.id);
			gone.items.forEach(function (it) {
				dest.items.push(it);
			});
			if (S.new === id) {
				S.new = 'near';
			}
		}, msg, msg);
	}

	function boxMenu(id, anchor) {
		openMenu(anchor, [
			{ text: T.renameBox, icon: 'dashicons-edit', run: function () {
				var input = null;
				app.querySelectorAll('.bx-boxname').forEach(function (el) {
					if (el.getAttribute('data-focus') === 'bn:' + id) {
						input = el;
					}
				});
				if (input) {
					input.focus();
					input.select();
				}
			} },
			{ text: T.icon, icon: 'dashicons-format-image', run: function () { iconDialog({ box: id }); } },
			{ text: T.color, icon: 'dashicons-art', run: function () { colorDialog({ box: id }); } },
			{ text: T.style, icon: 'dashicons-menu-alt', run: function () { styleDialog(id); } },
			{ text: T.who, icon: 'dashicons-groups', run: function () { whoDialog({ box: id }); } },
			{ sep: true },
			{ text: T.removeBox, icon: 'dashicons-trash', danger: true, run: function () { removeBox(id); } }
		]);
	}

	function post(action, fields) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', P.nonce);
		body.append('context', P.context);
		Object.keys(fields || {}).forEach(function (k) {
			body.append(k, wire(fields[k]));
		});
		return fetch(P.ajax, { method: 'POST', body: body, credentials: 'same-origin' }).then(function (r) {
			return r.json().catch(function () { return null; });
		}).then(function (j) {
			if (j && j.success) {
				return j.data;
			}
			var err = new Error(j && j.data && j.data.message ? j.data.message : '');
			err.server = !!(j && j.data && j.data.message);
			throw err;
		});
	}

	function failed(err) {
		ui.saving = false;
		note(err && err.server ? fmt(T.error, err.message) : T.errorNet, 'error');
		render();
	}

	function exportState() {
		return { boxes: S.boxes, items: S.items, new: S.new, tint: S.tint, bar: S.bar, land: S.land };
	}

	function leaveFlash(text) {
		dirty = false;
		try {
			window.sessionStorage.setItem('boxedit-flash', text);
		} catch (err) {}
		window.location.reload();
	}

	function save() {
		if (ui.saving || !(dirty || !P.saved)) {
			return;
		}
		ui.saving = true;
		refreshChrome();
		var fields = { layout: JSON.stringify(exportState()), forget: JSON.stringify(Array.from(forget)) };
		if (P.grant && ui.arrangersDirty) {
			fields.arrangers = JSON.stringify(Array.from(arrangers));
		}
		post('boxedit_save', fields).then(function () {
			leaveFlash(T.savedFlash);
		}).catch(failed);
	}

	function loadState(state) {
		commit(function () {
			S = norm(served(state));
		}, T.loaded, T.loaded);
	}

	function versionsDialog() {
		var dlg = null;
		var body;
		if (!P.versions.length) {
			body = h('p', { text: T.noVersions });
		} else {
			body = h('ul', { class: 'bx-versions' }, P.versions.map(function (v) {
				return h('li', {}, [
					h('span', { class: 'bx-version-when', text: v.when + (v.who ? ' · ' + v.who : '') }),
					h('button', {
						type: 'button',
						class: 'bx-btn bx-btn--small',
						onclick: function () {
							post('boxedit_version', { index: String(v.i) }).then(function (data) {
								dlg.close();
								loadState(data.state);
							}).catch(function (err) {
								dlg.close();
								failed(err);
							});
						}
					}, [T.load])
				]);
			}));
		}
		dlg = dialog(T.versions, body, [{ text: T.close, run: function () { return true; } }], lastFocus);
	}

	function download() {
		var blob = new Blob([JSON.stringify({ boxedit: 1, layout: exportState() }, null, 2)], { type: 'application/json' });
		var a = h('a', { href: URL.createObjectURL(blob), download: 'boxedit-menu.json' });
		document.body.appendChild(a);
		a.click();
		window.setTimeout(function () {
			URL.revokeObjectURL(a.href);
			a.remove();
		}, 500);
	}

	function upload() {
		var input = h('input', { type: 'file', accept: '.json,application/json', class: 'screen-reader-text' });
		input.addEventListener('change', function () {
			var file = input.files && input.files[0];
			input.remove();
			if (!file) {
				return;
			}
			var reader = new FileReader();
			reader.onload = function () {
				var data = null;
				try {
					data = JSON.parse(String(reader.result));
				} catch (e) {
					data = null;
				}
				var layout = data && data.layout ? data.layout : data;
				if (!layout || !Array.isArray(layout.boxes) || !layout.boxes.length) {
					note(T.badFile, 'error');
					render();
					return;
				}
				post('boxedit_place', { layout: JSON.stringify(layout) }).then(function (res) {
					loadState(res.state);
				}).catch(failed);
			};
			reader.readAsText(file);
		});
		document.body.appendChild(input);
		input.click();
	}

	function moreMenu(anchor) {
		openMenu(anchor, [
			{ text: T.startOver, icon: 'dashicons-backup', run: function () {
				confirmBox(T.startOver, T.startOverAsk, T.startOverYes, function () {
					commit(function () {
						S.boxes = norm(served({ boxes: P.native })).boxes;
						S.items = {};
						S.new = 'near';
					});
				});
			} },
			{ text: T.versions, icon: 'dashicons-clock', run: versionsDialog },
			{ text: T.download, icon: 'dashicons-download', run: download },
			{ text: T.upload, icon: 'dashicons-upload', run: upload },
			P.saved ? { sep: true } : null,
			P.saved ? { text: T.wpMenu, icon: 'dashicons-wordpress', danger: true, run: function () {
				confirmBox(T.wpMenu, T.wpMenuAsk, T.wpMenuYes, function () {
					post('boxedit_clear', {}).then(function () {
						leaveFlash(T.wpMenuDone);
					}).catch(failed);
				});
			} } : null
		]);
	}

	function sortForMe() {
		ui.why = P.why || {};
		commit(function () {
			S.boxes = norm(served({ boxes: P.sorted })).boxes;
			if (!boxById(S.new)) {
				S.new = 'near';
			}
		}, T.sortedNote, T.sortedNote);
	}

	function addBox() {
		var n = S.boxes.length + 1;
		var id = 'b' + n;
		while (boxById(id)) {
			n++;
			id = 'b' + n;
		}
		var used = new Set(S.boxes.map(function (b) { return b.color; }));
		var color = P.palette.filter(function (c) { return !used.has(c); })[0] || P.palette[S.boxes.length % P.palette.length];
		ui.focus = 'bn:' + id;
		commit(function () {
			S.boxes.push({ id: id, label: T.newBox, color: color, icon: '', mode: 'section', roles: [], items: [] });
		});
		var input = app.querySelector('.bx-card[data-box="' + id + '"] .bx-boxname');
		if (input) {
			input.select();
			input.scrollIntoView({ block: 'center', behavior: 'smooth' });
		}
	}

	function keyMove(kind, key, dir) {
		if (kind === 'box') {
			var i = S.boxes.findIndex(function (b) { return b.id === key; });
			var j = i + dir;
			if (i < 0 || j < 0 || j >= S.boxes.length) {
				return;
			}
			ui.focus = 'hb:' + key;
			commit(function () {
				var b = S.boxes.splice(i, 1)[0];
				S.boxes.splice(j, 0, b);
			}, fmt(T.boxMoved, boxName(boxById(key)), String(j + 1), String(S.boxes.length)));
			return;
		}
		var at = find(key);
		if (!at) {
			return;
		}
		ui.focus = 'h:' + key;
		if (at.ci !== -1) {
			var list = S.boxes[at.bi].items[at.ii].children;
			var cj = at.ci + dir;
			if (cj < 0 || cj >= list.length) {
				return;
			}
			commit(function () {
				list.splice(at.ci, 1);
				list.splice(cj, 0, key);
			}, fmt(T.nestedIn, nameOf(key), nameOf(S.boxes[at.bi].items[at.ii].key)));
			return;
		}
		var items = S.boxes[at.bi].items;
		var ij = at.ii + dir;
		if (ij >= 0 && ij < items.length) {
			commit(function () {
				var it = items.splice(at.ii, 1)[0];
				items.splice(ij, 0, it);
			}, fmt(T.movedTo, nameOf(key), boxName(S.boxes[at.bi])));
			return;
		}
		var nb = at.bi + dir;
		if (nb < 0 || nb >= S.boxes.length) {
			return;
		}
		commit(function () {
			var it = items.splice(at.ii, 1)[0];
			if (dir < 0) {
				S.boxes[nb].items.push(it);
			} else {
				S.boxes[nb].items.unshift(it);
			}
		}, fmt(T.movedTo, nameOf(key), boxName(S.boxes[nb])));
	}

	app.addEventListener('keydown', function (e) {
		var hd = e.target.closest ? e.target.closest('.bx-handle') : null;
		if (!hd || drag) {
			return;
		}
		var kind = hd.getAttribute('data-drag');
		var key = hd.getAttribute('data-id');
		if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
			e.preventDefault();
			keyMove(kind, key, -1);
		} else if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
			e.preventDefault();
			keyMove(kind, key, 1);
		} else if ((e.key === 'Enter' || e.key === ' ') && kind !== 'box') {
			e.preventDefault();
			lastFocus = hd.getAttribute('data-focus');
			moveDialog(key);
		}
	});

	function slot(rows, y, useMain) {
		for (var i = 0; i < rows.length; i++) {
			var el = useMain ? rows[i].querySelector('.bx-row-main') : rows[i];
			var r = el.getBoundingClientRect();
			if (y < r.top + r.height / 2) {
				return { index: i, before: rows[i] };
			}
		}
		return { index: rows.length, before: null };
	}

	function rowsOf(list) {
		return Array.prototype.filter.call(list.children, function (c) {
			return c.classList.contains('bx-row') && c !== drag.el;
		});
	}

	function targetAt(x, y) {
		var el = document.elementFromPoint(x, y);
		if (!el || !app.contains(el)) {
			return drag.target;
		}
		if (drag.kind === 'box') {
			var list = app.querySelector('.bx-boxes');
			if (!list.contains(el)) {
				return drag.target;
			}
			var cards = Array.prototype.filter.call(list.querySelectorAll('.bx-card'), function (c) { return c !== drag.el; });
			if (!cards.length) {
				return { mode: 'boxes', index: 0, listEl: list, beforeEl: null };
			}
			var best = null;
			var bestD = Infinity;
			cards.forEach(function (c) {
				var r = c.getBoundingClientRect();
				var d = Math.hypot(x - (r.left + r.width / 2), (y - (r.top + Math.min(r.height, 160) / 2)) * 0.7);
				if (d < bestD) {
					bestD = d;
					best = c;
				}
			});
			var br = best.getBoundingClientRect();
			var single = br.width > list.clientWidth * 0.6;
			var after = single ? y > br.top + br.height / 2 : x > br.left + br.width / 2;
			var idx = cards.indexOf(best) + (after ? 1 : 0);
			return { mode: 'boxes', index: idx, listEl: list, beforeEl: after ? (cards[idx] || null) : best };
		}
		var kidsList = el.closest('.bx-kids');
		if (kidsList && !drag.el.contains(kidsList) && !kidsList.hidden) {
			var krows = rowsOf(kidsList);
			var kpos = slot(krows, y, false);
			return { mode: 'kids', parent: kidsList.getAttribute('data-parent'), index: kpos.index, listEl: kidsList, beforeEl: kpos.before };
		}
		var rowEl = el.closest('.bx-row');
		if (rowEl && !drag.el.contains(rowEl) && rowEl.getAttribute('data-kind') === 'item') {
			var m = rowEl.querySelector('.bx-row-main').getBoundingClientRect();
			if (y >= m.top && y <= m.bottom) {
				var rel = (y - m.top) / m.height;
				if (rel > 0.3 && rel < 0.7 && x > m.left + 40) {
					return { mode: 'into', parent: rowEl.getAttribute('data-key') };
				}
			}
		}
		var cardEl = el.closest('.bx-card');
		var items = el.closest('.bx-items') || (cardEl ? cardEl.querySelector('.bx-items') : null);
		if (items) {
			var irows = rowsOf(items);
			var ipos = slot(irows, y, true);
			return { mode: 'items', box: items.getAttribute('data-box'), index: ipos.index, listEl: items, beforeEl: ipos.before };
		}
		return drag.target;
	}

	function clearInto() {
		app.querySelectorAll('.is-drop-into').forEach(function (r) {
			r.classList.remove('is-drop-into');
		});
	}

	function track() {
		var t = targetAt(drag.x, drag.y);
		clearInto();
		drag.target = t;
		if (!t) {
			drag.ph.remove();
			return;
		}
		if (t.mode === 'into') {
			drag.ph.remove();
			var all = app.querySelectorAll('.bx-row');
			for (var i = 0; i < all.length; i++) {
				if (all[i].getAttribute('data-key') === t.parent) {
					all[i].classList.add('is-drop-into');
					break;
				}
			}
			return;
		}
		if (t.beforeEl && t.beforeEl.parentNode === t.listEl) {
			if (drag.ph.nextSibling !== t.beforeEl) {
				t.listEl.insertBefore(drag.ph, t.beforeEl);
			}
		} else if (!t.beforeEl && t.listEl.lastChild !== drag.ph) {
			t.listEl.appendChild(drag.ph);
		}
	}

	function loop() {
		if (!drag || !drag.on) {
			return;
		}
		var edge = 70;
		var topEdge = edge + 32;
		var dy = 0;
		if (drag.y < topEdge) {
			dy = -Math.ceil((topEdge - drag.y) / 5);
		} else if (drag.y > window.innerHeight - edge) {
			dy = Math.ceil((drag.y - (window.innerHeight - edge)) / 5);
		}
		if (dy) {
			window.scrollBy(0, dy);
			track();
		}
		drag.raf = window.requestAnimationFrame(loop);
	}

	function startDrag() {
		closeMenu();
		drag.on = true;
		var r = drag.el.getBoundingClientRect();
		drag.dx = drag.x0 - r.left;
		drag.dy = drag.y0 - r.top;
		var ghost = drag.el.cloneNode(true);
		ghost.classList.add('bx-ghost');
		ghost.removeAttribute('data-key');
		ghost.querySelectorAll('[id]').forEach(function (n) { n.removeAttribute('id'); });
		ghost.style.width = r.width + 'px';
		var cs = window.getComputedStyle(drag.el);
		['--bx', '--bx-rgb', '--bx-ink', '--bx-deep', '--bx-soft'].forEach(function (v) {
			ghost.style.setProperty(v, cs.getPropertyValue(v));
		});
		if (drag.kind !== 'box') {
			var kids = ghost.querySelector('.bx-kids');
			if (kids) {
				kids.hidden = true;
			}
		}
		document.body.appendChild(ghost);
		drag.ghost = ghost;
		drag.ph = h(drag.kind === 'box' ? 'div' : 'li', { class: drag.kind === 'box' ? 'bx-ph bx-ph-box' : 'bx-ph', 'aria-hidden': 'true' });
		if (drag.kind === 'box') {
			drag.ph.style.height = Math.min(r.height, 220) + 'px';
		}
		drag.el.classList.add('is-dragging');
		document.body.classList.add('bx-dragging');
		drag.raf = window.requestAnimationFrame(loop);
	}

	function finishDrag(apply) {
		var d = drag;
		drag = null;
		window.cancelAnimationFrame(d.raf);
		if (d.ghost) {
			d.ghost.remove();
		}
		if (d.ph) {
			d.ph.remove();
		}
		clearInto();
		d.el.classList.remove('is-dragging');
		document.body.classList.remove('bx-dragging');
		if (!apply || !d.target) {
			return;
		}
		var t = d.target;
		if (d.kind === 'box') {
			ui.focus = 'hb:' + d.key;
			commit(function () {
				var i = S.boxes.findIndex(function (b) { return b.id === d.key; });
				var b = S.boxes.splice(i, 1)[0];
				S.boxes.splice(Math.min(t.index, S.boxes.length), 0, b);
			}, fmt(T.boxMoved, boxName(boxById(d.key)), String(Math.min(t.index, S.boxes.length - 1) + 1), String(S.boxes.length)));
			return;
		}
		var name = nameOf(d.key);
		ui.focus = 'h:' + d.key;
		if (t.mode === 'into') {
			if (t.parent === d.key) {
				return;
			}
			commit(function () {
				var tk = take(d.key);
				var at = find(t.parent);
				if (!at || at.ci !== -1) {
					return;
				}
				var list = S.boxes[at.bi].items[at.ii].children;
				list.push.apply(list, [tk.key].concat(tk.children));
				ui.open.add(t.parent);
			}, fmt(T.nestedIn, name, nameOf(t.parent)));
		} else if (t.mode === 'kids') {
			commit(function () {
				var tk = take(d.key);
				var at = find(t.parent);
				if (!at || at.ci !== -1) {
					return;
				}
				var list = S.boxes[at.bi].items[at.ii].children;
				var args = [Math.min(t.index, list.length), 0, tk.key].concat(tk.children);
				list.splice.apply(list, args);
			}, fmt(T.nestedIn, name, nameOf(t.parent)));
		} else if (t.mode === 'items') {
			commit(function () {
				var tk = take(d.key);
				var b = boxById(t.box);
				b.items.splice(Math.min(t.index, b.items.length), 0, { key: tk.key, children: tk.wasItem ? tk.children : [] });
			}, fmt(T.movedTo, name, boxName(boxById(t.box))));
		}
	}

	app.addEventListener('pointerdown', function (e) {
		var hd = e.target.closest ? e.target.closest('.bx-handle') : null;
		if (!hd || e.button !== 0 || drag) {
			return;
		}
		var kind = hd.getAttribute('data-drag');
		var el = kind === 'box' ? hd.closest('.bx-card') : hd.closest('.bx-row');
		if (!el) {
			return;
		}
		drag = { kind: kind, key: hd.getAttribute('data-id'), el: el, x0: e.clientX, y0: e.clientY, x: e.clientX, y: e.clientY, on: false, target: null, ghost: null, ph: null, raf: 0 };
		try {
			hd.setPointerCapture(e.pointerId);
		} catch (err) {}
		e.preventDefault();
		hd.focus({ preventScroll: true });
	});

	document.addEventListener('pointermove', function (e) {
		if (!drag) {
			return;
		}
		drag.x = e.clientX;
		drag.y = e.clientY;
		if (!drag.on) {
			if (Math.hypot(drag.x - drag.x0, drag.y - drag.y0) < 5) {
				return;
			}
			startDrag();
		}
		drag.ghost.style.transform = 'translate(' + (drag.x - drag.dx) + 'px,' + (drag.y - drag.dy) + 'px)';
		track();
	});

	document.addEventListener('pointerup', function () {
		if (!drag) {
			return;
		}
		if (drag.on) {
			finishDrag(true);
		} else {
			drag = null;
		}
	});

	document.addEventListener('pointercancel', function () {
		if (drag && drag.on) {
			finishDrag(false);
		} else {
			drag = null;
		}
	});

	document.addEventListener('keydown', function (e) {
		if (drag && drag.on && e.key === 'Escape') {
			e.preventDefault();
			finishDrag(false);
			return;
		}
		var mod = e.ctrlKey || e.metaKey;
		if (!mod || document.querySelector('dialog[open]')) {
			return;
		}
		var typing = /INPUT|TEXTAREA|SELECT/.test((e.target && e.target.tagName) || '');
		var k = (e.key || '').toLowerCase();
		if (k === 's') {
			e.preventDefault();
			if (document.activeElement && typeof document.activeElement.blur === 'function' && typing) {
				document.activeElement.blur();
			}
			save();
		} else if (k === 'z' && !typing) {
			e.preventDefault();
			if (e.shiftKey) {
				redo();
			} else {
				undo();
			}
		} else if (k === 'y' && !typing) {
			e.preventDefault();
			redo();
		}
	});

	window.addEventListener('beforeunload', function (e) {
		if (dirty) {
			e.preventDefault();
			e.returnValue = T.leave;
			return T.leave;
		}
	});

	render();
	wantPreview();
	window.setTimeout(learnRoles, 1500);
})();
