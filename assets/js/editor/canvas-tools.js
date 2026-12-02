/**
 * Direct manipulation on the mug preview: select, move, resize, rotate, snap guides,
 * keyboard control and smart placement. Works in all three views (left, right, flat wrap);
 * coordinates are converted through the preview's cylindrical projection.
 *
 * @module mugvio/editor/canvas-tools
 */

import { layerCorners, printZones } from '../engine/index.js';
import { __, sprintf } from './i18n.js';

const measureCtx = document.createElement('canvas').getContext('2d');
const DEG = Math.PI / 180;

/** Axis-aligned box of a layer (print px). */
export function layerBox(layer) {
	const pts = layerCorners(measureCtx, layer);
	const xs = pts.map((p) => p.x);
	const ys = pts.map((p) => p.y);
	return { x0: Math.min(...xs), y0: Math.min(...ys), x1: Math.max(...xs), y1: Math.max(...ys) };
}

const overlaps = (a, b, m = 0) => a.x0 < b.x1 + m && a.x1 + m > b.x0 && a.y0 < b.y1 + m && a.y1 + m > b.y0;

/** Point inside a layer's rotated box? */
function hitLayer(layer, x, y) {
	const pts = layerCorners(measureCtx, layer);
	const w = Math.hypot(pts[1].x - pts[0].x, pts[1].y - pts[0].y);
	const h = Math.hypot(pts[3].x - pts[0].x, pts[3].y - pts[0].y);
	const r = -(layer.rotation || 0) * DEG;
	const dx = x - layer.x;
	const dy = y - layer.y;
	const lx = dx * Math.cos(r) - dy * Math.sin(r);
	const ly = dx * Math.sin(r) + dy * Math.cos(r);
	const pad = 12;
	return Math.abs(lx) <= w / 2 + pad && Math.abs(ly) <= h / 2 + pad;
}

export class CanvasTools {
	/**
	 * @param {import('./editor.js').MugvioEditor} editor Editor instance.
	 */
	constructor(editor) {
		this.editor = editor;
		this.preview = editor.preview;
		this.canvas = editor.canvas;
		this.drag = null;
		this.hoverId = null;
		this.guides = [];
		this.canvas.tabIndex = 0;
		this.preview.setOverlay((ctx) => this.paint(ctx));

		this.canvas.addEventListener('pointerdown', (e) => this.onDown(e));
		this.canvas.addEventListener('pointermove', (e) => this.onMove(e));
		this.canvas.addEventListener('pointerup', (e) => this.onUp(e));
		this.canvas.addEventListener('pointercancel', (e) => this.onUp(e));
		this.canvas.addEventListener('pointerleave', () => {
			if (!this.drag) this.setHover(null);
		});
		this.canvas.addEventListener('dblclick', (e) => this.onDouble(e));
		this.canvas.addEventListener('keydown', (e) => this.onKey(e));
		// Show the focus ring only for keyboard users.
		this.canvas.addEventListener('keyup', (e) => e.key === 'Tab' && this.canvas.classList.add('is-kbd'));
		this.canvas.addEventListener('blur', () => this.canvas.classList.remove('is-kbd'));
	}

	get design() {
		return this.editor.design;
	}

	get zones() {
		return printZones(this.editor.spec);
	}

	refresh() {
		this.preview.requestRender();
	}

	/* ---------------- Geometry helpers ---------------- */

	devicePoint(e) {
		const rect = this.canvas.getBoundingClientRect();
		const k = this.canvas.width / rect.width;
		return { x: (e.clientX - rect.left) * k, y: (e.clientY - rect.top) * k };
	}

	handleRadius(e) {
		const coarse = e?.pointerType === 'touch' || window.matchMedia?.('(pointer: coarse)').matches;
		return (coarse ? 24 : 14) * this.preview.dpr;
	}

	/** Screen positions of the selected layer's handles. */
	handles(layer) {
		if (!layer) return null;
		const pts = layerCorners(measureCtx, layer).map((p) => this.preview.printToScreen(p.x, p.y));
		const c = this.preview.printToScreen(layer.x, layer.y);
		if (!c || pts.some((p) => !p)) return null;
		const r = (layer.rotation || 0) * DEG;
		const top = layerCorners(measureCtx, layer);
		const tc = this.preview.printToScreen((top[0].x + top[1].x) / 2, (top[0].y + top[1].y) / 2);
		let dx = tc.x - c.x;
		let dy = tc.y - c.y;
		const len = Math.hypot(dx, dy) || 1;
		dx /= len;
		dy /= len;
		if (!Number.isFinite(dx)) {
			dx = Math.sin(r);
			dy = -Math.cos(r);
		}
		const off = 30 * this.preview.dpr;
		return { corners: pts, center: c, topCenter: tc, rotate: { x: tc.x + dx * off, y: tc.y + dy * off, visible: tc.visible } };
	}

	layerAt(x, y) {
		const layers = this.design.layers;
		for (let i = layers.length - 1; i >= 0; i--) {
			const l = layers[i];
			if (!l.hidden && hitLayer(l, x, y)) return l;
		}
		return null;
	}

	/* ---------------- Pointer ---------------- */

	onDown(e) {
		if (this.preview.animating || e.button > 0) return;
		const d = this.devicePoint(e);
		const p = this.preview.screenToPrint(d.x, d.y);
		const sel = this.editor.selected;
		const H = sel && !sel.locked ? this.handles(sel) : null;
		const rad = this.handleRadius(e);
		let mode = null;
		let corner = -1;
		if (H) {
			if (H.rotate.visible && Math.hypot(d.x - H.rotate.x, d.y - H.rotate.y) <= rad) mode = 'rotate';
			else {
				corner = H.corners.findIndex((c) => c.visible && Math.hypot(d.x - c.x, d.y - c.y) <= rad);
				if (corner >= 0) mode = 'scale';
			}
		}
		let layer = sel;
		if (!mode) {
			layer = p.inside ? this.layerAt(p.x, p.y) : null;
			if (!layer) {
				if (this.editor.selectedId) this.editor.selectLayer(null);
				return;
			}
			if (layer.id !== this.editor.selectedId) this.editor.selectLayer(layer.id, { switchTab: true });
			if (layer.locked) return;
			mode = 'move';
		}
		e.preventDefault();
		this.canvas.classList.remove('is-kbd');
		this.canvas.setPointerCapture(e.pointerId);
		this.canvas.focus({ preventScroll: true });
		this.drag = {
			mode,
			id: layer.id,
			start: { ...p },
			layer: JSON.parse(JSON.stringify(layer)),
			moved: false,
		};
		this.canvas.style.cursor = mode === 'move' ? 'grabbing' : mode === 'rotate' ? 'grabbing' : 'nwse-resize';
	}

	onMove(e) {
		const d = this.devicePoint(e);
		if (!this.drag) {
			this.updateCursor(d, e);
			return;
		}
		const p = this.preview.screenToPrint(d.x, d.y);
		const layer = this.design.layers.find((l) => l.id === this.drag.id);
		if (!layer) return;
		const s = this.drag.layer;
		const st = this.drag.start;
		this.drag.moved = true;
		this.guides = [];

		if (this.drag.mode === 'move') {
			let x = s.x + (p.x - st.x);
			let y = s.y + (p.y - st.y);
			const tol = (9 * this.preview.dpr) / this.preview.scaleAtCenter();
			const Z = this.zones;
			const xs = [Z.leftCenterX, Z.rightCenterX];
			if (this.preview.view === 'wrap') xs.push(Z.width / 2);
			for (const gx of xs) {
				if (Math.abs(x - gx) < tol) {
					x = gx;
					this.guides.push({ type: 'v', at: gx });
					break;
				}
			}
			if (Math.abs(y - Z.height / 2) < tol) {
				y = Z.height / 2;
				this.guides.push({ type: 'h', at: Z.height / 2 });
			}
			Object.assign(layer, { x, y });
		} else if (this.drag.mode === 'scale') {
			const d0 = Math.hypot(st.x - s.x, st.y - s.y) || 1;
			const k = Math.max(0.05, Math.hypot(p.x - s.x, p.y - s.y) / d0);
			if (layer.type === 'text') layer.size = Math.round(Math.max(20, Math.min(this.zones.height * 1.2, s.size * k)));
			else {
				layer.w = Math.max(30, s.w * k);
				layer.h = Math.max(30, s.h * k);
			}
		} else if (this.drag.mode === 'rotate') {
			const a0 = Math.atan2(st.y - s.y, st.x - s.x);
			const a1 = Math.atan2(p.y - s.y, p.x - s.x);
			let r = s.rotation + (a1 - a0) / DEG;
			r = ((((r + 180) % 360) + 360) % 360) - 180;
			const snap = Math.round(r / 45) * 45;
			if (Math.abs(r - snap) < 4) r = snap;
			layer.rotation = Math.round(r * 10) / 10;
		}
		this.editor.change(() => {}, { merge: true, silent: true });
	}

	onUp(e) {
		if (!this.drag) return;
		if (this.canvas.hasPointerCapture?.(e.pointerId)) this.canvas.releasePointerCapture(e.pointerId);
		const moved = this.drag.moved;
		this.drag = null;
		this.guides = [];
		this.canvas.style.cursor = '';
		if (moved) {
			this.editor.flushHistory();
			this.editor.renderPanel();
		}
		this.refresh();
	}

	onDouble(e) {
		const d = this.devicePoint(e);
		const p = this.preview.screenToPrint(d.x, d.y);
		const layer = this.layerAt(p.x, p.y);
		if (layer?.type === 'text') {
			this.editor.selectLayer(layer.id, { switchTab: true });
			const input = this.editor.root.querySelector('#mv-text-input');
			input?.focus();
			input?.select();
		}
	}

	updateCursor(d, e) {
		const sel = this.editor.selected;
		const H = sel && !sel.locked ? this.handles(sel) : null;
		const rad = this.handleRadius(e);
		if (H && H.rotate.visible && Math.hypot(d.x - H.rotate.x, d.y - H.rotate.y) <= rad) {
			this.canvas.style.cursor = 'grab';
			return;
		}
		if (H && H.corners.some((c) => c.visible && Math.hypot(d.x - c.x, d.y - c.y) <= rad)) {
			this.canvas.style.cursor = 'nwse-resize';
			return;
		}
		const p = this.preview.screenToPrint(d.x, d.y);
		const layer = p.inside ? this.layerAt(p.x, p.y) : null;
		this.canvas.style.cursor = layer ? (layer.locked ? 'default' : 'grab') : '';
		this.setHover(layer?.id || null);
	}

	setHover(id) {
		if (this.hoverId === id) return;
		this.hoverId = id;
		this.refresh();
	}

	/* ---------------- Keyboard ---------------- */

	onKey(e) {
		const layer = this.editor.selected;
		const keys = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Delete', 'Backspace', '+', '=', '-', '[', ']', 'Escape', 'Tab'];
		if (!keys.includes(e.key)) return;
		if (e.key === 'Tab') return;
		if (e.key === 'Escape') {
			this.editor.selectLayer(null);
			return;
		}
		if (!layer || layer.locked) return;
		e.preventDefault();
		const step = e.shiftKey ? 50 : 10;
		const patch = {};
		switch (e.key) {
			case 'ArrowLeft':
				patch.x = layer.x - step;
				break;
			case 'ArrowRight':
				patch.x = layer.x + step;
				break;
			case 'ArrowUp':
				patch.y = layer.y - step;
				break;
			case 'ArrowDown':
				patch.y = layer.y + step;
				break;
			case '+':
			case '=':
			case '-': {
				const k = e.key === '-' ? 0.95 : 1.05;
				if (layer.type === 'text') patch.size = Math.round(Math.max(20, layer.size * k));
				else Object.assign(patch, { w: Math.max(30, layer.w * k), h: Math.max(30, layer.h * k) });
				break;
			}
			case '[':
			case ']':
				patch.rotation = (layer.rotation || 0) + (e.key === '[' ? -5 : 5);
				break;
			case 'Delete':
			case 'Backspace':
				this.editor.deleteLayer(layer.id);
				return;
			default:
		}
		this.editor.updateSelected(patch, { merge: true });
	}

	/* ---------------- Overlay painting ---------------- */

	paint(ctx) {
		const dpr = this.preview.dpr;
		const accent = getComputedStyle(this.editor.root).getPropertyValue('--mv-accent').trim() || '#4F46E5';
		const Z = this.zones;

		// Snap guides.
		ctx.save();
		ctx.strokeStyle = '#EC4899';
		ctx.lineWidth = 1.5 * dpr;
		ctx.setLineDash([5 * dpr, 4 * dpr]);
		for (const g of this.guides) {
			const pts = [];
			const n = 24;
			for (let i = 0; i <= n; i++) {
				const t = i / n;
				pts.push(g.type === 'v' ? this.preview.printToScreen(g.at, t * Z.height) : this.preview.printToScreen(t * Z.width, g.at));
			}
			this.strokePath(ctx, pts);
		}
		ctx.restore();

		const hover = this.hoverId && this.hoverId !== this.editor.selectedId ? this.design.layers.find((l) => l.id === this.hoverId) : null;
		if (hover && !this.drag) {
			ctx.save();
			ctx.strokeStyle = accent;
			ctx.globalAlpha = 0.45;
			ctx.lineWidth = 1.5 * dpr;
			this.outline(ctx, hover);
			ctx.restore();
		}

		const sel = this.editor.selected;
		if (!sel || sel.hidden) return;
		const H = this.handles(sel);
		if (!H) return;
		ctx.save();
		ctx.lineWidth = 3.5 * dpr;
		ctx.strokeStyle = 'rgba(255,255,255,0.9)';
		this.outline(ctx, sel);
		ctx.lineWidth = 1.75 * dpr;
		ctx.strokeStyle = accent;
		this.outline(ctx, sel);

		if (!sel.locked) {
			// Rotate handle stem.
			if (H.rotate.visible && H.topCenter.visible) {
				ctx.beginPath();
				ctx.moveTo(H.topCenter.x, H.topCenter.y);
				ctx.lineTo(H.rotate.x, H.rotate.y);
				ctx.stroke();
				this.dot(ctx, H.rotate.x, H.rotate.y, 7 * dpr, accent, true);
			}
			H.corners.forEach((c) => c.visible && this.dot(ctx, c.x, c.y, 6 * dpr, accent, false));
		}
		ctx.restore();
	}

	outline(ctx, layer) {
		const c = layerCorners(measureCtx, layer);
		const pts = [];
		const n = 16;
		for (let e = 0; e < 4; e++) {
			const a = c[e];
			const b = c[(e + 1) % 4];
			for (let i = 0; i <= n; i++) {
				const t = i / n;
				pts.push(this.preview.printToScreen(a.x + (b.x - a.x) * t, a.y + (b.y - a.y) * t));
			}
		}
		this.strokePath(ctx, pts);
	}

	strokePath(ctx, pts) {
		ctx.beginPath();
		let pen = false;
		for (const p of pts) {
			if (!p || !p.visible) {
				pen = false;
				continue;
			}
			if (pen) ctx.lineTo(p.x, p.y);
			else ctx.moveTo(p.x, p.y);
			pen = true;
		}
		ctx.stroke();
	}

	dot(ctx, x, y, r, accent, filled) {
		ctx.save();
		ctx.setLineDash([]);
		ctx.shadowColor = 'rgba(15,18,30,0.25)';
		ctx.shadowBlur = 4 * this.preview.dpr;
		ctx.beginPath();
		ctx.arc(x, y, r, 0, Math.PI * 2);
		ctx.fillStyle = filled ? accent : '#fff';
		ctx.fill();
		ctx.shadowBlur = 0;
		ctx.lineWidth = 1.75 * this.preview.dpr;
		ctx.strokeStyle = filled ? '#fff' : accent;
		ctx.stroke();
		ctx.restore();
	}

	/* ---------------- Smart placement & warnings ---------------- */

	/**
	 * Finds a free spot for a new w×h item, preferring the side currently shown.
	 *
	 * @param {number} w Width (print px).
	 * @param {number} h Height (print px).
	 * @return {{x:number, y:number}}
	 */
	findFreeSpot(w, h) {
		const Z = this.zones;
		const here = this.preview.view === 'right' ? Z.rightCenterX : Z.leftCenterX;
		const there = here === Z.leftCenterX ? Z.rightCenterX : Z.leftCenterX;
		const boxes = this.design.layers.filter((l) => !l.hidden).map(layerBox);
		const candidates = [
			[here, Z.height / 2],
			[there, Z.height / 2],
			[here, Z.height * 0.3],
			[here, Z.height * 0.72],
			[there, Z.height * 0.3],
			[there, Z.height * 0.72],
			[Z.width / 2, Z.height / 2],
		];
		let best = null;
		for (const [x, y] of candidates) {
			const box = { x0: x - w / 2, y0: Math.max(0, y - h / 2), x1: x + w / 2, y1: Math.min(Z.height, y + h / 2) };
			if (!boxes.some((b) => overlaps(box, b, 24))) return { x, y };
			// Otherwise remember the spot with the least covered area.
			const area = boxes.reduce((sum, b) => sum + Math.max(0, Math.min(box.x1, b.x1) - Math.max(box.x0, b.x0)) * Math.max(0, Math.min(box.y1, b.y1) - Math.max(box.y0, b.y0)), 0);
			if (!best || area < best.area) best = { x, y, area };
		}
		return { x: best.x, y: best.y };
	}

	/**
	 * Print-area warnings for the stage hint.
	 *
	 * @return {string} Message or ''.
	 */
	warning() {
		const Z = this.zones;
		let handle = false;
		for (const l of this.design.layers) {
			if (l.hidden || (l.type === 'text' && !String(l.text).trim())) continue;
			const b = layerBox(l);
			const tol = 4;
			if (b.x0 < -tol || b.y0 < -tol || b.x1 > Z.width + tol || b.y1 > Z.height + tol) {
				return __('Part of your design is outside the print area and will be cut off.', 'mugvio');
			}
			if (b.x0 < Z.handleLeft.w || b.x1 > Z.handleRight.x) handle = true;
		}
		return handle ? __('Part of your design is close to the handle and may be hard to see.', 'mugvio') : '';
	}

	/** Short spoken description of the selected layer position (screen readers). */
	describe(layer) {
		const Z = this.zones;
		const side = layer.x < Z.width / 2 ? __('left side', 'mugvio') : __('right side', 'mugvio');
		return sprintf(__('Selected on the %s', 'mugvio'), side);
	}
}
