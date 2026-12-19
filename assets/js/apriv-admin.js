/* Álbum privado – vistas previas y utilidades del panel. */
(function () {
	'use strict';
	var cfg = window.APRIV_ADMIN;
	var R = window.APrivRender;
	// Traducción: el panel admite español (por defecto) e inglés; PHP pasa el diccionario si hace falta.
	function T(str) {
		var d = window.APRIV_L10N || {};
		var out = d[str] || str;
		for (var i = 1; i < arguments.length; i++) { out = out.split('%' + i).join(arguments[i]); }
		return out;
	}

	document.querySelectorAll('.apriv-copy-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var input = btn.parentNode.querySelector('input');
			input.select();
			var done = function () {
				btn.textContent = T('¡Copiado!');
				setTimeout(function () { btn.textContent = T('Copiar'); }, 1500);
			};
			if (navigator.clipboard) {
				navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); });
			} else {
				document.execCommand('copy');
				done();
			}
		});
	});

	// Revisión: aprobar varias a la vez.
	var all = document.getElementById('apriv-bulk-all');
	if (all) {
		var picks = function () { return document.querySelectorAll('input[form="apriv-bulk"][name="pick[]"]'); };
		var go = document.getElementById('apriv-bulk-go');
		var count = document.getElementById('apriv-bulk-n');
		var refresh = function () {
			var n = Array.prototype.filter.call(picks(), function (c) { return c.checked; }).length;
			go.disabled = !n;
			go.value = n ? (n === 1 ? T('Aprobar la marcada') : T('Aprobar las %1 marcadas', n)) : T('Aprobar las marcadas');
			all.checked = n && n === picks().length;
			all.indeterminate = n > 0 && n < picks().length;
			count.textContent = n ? '' : T('Marca las páginas que quieras aprobar.');
			picks().forEach(function (c) { c.closest('.apriv-card').classList.toggle('is-picked', c.checked); });
		};
		all.addEventListener('change', function () { picks().forEach(function (c) { c.checked = all.checked; }); refresh(); });
		picks().forEach(function (c) { c.addEventListener('change', refresh); });
		document.getElementById('apriv-bulk').addEventListener('submit', function (e) {
			var n = Array.prototype.filter.call(picks(), function (c) { return c.checked; }).length;
			if (!window.confirm(n === 1 ? T('¿Aprobar y publicar esta página?') : T('¿Aprobar y publicar estas %1 páginas?', n))) { e.preventDefault(); }
		});
		refresh();
	}

	/* ---------- Revisar ortografía (LanguageTool) ---------- */
	function el(tag, attrs, kids) {
		var e = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'text') { e.textContent = attrs[k]; } else if (k.slice(0, 2) === 'on') { e.addEventListener(k.slice(2), attrs[k]); } else { e.setAttribute(k, attrs[k]); }
		});
		(kids || []).forEach(function (c) { if (c) { e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return e;
	}
	function spellApi(path, body) {
		return fetch(cfg.rest + path, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify(body || {})
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) { var er = new Error(j.message || T('Error') + ' ' + r.status); er.status = r.status; throw er; }
				return j;
			});
		});
	}
	// Al corregir cambia la «versión» de la página: hay que actualizarla en los formularios de aprobar.
	// Al corregir una página pendiente cambia su «versión»: se actualiza en los formularios de aprobar.
	function syncPage(pageId, out) {
		document.querySelectorAll('.apriv-spell-btn[data-page="' + pageId + '"]').forEach(function (btn) {
			var card = btn.closest('.apriv-card');
			if (out.stamp) {
				var st = card.querySelector('input[name="stamp"]');
				if (st) { st.value = out.stamp; }
				var pick = card.querySelector('input[name="pick[]"]');
				if (pick) { pick.value = pageId + ':' + out.stamp; }
			}
			var boxes = card.querySelectorAll('.apriv-prev-fig .apriv-preview');
			// Tarjeta pendiente: 1.ª vista = borrador, 2.ª = publicada. Tarjeta publicada: única vista = publicada.
			var isPending = !!card.querySelector('input[name="stamp"]');
			if (isPending) {
				if (out.draftLayout && boxes[0]) { rerender(boxes[0], out.draftLayout); }
				if (out.approvedLayout && boxes[1]) { rerender(boxes[1], out.approvedLayout); }
			} else if (out.approvedLayout && boxes[0]) {
				rerender(boxes[0], out.approvedLayout);
			}
		});
	}
	function rerender(box, layout) {
		if (!window.fabric || !R) { return; }
		box.innerHTML = '';
		var c = document.createElement('canvas');
		box.appendChild(c);
		var canvas = new fabric.StaticCanvas(c);
		R.fit(canvas, box, cfg);
		R.render(canvas, layout, cfg, cfg.fileBase);
	}
	function plural(n, one, many) { return n + ' ' + T(n === 1 ? one : many); }

	/* Muestra los avisos de una lista de textos. Cada texto: {key, text, label, link, sub, page, matches[]}. */
	function renderTargets(list, targets, grouped, onEmpty) {
		var lastGroup = null;
		targets.forEach(function (t) {
			if (grouped && t.group !== lastGroup) {
				lastGroup = t.group;
				list.appendChild(el('li', { class: 'apriv-spell-group' }, [el('strong', { text: t.label }), ' ', el('a', { href: t.link, text: T('abrir') })]));
			}
			t.matches.forEach(function (m) { list.appendChild(matchItem(list, t, m, onEmpty)); });
		});
	}
	function matchItem(list, t, m, onEmpty) {
		var li = el('li', { class: 'apriv-spell-item' });
		m.li = li;
		function draw() {
			li.innerHTML = '';
			var acts = el('div', { class: 'apriv-spell-acts' });
			m.repl.forEach(function (r) {
				acts.appendChild(el('button', {
					type: 'button', class: 'button button-small apriv-spell-fix',
					text: r === '' ? T('(borrar)') : r,
					title: T('Cambiar «%1» por «%2»', m.bad, r),
					onclick: function () { fix(r, acts); }
				}));
			});
			if (!m.repl.length) { acts.appendChild(el('span', { class: 'apriv-muted', text: T('Sin sugerencia automática.') + ' ' })); }
			acts.appendChild(el('button', { type: 'button', class: 'button-link', text: T('Ignorar'), onclick: function () { drop(m); } }));
			li.appendChild(el('p', { class: 'apriv-spell-text' }, [
				t.sub ? el('em', { class: 'apriv-muted', text: t.sub + ': ' }) : null,
				t.text.slice(0, m.offset), el('mark', { text: t.text.slice(m.offset, m.offset + m.length) }), t.text.slice(m.offset + m.length)
			]));
			li.appendChild(el('p', { class: 'apriv-spell-msg', text: m.message }));
			li.appendChild(acts);
		}
		function drop(x) {
			if (x.li && x.li.parentNode) {
				var head = x.li.previousElementSibling;
				while (head && !head.classList.contains('apriv-spell-group')) { head = head.previousElementSibling; }
				x.li.remove();
				// Grupo sin avisos: fuera su cabecera.
				if (head && (!head.nextElementSibling || head.nextElementSibling.classList.contains('apriv-spell-group'))) { head.remove(); }
			}
			t.matches = t.matches.filter(function (y) { return y !== x; });
			list.dispatchEvent(new CustomEvent('aprivcount', { detail: list.querySelectorAll('.apriv-spell-item').length }));
			if (!list.querySelector('.apriv-spell-item')) { onEmpty(); }
		}
		function fix(r, acts) {
			acts.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
			spellApi('/admin/spell/apply', { key: t.key, offset: m.offset, length: m.length, bad: m.bad, replacement: r }).then(function (out) {
				var delta = r.length - m.length;
				var end = m.offset + m.length;
				t.text = out.text;
				drop(m);
				// Los demás avisos del mismo texto se desplazan; los que se solapaban dejan de valer.
				t.matches.slice().forEach(function (o) {
					if (o.offset >= end) { o.offset += delta; o.redraw(); } else if (o.offset + o.length > m.offset) { drop(o); } else { o.redraw(); }
				});
				if (out.page) { syncPage(out.page, out); }
			}).catch(function (e) {
				acts.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
				li.appendChild(el('p', { class: 'apriv-spell-err', text: e.message }));
			});
		}
		m.redraw = draw;
		draw();
		return li;
	}

	// Una página (pendiente o publicada).
	function runPage(card, btn) {
		var pageId = btn.getAttribute('data-page');
		var box = card.querySelector('.apriv-spell');
		box.hidden = false;
		box.innerHTML = '';
		box.appendChild(el('p', { class: 'apriv-muted', text: T('Revisando los textos…') }));
		btn.disabled = true;
		spellApi('/admin/spell/' + pageId).then(function (res) {
			box.innerHTML = '';
			var close = el('button', { type: 'button', class: 'button-link apriv-spell-close', text: T('Cerrar'), onclick: function () { box.hidden = true; } });
			var total = res.targets.reduce(function (n, t) { return n + t.matches.length; }, 0);
			if (!res.checked) { box.appendChild(el('p', {}, [T('Esta página no tiene textos que revisar.') + ' ', close])); return; }
			if (!total) { box.appendChild(el('p', { class: 'apriv-spell-ok' }, [T('✅ Sin faltas en %1.', plural(res.checked, 'texto', 'textos')) + ' ', close])); return; }
			var count = el('strong', { text: plural(total, 'posible error', 'posibles errores') });
			box.appendChild(el('p', { class: 'apriv-spell-head' }, [count, '. ' + T('Pulsa una sugerencia para corregir o «Ignorar».') + ' ', close]));
			var list = el('ol', { class: 'apriv-spell-list' });
			list.addEventListener('aprivcount', function (e) { count.textContent = plural(e.detail, 'posible error', 'posibles errores'); });
			box.appendChild(list);
			renderTargets(list, res.targets, false, function () {
				box.innerHTML = '';
				box.appendChild(el('p', { class: 'apriv-spell-ok' }, [T('✅ Revisión terminada.') + ' ', close]));
			});
		}).catch(function (e) {
			box.innerHTML = '';
			box.appendChild(el('p', { class: 'apriv-spell-err', text: e.message }));
		}).then(function () { btn.disabled = false; });
	}

	// Todo el álbum, por tandas (el servicio gratuito limita el tamaño y el número de peticiones).
	function runAll(btn) {
		var box = document.querySelector('.apriv-spell-all');
		box.hidden = false;
		box.innerHTML = '';
		var status = el('p', { class: 'apriv-muted', text: T('Preparando…') });
		var bar = el('progress', { max: '100', value: '0', class: 'apriv-spell-progress' });
		var list = el('ol', { class: 'apriv-spell-list' });
		var close = el('button', { type: 'button', class: 'button-link apriv-spell-close', text: T('Cerrar'), onclick: function () { box.hidden = true; } });
		box.appendChild(el('div', { class: 'apriv-spell-head' }, [status, bar]));
		box.appendChild(list);
		btn.disabled = true;
		var found = 0, retries = 0, finished = false;
		list.addEventListener('aprivcount', function (e) {
			if (finished && e.detail) {
				status.firstChild.textContent = T('Quedan %1.', plural(e.detail, 'posible error', 'posibles errores')) + ' ' + T('Pulsa una sugerencia para corregir o «Ignorar».') + ' ';
			}
		});
		function done(total) {
			finished = true;
			bar.remove();
			status.className = found ? '' : 'apriv-spell-ok';
			status.innerHTML = '';
			status.appendChild(document.createTextNode(found
				? T('%1 en %2.', plural(found, 'posible error', 'posibles errores'), plural(total, 'texto revisado', 'textos revisados')) + ' ' + T('Pulsa una sugerencia para corregir o «Ignorar».') + ' '
				: T('✅ No he encontrado faltas en los %1 textos del álbum.', total) + ' '));
			status.appendChild(close);
			btn.disabled = false;
		}
		function step(from) {
			spellApi('/admin/spell/all', { from: from }).then(function (res) {
				retries = 0;
				res.targets.forEach(function (t) { found += t.matches.length; });
				renderTargets(list, res.targets, true, function () {
					status.className = 'apriv-spell-ok';
					status.textContent = T('✅ Revisión terminada.') + ' ';
					status.appendChild(close);
				});
				bar.value = res.total ? Math.round(100 * res.done / res.total) : 100;
				status.textContent = T('Revisando… %1 de %2 textos', res.done, res.total) + (found ? ' · ' + plural(found, 'aviso', 'avisos') : '');
				if (res.next !== null) { step(res.next); } else { done(res.total); }
			}).catch(function (e) {
				// Límite del servicio gratuito: esperar y seguir donde se quedó.
				if (e.status === 429 && retries < 4) {
					retries++;
					status.textContent = T('El corrector pide una pausa; sigo en 30 segundos…');
					setTimeout(function () { step(from); }, 30000);
					return;
				}
				status.className = 'apriv-spell-err';
				status.textContent = e.message;
				btn.disabled = false;
			});
		}
		step(0);
	}

	if (cfg && cfg.rest) {
		document.querySelectorAll('.apriv-spell-btn').forEach(function (btn) {
			btn.addEventListener('click', function () { runPage(btn.closest('.apriv-card'), btn); });
		});
		var allBtn = document.getElementById('apriv-spell-all');
		if (allBtn) { allBtn.addEventListener('click', function () { runAll(allBtn); }); }
	}

	if (!cfg || !R) {
		return;
	}
	R.loadFonts().then(function () {
		document.querySelectorAll('.apriv-preview[data-layout]').forEach(function (box) {
			var layout;
			try { layout = JSON.parse(box.getAttribute('data-layout')); } catch (e) { return; }
			var c = document.createElement('canvas');
			box.appendChild(c);
			var canvas = new fabric.StaticCanvas(c);
			R.fit(canvas, box, cfg);
			R.render(canvas, layout, cfg, cfg.fileBase);
		});
	});
})();
