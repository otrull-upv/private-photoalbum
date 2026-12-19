/* Álbum privado – exportar a PDF / JPG (en el navegador) y restaurar copias de seguridad. */
(function () {
	'use strict';
	function T(str) {
		var d = window.APRIV_L10N || {};
		var out = d[str] || str;
		for (var i = 1; i < arguments.length; i++) { out = out.split('%' + i).join(arguments[i]); }
		return out;
	}

	/* ================= PDF y JPG ================= */
	var cfgEl = document.getElementById('apriv-export-config');
	var R = window.APrivRender;
	if (cfgEl && R) {
		var cfg = JSON.parse(cfgEl.textContent);
		var W = cfg.W, H = cfg.H;
		var box = document.querySelector('.apriv-export');
		var prog = box.querySelector('.apriv-exp-progress');
		var bar = prog.querySelector('progress');
		var txt = prog.querySelector('span');
		var buttons = box.querySelectorAll('.apriv-exp-pdf, .apriv-exp-jpg');

		var SPOTS = [
			[3, 5, 25, -7], [73, 3, 24, 6], [5, 57, 21, 5], [76, 52, 21, -5], [33, -5, 17, 3], [53, 76, 19, -4], [-3, 29, 15, 9]
		];

		function text(t, x, y, size, opts) {
			return Object.assign({ type: 'text', text: t, left: x, top: y, size: size, width: W * 0.7, font: 'playfair', color: '#2b2a28', angle: 0, scaleX: 1, scaleY: 1 }, opts || {});
		}

		/** Portada principal o de sección como página: { layout, extras(canvas) }. */
		function coverPage(title, dedication, style, image, photos) {
			var items = [];
			var bg = { type: 'color', color: '#f6f1e7' };
			var light = false;
			if (style === 'image' && image) {
				bg = { type: 'own', fileId: image, color: '#222222' };
				light = true;
			}
			if (style === 'collage') {
				(photos || []).slice(0, SPOTS.length).forEach(function (id, i) {
					var s = SPOTS[i];
					var wpx = s[2] / 100 * W;
					items.push({ type: 'photo', fileId: id, frame: 'polaroid', filter: 'none', caption: '', font: 'caveat', color: '#333333', size: 26,
						left: (s[0] + s[2] / 2) / 100 * W, top: s[1] / 100 * H + wpx * 0.6, angle: s[3], scaleX: wpx / 460, scaleY: wpx / 460 });
				});
			}
			var cy = light ? H * 0.68 : H * 0.44;
			var col = light ? '#ffffff' : '#2b2a28';
			var texts = [text(title, W / 2, cy, 78, { color: col, shadow: light })];
			texts.push(text('❦', W / 2, cy + 70, 40, { color: light ? '#f3dfb5' : '#b08d57', shadow: light }));
			if (dedication) {
				texts.push(text(dedication, W / 2, cy + 135, 44, { font: 'caveat', color: light ? '#ffffff' : '#5a4a36', shadow: light }));
			}
			return {
				layout: { bg: bg, items: items.concat(texts) },
				extras: function (canvas, objs) {
					if (light) { // degradado oscuro abajo para que se lea el texto
						var r = new fabric.Rect({ left: 0, top: H * 0.35, width: W, height: H * 0.65, selectable: false });
						r.set('fill', new fabric.Gradient({ type: 'linear', coords: { x1: 0, y1: 0, x2: 0, y2: H * 0.65 },
							colorStops: [{ offset: 0, color: 'rgba(0,0,0,0)' }, { offset: 1, color: 'rgba(0,0,0,0.6)' }] }));
						canvas.insertAt(r, objs.length - texts.length, false);
					} else if (style === 'collage') { // tarjeta de papel detrás del título
						var card = new fabric.Rect({ left: W / 2, top: cy + 60, originX: 'center', originY: 'center', width: W * 0.46, height: dedication ? 330 : 250,
							fill: '#fffdf8', stroke: 'rgba(160,130,80,0.35)', strokeWidth: 2,
							shadow: new fabric.Shadow({ color: 'rgba(60,40,10,0.25)', blur: 30, offsetY: 6 }) });
						canvas.insertAt(card, objs.length - texts.length, false);
					} else { // papel: doble marco
						canvas.add(new fabric.Rect({ left: 30, top: 30, width: W - 60, height: H - 60, fill: '', stroke: 'rgba(176,141,87,0.6)', strokeWidth: 3 }));
						canvas.add(new fabric.Rect({ left: 42, top: 42, width: W - 84, height: H - 84, fill: '', stroke: 'rgba(176,141,87,0.4)', strokeWidth: 1.5 }));
					}
				}
			};
		}

		function sequence(withCovers) {
			var seq = [];
			var secs = {};
			(cfg.sections || []).forEach(function (s) { secs[s.id] = s; });
			if (withCovers) {
				var cv = cfg.cover || {};
				var st = cv.style === 'collage' && !(cv.photos && cv.photos.length) ? 'plain' : cv.style;
				seq.push(coverPage(cfg.title, cv.text, st, cv.image, cv.photos));
			}
			var last = null;
			(cfg.pages || []).forEach(function (p) {
				var sid = secs[p.section] ? p.section : 0;
				if (withCovers && sid && sid !== last) {
					var s = secs[sid];
					seq.push(s.style === 'design' && s.layout ? { layout: s.layout } : coverPage(s.title, s.text, s.style === 'image' ? 'image' : 'plain', s.image));
				}
				last = sid;
				seq.push({ layout: p.layout });
			});
			return seq;
		}

		function renderPage(page, q) {
			var el = document.createElement('canvas');
			var canvas = new fabric.StaticCanvas(el, { width: W * q, height: H * q, enableRetinaScaling: false, renderOnAddRemove: false });
			canvas.setZoom(q);
			return R.render(canvas, page.layout, cfg, cfg.fileBase).then(function (objs) {
				if (page.extras) { page.extras(canvas, canvas.getObjects()); }
				canvas.renderAll();
				var url = el.toDataURL('image/jpeg', 0.9);
				canvas.backgroundImage = null;
				canvas.dispose();
				return url;
			});
		}

		function busy(on) {
			buttons.forEach(function (b) { b.disabled = on; });
			prog.hidden = !on && bar.value < 100;
		}

		function run(kind) {
			var q = parseFloat(box.querySelector('.apriv-exp-quality').value) || 2;
			var size = box.querySelector('.apriv-exp-size').value;
			var seq = sequence(box.querySelector('.apriv-exp-covers').checked);
			if (!seq.length) { window.alert(T('No hay páginas publicadas.')); return; }
			busy(true);
			prog.hidden = false;
			bar.value = 0;
			var doc = null;
			var zip = null;
			if (kind === 'pdf') {
				var J = window.jspdf.jsPDF;
				doc = size === 'a4' ? new J({ orientation: 'landscape', unit: 'mm', format: 'a4' })
					: size === 'screen' ? new J({ orientation: 'landscape', unit: 'px', format: [1800, 1200], hotfixes: ['px_scaling'] })
						: new J({ orientation: 'landscape', unit: 'mm', format: [300, 200] });
			} else {
				zip = new JSZip();
			}
			var i = 0;
			var base = (cfg.title || 'album').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'album';
			function step() {
				if (i >= seq.length) { return finish(); }
				txt.textContent = T('Preparando página %1 de %2…', i + 1, seq.length);
				return renderPage(seq[i], q).then(function (url) {
					if (doc) {
						if (i > 0) { doc.addPage(); }
						var pw = doc.internal.pageSize.getWidth();
						var ph = doc.internal.pageSize.getHeight();
						var w = pw, h = pw * H / W;
						if (size === 'a4') { w = pw - 20; h = w * H / W; }
						doc.addImage(url, 'JPEG', (pw - w) / 2, (ph - h) / 2, w, h, undefined, 'FAST');
					} else {
						zip.file('pagina-' + String(i + 1).padStart(2, '0') + '.jpg', url.split(',')[1], { base64: true });
					}
					i++;
					bar.value = Math.round(i / seq.length * 95);
					return new Promise(function (r) { setTimeout(r, 0); }).then(step);
				});
			}
			function finish() {
				txt.textContent = T('Generando el archivo…');
				if (doc) {
					doc.save(base + '.pdf');
					return Promise.resolve();
				}
				return zip.generateAsync({ type: 'blob' }).then(function (blob) {
					var a = document.createElement('a');
					a.href = URL.createObjectURL(blob);
					a.download = base + '-paginas.zip';
					document.body.appendChild(a);
					a.click();
					setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 2000);
				});
			}
			step().then(function () {
				bar.value = 100;
				txt.textContent = T('¡Listo! %1 páginas.', seq.length);
				busy(false);
			}).catch(function (e) {
				txt.textContent = T('Error') + ': ' + e.message;
				busy(false);
			});
		}

		R.loadFonts();
		box.querySelector('.apriv-exp-pdf').addEventListener('click', function () { run('pdf'); });
		box.querySelector('.apriv-exp-jpg').addEventListener('click', function () { run('jpg'); });
		window.APrivExport = { sequence: sequence, renderPage: renderPage }; // para pruebas
	}

	/* ================= Restaurar ================= */
	var rb = document.querySelector('.apriv-restore');
	if (rb) {
		var go = rb.querySelector('.apriv-restore-go');
		var st = rb.querySelector('.apriv-restore-status');
		go.addEventListener('click', function () {
			var file = rb.querySelector('.apriv-restore-file').files[0];
			if (!file) { st.textContent = T('Elige primero el archivo .zip de la copia.'); return; }
			if (!window.confirm(T('Se va a SUSTITUIR todo el álbum actual por el de la copia «%1». ¿Continuar?', file.name))) { return; }
			var CH = 2 * 1024 * 1024;
			var total = Math.ceil(file.size / CH) || 1;
			var id = Math.random().toString(36).slice(2) + Date.now().toString(36);
			var i = 0;
			go.disabled = true;
			function send() {
				var fd = new FormData();
				fd.append('upload', id);
				fd.append('index', i);
				fd.append('chunk', file.slice(i * CH, (i + 1) * CH), 'chunk.bin');
				if (i === total - 1) { fd.append('finish', '1'); }
				st.textContent = i === total - 1 ? T('Restaurando…') : T('Subiendo %1 %…', Math.round(i / total * 100));
				return fetch(rb.getAttribute('data-rest'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-WP-Nonce': rb.getAttribute('data-nonce') } })
					.then(function (r) { return r.json().then(function (d) { if (!r.ok) { throw new Error(d.message || (T('Error') + ' ' + r.status)); } return d; }); })
					.then(function (d) {
						i++;
						if (i < total) { return send(); }
						var c = d.counts || {};
						st.textContent = T('✓ Restaurado: %1 páginas, %2 colaboradores, %3 imágenes. Recargando…', c.pages || 0, c.collaborators || 0, c.files || 0);
						setTimeout(function () { window.location.href = window.location.pathname + '?page=apriv-export&apriv_msg=restored'; }, 1500);
					});
			}
			send().catch(function (e) { st.textContent = '✗ ' + e.message; go.disabled = false; });
		});
	}
})();
