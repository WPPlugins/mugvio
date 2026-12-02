/**
 * Realistic 2D mug preview.
 *
 * The flat design texture is wrapped around a cylinder column by column (true cylindrical
 * projection), so text and photos follow the curve of the mug. Shading, highlights, rim,
 * inside and handle are painted procedurally — no image files, any color.
 *
 * Views: 'left' (left half of the wrap, handle on the left), 'right' and 'wrap' (flat).
 *
 * @module mugvio/engine/mug-preview
 */

import { circumferenceIn, handleGapDeg, printZones } from './mug-specs.js';

const DEG = Math.PI / 180;

/** Mixes a hex color with black (amt < 0) or white (amt > 0). */
export function shade(hex, amt) {
	const m = /^#?([0-9a-f]{6})$/i.exec(hex || '');
	const n = m ? parseInt(m[1], 16) : 0xffffff;
	let r = (n >> 16) & 255;
	let g = (n >> 8) & 255;
	let b = n & 255;
	const t = amt < 0 ? 0 : 255;
	const p = Math.abs(amt);
	r = Math.round(r + (t - r) * p);
	g = Math.round(g + (t - g) * p);
	b = Math.round(b + (t - b) * p);
	return `rgb(${r}, ${g}, ${b})`;
}

/** Relative luminance (0–1) of a hex color. */
export function luminance(hex) {
	const m = /^#?([0-9a-f]{6})$/i.exec(hex || '');
	const n = m ? parseInt(m[1], 16) : 0xffffff;
	const ch = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((v) => {
		const s = v / 255;
		return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
	});
	return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
}

const easeInOut = (t) => (t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2);
const wrapDeg = (a) => ((((a + 180) % 360) + 360) % 360) - 180;

export class MugPreview {
	/**
	 * @param {HTMLCanvasElement} canvas Target canvas (sized with CSS).
	 * @param {object}            [opts]
	 * @param {boolean}           [opts.reducedMotion] Skip animations.
	 */
	constructor(canvas, opts = {}) {
		this.canvas = canvas;
		this.ctx = canvas.getContext('2d');
		this.reducedMotion = opts.reducedMotion ?? window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
		this.spec = null;
		this.colors = { body: '#F6F6F4', inside: '#F6F6F4', handle: '#F6F6F4' };
		this.texture = null;
		this.view = 'left';
		this.phi = 0;
		this.wrapMix = 0;
		this.guides = false;
		this.anim = null;
		this.frame = 0;
		this.dpr = 1;
		this.listeners = new Set();
		this.overlay = null;
		this.fixedSize = opts.size || null;

		if (this.fixedSize) {
			canvas.width = this.fixedSize.width;
			canvas.height = this.fixedSize.height;
		} else {
			this.resizeObserver = new ResizeObserver(() => this.resize());
			this.resizeObserver.observe(canvas);
			this.resize();
		}
	}

	/**
	 * Function drawn on top of every frame: (ctx, preview) => void. Used for selection handles and guides.
	 *
	 * @param {Function|null} fn Overlay painter.
	 */
	setOverlay(fn) {
		this.overlay = fn;
		this.requestRender();
	}

	/** Renders immediately (offscreen previews, thumbnails). */
	renderNow() {
		this.anim = null;
		if (this.view !== 'wrap') this.phi = this.targetPhi(this.view);
		this.wrapMix = this.view === 'wrap' ? 1 : 0;
		this.render();
	}

	/** Mug spec from mug-specs.js. */
	setSpec(spec) {
		this.spec = spec;
		if (!this.anim) this.phi = this.targetPhi(this.view);
		this.requestRender();
	}

	/** {body, inside, handle} hex colors. */
	setColors(colors) {
		this.colors = { ...this.colors, ...colors };
		this.requestRender();
	}

	/** Flat design canvas covering the full print area (any resolution). */
	setTexture(canvas) {
		this.texture = canvas;
		this.requestRender();
	}

	/** Show or hide print guides in the flat view. */
	setGuides(on) {
		this.guides = !!on;
		this.requestRender();
	}

	/** Subscribe to view changes (e.g. to sync buttons). */
	onChange(fn) {
		this.listeners.add(fn);
		return () => this.listeners.delete(fn);
	}

	/**
	 * Switches the view with a short spin / cross-fade.
	 *
	 * @param {'left'|'right'|'wrap'} view   View.
	 * @param {{animate?: boolean}}   [opts]
	 */
	setView(view, { animate = true } = {}) {
		if (!['left', 'right', 'wrap'].includes(view)) return;
		if (!this.spec) {
			this.view = view;
			return;
		}
		const fromPhi = this.phi;
		const fromMix = this.wrapMix;
		const toPhi = view === 'wrap' ? this.phi : this.targetPhi(view);
		const toMix = view === 'wrap' ? 1 : 0;
		this.view = view;
		this.listeners.forEach((fn) => fn(view));

		if (!animate || this.reducedMotion) {
			this.phi = toPhi;
			this.wrapMix = toMix;
			this.anim = null;
			this.requestRender();
			return;
		}
		// Spin through the back of the mug (away from the handle).
		let delta = toPhi - fromPhi;
		if (Math.abs(delta) > 180) delta -= Math.sign(delta) * 360;
		const spin = fromMix === 0 && toMix === 0;
		const duration = spin ? 560 : 320;
		const start = performance.now();
		this.anim = { start, duration, fromPhi, delta: spin ? delta : 0, fromMix, toMix };
		if (!spin && toMix === 0) this.phi = toPhi; // Fading back from the flat view: mug appears at its target angle.
		this.requestRender();
	}

	/** Centre angle (degrees from the handle) of a side view. */
	targetPhi(view) {
		if (!this.spec) return 90;
		const c = circumferenceIn(this.spec);
		const sideCenter = handleGapDeg(this.spec) / 2 + ((this.spec.printWidthIn / 4) / c) * 360;
		return view === 'right' ? 360 - sideCenter : sideCenter;
	}

	resize() {
		const rect = this.canvas.getBoundingClientRect();
		this.dpr = Math.min(window.devicePixelRatio || 1, 2.5);
		const w = Math.max(1, Math.round(rect.width * this.dpr));
		const h = Math.max(1, Math.round(rect.height * this.dpr));
		if (this.canvas.width !== w || this.canvas.height !== h) {
			this.canvas.width = w;
			this.canvas.height = h;
		}
		this.requestRender();
	}

	requestRender() {
		if (this.frame) return;
		this.frame = requestAnimationFrame((now) => {
			this.frame = 0;
			this.step(now);
			this.render();
			if (this.anim) this.requestRender();
		});
	}

	step(now) {
		const a = this.anim;
		if (!a) return;
		const t = Math.min(1, (now - a.start) / a.duration);
		const e = easeInOut(t);
		if (a.delta) this.phi = (a.fromPhi + a.delta * e + 360) % 360;
		this.wrapMix = a.fromMix + (a.toMix - a.fromMix) * e;
		if (t >= 1) {
			if (this.view !== 'wrap') this.phi = this.targetPhi(this.view);
			this.anim = null;
		}
	}

	/** Size used when the mug fills the stage — exposed so the editor can place overlays. */
	mugLayout() {
		const W = this.canvas.width;
		const H = this.canvas.height;
		const spec = this.spec;
		const aspect = spec.diameterIn / spec.heightIn;
		let bh = H * 0.62;
		let bw = bh * aspect;
		const maxW = W * 0.62;
		if (bw > maxW) {
			bw = maxW;
			bh = bw / aspect;
		}
		const r = bw / 2;
		const ry = r * 0.17;
		const handleExt = bh * 0.4;
		const delta = wrapDeg(0 - this.phi) * DEG;
		const cx = W / 2 - Math.sin(delta) * handleExt * 0.42;
		const top = (H - bh) / 2 - H * 0.015;
		return { W, H, bw, bh, r, ry, cx, top, bottom: top + bh, handleExt, delta };
	}

	/** Flat view rectangle (device px). */
	wrapLayout() {
		const W = this.canvas.width;
		const H = this.canvas.height;
		const ratio = this.spec.printHeightIn / this.spec.printWidthIn;
		let w = W * 0.88;
		let h = w * ratio;
		if (h > H * 0.62) {
			h = H * 0.62;
			w = h / ratio;
		}
		return { x: (W - w) / 2, y: (H - h) / 2, w, h };
	}

	render() {
		const { ctx, canvas } = this;
		ctx.setTransform(1, 0, 0, 1, 0, 0);
		ctx.clearRect(0, 0, canvas.width, canvas.height);
		if (!this.spec) return;
		const mix = this.wrapMix;
		if (mix < 1) {
			ctx.globalAlpha = 1 - mix;
			this.drawMug();
		}
		if (mix > 0) {
			ctx.globalAlpha = mix;
			this.drawWrap();
		}
		ctx.globalAlpha = 1;
		if (this.overlay && !this.anim) this.overlay(ctx, this);
	}

	/** True while a spin / fade is running. */
	get animating() {
		return !!this.anim;
	}

	/* ---------------- Coordinate mapping ---------------- */

	/** Vertical placement of the print band on the mug body (device px). */
	bandLayout(L = this.mugLayout()) {
		const spec = this.spec;
		const bandTop = L.top + ((spec.heightIn - spec.printHeightIn) / 2 / spec.heightIn) * L.bh;
		const bandH = (spec.printHeightIn / spec.heightIn) * L.bh;
		return { ...L, bandTop, bandH };
	}

	/**
	 * Print px → canvas device px. Returns null when the point is on the hidden back of the mug.
	 *
	 * @param {number} x Print x.
	 * @param {number} y Print y.
	 * @return {{x:number,y:number,visible:boolean}|null}
	 */
	printToScreen(x, y) {
		const zones = printZones(this.spec);
		if (this.view === 'wrap') {
			const R = this.wrapLayout();
			return { x: R.x + (x / zones.width) * R.w, y: R.y + (y / zones.height) * R.h, visible: true };
		}
		const B = this.bandLayout();
		const C = circumferenceIn(this.spec);
		const phi = handleGapDeg(this.spec) / 2 + ((x / zones.width) * this.spec.printWidthIn / C) * 360;
		const d = wrapDeg(phi - this.phi) * DEG;
		const visible = Math.abs(d) <= Math.PI / 2;
		return { x: B.cx + B.r * Math.sin(d), y: B.bandTop + (y / zones.height) * B.bandH + B.ry * Math.cos(d), visible };
	}

	/**
	 * Canvas device px → print px (clamped to the visible half of the mug).
	 *
	 * @param {number} sx Device x.
	 * @param {number} sy Device y.
	 * @return {{x:number,y:number,inside:boolean}}
	 */
	screenToPrint(sx, sy) {
		const zones = printZones(this.spec);
		if (this.view === 'wrap') {
			const R = this.wrapLayout();
			const x = ((sx - R.x) / R.w) * zones.width;
			const y = ((sy - R.y) / R.h) * zones.height;
			return { x, y, inside: sx >= R.x && sx <= R.x + R.w && sy >= R.y && sy <= R.y + R.h };
		}
		const B = this.bandLayout();
		const s = (sx - B.cx) / B.r;
		const theta = Math.asin(Math.max(-1, Math.min(1, s)));
		const C = circumferenceIn(this.spec);
		const phi = this.phi + theta / DEG;
		let xin = ((((phi - handleGapDeg(this.spec) / 2) % 360) + 360) % 360) / 360 * C;
		// Points in the handle gap map to the nearest print edge.
		if (xin > this.spec.printWidthIn) xin = xin - this.spec.printWidthIn > (C - this.spec.printWidthIn) / 2 ? 0 : this.spec.printWidthIn;
		const x = (xin / this.spec.printWidthIn) * zones.width;
		const y = ((sy - B.bandTop - B.ry * Math.cos(theta)) / B.bandH) * zones.height;
		return { x, y, inside: Math.abs(s) <= 1 && sy >= B.top - B.ry && sy <= B.bottom + B.ry };
	}

	/** Device pixels per print pixel at the centre of the view (for hit radii and drag maths). */
	scaleAtCenter() {
		const zones = printZones(this.spec);
		if (this.view === 'wrap') return this.wrapLayout().w / zones.width;
		const B = this.bandLayout();
		return B.bandH / zones.height;
	}

	/* ---------------- Mug ---------------- */

	bodyPath(L) {
		const { ctx } = this;
		const { cx, r, ry, top, bottom } = L;
		ctx.beginPath();
		ctx.moveTo(cx - r, top);
		ctx.lineTo(cx - r, bottom);
		ctx.ellipse(cx, bottom, r, ry, 0, Math.PI, 0, true);
		ctx.lineTo(cx + r, top);
		ctx.ellipse(cx, top, r, ry, 0, 0, Math.PI, false);
		ctx.closePath();
	}

	drawMug() {
		const { ctx } = this;
		const L = this.mugLayout();
		const { cx, r, ry, top, bottom, bh, delta } = L;
		const body = this.colors.body;
		const dark = luminance(body) < 0.2;

		// Contact shadow.
		const sx = cx - Math.sin(delta) * L.handleExt * 0.3;
		const g = ctx.createRadialGradient(sx, bottom + ry * 0.6, 0, sx, bottom + ry * 0.6, r * 1.45);
		g.addColorStop(0, 'rgba(15, 18, 30, 0.30)');
		g.addColorStop(0.45, 'rgba(15, 18, 30, 0.12)');
		g.addColorStop(1, 'rgba(15, 18, 30, 0)');
		ctx.save();
		ctx.translate(sx, bottom + ry * 0.6);
		ctx.scale(1, 0.16);
		ctx.translate(-sx, -(bottom + ry * 0.6));
		ctx.fillStyle = g;
		ctx.beginPath();
		ctx.arc(sx, bottom + ry * 0.6, r * 1.45, 0, Math.PI * 2);
		ctx.fill();
		ctx.restore();

		const handleBehind = Math.cos(delta) < 0;
		if (handleBehind) this.drawHandle(L);

		// Body base.
		this.bodyPath(L);
		ctx.fillStyle = body;
		ctx.fill();

		// Wrapped design.
		ctx.save();
		this.bodyPath(L);
		ctx.clip();
		this.drawWrappedTexture(L);

		// Cylinder shading.
		const sh = ctx.createLinearGradient(cx - r, 0, cx + r, 0);
		const k = dark ? 0.55 : 1;
		sh.addColorStop(0, `rgba(10, 12, 20, ${0.34 * k})`);
		sh.addColorStop(0.1, `rgba(10, 12, 20, ${0.14 * k})`);
		sh.addColorStop(0.32, 'rgba(10, 12, 20, 0)');
		sh.addColorStop(0.62, 'rgba(10, 12, 20, 0.02)');
		sh.addColorStop(0.86, `rgba(10, 12, 20, ${0.16 * k})`);
		sh.addColorStop(1, `rgba(10, 12, 20, ${0.38 * k})`);
		ctx.fillStyle = sh;
		ctx.fillRect(cx - r, top - ry, r * 2, bh + ry * 3);

		// Specular highlights.
		const hl = ctx.createLinearGradient(cx - r, 0, cx + r, 0);
		const a = dark ? 0.28 : 0.75;
		hl.addColorStop(0.16, 'rgba(255,255,255,0)');
		hl.addColorStop(0.25, `rgba(255,255,255,${a})`);
		hl.addColorStop(0.31, `rgba(255,255,255,${a * 0.35})`);
		hl.addColorStop(0.4, 'rgba(255,255,255,0)');
		hl.addColorStop(0.8, 'rgba(255,255,255,0)');
		hl.addColorStop(0.86, `rgba(255,255,255,${a * 0.22})`);
		hl.addColorStop(0.9, 'rgba(255,255,255,0)');
		ctx.fillStyle = hl;
		ctx.fillRect(cx - r, top - ry, r * 2, bh + ry * 3);

		// Ambient occlusion at the bottom and under the rim.
		const ao = ctx.createLinearGradient(0, top, 0, bottom + ry);
		ao.addColorStop(0, 'rgba(10,12,20,0.10)');
		ao.addColorStop(0.06, 'rgba(10,12,20,0)');
		ao.addColorStop(0.88, 'rgba(10,12,20,0)');
		ao.addColorStop(1, `rgba(10,12,20,${dark ? 0.25 : 0.16})`);
		ctx.fillStyle = ao;
		ctx.fillRect(cx - r, top - ry, r * 2, bh + ry * 3);
		ctx.restore();

		this.drawRim(L);
		if (!handleBehind) this.drawHandle(L);
	}

	drawWrappedTexture(L) {
		const tex = this.texture;
		if (!tex || !tex.width) return;
		const { ctx, spec } = this;
		const { cx, r, ry, top, bh } = L;
		const C = circumferenceIn(spec);
		const gap = handleGapDeg(spec);
		const bandTop = top + ((spec.heightIn - spec.printHeightIn) / 2 / spec.heightIn) * bh;
		const bandH = (spec.printHeightIn / spec.heightIn) * bh;
		const toSrc = tex.width / spec.printWidthIn;
		const left = Math.floor(cx - r);
		const right = Math.ceil(cx + r);
		ctx.imageSmoothingEnabled = true;
		ctx.imageSmoothingQuality = 'high';

		const srcX = (px) => {
			const s = Math.max(-1, Math.min(1, (px - cx) / r));
			const theta = Math.asin(s);
			const phi = (((this.phi + theta / DEG) % 360) + 360) % 360;
			return { x: ((phi - gap / 2) / 360) * C * toSrc, theta };
		};

		for (let x = left; x < right; x++) {
			const a = srcX(x);
			const b = srcX(x + 1);
			const s0 = Math.min(a.x, b.x);
			const s1 = Math.max(a.x, b.x);
			if (s1 <= 0 || s0 >= tex.width || s1 - s0 > tex.width / 2) continue;
			const sx = Math.max(0, s0);
			const sw = Math.max(0.5, Math.min(tex.width, s1) - sx);
			const dy = ry * Math.cos((a.theta + b.theta) / 2);
			ctx.drawImage(tex, sx, 0, sw, tex.height, x, bandTop + dy, 1, bandH);
		}
	}

	drawRim(L) {
		const { ctx } = this;
		const { cx, r, ry, top } = L;
		const body = this.colors.body;
		const inside = this.colors.inside || body;

		// Lip.
		ctx.beginPath();
		ctx.ellipse(cx, top, r, ry, 0, 0, Math.PI * 2);
		const lip = ctx.createLinearGradient(cx - r, 0, cx + r, 0);
		lip.addColorStop(0, shade(body, -0.12));
		lip.addColorStop(0.3, shade(body, 0.35));
		lip.addColorStop(1, shade(body, -0.18));
		ctx.fillStyle = lip;
		ctx.fill();

		// Inside wall.
		const ir = r * 0.92;
		const iry = ry * 0.8;
		const iy = top + ry * 0.05;
		ctx.save();
		ctx.beginPath();
		ctx.ellipse(cx, iy, ir, iry, 0, 0, Math.PI * 2);
		ctx.clip();
		ctx.fillStyle = inside;
		ctx.fillRect(cx - ir, iy - iry, ir * 2, iry * 2);
		const ig = ctx.createLinearGradient(0, iy - iry, 0, iy + iry);
		ig.addColorStop(0, 'rgba(10,12,20,0.05)');
		ig.addColorStop(0.55, 'rgba(10,12,20,0.22)');
		ig.addColorStop(1, 'rgba(10,12,20,0.55)');
		ctx.fillStyle = ig;
		ctx.fillRect(cx - ir, iy - iry, ir * 2, iry * 2);
		const side = ctx.createLinearGradient(cx - ir, 0, cx + ir, 0);
		side.addColorStop(0, 'rgba(10,12,20,0.25)');
		side.addColorStop(0.35, 'rgba(10,12,20,0)');
		side.addColorStop(0.75, 'rgba(10,12,20,0)');
		side.addColorStop(1, 'rgba(10,12,20,0.3)');
		ctx.fillStyle = side;
		ctx.fillRect(cx - ir, iy - iry, ir * 2, iry * 2);
		ctx.restore();

		// Front lip highlight.
		ctx.beginPath();
		ctx.ellipse(cx, top, r * 0.985, ry * 0.94, 0, Math.PI * 0.15, Math.PI * 0.75);
		ctx.strokeStyle = 'rgba(255,255,255,0.55)';
		ctx.lineWidth = Math.max(1, r * 0.012);
		ctx.stroke();
	}

	drawHandle(L) {
		const { ctx } = this;
		const { cx, r, top, bh, handleExt, delta } = L;
		const sin = Math.sin(delta);
		const dir = sin < 0 ? -1 : 1;
		const k = Math.abs(sin);
		if (k < 0.02) return;
		const color = this.colors.handle || this.colors.body;
		const xs = cx + r * sin * 0.97;
		const y1 = top + bh * 0.2;
		const y2 = top + bh * 0.72;
		const ext = handleExt * k;
		const lw = bh * 0.09;

		const path = (inset = 0, grow = 1) => {
			ctx.beginPath();
			ctx.moveTo(xs, y1 + inset);
			ctx.bezierCurveTo(xs + dir * ext * 1.28 * grow, y1 - bh * 0.05 + inset, xs + dir * ext * 1.28 * grow, y2 + bh * 0.07 - inset, xs, y2 - inset);
		};
		ctx.save();
		ctx.lineCap = 'round';
		// Edge / shadow.
		path();
		ctx.strokeStyle = shade(color, -0.28);
		ctx.lineWidth = lw * 1.12;
		ctx.stroke();
		// Body.
		const g = ctx.createLinearGradient(xs, y1, xs + dir * ext, y2);
		g.addColorStop(0, shade(color, -0.1));
		g.addColorStop(0.45, shade(color, 0.12));
		g.addColorStop(1, shade(color, -0.22));
		path();
		ctx.strokeStyle = g;
		ctx.lineWidth = lw;
		ctx.stroke();
		// Highlight.
		path(lw * 0.1, 0.93);
		ctx.strokeStyle = 'rgba(255,255,255,0.42)';
		ctx.lineWidth = lw * 0.22;
		ctx.stroke();
		ctx.restore();
	}

	/* ---------------- Flat wrap ---------------- */

	drawWrap() {
		const { ctx, spec } = this;
		const R = this.wrapLayout();
		const radius = Math.min(R.h * 0.05, 18 * this.dpr);
		const zones = printZones(spec);
		const s = R.w / zones.width;

		ctx.save();
		ctx.shadowColor = 'rgba(15,18,30,0.18)';
		ctx.shadowBlur = 28 * this.dpr;
		ctx.shadowOffsetY = 10 * this.dpr;
		ctx.beginPath();
		ctx.roundRect(R.x, R.y, R.w, R.h, radius);
		ctx.fillStyle = this.colors.body;
		ctx.fill();
		ctx.restore();

		ctx.save();
		ctx.beginPath();
		ctx.roundRect(R.x, R.y, R.w, R.h, radius);
		ctx.clip();
		if (this.texture) ctx.drawImage(this.texture, R.x, R.y, R.w, R.h);

		// Handle zones (hatched).
		const dark = luminance(this.colors.body) < 0.2;
		const ink = dark ? '255,255,255' : '15,18,30';
		[zones.handleLeft, zones.handleRight].forEach((z) => {
			const x = R.x + z.x * s;
			const w = z.w * s;
			ctx.fillStyle = `rgba(${ink},0.05)`;
			ctx.fillRect(x, R.y, w, R.h);
			ctx.save();
			ctx.beginPath();
			ctx.rect(x, R.y, w, R.h);
			ctx.clip();
			ctx.strokeStyle = `rgba(${ink},0.12)`;
			ctx.lineWidth = 1.5 * this.dpr;
			const step = 9 * this.dpr;
			for (let i = -R.h; i < w + R.h; i += step) {
				ctx.beginPath();
				ctx.moveTo(x + i, R.y + R.h);
				ctx.lineTo(x + i + R.h, R.y);
				ctx.stroke();
			}
			ctx.restore();
		});

		// Centre line between the two sides.
		ctx.strokeStyle = `rgba(${ink},0.12)`;
		ctx.setLineDash([4 * this.dpr, 6 * this.dpr]);
		ctx.lineWidth = this.dpr;
		ctx.beginPath();
		ctx.moveTo(R.x + R.w / 2, R.y + 6 * this.dpr);
		ctx.lineTo(R.x + R.w / 2, R.y + R.h - 6 * this.dpr);
		ctx.stroke();

		if (this.guides) {
			const z = zones.safe;
			ctx.strokeStyle = 'rgba(79,70,229,0.75)';
			ctx.setLineDash([6 * this.dpr, 5 * this.dpr]);
			ctx.strokeRect(R.x + z.x * s, R.y + z.y * s, z.w * s, z.h * s);
		}
		ctx.restore();

		// Fine border.
		ctx.beginPath();
		ctx.roundRect(R.x + 0.5, R.y + 0.5, R.w - 1, R.h - 1, radius);
		ctx.strokeStyle = `rgba(${ink},0.08)`;
		ctx.lineWidth = this.dpr;
		ctx.stroke();
	}

	destroy() {
		this.resizeObserver?.disconnect();
		cancelAnimationFrame(this.frame);
		this.listeners.clear();
	}
}
