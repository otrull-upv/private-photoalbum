/* Álbum privado – construcción de páginas con Fabric.js (compartido por editor, visor y admin). */
(function () {
	'use strict';

	if (!window.fabric) {
		return;
	}
	// Filtros en Canvas 2D: sin límite de tamaño de textura WebGL y resultado idéntico en todos los navegadores.
	fabric.filterBackend = new fabric.Canvas2dFilterBackend();

	var R = {};
	R.PHOTO_W = 420; // Ancho base de una foto en el lienzo lógico (1200 × 800).

	R.fileMap = null; // { id: 'img/12.jpg' } en el álbum sin conexión
	R.fileUrl = function (base, id) {
		if (R.fileMap && R.fileMap[id]) {
			return R.fileMap[id];
		}
		return base + encodeURIComponent(id);
	};

	R.fontFamily = function (cfg, key) {
		var f = cfg.fonts[key] || cfg.fonts.caveat;
		return f ? f.family : 'Georgia, serif';
	};

	R.loadFonts = function () {
		if (!document.fonts || !document.fonts.load) {
			return Promise.resolve();
		}
		return Promise.all([
			document.fonts.load('40px Caveat'),
			document.fonts.load('40px "Playfair Display"')
		]).catch(function () {});
	};

	R.loadImage = function (url) {
		return new Promise(function (resolve, reject) {
			fabric.Image.fromURL(url, function (img, isError) {
				if (isError || !img || !img.width) {
					reject(new Error('No se ha podido cargar la imagen'));
				} else {
					resolve(img);
				}
			});
		});
	};

	var FILTERS = {
		grayscale: function () { return new fabric.Image.filters.Grayscale(); },
		sepia: function () { return new fabric.Image.filters.Sepia(); },
		vintage: function () { return new fabric.Image.filters.Vintage(); },
		kodachrome: function () { return new fabric.Image.filters.Kodachrome(); },
		technicolor: function () { return new fabric.Image.filters.Technicolor(); },
		brownie: function () { return new fabric.Image.filters.Brownie(); }
	};

	function shadow(blur, dx, dy, alpha) {
		return new fabric.Shadow({ color: 'rgba(0,0,0,' + alpha + ')', blur: blur, offsetX: dx, offsetY: dy });
	}

	function place(obj, item) {
		obj.set({
			originX: 'center',
			originY: 'center',
			left: +item.left || 600,
			top: +item.top || 400,
			angle: +item.angle || 0,
			scaleX: +item.scaleX || 1,
			scaleY: +item.scaleY || 1
		});
		obj.setCoords();
		obj.apItem = Object.assign({}, item);
		return obj;
	}

	/** Foto con marco, filtro y pie, agrupada en un único objeto. */
	R.buildPhoto = function (item, cfg, base) {
		return R.loadImage(R.fileUrl(base, item.fileId)).then(function (img) {
			var make = FILTERS[item.filter];
			if (make) {
				img.filters = [make()];
				img.applyFilters();
			}
			var s = R.PHOTO_W / img.width;
			var iw = R.PHOTO_W;
			var ih = img.height * s;
			var frame = item.frame || 'none';
			var objs = [];
			var pad = 0;
			var padBottom = 0;
			var cap = null;

			if (item.caption && item.caption.trim()) {
				cap = new fabric.Textbox(item.caption, {
					width: iw,
					fontFamily: R.fontFamily(cfg, item.font),
					fontSize: +item.size || 26,
					fill: item.color || '#333333',
					textAlign: 'center',
					originX: 'left',
					originY: 'top'
				});
			}

			if (frame === 'border' || frame === 'tape') { pad = 16; }
			if (frame === 'polaroid') { pad = 20; }
			padBottom = pad;
			if (frame === 'polaroid') {
				padBottom = Math.max(72, cap ? cap.height + 36 : 72);
			}
			var fw = iw + 2 * pad;
			var fh = ih + pad + padBottom;

			if (pad) {
				objs.push(new fabric.Rect({ left: 0, top: 0, width: fw, height: fh, fill: '#ffffff', shadow: shadow(14, 3, 5, 0.28) }));
			} else if (frame === 'shadow') {
				objs.push(new fabric.Rect({ left: 0, top: 0, width: iw, height: ih, fill: '#ffffff', shadow: shadow(24, 7, 9, 0.5) }));
			}

			img.set({ left: pad, top: pad, scaleX: s, scaleY: s, originX: 'left', originY: 'top' });
			if (frame === 'rounded') {
				img.clipPath = new fabric.Rect({ width: img.width, height: img.height, rx: 30 / s, ry: 30 / s, originX: 'center', originY: 'center' });
			}
			objs.push(img);

			if (frame === 'tape') {
				var tape = { height: 36, width: 120, fill: 'rgba(238,226,178,0.78)', shadow: shadow(3, 0, 1, 0.12) };
				objs.push(new fabric.Rect(Object.assign({ left: fw * 0.06, top: -16, angle: -7 }, tape)));
				objs.push(new fabric.Rect(Object.assign({ left: fw * 0.94 - 120, top: -6, angle: 6 }, tape)));
			}

			if (cap) {
				if (frame === 'polaroid') {
					cap.set({ left: pad, top: pad + ih + (padBottom - cap.height) / 2 });
				} else {
					cap.set({ left: pad, top: fh + 12 });
				}
				objs.push(cap);
			}

			return place(new fabric.Group(objs, { subTargetCheck: false }), item);
		});
	};

	/** Texto libre sobre la página. */
	R.buildText = function (item, cfg) {
		var t = new fabric.Textbox(item.text || '', {
			width: +item.width || 400,
			fontFamily: R.fontFamily(cfg, item.font),
			fontSize: +item.size || 40,
			fill: item.color || '#333333',
			textAlign: 'center'
		});
		if (item.shadow) { // solo en portadas generadas al exportar (texto claro sobre foto)
			t.set('shadow', new fabric.Shadow({ color: 'rgba(0,0,0,0.65)', blur: 14, offsetX: 0, offsetY: 2 }));
		}
		return place(t, item);
	};

	R.build = function (item, cfg, base) {
		if (item.type === 'photo') {
			return R.buildPhoto(item, cfg, base);
		}
		return Promise.resolve(R.buildText(item, cfg));
	};

	R.applyBackground = function (canvas, bg, cfg, base) {
		bg = bg || { type: 'color', color: '#f6f1e7' };
		var gen = canvas.__aprivBgGen = (canvas.__aprivBgGen || 0) + 1; // un fondo pedido después gana siempre
		canvas.backgroundImage = null;
		canvas.backgroundColor = bg.type === 'none' ? '#ffffff' : (bg.color || '#f6f1e7');
		if ((bg.type === 'catalog' || bg.type === 'own') && bg.fileId) {
			return R.loadImage(R.fileUrl(base, bg.fileId)).then(function (img) {
				if (gen !== canvas.__aprivBgGen) { return; }
				var s = Math.max(cfg.W / img.width, cfg.H / img.height);
				img.set({ scaleX: s, scaleY: s, originX: 'center', originY: 'center', left: cfg.W / 2, top: cfg.H / 2 });
				canvas.backgroundImage = img;
				canvas.requestRenderAll();
			}).catch(function () { canvas.requestRenderAll(); });
		}
		canvas.requestRenderAll();
		return Promise.resolve();
	};

	/** Dibuja una página completa. Devuelve los objetos creados. */
	R.render = function (canvas, layout, cfg, base) {
		layout = layout || {};
		var gen = canvas.__aprivGen = (canvas.__aprivGen || 0) + 1; // si se pide otra página antes de terminar, esta no se mezcla
		canvas.clear();
		var bgDone = R.applyBackground(canvas, layout.bg, cfg, base);
		var items = Array.isArray(layout.items) ? layout.items : [];
		var built = items.map(function (it) {
			return R.build(it, cfg, base).catch(function () { return null; });
		});
		return Promise.all([bgDone].concat(built)).then(function (res) {
			var objs = res.slice(1).filter(Boolean);
			if (gen !== canvas.__aprivGen) { return objs; }
			objs.forEach(function (o) { canvas.add(o); });
			canvas.requestRenderAll();
			return objs;
		});
	};

	/** Ajusta el lienzo al ancho del contenedor (y opcionalmente a un alto máximo). */
	R.fit = function (canvas, container, cfg, maxH) {
		var w = container.clientWidth || cfg.W;
		if (maxH && w * cfg.H / cfg.W > maxH) {
			w = maxH * cfg.W / cfg.H;
		}
		w = Math.max(200, Math.floor(w));
		var z = w / cfg.W;
		canvas.setDimensions({ width: w, height: Math.round(cfg.H * z) });
		canvas.setZoom(z);
		canvas.requestRenderAll();
	};

	/** Página actual del editor → JSON. */
	R.serialize = function (canvas, bg) {
		return {
			bg: bg,
			items: canvas.getObjects().filter(function (o) { return o.apItem; }).map(function (o) {
				var it = Object.assign({}, o.apItem, {
					left: Math.round(o.left * 10) / 10,
					top: Math.round(o.top * 10) / 10,
					angle: Math.round(o.angle * 10) / 10,
					scaleX: Math.round(o.scaleX * 1000) / 1000,
					scaleY: Math.round(o.scaleY * 1000) / 1000
				});
				if (it.type === 'text') {
					it.text = o.text;
					it.width = Math.round(o.width);
				}
				return it;
			})
		};
	};

	window.APrivRender = R;
})();
