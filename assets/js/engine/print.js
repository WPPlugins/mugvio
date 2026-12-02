/**
 * Print file generation: a flat, transparent PNG in the exact wrap size of the mug,
 * tagged as 300 DPI. Uses the same renderer as the live preview; no preview effects.
 *
 * @module mugvio/engine/print
 */

import { PRINT_DPI, getMugSpec, printPixels } from './mug-specs.js';
import { ensureAssets, renderDesign } from './renderer.js';

/**
 * Renders the print file into a canvas (full resolution, transparent).
 *
 * @param {object} design           Design.
 * @param {object} [opts]
 * @param {object} [opts.printSize] Product overrides {printWidthIn, printHeightIn}.
 * @return {Promise<HTMLCanvasElement>}
 */
export async function renderPrintCanvas(design, { printSize } = {}) {
	await ensureAssets(design);
	const { width, height } = printPixels(getMugSpec(design.size, printSize));
	const canvas = document.createElement('canvas');
	canvas.width = width;
	canvas.height = height;
	renderDesign(canvas.getContext('2d'), design, { scale: 1 });
	return canvas;
}

/**
 * Renders the print file.
 *
 * @param {object} design             Design.
 * @param {object} [opts]
 * @param {object} [opts.printSize]   Product overrides {printWidthIn, printHeightIn}.
 * @param {number} [opts.scale=1]     1 = full print resolution (smaller values for thumbnails).
 * @param {string} [opts.type]        'image/png' (default) or 'image/webp' / 'image/jpeg' for previews.
 * @return {Promise<Blob>}
 */
export async function renderPrintFile(design, { printSize, scale = 1, type = 'image/png' } = {}) {
	await ensureAssets(design);
	const { width, height } = printPixels(getMugSpec(design.size, printSize));
	const canvas = document.createElement('canvas');
	canvas.width = Math.round(width * scale);
	canvas.height = Math.round(height * scale);
	const ctx = canvas.getContext('2d');
	renderDesign(ctx, design, { scale });
	const blob = await new Promise((resolve, reject) =>
		canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Could not create the print file.'))), type, 0.92)
	);
	return type === 'image/png' && scale === 1 ? setPngDpi(blob, PRINT_DPI) : blob;
}

/* ---------- PNG pHYs chunk (DPI metadata) ---------- */

const CRC_TABLE = (() => {
	const t = new Uint32Array(256);
	for (let n = 0; n < 256; n++) {
		let c = n;
		for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
		t[n] = c >>> 0;
	}
	return t;
})();

function crc32(bytes) {
	let c = 0xffffffff;
	for (let i = 0; i < bytes.length; i++) c = CRC_TABLE[(c ^ bytes[i]) & 0xff] ^ (c >>> 8);
	return (c ^ 0xffffffff) >>> 0;
}

/**
 * Inserts (or replaces) the pHYs chunk so print software reads the correct DPI.
 *
 * @param {Blob}   blob PNG blob.
 * @param {number} dpi  Dots per inch.
 * @return {Promise<Blob>}
 */
export async function setPngDpi(blob, dpi) {
	const src = new Uint8Array(await blob.arrayBuffer());
	const view = new DataView(src.buffer);
	const ppm = Math.round(dpi / 0.0254);

	const chunk = new Uint8Array(21);
	const cv = new DataView(chunk.buffer);
	cv.setUint32(0, 9);
	chunk.set([0x70, 0x48, 0x59, 0x73], 4); // "pHYs"
	cv.setUint32(8, ppm);
	cv.setUint32(12, ppm);
	chunk[16] = 1; // unit: metre
	cv.setUint32(17, crc32(chunk.subarray(4, 17)));

	const parts = [src.subarray(0, 8)];
	let offset = 8;
	let inserted = false;
	while (offset < src.length) {
		const len = view.getUint32(offset);
		const type = String.fromCharCode(...src.subarray(offset + 4, offset + 8));
		const end = offset + 12 + len;
		if (type !== 'pHYs') parts.push(src.subarray(offset, end));
		if (type === 'IHDR' && !inserted) {
			parts.push(chunk);
			inserted = true;
		}
		offset = end;
	}
	return new Blob(parts, { type: 'image/png' });
}
