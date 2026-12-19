/* Álbum privado – editor de la página de cada colaborador. */
(function () {
	'use strict';

	var root = document.getElementById('apriv-editor');
	var cfgEl = document.getElementById('apriv-editor-config');
	if (!root || !cfgEl || !window.APrivRender) {
		return;
	}
	var R = window.APrivRender;
	var cfg = JSON.parse(cfgEl.textContent);
	var BASE = cfg.fileBase;
	var SECTION = cfg.mode === 'section'; // Portada de sección diseñada por el administrador.
	var ADMIN = !!cfg.nonce;              // Editor dentro del panel (portada de sección o página de un colaborador).
	var UPLOAD = cfg.uploadPath || '/upload';
	var SAVE = cfg.savePath || '/pages/';

	var state = {
		me: null,
		idx: 0,
		bg: null,
		dirty: false,
		saving: null,
		loading: false
	};
	var canvas = null;
	var saveTimer = null;

	/* ---------- utilidades ---------- */

	function h(tag, attrs, children) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'class') { el.className = attrs[k]; }
			else if (k === 'text') { el.textContent = attrs[k]; }
			else if (k.indexOf('on') === 0) { el.addEventListener(k.slice(2), attrs[k]); }
			else if (attrs[k] !== false && attrs[k] != null) { el.setAttribute(k, attrs[k] === true ? '' : attrs[k]); }
		});
		(children || []).forEach(function (c) {
			if (c != null) { el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); }
		});
		return el;
	}

	function api(method, path, body, isForm) {
		var opts = { method: method, headers: ADMIN ? { 'X-WP-Nonce': cfg.nonce } : { 'X-Apriv-Token': cfg.token }, credentials: 'same-origin' };
		if (body) {
			if (isForm) {
				opts.body = body;
			} else {
				opts.headers['Content-Type'] = 'application/json';
				opts.body = JSON.stringify(body);
			}
		}
		return fetch(cfg.rest + path, opts).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (data) {
				if (!r.ok) {
					throw new Error((data && data.message) || 'Error de conexión (' + r.status + ')');
				}
				return data;
			});
		});
	}

	function debounce(fn, ms) {
		var t;
		return function () {
			var a = arguments;
			clearTimeout(t);
			t = setTimeout(function () { fn.apply(null, a); }, ms);
		};
	}

	var toastTimer;
	function toast(msg, isError, ms) {
		ui.toast.textContent = msg;
		ui.toast.className = 'apriv-toast is-visible' + (isError ? ' is-error' : '');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { ui.toast.className = 'apriv-toast'; }, ms || (isError ? 6000 : 2500));
	}

	function page() {
		return state.me.pages[state.idx];
	}

	function options(map, selected) {
		return Object.keys(map).map(function (k) {
			var label = typeof map[k] === 'string' ? map[k] : map[k].label;
			return h('option', { value: k, selected: k === selected }, [label]);
		});
	}

	/* ---------- interfaz ---------- */

	var ui = {};

	function buildUI() {
		root.innerHTML = '';
		ui.tabs = h('div', { class: 'apriv-tabs' });
		ui.status = h('div', { class: 'apriv-status' });
		ui.empty = h('div', { class: 'apriv-empty', hidden: true }, [
			h('div', { class: 'apriv-empty-card' }, [
				h('div', { class: 'apriv-empty-title', text: SECTION ? 'La portada está en blanco ✨' : 'Tu página está en blanco ✨' }),
				h('p', { text: 'Empieza añadiendo una foto. Luego podrás moverla, girarla, ponerle un marco y escribir algo bonito.' }),
				h('button', { type: 'button', class: 'apriv-btn apriv-btn-primary', onclick: function () { ui.photoInput.click(); } }, ['＋ Añadir mi primera foto'])
			])
		]);
		ui.stage = h('div', { class: 'apriv-stage' }, [h('canvas', { id: 'apriv-canvas' }), ui.empty]);
		ui.sel = h('section', { class: 'apriv-sel' });
		ui.bgSection = h('section', { class: 'apriv-bg' });
		ui.saveState = h('span', { class: 'apriv-savestate' });
		ui.toast = h('div', { class: 'apriv-toast' });

		ui.photoInput = h('input', { type: 'file', accept: 'image/*', hidden: true, onchange: onPhotoChosen });
		ui.bgInput = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', hidden: true, onchange: onBgChosen });

		ui.btnSubmit = h('button', { type: 'button', class: 'apriv-btn apriv-btn-primary', onclick: submitPage }, ['Enviar a revisión']);
		ui.btnDiscard = h('button', { type: 'button', class: 'apriv-btn', onclick: discardPage }, ['Descartar cambios']);
		ui.btnDelete = h('button', { type: 'button', class: 'apriv-btn apriv-btn-danger', onclick: deletePage }, ['Eliminar página']);
		ui.btnSplit = SECTION ? null : h('button', { type: 'button', class: 'apriv-btn', onclick: openSplit, title: 'Pasar algunas fotos o textos a una página nueva, justo detrás de esta' }, ['✂️ Separar página']);

		var addSection = h('section', {}, [
			h('h4', { text: 'Añadir' }),
			h('div', { class: 'apriv-row' }, [
				h('button', { type: 'button', class: 'apriv-btn apriv-btn-primary', onclick: function () { ui.photoInput.click(); } }, ['＋ Foto']),
				h('button', { type: 'button', class: 'apriv-btn', onclick: addText }, ['＋ Texto'])
			]),
			h('div', { class: 'apriv-row apriv-row-wrap apriv-clip-row' }, [
				ui.btnPaste = h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: pasteClip, title: 'Pegar lo copiado (Ctrl/⌘ + V)' }, ['📋 Pegar']),
				h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: copyAll, title: 'Copiar todas las fotos y textos de esta página' }, ['Copiar toda la página'])
			]),
			h('p', { class: 'apriv-hint', text: 'Arrastra las fotos para colocarlas; usa las esquinas para girarlas o cambiar su tamaño. Para llevar fotos a otra página: Copiar, cambia de página y Pegar.' }),
			ui.photoInput
		]);

		root.appendChild(h('div', { class: 'apriv-ed-head' }, [
			ADMIN ? h('div', { class: 'apriv-hello' }, [cfg.hello || 'Se guarda sola.']) : h('div', { class: 'apriv-hello' }, [
				h('strong', { text: 'Hola, ' + state.me.name }), ' · ' + cfg.title + ' ',
				h('button', { type: 'button', class: 'apriv-btn apriv-btn-small apriv-help-btn', onclick: openHelp }, ['❓ Cómo funciona'])
			]),
			ui.tabs
		]));
		root.appendChild(ui.status);
		root.appendChild(h('div', { class: 'apriv-ed-body' }, [
			ui.stage,
			h('aside', { class: 'apriv-panel' }, [addSection, ui.sel, ui.bgSection, buildIdeas()])
		]));
		root.appendChild(h('div', { class: 'apriv-ed-foot' }, [
			ui.saveState,
			h('div', { class: 'apriv-row' }, [
				h('button', { type: 'button', class: 'apriv-btn', onclick: function () { save(true); } }, ['Guardar']),
				ui.btnSubmit,
				ui.btnDiscard,
				ui.btnSplit,
				ui.btnDelete,
				ADMIN ? h('a', { class: 'apriv-btn apriv-btn-link', href: cfg.backUrl }, [cfg.backLabel || '← Volver']) : null,
				cfg.albumUrl ? h('a', { class: 'apriv-btn apriv-btn-link', href: cfg.albumUrl, target: '_blank', rel: 'noopener' }, ['Ver el álbum']) : null
			])
		]));
		document.body.appendChild(ui.toast);
		buildCropModal();
		buildHelpModal();
		if (!SECTION) { buildSplitModal(); }

		canvas = new fabric.Canvas('apriv-canvas', { preserveObjectStacking: true, selection: false });
		fabric.Object.prototype.set({ cornerStyle: 'circle', cornerColor: '#ffffff', cornerStrokeColor: '#2b6cb0', borderColor: '#2b6cb0', transparentCorners: false, cornerSize: 14, touchCornerSize: 28 });
		R.fit(canvas, ui.stage, cfg);
		window.addEventListener('resize', debounce(function () { R.fit(canvas, ui.stage, cfg); }, 150));

		canvas.on('object:modified', markDirty);
		canvas.on('text:changed', function (e) { markDirty(); if (e.target === canvas.getActiveObject()) { syncTextArea(e.target); } });
		canvas.on('selection:created', renderSelPanel);
		canvas.on('selection:updated', renderSelPanel);
		canvas.on('selection:cleared', renderSelPanel);
		canvas.on('object:added', updateEmpty);
		canvas.on('object:removed', updateEmpty);

		document.addEventListener('keydown', function (e) {
			var tag = (e.target && e.target.tagName) || '';
			if (/INPUT|TEXTAREA|SELECT/.test(tag)) { return; }
			var o = canvas.getActiveObject();
			if (o && o.isEditing) { return; }
			if (o && (e.key === 'Delete' || e.key === 'Backspace')) {
				e.preventDefault();
				removeActive();
			}
			var mod = e.ctrlKey || e.metaKey;
			if (mod && (e.key === 'c' || e.key === 'C') && o && o.apItem) { e.preventDefault(); copyObjects([o]); }
			if (mod && (e.key === 'x' || e.key === 'X') && o && o.apItem) { e.preventDefault(); copyObjects([o]); removeActive(); }
			if (mod && (e.key === 'v' || e.key === 'V')) { e.preventDefault(); pasteClip(); }
			if (mod && (e.key === 'd' || e.key === 'D') && o && o.apItem) { e.preventDefault(); copyObjects([o], true); pasteClip(); }
		});
		window.addEventListener('storage', function (e) { if (e.key === CLIP_KEY) { refreshPaste(); } });
		window.addEventListener('focus', refreshPaste);
		window.addEventListener('beforeunload', function (e) {
			if (state.dirty || state.saving) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
	}

	function renderTabs() {
		if (ADMIN) { ui.tabs.hidden = true; return; }
		ui.tabs.innerHTML = '';
		state.me.pages.forEach(function (p, i) {
			ui.tabs.appendChild(h('button', {
				type: 'button',
				class: 'apriv-tab' + (i === state.idx ? ' is-active' : '') + ' is-' + p.status,
				onclick: function () { switchTo(i); }
			}, ['Página ' + (i + 1)]));
		});
		var full = state.me.pages.length >= state.me.maxPages;
		ui.tabs.appendChild(h('button', {
			type: 'button',
			class: 'apriv-tab apriv-tab-add',
			onclick: addPage,
			disabled: full,
			title: full ? 'Has llegado al límite de ' + state.me.maxPages + ' páginas. Si necesitas más, pídeselo a quien organiza el álbum.' : 'Añadir una página nueva'
		}, ['＋ Página']));
		ui.tabs.appendChild(h('span', { class: 'apriv-tab-count', text: state.me.pages.length + ' de ' + state.me.maxPages }));
	}

	function renderStatus() {
		if (ADMIN) {
			ui.status.hidden = true;
			ui.btnSubmit.hidden = ui.btnDiscard.hidden = ui.btnDelete.hidden = true;
			return;
		}
		var p = page();
		var msg;
		var cls = 'apriv-status is-' + p.status;
		switch (p.status) {
			case 'pending':
				msg = 'Enviada: pendiente de revisión. Si haces cambios, se actualizará la versión enviada.';
				break;
			case 'approved':
				msg = 'Publicada en el álbum ✓. Si la cambias, tendrás que volver a enviarla; mientras tanto se verá la versión publicada.';
				break;
			case 'rejected':
				msg = 'Te la han devuelto para que la revises' + (p.note ? ': «' + p.note + '»' : '.') + ' Cuando esté lista, vuelve a enviarla.';
				break;
			default:
				msg = p.hasApproved
					? 'Tienes cambios sin enviar. En el álbum se sigue viendo la versión publicada.'
					: 'Borrador: todavía no lo has enviado a revisión.';
		}
		ui.status.className = cls;
		ui.status.textContent = msg;
		ui.btnSubmit.disabled = p.status === 'pending' || p.status === 'approved';
		ui.btnSubmit.textContent = p.status === 'pending' ? 'Enviada' : 'Enviar a revisión';
		ui.btnDiscard.hidden = !(p.hasApproved && p.status !== 'approved');
		ui.btnDelete.hidden = state.me.pages.length <= 1;
	}

	function setSaveState(txt) {
		ui.saveState.textContent = txt;
	}

	/* ---------- panel de fondo ---------- */

	function renderBgPanel() {
		var s = ui.bgSection;
		s.innerHTML = '';
		s.appendChild(h('h4', { text: 'Fondo' }));
		var color = h('input', {
			type: 'color',
			value: (state.bg && state.bg.color) || '#f6f1e7',
			oninput: debounce(function (e) { setBg({ type: 'color', color: e.target.value }); }, 120)
		});
		s.appendChild(h('div', { class: 'apriv-row' }, [
			h('label', { class: 'apriv-field-inline' }, ['Color liso ', color]),
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () { ui.bgInput.click(); } }, ['Subir mi fondo'])
		]));
		var grid = h('div', { class: 'apriv-bg-thumbs' });
		var add = function (id, type) {
			var active = state.bg && state.bg.fileId === id && state.bg.type === type;
			grid.appendChild(h('button', {
				type: 'button',
				class: 'apriv-bg-thumb' + (active ? ' is-active' : ''),
				title: type === 'own' ? 'Tu fondo' : 'Fondo del catálogo',
				onclick: function () { setBg({ type: type, fileId: id, color: (state.bg && state.bg.color) || '#f6f1e7' }); }
			}, [h('img', { src: R.fileUrl(BASE, id), alt: '', loading: 'lazy' })]));
		};
		state.me.catalog.forEach(function (id) { add(id, 'catalog'); });
		state.me.ownBgs.forEach(function (id) { add(id, 'own'); });
		if (grid.children.length) {
			s.appendChild(grid);
		}
		s.appendChild(ui.bgInput);
	}

	function setBg(bg) {
		state.bg = bg;
		R.applyBackground(canvas, bg, cfg, BASE);
		renderBgPanel();
		markDirty();
	}

	function onBgChosen(e) {
		var file = e.target.files && e.target.files[0];
		e.target.value = '';
		if (!file) { return; }
		if (file.size > cfg.maxUpload) {
			toast('El fondo supera los 10 MB.', true);
			return;
		}
		var fd = new FormData();
		fd.append('file', file);
		fd.append('kind', 'background');
		setSaveState('Subiendo fondo…');
		api('POST', UPLOAD, fd, true).then(function (res) {
			state.me.ownBgs.push(res.id);
			setBg({ type: 'own', fileId: res.id, color: (state.bg && state.bg.color) || '#f6f1e7' });
			setSaveState('');
		}).catch(function (err) {
			setSaveState('');
			toast(err.message, true);
		});
	}

	/* ---------- panel de selección ---------- */

	function field(label, control) {
		return h('label', { class: 'apriv-field' }, [h('span', { text: label }), control]);
	}

	function renderSelPanel() {
		var o = canvas.getActiveObject();
		var s = ui.sel;
		s.innerHTML = '';
		if (!o || !o.apItem) {
			s.hidden = countItems() === 0;
			s.appendChild(h('h4', { text: 'Estilo' }));
			s.appendChild(h('p', { class: 'apriv-hint apriv-hint-top', text: 'Toca una foto o un texto de tu página para cambiarle el marco, el filtro, la letra o el color, o para escribir un comentario.' }));
			return;
		}
		s.hidden = false;
		var it = o.apItem;
		var isPhoto = it.type === 'photo';
		s.appendChild(h('h4', { text: isPhoto ? 'Foto seleccionada' : 'Texto seleccionado' }));

		if (isPhoto) {
			s.appendChild(field('Marco', h('select', { onchange: function (e) { updatePhoto({ frame: e.target.value }); } }, options(cfg.frames, it.frame))));
			s.appendChild(field('Filtro', h('select', { onchange: function (e) { updatePhoto({ filter: e.target.value }); } }, options(cfg.filters, it.filter))));
			s.appendChild(field('Comentario', h('textarea', {
				rows: 3,
				maxlength: 600,
				placeholder: 'Escribe un recuerdo, una dedicatoria…',
				oninput: debounce(function (e) { updatePhoto({ caption: e.target.value }); }, 400)
			}, [it.caption || ''])));
		} else {
			ui.textArea = h('textarea', {
				rows: 3,
				maxlength: 1000,
				oninput: function (e) { updateText({ text: e.target.value }); }
			}, [o.text || '']);
			s.appendChild(field('Texto', ui.textArea));
		}

		var fontSel = h('select', { onchange: function (e) { change({ font: e.target.value }); } }, options(cfg.fonts, it.font));
		var colorIn = h('input', { type: 'color', value: it.color || '#333333', oninput: debounce(function (e) { change({ color: e.target.value }); }, 150) });
		var sizeIn = h('input', {
			type: 'range',
			min: isPhoto ? 14 : 16,
			max: isPhoto ? 60 : 120,
			value: it.size || (isPhoto ? 26 : 44),
			oninput: debounce(function (e) { change({ size: +e.target.value }); }, isPhoto ? 250 : 30)
		});
		s.appendChild(h('div', { class: 'apriv-grid2' }, [field('Letra', fontSel), field('Color', colorIn)]));
		s.appendChild(field('Tamaño de letra', sizeIn));

		var actions = [
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () { canvas.bringToFront(o); markDirty(); } }, ['Al frente']),
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () { canvas.sendToBack(o); markDirty(); } }, ['Al fondo']),
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () { o.rotate(0); o.setCoords(); canvas.requestRenderAll(); markDirty(); } }, ['Enderezar']),
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', title: 'Copiar para pegar en esta u otra página (Ctrl/⌘ + C)', onclick: function () { copyObjects([o]); } }, ['Copiar']),
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', title: 'Duplicar en esta página (Ctrl/⌘ + D)', onclick: function () { copyObjects([o], true); pasteClip(); } }, ['Duplicar']),
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small apriv-btn-danger', onclick: removeActive }, ['Eliminar'])
		];
		s.appendChild(h('div', { class: 'apriv-row apriv-row-wrap' }, actions));

		function change(patch) {
			if (isPhoto) { updatePhoto(patch); } else { updateText(patch); }
		}
	}

	function syncTextArea(o) {
		if (ui.textArea && document.activeElement !== ui.textArea) {
			ui.textArea.value = o.text;
		}
	}

	function updateText(patch) {
		var o = canvas.getActiveObject();
		if (!o || !o.apItem || o.apItem.type !== 'text') { return; }
		Object.assign(o.apItem, patch);
		var p = {};
		if ('text' in patch) { p.text = patch.text; }
		if ('font' in patch) { p.fontFamily = R.fontFamily(cfg, patch.font); }
		if ('color' in patch) { p.fill = patch.color; }
		if ('size' in patch) { p.fontSize = patch.size; }
		o.set(p);
		o.initDimensions && o.initDimensions();
		o.setCoords();
		canvas.requestRenderAll();
		markDirty();
	}

	var rebuildSeq = 0;
	function updatePhoto(patch) {
		var old = canvas.getActiveObject();
		if (!old || !old.apItem || old.apItem.type !== 'photo') { return; }
		var item = Object.assign({}, old.apItem, patch, {
			left: old.left, top: old.top, angle: old.angle, scaleX: old.scaleX, scaleY: old.scaleY
		});
		old.apItem = item; // para que los cambios seguidos se acumulen
		var seq = ++rebuildSeq;
		R.buildPhoto(item, cfg, BASE).then(function (g) {
			if (seq !== rebuildSeq) { return; }
			var idx = canvas.getObjects().indexOf(old);
			if (idx < 0) { return; }
			canvas.remove(old);
			canvas.insertAt(g, idx, false);
			canvas.setActiveObject(g);
			canvas.requestRenderAll();
			markDirty();
		}).catch(function (err) { toast(err.message, true); });
	}

	function removeActive() {
		var o = canvas.getActiveObject();
		if (!o) { return; }
		canvas.remove(o);
		canvas.discardActiveObject();
		canvas.requestRenderAll();
		renderSelPanel();
		markDirty();
	}

	/* ---------- añadir elementos ---------- */

	/* ---------- copiar y pegar ---------- */
	// Portapapeles propio (no el del sistema): se guarda en el navegador, así sirve para pasar
	// fotos de una página a otra, incluso tras recargar. Cada colaborador tiene el suyo; el
	// administrador comparte uno entre todas las páginas y portadas que edita.
	var CLIP_KEY = 'apriv_clip_' + (ADMIN ? 'admin' : String(cfg.token).slice(0, 12));
	var clipMem = null;

	function itemOf(o) {
		var it = Object.assign({}, o.apItem, { left: o.left, top: o.top, angle: o.angle, scaleX: o.scaleX, scaleY: o.scaleY });
		if (it.type === 'text') { it.text = o.text; it.width = o.width; }
		return it;
	}

	function readClip() {
		try { var raw = window.localStorage.getItem(CLIP_KEY); if (raw) { return JSON.parse(raw); } } catch (e) { /* sin almacenamiento */ }
		return clipMem;
	}

	function refreshPaste() {
		var c = readClip();
		var n = c && c.items ? c.items.length : 0;
		if (ui.btnPaste) {
			ui.btnPaste.disabled = !n;
			ui.btnPaste.textContent = n > 1 ? '📋 Pegar (' + n + ')' : '📋 Pegar';
		}
	}

	function copyObjects(objs, silent) {
		var items = objs.filter(function (o) { return o && o.apItem; }).map(itemOf);
		if (!items.length) { return; }
		clipMem = { items: items, page: page().id, t: Date.now() };
		try { window.localStorage.setItem(CLIP_KEY, JSON.stringify(clipMem)); } catch (e) { /* sin almacenamiento: queda en memoria */ }
		refreshPaste();
		if (!silent) {
			toast(items.length === 1 ? 'Copiado. Ve a otra página (o a esta) y pulsa «Pegar».' : items.length + ' elementos copiados. Ve a otra página y pulsa «Pegar».', false, 4000);
		}
	}

	function copyAll() {
		var objs = canvas.getObjects().filter(function (o) { return o.apItem; });
		if (!objs.length) { toast('Esta página aún no tiene nada que copiar.', true); return; }
		copyObjects(objs);
	}

	function pasteClip() {
		var c = readClip();
		if (!c || !c.items || !c.items.length) { toast('No hay nada copiado todavía.', true); return; }
		var room = 40 - countItems();
		if (room <= 0) { toast('Has llegado al máximo de elementos en esta página.', true); return; }
		var items = c.items.slice(0, room);
		var same = c.page === page().id; // en la misma página se desplaza un poco para que se vea
		var built = items.map(function (it) {
			var copy = Object.assign({}, it);
			if (same) { copy.left += 30; copy.top += 30; }
			return R.build(copy, cfg, BASE).catch(function () { return null; });
		});
		Promise.all(built).then(function (objs) {
			objs = objs.filter(Boolean);
			if (!objs.length) { toast('No se ha podido pegar (¿se borró la foto original?).', true); return; }
			objs.forEach(function (o) { canvas.add(o); });
			canvas.setActiveObject(objs[objs.length - 1]);
			canvas.requestRenderAll();
			markDirty();
			if (items.length < c.items.length) { toast('Solo caben ' + items.length + ' elementos más en esta página.', true); }
			else if (!same) { toast(objs.length === 1 ? 'Pegado.' : objs.length + ' elementos pegados.'); }
			if (same) { copyObjects(objs, true); } // para pegar varias veces en cascada
		});
	}

	function countItems() {
		return canvas.getObjects().filter(function (o) { return o.apItem; }).length;
	}

	function jitter(n) {
		return (Math.random() - 0.5) * n;
	}

	function addText() {
		if (countItems() >= 40) { toast('Has llegado al máximo de elementos en esta página.', true); return; }
		var item = { type: 'text', text: 'Escribe aquí', font: 'caveat', color: '#333333', size: 48, width: 420, left: cfg.W / 2 + jitter(200), top: cfg.H / 2 + jitter(200), angle: 0, scaleX: 1, scaleY: 1 };
		var t = R.buildText(item, cfg);
		canvas.add(t);
		canvas.setActiveObject(t);
		canvas.requestRenderAll();
		markDirty();
		if (ui.textArea) { ui.textArea.focus(); ui.textArea.select(); }
	}

	/* ---------- recorte de fotos ---------- */

	var crop = { cropper: null, url: null };

	function buildCropModal() {
		ui.cropImg = h('img', { alt: '' });
		var ratio = function (label, val) {
			return h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () { crop.cropper && crop.cropper.setAspectRatio(val); } }, [label]);
		};
		ui.cropUse = h('button', { type: 'button', class: 'apriv-btn apriv-btn-primary', onclick: useCrop }, ['Usar foto']);
		ui.modal = h('div', { class: 'apriv-modal', hidden: true }, [
			h('div', { class: 'apriv-modal-box' }, [
				h('h4', { text: 'Recorta y endereza tu foto' }),
				h('div', { class: 'apriv-crop-wrap' }, [ui.cropImg]),
				h('div', { class: 'apriv-row apriv-row-wrap' }, [
					h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () { crop.cropper && crop.cropper.rotate(-90); } }, ['⟲ Girar']),
					h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () { crop.cropper && crop.cropper.rotate(90); } }, ['⟳ Girar']),
					ratio('Libre', NaN), ratio('Cuadrada', 1), ratio('4:3', 4 / 3), ratio('3:4', 3 / 4), ratio('16:9', 16 / 9)
				]),
				h('div', { class: 'apriv-row apriv-row-end' }, [
					h('button', { type: 'button', class: 'apriv-btn', onclick: closeCrop }, ['Cancelar']),
					ui.cropUse
				])
			])
		]);
		document.body.appendChild(ui.modal);
	}

	function onPhotoChosen(e) {
		var file = e.target.files && e.target.files[0];
		e.target.value = '';
		if (!file) { return; }
		if (!/^image\//.test(file.type)) { toast('Elige un archivo de imagen.', true); return; }
		if (countItems() >= 40) { toast('Has llegado al máximo de elementos en esta página.', true); return; }
		crop.url = URL.createObjectURL(file);
		ui.cropImg.src = crop.url;
		ui.modal.hidden = false;
		document.documentElement.classList.add('apriv-noscroll');
		crop.cropper = new Cropper(ui.cropImg, {
			viewMode: 1,
			autoCropArea: 1,
			checkOrientation: false,
			background: false,
			responsive: true
		});
	}

	function closeCrop() {
		if (crop.cropper) { crop.cropper.destroy(); crop.cropper = null; }
		if (crop.url) { URL.revokeObjectURL(crop.url); crop.url = null; }
		ui.modal.hidden = true;
		ui.cropUse.disabled = false;
		ui.cropUse.textContent = 'Usar foto';
		document.documentElement.classList.remove('apriv-noscroll');
	}

	function useCrop() {
		if (!crop.cropper) { return; }
		var c = crop.cropper.getCroppedCanvas({ maxWidth: 2400, maxHeight: 2400, fillColor: '#ffffff', imageSmoothingQuality: 'high' });
		if (!c) { toast('No se ha podido recortar la imagen.', true); return; }
		ui.cropUse.disabled = true;
		ui.cropUse.textContent = 'Subiendo…';
		c.toBlob(function (blob) {
			var fd = new FormData();
			fd.append('file', blob, 'foto.jpg');
			fd.append('kind', 'photo');
			api('POST', UPLOAD, fd, true).then(function (res) {
				closeCrop();
				var item = {
					type: 'photo', fileId: res.id, frame: 'polaroid', filter: 'none', caption: '',
					font: 'caveat', color: '#333333', size: 28,
					left: cfg.W / 2 + jitter(300), top: cfg.H / 2 + jitter(160), angle: jitter(8), scaleX: 1, scaleY: 1
				};
				return R.buildPhoto(item, cfg, BASE).then(function (g) {
					canvas.add(g);
					canvas.setActiveObject(g);
					canvas.requestRenderAll();
					markDirty();
					save(false);
					if (!state.firstPhotoTip) {
						state.firstPhotoTip = true;
						toast('¡Muy bien! Arrástrala donde quieras y, en el panel de estilo, prueba marcos, filtros y escribe un comentario.', false, 7000);
					}
				});
			}).catch(function (err) {
				ui.cropUse.disabled = false;
				ui.cropUse.textContent = 'Usar foto';
				toast(err.message, true);
			});
		}, 'image/jpeg', 0.9);
	}

	/* ---------- guardar / enviar ---------- */

	function markDirty() {
		if (state.loading) { return; }
		state.dirty = true;
		setSaveState('Cambios sin guardar…');
		clearTimeout(saveTimer);
		saveTimer = setTimeout(function () { save(false); }, 2500);
	}

	function save(explicit) {
		clearTimeout(saveTimer);
		if (state.saving) {
			return state.saving.then(function () { return state.dirty ? save(explicit) : null; });
		}
		if (!state.dirty) {
			if (explicit) { toast('Todo está guardado.'); }
			return Promise.resolve();
		}
		var p = page();
		var layout = R.serialize(canvas, state.bg);
		state.dirty = false;
		setSaveState('Guardando…');
		var savedIdx = state.idx;
		state.saving = api('POST', SAVE + p.id, { layout: layout }).then(function (res) {
			Object.assign(p, { status: res.status, note: res.note, hasApproved: res.hasApproved });
			var map = res.remap || {};
			var fix = function (it) { if (it && it.fileId && map[it.fileId]) { it.fileId = map[it.fileId]; } };
			// Lo guardado pasa a ser el contenido de la página: al volver a ella se ve tal cual.
			p.layout = res.layout || layout;
			fix(p.layout.bg);
			(p.layout.items || []).forEach(fix);
			if (res.remap && state.idx === savedIdx) { // fotos pegadas desde otra página: el servidor les ha hecho copia propia
				canvas.getObjects().forEach(function (o) { fix(o.apItem); });
				fix(state.bg);
			}
			state.saving = null;
			setSaveState(state.dirty ? 'Cambios sin guardar…' : 'Guardado');
			renderTabs();
			renderStatus();
			if (explicit) { toast('Guardado.'); }
		}).catch(function (err) {
			state.saving = null;
			state.dirty = true;
			setSaveState('No se ha podido guardar');
			toast(err.message, true);
			throw err;
		});
		return state.saving;
	}

	function submitPage() {
		save(false).then(function () {
			return api('POST', '/pages/' + page().id + '/submit');
		}).then(function (res) {
			Object.assign(page(), { status: res.status, note: res.note, hasApproved: res.hasApproved });
			renderTabs();
			renderStatus();
			toast('¡Enviada! Te avisarán cuando esté revisada.');
		}).catch(function (err) { toast(err.message, true); });
	}

	function discardPage() {
		if (!window.confirm('Se descartarán tus cambios y volverás a la versión publicada. ¿Continuar?')) { return; }
		clearTimeout(saveTimer);
		state.dirty = false;
		api('POST', '/pages/' + page().id + '/discard').then(function (res) {
			state.me.pages[state.idx] = res;
			loadPage(state.idx);
			toast('Cambios descartados.');
		}).catch(function (err) { toast(err.message, true); });
	}

	function deletePage() {
		if (!window.confirm('¿Eliminar esta página? Si estaba publicada, desaparecerá del álbum.')) { return; }
		clearTimeout(saveTimer);
		state.dirty = false;
		api('DELETE', '/pages/' + page().id).then(function () {
			state.me.pages.splice(state.idx, 1);
			loadPage(Math.max(0, state.idx - 1));
			toast('Página eliminada.');
		}).catch(function (err) { toast(err.message, true); });
	}

	/* ---------- separar una página en dos ---------- */
	function buildSplitModal() {
		ui.splitList = h('ol', { class: 'apriv-split-list' });
		ui.splitGo = h('button', { type: 'button', class: 'apriv-btn apriv-btn-primary', onclick: doSplit }, ['Mover a una página nueva']);
		ui.split = h('div', { class: 'apriv-modal apriv-split', hidden: true, onclick: function (e) { if (e.target === ui.split) { closeSplit(); } } }, [
			h('div', { class: 'apriv-modal-box apriv-split-box', role: 'dialog', 'aria-modal': 'true' }, [
				h('h4', { text: '✂️ Separar página' }),
				h('p', { class: 'apriv-hint apriv-hint-top', text: 'Marca lo que quieres pasar a una página nueva. Se creará justo detrás de esta, con el mismo fondo y en la misma posición; luego puedes recolocarlo.' }),
				ui.splitList,
				h('div', { class: 'apriv-row apriv-row-end' }, [
					h('button', { type: 'button', class: 'apriv-btn', onclick: closeSplit }, ['Cancelar']),
					ui.splitGo
				])
			])
		]);
		document.body.appendChild(ui.split);
	}

	function splitCount() {
		return ui.splitList.querySelectorAll('input:checked').length;
	}

	function refreshSplitBtn() {
		var n = splitCount();
		var total = ui.splitList.querySelectorAll('input').length;
		ui.splitGo.disabled = !n || n === total;
		ui.splitGo.textContent = n === total ? 'Deja algo en esta página' : (n ? 'Mover ' + n + (n === 1 ? ' elemento' : ' elementos') + ' a una página nueva' : 'Mover a una página nueva');
	}

	function openSplit() {
		if (!ADMIN && state.me.pages.length >= state.me.maxPages) {
			toast('No puedes separar: ya tienes ' + state.me.maxPages + ' páginas, que es tu límite.', true);
			return;
		}
		var objs = canvas.getObjects().filter(function (o) { return o.apItem; });
		if (objs.length < 2) { toast('Hacen falta al menos dos elementos para separar la página.', true); return; }
		ui.splitList.innerHTML = '';
		objs.forEach(function (o, i) {
			var it = o.apItem;
			var cb = h('input', { type: 'checkbox', value: i, onchange: refreshSplitBtn });
			var thumb = it.type === 'photo'
				? h('img', { src: R.fileUrl(BASE, it.fileId), alt: '', loading: 'lazy' })
				: h('span', { class: 'apriv-split-txt', text: 'Aa' });
			var label = it.type === 'photo' ? (it.caption || 'Foto sin comentario') : '«' + (o.text || '').slice(0, 80) + '»';
			ui.splitList.appendChild(h('li', {}, [h('label', {}, [cb, thumb, h('span', { class: 'apriv-split-label', text: label })])]));
		});
		refreshSplitBtn();
		ui.split.hidden = false;
		document.documentElement.classList.add('apriv-noscroll');
	}

	function closeSplit() {
		ui.split.hidden = true;
		ui.splitGo.disabled = false;
		document.documentElement.classList.remove('apriv-noscroll');
	}

	function doSplit() {
		var move = Array.prototype.map.call(ui.splitList.querySelectorAll('input:checked'), function (c) { return +c.value; });
		if (!move.length) { return; }
		clearTimeout(saveTimer);
		ui.splitGo.disabled = true;
		ui.splitGo.textContent = 'Separando…';
		var p = page();
		var layout = R.serialize(canvas, state.bg);
		var run = function () {
			return api('POST', (ADMIN ? '/admin/pages/' : '/pages/') + p.id + '/split', { layout: layout, move: move });
		};
		(state.saving || Promise.resolve()).then(run).then(function (res) {
			state.dirty = false;
			closeSplit();
			if (ADMIN) {
				state.me.pages[0] = res.current;
				loadPage(0);
				showNewPageLink(res.editUrl);
				toast('Página separada. La nueva está justo detrás de esta en el álbum.', false, 6000);
				return;
			}
			state.me.pages[state.idx] = res.current;
			state.me.pages.splice(state.idx + 1, 0, res['new']);
			loadPage(state.idx);
			toast('Hecho: lo marcado está ahora en la Página ' + (state.idx + 2) + '.', false, 6000);
		}).catch(function (err) {
			ui.splitGo.disabled = false;
			refreshSplitBtn();
			toast(err.message, true);
		});
	}

	function showNewPageLink(url) {
		if (!url) { return; }
		if (!ui.newLink) {
			ui.newLink = h('a', { class: 'apriv-btn apriv-btn-small apriv-newlink' }, ['Abrir la página nueva →']);
			ui.saveState.parentNode.insertBefore(ui.newLink, ui.saveState.nextSibling);
		}
		ui.newLink.href = url;
	}

	function addPage() {
		save(false).then(function () {
			return api('POST', '/pages');
		}).then(function (res) {
			state.me.pages.push(res);
			loadPage(state.me.pages.length - 1);
		}).catch(function (err) { toast(err.message, true); });
	}

	function switchTo(i) {
		if (i === state.idx) { return; }
		save(false).then(function () { loadPage(i); }).catch(function () {});
	}

	function loadPage(i) {
		state.idx = i;
		var p = page();
		state.loading = true;
		var ticket = state.loadTicket = (state.loadTicket || 0) + 1;
		state.bg = p.layout.bg || { type: 'color', color: '#f6f1e7' };
		canvas.discardActiveObject();
		renderTabs();
		renderStatus();
		renderBgPanel();
		renderSelPanel();
		setSaveState('');
		R.render(canvas, p.layout, cfg, BASE).then(function (objs) {
			if (ticket !== state.loadTicket) { return; } // ya se está cargando otra página
			state.loading = false;
			updateEmpty();
			var expected = (p.layout.items || []).length;
			if (objs.length < expected) {
				toast('Alguna foto no se ha podido cargar.', true);
			}
		}).catch(function () {
			if (ticket !== state.loadTicket) { return; }
			state.loading = false; // sin esto, ningún cambio posterior se guardaría
			updateEmpty();
			toast('La página no se ha cargado bien. Recarga antes de seguir editando.', true);
		});
	}

	/* ---------- ayuda e ideas ---------- */

	var IDEAS = [
		'Mezcla fotos antiguas y recientes: el contraste cuenta una historia.',
		'Gira un poco las fotos y solápalas, como en un álbum de verdad.',
		'Prueba el marco «Con cinta adhesiva» con una foto en blanco y negro.',
		'Escribe una anécdota que solo vosotros conozcáis.',
		'Añade la fecha o el lugar con «＋ Texto» y la letra manuscrita.',
		'Una foto grande en el centro y varias pequeñas alrededor queda genial.',
		'¿Qué le dirías si lo tuvieras delante? Escríbelo.',
		'Un chiste interno, una frase de una canción, un mote cariñoso… ¡todo vale!',
		'Cambia el color del texto para que destaque sobre el fondo.',
		'Sube tu propio fondo: una foto de un lugar especial puede ser el fondo perfecto.',
		'El filtro vintage le da a cualquier foto un aire de recuerdo.',
		'No tiene que ser perfecto: lo que cuenta es que salga de ti.'
	];
	var ideaIdx = Math.floor(Math.random() * IDEAS.length);

	function buildIdeas() {
		ui.idea = h('p', { class: 'apriv-idea-text', text: IDEAS[ideaIdx] });
		return h('section', { class: 'apriv-ideas' }, [
			h('h4', { text: '💡 Una idea' }),
			ui.idea,
			h('button', { type: 'button', class: 'apriv-btn apriv-btn-small', onclick: function () {
				ideaIdx = (ideaIdx + 1) % IDEAS.length;
				ui.idea.textContent = IDEAS[ideaIdx];
			} }, ['Otra idea'])
		]);
	}

	function updateEmpty() {
		if (!ui.empty) { return; }
		var empty = countItems() === 0;
		ui.empty.hidden = !empty || state.loading;
		if (!canvas.getActiveObject()) { renderSelPanel(); }
	}

	function step(icon, title, text) {
		return h('li', { class: 'apriv-step' }, [
			h('span', { class: 'apriv-step-icon', text: icon }),
			h('div', {}, [h('strong', { text: title }), h('p', { text: text })])
		]);
	}

	function buildHelpModal() {
		var welcome = (cfg.welcome || '').trim();
		var pages = state.me.maxPages > 1 ? ' Puedes hacer hasta ' + state.me.maxPages + ' páginas.' : '';
		ui.help = h('div', { class: 'apriv-modal apriv-help', hidden: true, onclick: function (e) { if (e.target === ui.help) { closeHelp(); } } }, [
			h('div', { class: 'apriv-modal-box apriv-help-box', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'apriv-help-title' }, [
				h('h3', { id: 'apriv-help-title', text: '¡Hola, ' + state.me.name + '! 🎨' }),
				welcome ? h('div', { class: 'apriv-help-welcome' }, welcome.split(/\n{2,}/).map(function (par) { return h('p', { text: par }); })) : null,
				h('p', { class: 'apriv-help-lead', text: 'Esta es tu página del álbum «' + cfg.title + '». Es como un álbum de recortes: tú decides qué poner y cómo.' }),
				h('ol', { class: 'apriv-steps' }, [
					step('📷', 'Añade tus fotos', 'Pulsa «＋ Foto». Antes de colocarla puedes recortarla y enderezarla.'),
					step('✋', 'Colócalas a tu gusto', 'Arrástralas por la página. Con las esquinas cambias el tamaño y con el círculo de arriba las giras. ¡Puedes superponerlas!'),
					step('🖼️', 'Dales estilo', 'Toca una foto y, en el panel, elige marco (polaroid, cinta adhesiva, sombra…) y filtro (blanco y negro, vintage…).'),
					step('✍️', 'Escribe', 'Cada foto puede llevar un comentario. Con «＋ Texto» añades dedicatorias, fechas o lo que quieras. Elige letra, color y tamaño.'),
					step('🌄', 'Cambia el fondo', 'Elige un fondo de la lista, un color liso o sube tu propia imagen.'),
					step('📨', 'Envíala', 'Todo se guarda solo. Cuando la tengas lista, pulsa «Enviar a revisión».' + pages)
				]),
				h('div', { class: 'apriv-help-creative' }, [
					h('strong', { text: '✨ ¡Sé creativo/a!' }),
					h('p', { text: 'No hay reglas: mezcla fotos de distintas épocas, gíralas, escribe anécdotas, chistes internos o lo que le dirías en persona. Lo que cuenta es que salga de ti.' })
				]),
				h('div', { class: 'apriv-row apriv-row-end' }, [
					h('button', { type: 'button', class: 'apriv-btn apriv-btn-primary', onclick: closeHelp }, ['¡Empezar!'])
				])
			])
		]);
		document.body.appendChild(ui.help);
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && !ui.help.hidden) { closeHelp(); }
		});
	}

	var HELP_KEY = 'apriv_help_' + String(cfg.token).slice(0, 12);

	function openHelp() {
		ui.help.hidden = false;
		document.documentElement.classList.add('apriv-noscroll');
		var b = ui.help.querySelector('.apriv-btn-primary');
		if (b) { b.focus({ preventScroll: true }); }
		var box = ui.help.querySelector('.apriv-help-box');
		if (box) { box.scrollTop = 0; }
	}

	function closeHelp() {
		ui.help.hidden = true;
		document.documentElement.classList.remove('apriv-noscroll');
		try { window.localStorage.setItem(HELP_KEY, '1'); } catch (e) { /* sin almacenamiento */ }
	}

	function helpSeen() {
		try { return window.localStorage.getItem(HELP_KEY) === '1'; } catch (e) { return false; }
	}

	/* ---------- arranque ---------- */

	Promise.all([ADMIN ? Promise.resolve(cfg.me) : api('GET', '/me'), R.loadFonts()]).then(function (res) {
		state.me = res[0];
		buildUI();
		refreshPaste();
		loadPage(0);
		if (!ADMIN && !helpSeen()) { openHelp(); }
	}).catch(function (err) {
		root.innerHTML = '';
		root.appendChild(h('div', { class: 'apriv-box', text: 'No se ha podido abrir el editor: ' + err.message }));
	});
})();
