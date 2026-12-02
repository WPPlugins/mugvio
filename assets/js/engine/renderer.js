/**
 * Flat design renderer. The SAME function draws the live preview texture and the 300 DPI print file,
 * so the print file always matches what the shopper saw.
 *
 * @module mugvio/engine/renderer
 */

import { ensureFont, fontReady } from './fonts.js';
import { clipartKey, getImage, loadClipart, loadImage } from './assets.js';
import { drawText, measureText } from './text.js';

/** Recolorable SVG clipart (PNG clipart keeps its own colors). */
export const isSvg = (src) => /\.svg(?:[?#]|$)/i.test(String(src || ''));

const imageKey = (layer) => (layer.type === 'clipart' && isSvg(layer.src) ? clipartKey(layer.src, layer.color) : layer.src);

/**
 * Loads every font and image a design needs.
 *
 * @param {object} design Design.
 * @return {Promise<void>}
 */
export async function ensureAssets(design) {
	const jobs = design.layers.map((layer) => {
		if (layer.type === 'text') return ensureFont(layer.font, layer.bold ? 700 : 400, layer.text).catch(() => {});
		if (layer.type === 'image' && layer.src) return loadImage(layer.src).catch(() => {});
		if (layer.type === 'clipart' && layer.src) return (isSvg(layer.src) ? loadClipart(layer.src, layer.color) : loadImage(layer.src)).catch(() => {});
		return null;
	});
	await Promise.all(jobs);
}

/**
 * Whether all assets of a design are ready for synchronous rendering.
 *
 * @param {object} design Design.
 */
export const assetsReady = (design) =>
	design.layers.every((l) => (l.type === 'text' ? fontReady(l.font, l.bold ? 700 : 400, l.text) : !l.src || getImage(imageKey(l))));

/**
 * Unrotated size of a layer in print pixels.
 *
 * @param {CanvasRenderingContext2D} ctx   Any 2D context (used to measure text).
 * @param {object}                   layer Layer.
 * @return {{w:number, h:number}}
 */
export function layerSize(ctx, layer) {
	if (layer.type === 'text') {
		const m = measureText(ctx, layer);
		return { w: m.width, h: m.height };
	}
	return { w: layer.w, h: layer.h };
}

/**
 * Corners of a layer's rotated box in print pixels (for guides, hit testing, overflow checks).
 *
 * @param {CanvasRenderingContext2D} ctx   Context.
 * @param {object}                   layer Layer.
 * @return {Array<{x:number,y:number}>}
 */
export function layerCorners(ctx, layer) {
	const { w, h } = layerSize(ctx, layer);
	const r = ((layer.rotation || 0) * Math.PI) / 180;
	const c = Math.cos(r);
	const s = Math.sin(r);
	return [
		[-w / 2, -h / 2],
		[w / 2, -h / 2],
		[w / 2, h / 2],
		[-w / 2, h / 2],
	].map(([x, y]) => ({ x: layer.x + x * c - y * s, y: layer.y + x * s + y * c }));
}

/**
 * Builds a clipping path for photo masks, centred at (0, 0).
 *
 * @param {CanvasRenderingContext2D} ctx  Context.
 * @param {'circle'|'rounded'|'heart'} mask Mask shape.
 * @param {number}                   w    Width.
 * @param {number}                   h    Height.
 */
export function maskPath(ctx, mask, w, h) {
	ctx.beginPath();
	if (mask === 'circle') {
		ctx.ellipse(0, 0, w / 2, h / 2, 0, 0, Math.PI * 2);
	} else if (mask === 'rounded') {
		ctx.roundRect(-w / 2, -h / 2, w, h, Math.min(w, h) * 0.12);
	} else if (mask === 'heart') {
		const sx = w / 100;
		const sy = h / 100;
		const p = (x, y) => [(x - 50) * sx, (y - 50) * sy];
		ctx.moveTo(...p(50, 96));
		ctx.bezierCurveTo(...p(18, 74), ...p(0, 55), ...p(0, 33));
		ctx.bezierCurveTo(...p(0, 14), ...p(14, 2), ...p(28, 2));
		ctx.bezierCurveTo(...p(38, 2), ...p(46, 8), ...p(50, 17));
		ctx.bezierCurveTo(...p(54, 8), ...p(62, 2), ...p(72, 2));
		ctx.bezierCurveTo(...p(86, 2), ...p(100, 14), ...p(100, 33));
		ctx.bezierCurveTo(...p(100, 55), ...p(82, 74), ...p(50, 96));
		ctx.closePath();
	} else {
		ctx.rect(-w / 2, -h / 2, w, h);
	}
}

/**
 * Draws one layer centred at its position.
 */
function drawLayer(ctx, layer) {
	ctx.save();
	ctx.translate(layer.x, layer.y);
	if (layer.rotation) ctx.rotate((layer.rotation * Math.PI) / 180);
	ctx.globalAlpha = Math.max(0, Math.min(1, layer.opacity ?? 1));

	if (layer.type === 'text') {
		drawText(ctx, layer);
	} else {
		const img = layer.src ? getImage(imageKey(layer)) : null;
		if (img) {
			if (layer.flipX) ctx.scale(-1, 1);
			if (layer.type === 'image') {
				if (layer.mask && layer.mask !== 'none') {
					maskPath(ctx, layer.mask, layer.w, layer.h);
					ctx.clip();
				}
				const nw = img.naturalWidth || layer.naturalWidth;
				const nh = img.naturalHeight || layer.naturalHeight;
				const c = layer.crop || { x: 0, y: 0, w: 1, h: 1 };
				ctx.drawImage(img, c.x * nw, c.y * nh, c.w * nw, c.h * nh, -layer.w / 2, -layer.h / 2, layer.w, layer.h);
			} else {
				ctx.drawImage(img, -layer.w / 2, -layer.h / 2, layer.w, layer.h);
			}
		}
	}
	ctx.restore();
}

/**
 * Renders a design onto a context (transparent background, no guides, no effects).
 *
 * @param {CanvasRenderingContext2D} ctx    Target context (already cleared).
 * @param {object}                   design Design.
 * @param {{scale?: number}}         [opts] scale = target px per print px.
 */
export function renderDesign(ctx, design, { scale = 1 } = {}) {
	ctx.save();
	ctx.scale(scale, scale);
	ctx.imageSmoothingEnabled = true;
	ctx.imageSmoothingQuality = 'high';
	for (const layer of design.layers) {
		if (!layer.hidden) drawLayer(ctx, layer);
	}
	ctx.restore();
}
