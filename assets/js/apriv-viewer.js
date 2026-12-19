/* Álbum privado – visor del álbum, página a página. */
(function () {
	'use strict';

	var root = document.getElementById('apriv-viewer');
	var cfgEl = document.getElementById('apriv-viewer-config');
	if (!root || !cfgEl || !window.APrivRender) {
		return;
	}
	var R = window.APrivRender;
	var cfg = JSON.parse(cfgEl.textContent);
	if (cfg.fileMap) { R.fileMap = cfg.fileMap; } // álbum sin conexión
	var pages = cfg.pages || [];
	var sections = {};
	(cfg.sections || []).forEach(function (s) { sections[s.id] = s; });

	// Secuencia del álbum: portada intermedia al empezar cada sección y luego sus páginas.
	// Las páginas sin sección van al final, sin portada.
	var items = [];
	var lastSec = null;
	pages.forEach(function (p, n) {
		var sid = sections[p.section] ? p.section : 0;
		if (sid !== lastSec && sid) {
			items.push({ type: 'section', sec: sections[sid] });
		}
		lastSec = sid;
		items.push({ type: 'page', page: p, n: n + 1, sec: sections[sid] || null });
	});

	var idx = -1; // -1 = portada
	var seq = 0;

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (text != null) { e.textContent = text; }
		return e;
	}

	/* ---------- iconos ---------- */
	var ICON = {
		prev: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		next: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z" fill="currentColor"/></svg>',
		pause: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h3.6v14H7zM13.4 5H17v14h-3.6z" fill="currentColor"/></svg>',
		music: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 17.5V6.2l10-2.2v11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="6.5" cy="17.5" r="2.6" fill="currentColor"/><circle cx="16.5" cy="15" r="2.6" fill="currentColor"/></svg>',
		mute: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 17.5V6.2l10-2.2v11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" opacity=".45"/><circle cx="6.5" cy="17.5" r="2.6" fill="currentColor" opacity=".45"/><circle cx="16.5" cy="15" r="2.6" fill="currentColor" opacity=".45"/><path d="M4 4l16 16" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>',
		full: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		exitfull: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
	};

	function btn(cls, icon, label, text) {
		var b = el('button', 'apriv-v-tb ' + cls);
		b.type = 'button';
		b.innerHTML = ICON[icon] + (text ? '<span>' + text + '</span>' : '');
		b.setAttribute('aria-label', label);
		b.title = label;
		return b;
	}

	function setIcon(b, icon, label, text) {
		b.innerHTML = ICON[icon] + (text ? '<span>' + text + '</span>' : '');
		b.setAttribute('aria-label', label);
		b.title = label;
	}

	/* ---------- estructura ---------- */
	var stage = el('div', 'apriv-v-stage');
	var canvasEl = el('canvas');
	var cover = el('div', 'apriv-v-cover');
	var secCover = el('div', 'apriv-v-cover apriv-v-seccover');
	secCover.hidden = true;
	var arrowPrev = el('button', 'apriv-v-arrow is-prev');
	var arrowNext = el('button', 'apriv-v-arrow is-next');
	arrowPrev.type = arrowNext.type = 'button';
	arrowPrev.innerHTML = ICON.prev;
	arrowNext.innerHTML = ICON.next;
	arrowPrev.setAttribute('aria-label', 'Página anterior');
	arrowNext.setAttribute('aria-label', 'Página siguiente');
	var timer = el('div', 'apriv-v-timer');
	var timerFill = el('i');
	timer.appendChild(timerFill);

	var bar = el('div', 'apriv-v-bar');
	var left = el('div', 'apriv-v-bar-side');
	var mid = el('div', 'apriv-v-bar-mid');
	var right = el('div', 'apriv-v-bar-side is-right');
	var playBtn = btn('is-play', 'play', 'Pasar las páginas automáticamente', 'Reproducir');
	var musicBtn = btn('is-music', 'music', 'Música');
	var prevBtn = btn('is-step', 'prev', 'Página anterior');
	var nextBtn = btn('is-step', 'next', 'Página siguiente');
	var label = el('span', 'apriv-v-label');
	var pos = el('div', 'apriv-v-pos');
	var posFill = el('i');
	pos.appendChild(posFill);
	var full = btn('is-full', 'full', 'Pantalla completa');
	var jump = el('select', 'apriv-v-jump');
	jump.setAttribute('aria-label', 'Ir a una sección');
	var labelWrap = el('div', 'apriv-v-labelwrap');
	labelWrap.appendChild(label);
	labelWrap.appendChild(pos);

	/* ---------- portada ---------- */

	var cv = cfg.cover || { style: 'collage', text: '', image: 0, photos: [] };
	var style = cv.style;
	if (style === 'collage' && !(cv.photos && cv.photos.length)) { style = 'plain'; }
	cover.className = 'apriv-v-cover apriv-cv-' + style;

	// Posiciones del collage: izquierda %, arriba %, ancho %, giro, proporción.
	var SPOTS = [
		[3, 5, 25, -7, 4 / 3], [73, 3, 24, 6, 4 / 3], [5, 57, 21, 5, 3 / 4],
		[76, 52, 21, -5, 3 / 4], [33, -5, 17, 3, 4 / 3], [53, 76, 19, -4, 4 / 3], [-3, 29, 15, 9, 3 / 4]
	];

	function photo(id, spot, i) {
		var f = el('figure', 'apriv-cv-photo');
		f.style.left = spot[0] + '%';
		f.style.top = spot[1] + '%';
		f.style.width = spot[2] + '%';
		f.style.setProperty('--rot', spot[3] + 'deg');
		f.style.animationDelay = (0.06 * i) + 's';
		var box = el('div', 'apriv-cv-img');
		box.style.aspectRatio = String(spot[4]);
		var img = el('img');
		img.alt = '';
		img.decoding = 'async';
		img.onerror = function () { f.remove(); };
		img.onload = function () {
			var show = function () { f.classList.add('is-in'); };
			(img.decode ? img.decode() : Promise.resolve()).then(show, show);
		};
		img.src = R.fileUrl(cfg.fileBase, id);
		box.appendChild(img);
		f.appendChild(box);
		if (i % 3 === 0) { f.appendChild(el('span', 'apriv-cv-tape')); }
		return f;
	}

	if (style === 'collage') {
		cv.photos.slice(0, SPOTS.length).forEach(function (id, i) { cover.appendChild(photo(id, SPOTS[i], i)); });
	} else if (style === 'image' && cv.image) {
		var bgImg = el('img', 'apriv-cv-bgimg');
		bgImg.alt = '';
		bgImg.src = R.fileUrl(cfg.fileBase, cv.image);
		cover.appendChild(bgImg);
		cover.appendChild(el('div', 'apriv-cv-shade'));
	}

	var card = el('div', 'apriv-cv-card');
	card.appendChild(el('div', 'apriv-v-title', cfg.title));
	card.appendChild(el('div', 'apriv-cv-orn', '❦'));
	if (cv.text) {
		var ded = el('div', 'apriv-cv-text');
		cv.text.split(/\n+/).forEach(function (line, i) {
			if (i) { ded.appendChild(document.createElement('br')); }
			ded.appendChild(document.createTextNode(line));
		});
		card.appendChild(ded);
	}
	if (pages.length) {
		var open = el('button', 'apriv-btn apriv-btn-primary apriv-cv-open', 'Abrir el álbum');
		open.type = 'button';
		open.addEventListener('click', function () { go(0); });
		card.appendChild(open);
	} else {
		card.appendChild(el('div', 'apriv-v-sub', 'Todavía no hay páginas publicadas.'));
	}
	cover.appendChild(card);

	stage.appendChild(canvasEl);
	stage.appendChild(cover);
	stage.appendChild(secCover);
	stage.appendChild(arrowPrev);
	stage.appendChild(arrowNext);
	stage.appendChild(timer);

	var tracks = (cfg.music || []).filter(function (t) { return t && t.id; });
	left.appendChild(playBtn);
	if (tracks.length) { left.appendChild(musicBtn); }
	mid.appendChild(prevBtn);
	mid.appendChild(labelWrap);
	mid.appendChild(nextBtn);

	// Desplegable para saltar entre secciones (solo si hay alguna).
	var jumps = [[-1, 'Portada']];
	items.forEach(function (it, i) {
		if (it.type === 'section') { jumps.push([i, it.sec.title || 'Sección']); }
	});
	var firstLoose = -1;
	items.forEach(function (it, i) { if (firstLoose < 0 && it.type === 'page' && !it.sec) { firstLoose = i; } });
	if (firstLoose >= 0 && jumps.length > 1) { jumps.push([firstLoose, 'Otras páginas']); }
	if (jumps.length > 1) {
		jumps.forEach(function (j) {
			var o = el('option', null, j[1]);
			o.value = j[0];
			jump.appendChild(o);
		});
		jump.addEventListener('change', function () { userGesture(); go(+jump.value); jump.blur(); });
		right.appendChild(jump);
	}
	right.appendChild(full);
	bar.appendChild(left);
	bar.appendChild(mid);
	bar.appendChild(right);
	root.appendChild(stage);
	root.appendChild(bar);
	if (cfg.editorUrl) {
		var edit = el('a', 'apriv-v-edit', 'Editar mi página');
		edit.href = cfg.editorUrl;
		root.appendChild(edit);
	}

	function fillSecCover(sec) {
		secCover.innerHTML = '';
		var img = sec.style === 'image' && sec.image;
		secCover.className = 'apriv-v-cover apriv-v-seccover ' + (img ? 'apriv-cv-image' : 'apriv-cv-plain');
		if (img) {
			var bi = el('img', 'apriv-cv-bgimg');
			bi.alt = '';
			bi.src = R.fileUrl(cfg.fileBase, sec.image);
			secCover.appendChild(bi);
			secCover.appendChild(el('div', 'apriv-cv-shade'));
		}
		var c = el('div', 'apriv-cv-card');
		c.appendChild(el('div', 'apriv-v-title', sec.title));
		c.appendChild(el('div', 'apriv-cv-orn', '❦'));
		if (sec.text) {
			var t = el('div', 'apriv-cv-text');
			sec.text.split(/\n+/).forEach(function (line, i) {
				if (i) { t.appendChild(document.createElement('br')); }
				t.appendChild(document.createTextNode(line));
			});
			c.appendChild(t);
		}
		secCover.appendChild(c);
	}

	var canvas = new fabric.StaticCanvas(canvasEl, { renderOnAddRemove: false });

	function isFull() {
		return document.fullscreenElement === root || document.webkitFullscreenElement === root;
	}

	function fit() {
		var maxH = isFull() ? window.innerHeight - bar.offsetHeight - 30 : Math.max(320, window.innerHeight - 150);
		R.fit(canvas, root, cfg, maxH);
		stage.style.height = canvas.getHeight() + 'px';
		stage.style.setProperty('--u', (canvas.getWidth() / 100) + 'px'); // 1 % del ancho, para escalar la portada
	}

	function updateNav() {
		var atStart = idx <= -1;
		var atEnd = idx >= items.length - 1;
		prevBtn.disabled = atStart;
		nextBtn.disabled = atEnd;
		arrowPrev.hidden = atStart;
		arrowNext.hidden = atEnd || idx < 0; // en la portada manda el botón «Abrir el álbum»
		posFill.style.width = items.length ? ((idx + 1) / items.length * 100) + '%' : '0';
		label.textContent = '';
		if (idx < 0) {
			label.textContent = pages.length ? 'Portada' : '';
		} else if (items[idx].type === 'section') {
			label.appendChild(el('strong', 'apriv-v-secname', items[idx].sec.title));
		} else {
			var it = items[idx];
			if (it.sec) {
				label.appendChild(el('span', 'apriv-v-secname', it.sec.title));
				label.appendChild(document.createTextNode(' · '));
			}
			label.appendChild(document.createTextNode('Página ' + it.n + ' de ' + pages.length));
			if (it.page.author) {
				label.appendChild(document.createTextNode(' · '));
				label.appendChild(el('strong', 'apriv-v-author', '✍️ ' + it.page.author));
			}
		}
		if (jump.options.length) {
			var cur = -1;
			for (var k = 0; k < jump.options.length; k++) {
				if (+jump.options[k].value <= idx) { cur = jump.options[k].value; }
			}
			jump.value = String(cur);
		}
	}

	function blank() {
		canvas.clear();
		canvas.backgroundColor = '#f6f1e7';
		canvas.requestRenderAll();
	}

	/* ---------- transición entre páginas ---------- */
	var dir = 1;
	function turn(swap) {
		stage.style.setProperty('--dir', dir);
		stage.classList.add('is-out');
		setTimeout(function () {
			swap();
			stage.classList.remove('is-out');
			stage.classList.add('is-in');
			setTimeout(function () { stage.classList.remove('is-in'); }, 320);
		}, 170);
	}

	function go(i) {
		if (i < -1 || i > items.length - 1) { return; }
		dir = i >= idx ? 1 : -1;
		idx = i;
		updateNav();
		stopTimer();
		var it = items[idx];
		var htmlSec = it && it.type === 'section' && it.sec.style !== 'design';
		var my = ++seq;
		if (idx < 0 || htmlSec) {
			stage.classList.remove('is-loading');
			turn(function () {
				cover.hidden = idx >= 0;
				secCover.hidden = !htmlSec;
				if (htmlSec) { fillSecCover(it.sec); }
				blank();
			});
			schedule();
			return;
		}
		var layout = it.type === 'section' ? it.sec.layout : it.page.layout;
		stage.classList.add('is-loading');
		var tmp = new fabric.StaticCanvas(null, { width: cfg.W, height: cfg.H });
		// Se construye fuera de pantalla y se cambia de golpe para evitar parpadeos.
		R.render(tmp, layout, cfg, cfg.fileBase).then(function (objs) {
			if (my !== seq) { return; }
			stage.classList.remove('is-loading');
			turn(function () {
				cover.hidden = true;
				secCover.hidden = true;
				canvas.clear();
				canvas.backgroundColor = tmp.backgroundColor;
				canvas.backgroundImage = tmp.backgroundImage;
				objs.forEach(function (o) { tmp.remove(o); canvas.add(o); });
				canvas.requestRenderAll();
				tmp.backgroundImage = null; // ya pertenece al lienzo visible
				tmp.dispose();
			});
			schedule();
			preload(idx + 1);
		});
	}

	// Precarga las fotos de la página siguiente para que el pase automático sea fluido.
	var preloaded = {};
	function preload(i) {
		var it = items[i];
		var layout = it && (it.type === 'page' ? it.page.layout : it.sec.layout);
		if (!layout || preloaded[i]) { return; }
		preloaded[i] = true;
		var ids = [];
		if (layout.bg && layout.bg.fileId) { ids.push(layout.bg.fileId); }
		(layout.items || []).forEach(function (x) { if (x.fileId) { ids.push(x.fileId); } });
		ids.forEach(function (id) { var im = new Image(); im.src = R.fileUrl(cfg.fileBase, id); });
	}

	/* ---------- pase automático ---------- */
	var playing = false;
	var tid = null;
	var INTERVAL = Math.max(3, Math.min(60, +cfg.slideSeconds || 8)) * 1000;

	function stopTimer() {
		clearTimeout(tid);
		timerFill.style.transition = 'none';
		timerFill.style.width = '0';
	}

	function schedule() {
		stopTimer();
		if (!playing) { return; }
		if (idx >= items.length - 1) { // final del álbum
			tid = setTimeout(function () { setPlaying(false); }, INTERVAL);
			return;
		}
		void timerFill.offsetWidth; // reinicia la animación
		timerFill.style.transition = 'width ' + INTERVAL + 'ms linear';
		timerFill.style.width = '100%';
		tid = setTimeout(function () { go(idx + 1); }, INTERVAL);
	}

	function setPlaying(on) {
		playing = on;
		root.classList.toggle('is-playing', on);
		setIcon(playBtn, on ? 'pause' : 'play', on ? 'Pausar el pase automático' : 'Pasar las páginas automáticamente', on ? 'Pausa' : 'Reproducir');
		if (on) {
			startMusic();
			if (idx < 0) { go(0); } else { schedule(); }
		} else {
			stopTimer();
		}
	}

	/* ---------- música ---------- */
	var audio = null;
	var ti = 0;
	var MKEY = 'apriv_music_off';
	var musicOn = !!cfg.musicAutoplay;
	try { if (window.localStorage.getItem(MKEY) === '1') { musicOn = false; } } catch (e) { /* sin almacenamiento */ }

	function trackUrl(t) { return R.fileUrl(cfg.fileBase, t.id); }

	function updateMusicBtn() {
		var on = audio && !audio.paused;
		setIcon(musicBtn, on ? 'music' : 'mute', on ? 'Silenciar la música' + (tracks[ti] ? ' («' + tracks[ti].title + '»)' : '') : 'Poner música');
		musicBtn.classList.toggle('is-on', !!on);
	}

	function fadeTo(v, ms, done) {
		var a = audio, start = a.volume, t0 = performance.now();
		(function stepVol(now) {
			var k = Math.min(1, (now - t0) / ms);
			a.volume = Math.max(0, Math.min(1, start + (v - start) * k));
			if (k < 1) { requestAnimationFrame(stepVol); } else if (done) { done(); }
		})(t0);
	}

	function startMusic() {
		if (!tracks.length || !musicOn) { return; }
		if (!audio) {
			audio = new Audio();
			audio.preload = 'auto';
			audio.addEventListener('ended', function () {
				ti = (ti + 1) % tracks.length;
				audio.src = trackUrl(tracks[ti]);
				audio.play().catch(function () {});
				updateMusicBtn();
			});
			audio.addEventListener('play', updateMusicBtn);
			audio.addEventListener('pause', updateMusicBtn);
			audio.src = trackUrl(tracks[0]);
		}
		if (audio.paused) {
			audio.volume = 0;
			audio.play().then(function () { fadeTo(0.8, 1500); }).catch(function () {});
		}
	}

	function toggleMusic() {
		musicOn = !(audio && !audio.paused);
		try { window.localStorage.setItem(MKEY, musicOn ? '0' : '1'); } catch (e) { /* sin almacenamiento */ }
		if (musicOn) { startMusic(); } else if (audio) { fadeTo(0, 400, function () { audio.pause(); }); }
	}

	// Los navegadores solo dejan sonar audio tras una acción del usuario: se arranca en la primera.
	var gestured = false;
	function userGesture() {
		if (!gestured) { gestured = true; startMusic(); }
	}

	/* ---------- eventos ---------- */
	if (pages.length) {
		var openBtn = cover.querySelector('.apriv-cv-open');
		if (openBtn) {
			openBtn.addEventListener('click', userGesture, true);
		}
	} else {
		playBtn.disabled = true;
	}
	arrowPrev.addEventListener('click', function () { userGesture(); go(idx - 1); });
	arrowNext.addEventListener('click', function () { userGesture(); go(idx + 1); });
	prevBtn.addEventListener('click', function () { userGesture(); go(idx - 1); });
	nextBtn.addEventListener('click', function () { userGesture(); go(idx + 1); });
	playBtn.addEventListener('click', function () { gestured = true; setPlaying(!playing); });
	musicBtn.addEventListener('click', function () { gestured = true; toggleMusic(); });
	full.addEventListener('click', function () {
		if (isFull()) {
			(document.exitFullscreen || document.webkitExitFullscreen).call(document);
		} else if (root.requestFullscreen) {
			root.requestFullscreen();
		} else if (root.webkitRequestFullscreen) {
			root.webkitRequestFullscreen();
		}
	});
	if (!(root.requestFullscreen || root.webkitRequestFullscreen)) {
		full.hidden = true;
	}
	function onFull() {
		setIcon(full, isFull() ? 'exitfull' : 'full', isFull() ? 'Salir de pantalla completa' : 'Pantalla completa');
		fit();
	}
	document.addEventListener('fullscreenchange', onFull);
	document.addEventListener('webkitfullscreenchange', onFull);
	document.addEventListener('keydown', function (e) {
		if (/INPUT|TEXTAREA|SELECT/.test((e.target && e.target.tagName) || '')) { return; }
		if (e.key === 'ArrowRight') { userGesture(); go(idx + 1); }
		if (e.key === 'ArrowLeft') { userGesture(); go(idx - 1); }
		if (e.key === ' ' || e.key === 'k') { e.preventDefault(); gestured = true; setPlaying(!playing); }
		if (e.key === 'm' && tracks.length) { gestured = true; toggleMusic(); }
	});
	var x0 = null;
	stage.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
	stage.addEventListener('touchend', function (e) {
		if (x0 === null) { return; }
		var dx = e.changedTouches[0].clientX - x0;
		x0 = null;
		if (Math.abs(dx) > 50) { userGesture(); go(idx + (dx < 0 ? 1 : -1)); }
	}, { passive: true });

	var rt;
	window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(fit, 150); });

	if (tracks.length) { updateMusicBtn(); }
	R.loadFonts().then(function () {
		fit();
		go(-1);
	});
})();
