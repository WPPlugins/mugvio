/**
 * Renders a mug image of a design (used for cart, checkout, order and email thumbnails).
 *
 * @module mugvio/engine/thumbnail
 */

import { getMugSpec, printPixels } from './mug-specs.js';
import { ensureAssets, renderDesign } from './renderer.js';
import { MugPreview } from './mug-preview.js';

/**
 * @param {object} design Design.
 * @param {object} [opts]
 * @param {number} [opts.size=600]          Square size in px.
 * @param {'left'|'right'} [opts.view]      Side to show.
 * @param {string} [opts.background]        Fill color (JPEG has no transparency).
 * @param {object} [opts.printSize]         Product print size overrides.
 * @return {Promise<Blob>} JPEG blob.
 */
export async function renderMugThumbnail(design, { size = 600, view = 'left', background = '#F4F4F6', printSize } = {}) {
	await ensureAssets(design);
	const spec = getMugSpec(design.size, printSize);
	const { width, height } = printPixels(spec);
	const tex = document.createElement('canvas');
	const scale = Math.min(1, 1400 / width);
	tex.width = Math.round(width * scale);
	tex.height = Math.round(height * scale);
	renderDesign(tex.getContext('2d'), design, { scale });

	const mugCanvas = document.createElement('canvas');
	const preview = new MugPreview(mugCanvas, { size: { width: size, height: size }, reducedMotion: true });
	preview.setSpec(spec);
	preview.setColors(design.mug);
	preview.setTexture(tex);
	preview.view = view;
	preview.renderNow();

	const out = document.createElement('canvas');
	out.width = size;
	out.height = size;
	const ctx = out.getContext('2d');
	const g = ctx.createRadialGradient(size / 2, size * 0.4, 0, size / 2, size * 0.4, size * 0.75);
	g.addColorStop(0, '#FFFFFF');
	g.addColorStop(1, background);
	ctx.fillStyle = g;
	ctx.fillRect(0, 0, size, size);
	ctx.drawImage(mugCanvas, 0, 0);
	preview.destroy();
	return new Promise((resolve, reject) => out.toBlob((b) => (b ? resolve(b) : reject(new Error('thumbnail'))), 'image/jpeg', 0.9));
}
