/**
 * باغ شخصی (شجره طیبه) — رندر سمت مرورگر
 * داده از GET /wp-json/stp/v2/garden/me می‌آید. هیچ متنِ آمده از API با innerHTML وارد صفحه نمی‌شود.
 */
(function () {
	'use strict';

	var SVGNS = 'http://www.w3.org/2000/svg';
	var uidCounter = 0;
	var SLOTS = [[30, 42], [62, 24], [78, 58], [18, 22], [48, 62], [88, 28], [36, 76], [70, 44], [12, 60], [56, 10]];
	var GENERIC_CHIPS = [
		['🤲 کمک به مادر', 'به مادرم توی کارهای خونه کمک کنم'],
		['💛 صدقه', 'این هفته یه صدقه بدم'],
		['👋 سلام کردن', 'اول من به همه سلام کنم'],
		['🤝 کمک به دوست', 'به یه دوستم کمک کنم']
	];

	/* ---------- helpers ---------- */
	function el(tag, props, kids) {
		var e = document.createElement(tag);
		Object.keys(props || {}).forEach(function (k) {
			var v = props[k];
			if (k === 'class') e.className = v;
			else if (k === 'text') e.textContent = v;
			else e.setAttribute(k, v);
		});
		(kids || []).forEach(function (c) { if (c) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
		return e;
	}
	function svg(tag, attrs, kids) {
		var e = document.createElementNS(SVGNS, tag);
		Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
		(kids || []).forEach(function (c) { if (c) e.appendChild(c); });
		return e;
	}
	function fa(n) { return Number(n).toLocaleString('fa-IR'); }
	function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
	function clear(node) { while (node.firstChild) node.removeChild(node.firstChild); }

	/* ---------- Garden ---------- */
	function Garden(root) {
		this.root = root;
		this.base = (root.getAttribute('data-api') || '').replace(/\/$/, '');
		this.nonce = root.getAttribute('data-nonce') || '';
		this.lessonTpl = root.getAttribute('data-lesson-url') || '';
		this.courseTpl = root.getAttribute('data-course-url') || '';
		this.uid = ++uidCounter;
		this.sound = false;
		this.ctx = null;
		this.treeIdx = 0;
		this.starEls = {};
		this.lastFocus = null;
		this.toastTimer = null;
		this.load();
	}
	var P = Garden.prototype;

	P.api = function (path, method, body) {
		return fetch(this.base + path, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': this.nonce, 'Accept': 'application/json', 'Content-Type': 'application/json' },
			body: body ? JSON.stringify(body) : undefined
		}).then(function (r) {
			return r.json().catch(function () { return null; }).then(function (j) { return { status: r.status, json: j }; });
		});
	};

	P.load = function () {
		var self = this;
		this.renderMessage('در حال آماده کردن باغ… 🌱');
		this.api('/me').then(function (res) {
			var j = res.json;
			if (res.status === 401) return self.renderMessage('برای دیدن باغت باید وارد حسابت بشی.');
			if (res.status === 403) return self.renderMessage('این باغ مخصوص دانش‌آموزهاست.');
			if (!j || !j.ok) return self.renderMessage('الان نتونستم باغ رو بیارم. یه کم بعد دوباره امتحان کن.', true);
			self.data = j.data;
			self.render();
		}).catch(function () {
			self.renderMessage('اتصال برقرار نشد. اینترنتت رو چک کن.', true);
		});
	};

	P.renderMessage = function (text, retry) {
		var self = this;
		clear(this.root);
		var box = el('div', { 'class': 'stp-g-msg' }, [el('p', { text: text })]);
		if (retry) {
			var b = el('button', { 'class': 'stp-g-btn', type: 'button', text: 'تلاش دوباره' });
			b.addEventListener('click', function () { self.load(); });
			box.appendChild(b);
		}
		this.root.appendChild(box);
	};

	/* ---------- صدا (پیش‌فرض خاموش) ---------- */
	P.tone = function (freq, dur, vol) {
		if (!this.sound) return;
		try {
			this.ctx = this.ctx || new (window.AudioContext || window.webkitAudioContext)();
			var o = this.ctx.createOscillator(), g = this.ctx.createGain(), t = this.ctx.currentTime;
			o.type = 'sine'; o.frequency.value = freq;
			g.gain.setValueAtTime(vol || 0.05, t);
			g.gain.exponentialRampToValueAtTime(0.0001, t + (dur || 0.35));
			o.connect(g); g.connect(this.ctx.destination);
			o.start(); o.stop(t + (dur || 0.35));
		} catch (e) { /* بی‌صدا */ }
	};

	P.toast = function (msg) {
		var t = this.toastEl;
		t.textContent = msg; t.classList.add('on');
		clearTimeout(this.toastTimer);
		this.toastTimer = setTimeout(function () { t.classList.remove('on'); }, 2600);
	};

	/* ---------- رندر اصلی ---------- */
	P.render = function () {
		var self = this, d = this.data;
		clear(this.root);
		var scene = el('div', { 'class': 'stp-g-scene' });
		this.scene = scene;

		scene.appendChild(this.buildDefs());

		var snd = el('button', { 'class': 'stp-g-snd', type: 'button', 'aria-pressed': 'false', 'aria-label': 'صدا (خاموش)', text: '🔇' });
		snd.addEventListener('click', function () {
			self.sound = !self.sound;
			snd.textContent = self.sound ? '🔊' : '🔇';
			snd.setAttribute('aria-pressed', String(self.sound));
			snd.setAttribute('aria-label', self.sound ? 'صدا (روشن)' : 'صدا (خاموش)');
			self.tone(660, 0.2);
		});
		scene.appendChild(snd);

		scene.appendChild(this.buildSky());
		scene.appendChild(this.buildIdentity());
		scene.appendChild(this.buildGround());
		scene.appendChild(this.buildLantern());

		this.veil = el('div', { 'class': 'stp-g-veil' });
		this.veil.addEventListener('click', function () { self.closeSheet(); });
		this.sheet = el('div', { 'class': 'stp-g-sheet', role: 'dialog', 'aria-modal': 'true', tabindex: '-1' });
		this.toastEl = el('div', { 'class': 'stp-g-toast', role: 'status' });
		scene.appendChild(this.veil); scene.appendChild(this.sheet); scene.appendChild(this.toastEl);

		this.root.appendChild(scene);
		this.root.addEventListener('keydown', function (e) { if (e.key === 'Escape') self.closeSheet(); });
		this.showTree(0);
	};

	P.buildDefs = function () {
		var u = 'stpg' + this.uid;
		function grad(id, cx, cy, stops) {
			return svg('radialGradient', { id: u + '-' + id, cx: cx, cy: cy }, stops.map(function (s) {
				return svg('stop', { offset: s[0], 'stop-color': s[1] });
			}));
		}
		return svg('svg', { 'class': 'stp-g-defs', width: '0', height: '0', 'aria-hidden': 'true' }, [svg('defs', {}, [
			grad('apple', '35%', '30%', [['0', '#ffb36b'], ['.6', '#f0562b'], ['1', '#b8261a']]),
			grad('green', '35%', '30%', [['0', '#e6f5c8'], ['1', '#a8cf86']]),
			grad('crown', '50%', '40%', [['0', '#8fd67f'], ['1', '#3E8E5A']])
		])]);
	};

	/* ---------- آسمان ---------- */
	P.buildSky = function () {
		var self = this, stars = this.data.stars || [];
		var sky = el('section', { 'class': 'stp-g-sky', 'aria-label': 'آسمان ستاره‌ها' });
		for (var i = 0; i < 46; i++) {
			var dot = el('i', { 'class': 'stp-g-dot' });
			var sz = (1 + Math.random() * 1.6) + 'px';
			dot.style.cssText = 'left:' + (Math.random() * 100) + '%;top:' + (Math.random() * 92) + '%;width:' + sz + ';height:' + sz +
				';animation-delay:' + (Math.random() * 3).toFixed(2) + 's;animation-duration:' + (2 + Math.random() * 3).toFixed(1) + 's';
			sky.appendChild(dot);
		}
		sky.appendChild(el('div', { 'class': 'stp-g-moon', 'aria-hidden': 'true' }));

		var pts = [];
		stars.forEach(function (m, i) {
			var p = SLOTS[i % SLOTS.length];
			pts.push(p);
			var b = el('button', { 'class': 'stp-g-star', type: 'button', 'aria-label': 'ستاره‌ی شهید ' + m.name });
			b.style.left = p[0] + '%'; b.style.top = p[1] + '%';
			b.appendChild(self.starIcon());
			b.addEventListener('click', function () { self.openStar(m, b); });
			self.starEls[m.id] = b;
			sky.appendChild(b);
		});
		// جای خالی برای رفاقت‌های تازه (بدون حس کمبود)
		for (var k = 0; k < 2; k++) {
			var q = SLOTS[(stars.length + k) % SLOTS.length];
			var e = el('button', { 'class': 'stp-g-star empty', type: 'button', 'aria-label': 'جایی برای دوستی تازه' });
			e.style.left = q[0] + '%'; e.style.top = q[1] + '%';
			e.appendChild(this.starIcon());
			e.addEventListener('click', function () { self.toast('اینجا جا برای یه رفاقت تازه‌ست 🌌'); });
			sky.appendChild(e);
		}
		if (pts.length > 1) {
			var dpath = pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0] + ' ' + p[1]; }).join(' ');
			sky.appendChild(svg('svg', { 'class': 'stp-g-lines', viewBox: '0 0 100 100', preserveAspectRatio: 'none', 'aria-hidden': 'true' },
				[svg('path', { d: dpath })]));
		}
		return sky;
	};

	P.starIcon = function () {
		return svg('svg', { viewBox: '0 0 24 24', 'aria-hidden': 'true' },
			[svg('path', { d: 'M12 1l2.9 7.6L23 9.3l-6.2 5.3L18.6 23 12 18.8 5.4 23l1.8-8.4L1 9.3l8.1-.7z' })]);
	};

	P.litStar = function (id, ms) {
		var b = this.starEls[id];
		if (!b) return;
		b.classList.add('lit');
		setTimeout(function () { b.classList.remove('lit'); }, ms || 3200);
	};

	/* ---------- هویت ---------- */
	P.buildIdentity = function () {
		var d = this.data, st = d.stats || {};
		var total = 0, ripe = 0;
		(d.trees || []).forEach(function (t) { total += t.total; ripe += t.ripe; });
		var pct = total ? Math.round(ripe / total * 100) : 0;
		var bar = el('div', { 'class': 'stp-g-bar', role: 'img', 'aria-label': 'باغ ' + fa(pct) + ' درصد شکوفا شده' }, [el('i', {})]);
		bar.firstChild.style.width = pct + '%';
		function count(icon, n, label) { return el('span', {}, [icon + ' ' + fa(n), el('em', { text: label })]); }
		return el('section', { 'class': 'stp-g-id', 'aria-label': 'پروفایل' }, [
			el('div', { 'class': 'stp-g-avatar', 'aria-hidden': 'true', text: d.user.avatar || '🦊' }),
			el('div', { 'class': 'stp-g-who' }, [
				el('h2', { text: d.user.name || '' }), bar,
				el('small', { text: 'باغت ' + fa(pct) + '٪ شکوفا شده' })
			]),
			el('div', { 'class': 'stp-g-counts' }, [
				count('🌳', st.trees || 0, 'درخت'), count('🍎', st.fruits_ripe || 0, 'میوه'), count('⭐', st.stars || 0, 'ستاره')
			])
		]);
	};

	/* ---------- زمین: درخت‌ها ---------- */
	P.buildGround = function () {
		var self = this, trees = this.data.trees || [];
		var ground = el('section', { 'class': 'stp-g-ground', 'aria-label': 'زمین درخت‌ها' });
		this.stage = el('div', { 'class': 'stp-g-stage' });
		this.sign = el('div', { 'class': 'stp-g-sign' });
		ground.appendChild(this.stage);

		this.nav = el('div', { 'class': 'stp-g-nav' });
		if (trees.length > 1) {
			var prev = el('button', { 'class': 'stp-g-arrow', type: 'button', 'aria-label': 'درخت قبلی', text: '→' });
			var next = el('button', { 'class': 'stp-g-arrow', type: 'button', 'aria-label': 'درخت بعدی', text: '←' });
			prev.addEventListener('click', function () { self.showTree(self.treeIdx - 1); });
			next.addEventListener('click', function () { self.showTree(self.treeIdx + 1); });
			this.dots = trees.map(function (t, i) {
				var b = el('button', { 'class': 'stp-g-dotnav', type: 'button', 'aria-label': 'درخت ' + t.title });
				b.addEventListener('click', function () { self.showTree(i); });
				return b;
			});
			this.nav.appendChild(prev);
			this.dots.forEach(function (b) { self.nav.appendChild(b); });
			this.nav.appendChild(next);
			ground.appendChild(this.nav);
		}
		ground.appendChild(this.sign);

		// سوایپ (راست‌به‌چپ: کشیدن به راست = درخت بعدی)
		var x0 = null;
		this.stage.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		this.stage.addEventListener('touchend', function (e) {
			if (x0 === null || trees.length < 2) return;
			var dx = e.changedTouches[0].clientX - x0; x0 = null;
			if (dx > 50) self.showTree(self.treeIdx + 1);
			else if (dx < -50) self.showTree(self.treeIdx - 1);
		}, { passive: true });
		return ground;
	};

	P.showTree = function (i) {
		var trees = this.data.trees || [];
		clear(this.stage);
		if (!trees.length) {
			this.stage.appendChild(this.buildTree({ title: '', fruits: [] }, true));
			this.sign.textContent = 'هنوز درختی نکاشتی؛ توی یه دوره ثبت‌نام کن تا اولین نهالت بروید 🌱';
			return;
		}
		this.treeIdx = (i + trees.length) % trees.length;
		var t = trees[this.treeIdx];
		var svgEl = this.buildTree(t, false);
		svgEl.classList.add('stp-g-enter');
		this.stage.appendChild(svgEl);
		var label = t.title + ' — ' + fa(t.ripe) + ' از ' + fa(t.total) + ' میوه رسیده', link = this.courseLink(t);
		clear(this.sign);
		if (link) this.sign.appendChild(el('a', { href: link, 'aria-label': 'ورود به صفحه‌ی دوره‌ی ' + t.title, text: label + ' ←' }));
		else this.sign.textContent = label;
		if (this.dots) this.dots.forEach(function (b, k) { b.classList.toggle('on', k === this.treeIdx); }, this);
	};

	P.fruitPositions = function (n) {
		var out = [], cx = 150, cy = 128, rx = 96, ry = 84, ga = 2.399963;
		for (var i = 0; i < n; i++) {
			var t = Math.sqrt((i + 0.6) / n) * 0.92, a = i * ga;
			out.push({ x: cx + Math.cos(a) * rx * t, y: cy + Math.sin(a) * ry * t });
		}
		return out;
	};

	P.buildTree = function (tree, sapling) {
		var self = this, u = 'stpg' + this.uid;
		var s = svg('svg', { 'class': 'stp-g-tree', viewBox: '0 0 300 330', role: 'group', 'aria-label': sapling ? 'نهال' : 'درخت ' + tree.title });
		s.appendChild(svg('ellipse', { cx: 150, cy: 318, rx: 110, ry: 10, fill: '#1e4d33', opacity: '.5' }));
		s.appendChild(svg('path', { d: 'M138 318 C142 270 140 240 134 205 L166 205 C160 240 158 270 162 318 Z', fill: '#8B5E3C' }));
		if (sapling) {
			s.appendChild(svg('path', { d: 'M150 318 C150 290 148 270 150 250', stroke: '#6aa84f', 'stroke-width': 6, fill: 'none', 'stroke-linecap': 'round' }));
			s.appendChild(svg('ellipse', { cx: 132, cy: 252, rx: 22, ry: 11, fill: '#7BC96F', transform: 'rotate(-25 132 252)' }));
			s.appendChild(svg('ellipse', { cx: 168, cy: 244, rx: 22, ry: 11, fill: '#8fd67f', transform: 'rotate(25 168 244)' }));
			return s;
		}
		['M150 240 C130 225 118 215 108 200', 'M152 232 C172 218 184 208 196 196'].forEach(function (d) {
			s.appendChild(svg('path', { d: d, stroke: '#8B5E3C', 'stroke-width': 7, fill: 'none', 'stroke-linecap': 'round' }));
		});
		var crown = 'url(#' + u + '-crown)';
		s.appendChild(svg('g', { 'class': 'stp-g-canopy' }, [
			svg('circle', { cx: 150, cy: 120, r: 82, fill: crown }), svg('circle', { cx: 92, cy: 150, r: 56, fill: crown }),
			svg('circle', { cx: 208, cy: 150, r: 56, fill: crown }), svg('circle', { cx: 150, cy: 170, r: 60, fill: crown }),
			svg('circle', { cx: 122, cy: 88, r: 20, fill: '#b6ec9f', opacity: '.35' })
		]));

		var courseHref = this.courseLink(tree);
		if (courseHref) {
			s.classList.add('go');
			s.addEventListener('click', function (e) {
				if (e.target.closest && e.target.closest('.stp-g-fruit')) return;   // میوه‌ها پاپ‌آپ خودشان را دارند
				window.location.assign(courseHref);
			});
		}
		var n = tree.fruits.length, pos = this.fruitPositions(n), R = clamp(56 / Math.sqrt(n || 1), 8, 20);
		tree.fruits.forEach(function (f, i) {
			var p = pos[i], g = svg('g', { 'class': 'stp-g-fruit ' + f.status, tabindex: '0', role: 'button' });
			var label = { ripe: 'میوه‌ی رسیده', unripe: 'میوه‌ی در حال رشد', locked: 'میوه‌ی قفل' }[f.status] + ': ' + f.title;
			g.setAttribute('aria-label', label);
			g.appendChild(svg('circle', { cx: p.x, cy: p.y, r: R * 1.4, fill: 'transparent' }));
			if (f.status === 'ripe') {
				g.appendChild(svg('circle', { 'class': 'stp-g-halo', cx: p.x, cy: p.y, r: R * 1.2 }));
				g.appendChild(svg('path', { d: 'M' + p.x + ' ' + (p.y - R) + ' l0 -' + (R * 0.4), stroke: '#5a3820', 'stroke-width': 2, 'stroke-linecap': 'round' }));
				g.appendChild(svg('circle', { cx: p.x, cy: p.y, r: R, fill: 'url(#' + u + '-apple)', stroke: f.special_badge ? '#ffd966' : 'none', 'stroke-width': 2.5 }));
				g.appendChild(svg('circle', { cx: p.x - R * 0.3, cy: p.y - R * 0.3, r: R * 0.22, fill: '#fff', opacity: '.55' }));
			} else if (f.status === 'unripe') {
				g.appendChild(svg('circle', { cx: p.x, cy: p.y, r: R * 0.82, fill: 'url(#' + u + '-green)' }));
				g.appendChild(svg('circle', { cx: p.x - R * 0.25, cy: p.y - R * 0.25, r: R * 0.18, fill: '#fff', opacity: '.5' }));
			} else {
				g.appendChild(svg('circle', { cx: p.x, cy: p.y, r: R * 0.82, fill: '#cfd8d3', 'fill-opacity': '.4', stroke: '#e6efe9', 'stroke-width': 1.5, 'stroke-dasharray': '3 3' }));
				var k = R * 0.3;
				g.appendChild(svg('rect', { x: p.x - k, y: p.y - k * 0.2, width: k * 2, height: k * 1.4, rx: 1, fill: '#e6efe9' }));
				g.appendChild(svg('path', { d: 'M' + (p.x - k * 0.6) + ' ' + (p.y - k * 0.2) + ' v-' + (k * 0.5) + ' a' + (k * 0.6) + ' ' + (k * 0.6) + ' 0 0 1 ' + (k * 1.2) + ' 0 v' + (k * 0.5), stroke: '#e6efe9', 'stroke-width': 1.3, fill: 'none' }));
			}
			var act = function () { self.onFruit(f, tree, g); };
			g.addEventListener('click', act);
			g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); act(); } });
			s.appendChild(g);
		});
		return s;
	};

	/* ---------- پیوند به صفحه‌ی دوره ---------- */
	P.courseLink = function (tree) {
		if (!this.courseTpl || !tree || !tree.id) return null;
		var u = this.courseTpl.replace(/\{course_id\}/g, tree.id);
		try {
			var url = new URL(u, window.location.origin);
			return url.origin === window.location.origin ? url.href : null;   // فقط همین سایت
		} catch (e) { return null; }
	};

	/* ---------- پاپ‌آپ‌ها ---------- */
	P.openSheet = function (kind, nodes, from) {
		var self = this;
		this.lastFocus = from || document.activeElement;
		clear(this.sheet);
		this.sheet.className = 'stp-g-sheet ' + kind;
		nodes.forEach(function (n) { self.sheet.appendChild(n); });
		this.sheet.scrollTop = 0;
		this.veil.classList.add('on');
		requestAnimationFrame(function () { self.sheet.classList.add('on'); });
		setTimeout(function () { self.sheet.focus({ preventScroll: true }); }, 300);
		this.isOpen = true;
	};

	P.closeSheet = function () {
		if (!this.isOpen) return;
		this.isOpen = false;
		this.sheet.classList.remove('on'); this.veil.classList.remove('on');
		var els = this.starEls;
		Object.keys(els).forEach(function (k) { els[k].classList.remove('lit'); });
		if (this.lastFocus && this.lastFocus.focus) { try { this.lastFocus.focus(); } catch (e) { /* noop */ } }
	};

	P.closeBtn = function (text) {
		var self = this, b = el('button', { 'class': 'stp-g-btn alt', type: 'button', text: text || 'بستن' });
		b.addEventListener('click', function () { self.closeSheet(); });
		return b;
	};

	/* ---------- میوه‌ها ---------- */
	P.lessonLink = function (f, tree) {
		if (!this.lessonTpl) return null;
		var u = this.lessonTpl.replace(/\{lesson_id\}/g, f.id).replace(/\{course_id\}/g, tree.id);
		try {
			var url = new URL(u, window.location.origin);
			return url.origin === window.location.origin ? url.href : null;
		} catch (e) { return null; }
	};

	P.onFruit = function (f, tree, node) {
		var self = this;
		node.classList.remove('shake', 'burst'); void node.getBoundingClientRect();
		if (f.status === 'locked') {
			node.classList.add('shake');
			return this.toast('این میوه با پیش رفتن درس‌ها باز می‌شه 🔒');
		}
		var emo, title, text, link = this.lessonLink(f, tree);
		if (f.status === 'ripe') {
			node.classList.add('burst'); this.tone(784, 0.4, 0.05); setTimeout(function () { self.tone(1175, 0.5, 0.03); }, 120);
			emo = '🍎'; title = f.title; text = 'آفرین! این میوه رو خودت رسوندی.';
		} else {
			node.classList.add('shake'); this.tone(330, 0.15, 0.03);
			emo = '☀️'; title = f.title;
			text = f.ui_state === 'pending_review'
				? 'کارت رو فرستادی و منتظر بازخورد مربی‌ایم. به‌زودی می‌رسه!'
				: 'این میوه فقط یه کم دیگه آفتاب می‌خواد. بریم باهم برسونیمش؟';
		}
		var nodes = [el('div', { 'class': 'stp-g-emo', text: emo }), el('h3', { text: title }), el('p', { text: text })];
		var row = el('div', { 'class': 'stp-g-row' });
		if (link) row.appendChild(el('a', { 'class': 'stp-g-btn', href: link, text: f.status === 'ripe' ? 'مرور درس' : 'برو به درس' }));
		row.appendChild(this.closeBtn(link ? 'فعلاً نه' : 'باشه'));
		nodes.push(row);
		setTimeout(function () { self.openSheet('fruit', nodes, node); }, f.status === 'ripe' ? 450 : 350);
	};

	/* ---------- کارت شهید: پیمان + کتاب زندگی ---------- */
	P.openStar = function (m, btn) {
		var self = this;
		this.tone(523, 0.9, 0.025); btn.classList.add('lit');

		var photo = el('div', { 'class': 'stp-g-photo', 'aria-hidden': 'true' });
		if (m.photo) photo.appendChild(el('img', { src: m.photo, alt: '' })); else photo.textContent = '🌙';
		var nodes = [
			el('div', { 'class': 'stp-g-head' }, [photo, el('div', {}, [
				el('h3', { text: m.name }), m.date_text ? el('div', { 'class': 'stp-g-date', text: m.date_text }) : null
			])])
		];
		if (m.quote) nodes.push(el('blockquote', { text: m.quote }));
		
		if (m.book_pages && m.book_pages.length) nodes.push(this.buildBook(m.book_pages));
		var link = el('a', { 'class': 'stp-g-btn', href: this.base + '/lantern', text: 'رفتن به فانوس برای عهد بستن' });
		nodes.push(el('div', { 'class': 'stp-g-row' }, [link, this.closeBtn('بعداً')]));

		this.openSheet('star', nodes, btn);
	};

	P.buildBook = function (pages) {
		var self = this, pi = 0;
		var pgn = el('div', { 'class': 'stp-g-pgnum' }), bar = el('i', {}), pgt = el('p', {});
		var prev = el('button', { 'class': 'stp-g-btn alt', type: 'button', text: 'قبلی' });
		var next = el('button', { 'class': 'stp-g-btn', type: 'button', text: 'صفحه‌ی بعد' });
		var render = function () {
			pgn.textContent = 'صفحه ' + fa(pi + 1) + ' از ' + fa(pages.length);
			bar.style.width = ((pi + 1) / pages.length * 100) + '%';
			pgt.textContent = pages[pi];
			prev.disabled = pi === 0; next.disabled = pi === pages.length - 1;
			next.textContent = pi === pages.length - 1 ? 'پایان کتاب 🌟' : 'صفحه‌ی بعد';
		};
		prev.addEventListener('click', function () { if (pi > 0) { pi--; render(); self.tone(349, 0.12, 0.03); } });
		next.addEventListener('click', function () { if (pi < pages.length - 1) { pi++; render(); self.tone(440, 0.12, 0.03); } });
		render();

		var panel = el('div', { 'class': 'stp-g-book' }, [el('div', {}, [el('div', { 'class': 'stp-g-pg' }, [
			pgn, el('div', { 'class': 'stp-g-pbar' }, [bar]), pgt, el('div', { 'class': 'stp-g-row' }, [prev, next])
		])])]);
		var btn = el('button', { 'class': 'stp-g-bookbtn', type: 'button', 'aria-expanded': 'false' }, [
			el('span', { text: '📖 ورق زدن کتاب زندگی' }), el('span', { 'class': 'ar', 'aria-hidden': 'true', text: '⌄' })
		]);
		btn.addEventListener('click', function () {
			var on = panel.classList.toggle('on');
			btn.setAttribute('aria-expanded', String(on));
			self.tone(392, 0.2, 0.03);
			if (on) setTimeout(function () { panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }, 380);
		});
		return el('div', {}, [btn, panel]);
	};

	/* ---------- فانوس شب ---------- */
	P.buildLantern = function () {
		var self = this;
		var b = el('button', { 'class': 'stp-g-lantern', type: 'button', 'aria-label': 'فانوس شب: مرور امروز' });
		var s = svg('svg', { viewBox: '0 0 64 96', 'aria-hidden': 'true' }, [
			svg('rect', { x: 54, y: 6, width: 4, height: 90, rx: 2, fill: '#5a3820' }),
			svg('path', { d: 'M56 8 H32', stroke: '#5a3820', 'stroke-width': 4, 'stroke-linecap': 'round', fill: 'none' }),
			svg('g', { 'class': 'stp-g-sw' }, [
				svg('circle', { 'class': 'stp-g-glow', cx: 32, cy: 48, r: 30, fill: '#ffb347' }),
				svg('line', { x1: 32, y1: 8, x2: 32, y2: 28, stroke: '#3a2616', 'stroke-width': 2 }),
				svg('path', { d: 'M22 30 h20 l-3 -6 h-14z', fill: '#3a2616' }),
				svg('rect', { x: 22, y: 30, width: 20, height: 34, rx: 6, fill: '#ffcf70', stroke: '#3a2616', 'stroke-width': 2.5 }),
				svg('ellipse', { cx: 32, cy: 48, rx: 5, ry: 8, fill: '#fff4c4' }),
				svg('path', { d: 'M24 64 h16 l-2 5 h-12z', fill: '#3a2616' })
			])
		]);
		b.appendChild(s);
		b.addEventListener('click', function () { self.openLantern(b); });
		return b;
	};

	P.openLantern = function (btn) {
		var self = this;
		this.tone(392, 0.6, 0.03);
		var good = el('textarea', { rows: '2', maxlength: '500', placeholder: 'هر چقدر هم کوچیک باشه، مهمه', 'aria-label': 'کار خوبی که کردم' });
		var bad = el('textarea', { rows: '2', maxlength: '500', placeholder: 'راحت بنویس؛ این نوشته‌ها برای خودته', 'aria-label': 'اشتباهی که کردم' });
		var kept = el('fieldset', { 'class': 'stp-g-pledge-kept' });
		kept.appendChild(el('legend', { text: 'آیا امروز به پیمانت عمل کردی؟' }));
		[ ['yes', 'بله'], ['some', 'کمی'], ['no', 'نه'] ].forEach(function (choice) {
			var label = el('label', {});
			label.appendChild(el('input', { type: 'radio', name: 'pledge_kept', value: choice[0] }));
			label.appendChild(document.createTextNode(' ' + choice[1]));
			kept.appendChild(label);
		});
		var save = el('button', { 'class': 'stp-g-btn', type: 'button', text: 'ثبت' });
		if (this.data.reflection_today && this.data.reflection_today.done) {
			save.textContent = 'ویرایش پیمان';
		}
		var form = el('div', {}, [
			el('div', { 'class': 'stp-g-lbl', text: 'چه کار خوبی کردی؟' }), good,
			el('div', { 'class': 'stp-g-lbl', text: 'چه اشتباهی کردی؟' }), bad,
			kept,
			el('div', { 'class': 'stp-g-row' }, [save, this.closeBtn('بعداً')])
		]);
		if (this.data.reflection_today && this.data.reflection_today.done) {
			form.insertBefore(el('p', { 'class': 'stp-g-hint', text: 'امروز یه بار مرور کردی؛ اگه دوباره بنویسی، جایگزین قبلی می‌شه.' }), form.firstChild);
		}
		var result = el('div', { 'class': 'stp-g-res' });
		save.addEventListener('click', function () {
			save.disabled = true;
			var selected = kept.querySelector('input[name="pledge_kept"]:checked');
			self.api('/reflection', 'POST', { good_deed: good.value, mistake: bad.value, pledge_kept: selected ? selected.value : '' }).then(function (res) {
				var j = res.json;
				if (!(j && j.ok)) { save.disabled = false; return self.toast((j && j.message) || 'نشد ثبت کنم؛ دوباره امتحان کن.'); }
				self.data.reflection_today = { done: true };
				save.textContent = 'ویرایش پیمان';
				form.style.display = 'none';
				var friend = el('div', { 'class': 'stp-g-friend', text: j.data.friend.line });
				clear(result);
				result.appendChild(el('p', { 'class': 'stp-g-big', text: j.data.message + ' 🌱' }));
				result.appendChild(friend);
				result.appendChild(self.closeBtn('شب‌بخیر'));
				result.classList.add('on');
				self.tone(523, 0.4, 0.04); setTimeout(function () { self.tone(784, 0.7, 0.03); }, 200);
				setTimeout(function () {
					friend.classList.add('on'); self.tone(587, 1.1, 0.02);
					if (j.data.friend.martyr_id) self.litStar(j.data.friend.martyr_id, 3200);
				}, 1400);
			}).catch(function () { save.disabled = false; self.toast('اتصال برقرار نشد.'); });
		});
		this.openSheet('lantern', [el('div', { 'class': 'stp-g-emo', text: '🏮' }), el('h3', { text: 'مرور امروز' }), form, result], btn);
	};

	/* ---------- شروع ---------- */
	function boot() {
		document.querySelectorAll('.stp-garden[data-api]').forEach(function (root) {
			if (!root.__stpGarden) root.__stpGarden = new Garden(root);
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
