/* Álbum privado – pantalla «Organizar»: mover secciones y páginas. */
(function () {
	'use strict';
	function T(str) {
		var d = window.APRIV_L10N || {};
		var out = d[str] || str;
		for (var i = 1; i < arguments.length; i++) { out = out.split('%' + i).join(arguments[i]); }
		return out;
	}
	var form = document.getElementById('apriv-org-form');
	if (!form) { return; }
	var secWrap = document.getElementById('apriv-org-sections');
	var dirty = false;

	function lists() { return Array.prototype.slice.call(document.querySelectorAll('.apriv-org-list')); }
	function listOf(sid) { return document.querySelector('.apriv-org-list[data-section="' + sid + '"]'); }
	function placeholder(list) { return list.querySelector('.apriv-org-empty'); }
	function touch() { dirty = true; }

	function syncSelect(li) {
		var sel = li.querySelector('.apriv-pg-sec');
		if (sel) { sel.value = li.parentNode.getAttribute('data-section'); }
	}

	function refreshEmpty() {
		lists().forEach(function (l) {
			l.classList.toggle('is-empty', !l.querySelector('.apriv-org-page'));
		});
	}

	/* ---- estilo de portada: mostrar solo lo que aplica ---- */
	function refreshStyles(sec) {
		var r = sec.querySelector('input[type=radio]:checked');
		var st = r ? r.value : 'text';
		sec.querySelectorAll('.apriv-org-when').forEach(function (w) {
			w.hidden = !w.classList.contains('apriv-org-when-' + st);
		});
		var ta = sec.querySelector('.apriv-org-cover textarea');
		if (ta) { ta.hidden = st === 'design'; }
		var prev = sec.querySelector('.apriv-org-cover-prev');
		if (prev) { prev.hidden = st !== 'design'; }
	}
	document.querySelectorAll('.apriv-org-section[data-id]:not([data-id="0"])').forEach(function (sec) {
		refreshStyles(sec);
		sec.querySelectorAll('input[type=radio]').forEach(function (r) {
			r.addEventListener('change', function () { refreshStyles(sec); touch(); });
		});
	});

	/* ---- botones de páginas y secciones ---- */
	form.addEventListener('click', function (e) {
		var b = e.target.closest('button');
		if (!b) { return; }
		var li = b.closest('.apriv-org-page');
		var sec = b.closest('.apriv-org-section');
		if (b.classList.contains('apriv-pg-up') && li) {
			var prev = li.previousElementSibling;
			if (prev && prev.classList.contains('apriv-org-page')) { li.parentNode.insertBefore(li, prev); touch(); }
		} else if (b.classList.contains('apriv-pg-down') && li) {
			var next = li.nextElementSibling;
			if (next && next.classList.contains('apriv-org-page')) { li.parentNode.insertBefore(next, li); touch(); }
		} else if (b.classList.contains('apriv-sec-up') && sec) {
			var ps = sec.previousElementSibling;
			if (ps) { secWrap.insertBefore(sec, ps); touch(); }
		} else if (b.classList.contains('apriv-sec-down') && sec) {
			var ns = sec.nextElementSibling;
			if (ns) { secWrap.insertBefore(ns, sec); touch(); }
		}
	});

	form.addEventListener('change', function (e) {
		if (e.target.classList.contains('apriv-pg-sec')) {
			var li = e.target.closest('.apriv-org-page');
			var dest = listOf(e.target.value);
			if (li && dest) {
				dest.insertBefore(li, placeholder(dest));
				refreshEmpty();
				li.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			}
		}
		touch();
	});
	form.addEventListener('input', touch);

	/* ---- arrastrar páginas ---- */
	var dragged = null;
	document.addEventListener('dragstart', function (e) {
		var li = e.target.closest && e.target.closest('.apriv-org-page');
		if (!li) { return; }
		dragged = li;
		li.classList.add('is-dragging');
		e.dataTransfer.effectAllowed = 'move';
		try { e.dataTransfer.setData('text/plain', li.getAttribute('data-id')); } catch (err) { /* IE */ }
	});
	document.addEventListener('dragend', function () {
		if (dragged) { dragged.classList.remove('is-dragging'); syncSelect(dragged); }
		dragged = null;
		lists().forEach(function (l) { l.classList.remove('is-over'); });
		refreshEmpty();
	});
	lists().forEach(function (list) {
		list.addEventListener('dragover', function (e) {
			if (!dragged) { return; }
			e.preventDefault();
			list.classList.add('is-over');
			var target = e.target.closest('.apriv-org-page');
			if (target && target !== dragged) {
				var r = target.getBoundingClientRect();
				var after = (e.clientX - r.left) > r.width / 2;
				list.insertBefore(dragged, after ? target.nextSibling : target);
			} else if (!target) {
				list.insertBefore(dragged, placeholder(list));
			}
			touch();
		});
		list.addEventListener('dragleave', function (e) {
			if (!list.contains(e.relatedTarget)) { list.classList.remove('is-over'); }
		});
		list.addEventListener('drop', function (e) { e.preventDefault(); });
	});

	/* ---- arrastrar secciones por el asa ---- */
	var dragSec = null;
	secWrap.querySelectorAll('.apriv-org-grip').forEach(function (g) {
		var sec = g.closest('.apriv-org-section');
		g.addEventListener('mousedown', function () { sec.setAttribute('draggable', 'true'); });
		sec.addEventListener('dragstart', function (e) {
			if (e.target !== sec) { return; }
			dragSec = sec;
			sec.classList.add('is-dragging');
			e.dataTransfer.effectAllowed = 'move';
			try { e.dataTransfer.setData('text/plain', 's'); } catch (err) { /* IE */ }
		});
		sec.addEventListener('dragend', function () {
			sec.removeAttribute('draggable');
			sec.classList.remove('is-dragging');
			dragSec = null;
		});
	});
	secWrap.addEventListener('dragover', function (e) {
		if (!dragSec) { return; }
		e.preventDefault();
		var target = e.target.closest('.apriv-org-section');
		if (target && target !== dragSec && target.parentNode === secWrap) {
			var r = target.getBoundingClientRect();
			secWrap.insertBefore(dragSec, (e.clientY - r.top) > r.height / 2 ? target.nextSibling : target);
			touch();
		}
	});

	/* ---- al enviar: orden visible → JSON ---- */
	form.addEventListener('submit', function () {
		var order = { sections: [], pages: [] };
		secWrap.querySelectorAll(':scope > .apriv-org-section').forEach(function (s) {
			order.sections.push(+s.getAttribute('data-id'));
		});
		lists().forEach(function (l) {
			var sid = +l.getAttribute('data-section');
			l.querySelectorAll('.apriv-org-page').forEach(function (li) {
				order.pages.push({ id: +li.getAttribute('data-id'), s: sid });
			});
		});
		document.getElementById('apriv-org-order').value = JSON.stringify(order);
		dirty = false;
	});
	window.addEventListener('beforeunload', function (e) {
		if (dirty) { e.preventDefault(); e.returnValue = ''; }
	});

	refreshEmpty();
})();

/* Importar paquetes ZIP, uno detrás de otro (así no choca con el límite de subida total). */
(function () {
	'use strict';
	function T(str) {
		var d = window.APRIV_L10N || {};
		var out = d[str] || str;
		for (var i = 1; i < arguments.length; i++) { out = out.split('%' + i).join(arguments[i]); }
		return out;
	}
	var box = document.querySelector('.apriv-imp');
	if (!box) { return; }
	var input = box.querySelector('.apriv-imp-files');
	var go = box.querySelector('.apriv-imp-go');
	var log = box.querySelector('.apriv-imp-log');

	function line(text, cls) {
		var li = document.createElement('li');
		li.textContent = text;
		if (cls) { li.className = cls; }
		log.appendChild(li);
		return li;
	}

	go.addEventListener('click', function () {
		var files = Array.prototype.slice.call(input.files || []).sort(function (a, b) { return a.name.localeCompare(b.name); });
		if (!files.length) { line(T('Elige al menos un paquete .zip.'), 'is-error'); return; }
		go.disabled = true;
		log.innerHTML = '';
		var ok = 0;
		var i = 0;
		function next() {
			if (i >= files.length) {
				go.disabled = false;
				line(T('Hecho: %1 de %2 páginas importadas.', ok, files.length) + (ok ? ' ' + T('Recargando…') : ''), ok === files.length ? 'is-ok' : 'is-error');
				if (ok) { setTimeout(function () { window.location.reload(); }, 1500); }
				return;
			}
			var f = files[i++];
			var li = line(f.name + ' … ' + T('subiendo'));
			var fd = new FormData();
			fd.append('file', f);
			fd.append('author', box.querySelector('.apriv-imp-author').value);
			fd.append('section', box.querySelector('.apriv-imp-section').value);
			fetch(box.getAttribute('data-rest'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-WP-Nonce': box.getAttribute('data-nonce') } })
				.then(function (r) { return r.json().then(function (d) { if (!r.ok) { throw new Error(d.message || (T('Error') + ' ' + r.status)); } return d; }); })
				.then(function (d) {
					ok++;
					li.textContent = f.name + ' ✓ ' + (d.title || '') + ' (' + T('%1 imágenes', d.photos) + (d.replaced ? ', ' + T('sustituida') : '') + ')';
					li.className = 'is-ok';
				})
				.catch(function (e) {
					li.textContent = f.name + ' ✗ ' + e.message;
					li.className = 'is-error';
				})
				.then(next);
		}
		next();
	});
})();
