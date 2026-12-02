/**
 * Image and clipart cache shared by the preview and the print renderer.
 *
 * @module mugvio/engine/assets
 */

const images = new Map();
const svgText = new Map();

/**
 * Loads an image once and caches it.
 *
 * @param {string} url Image URL (same origin, blob: or data:).
 * @return {Promise<HTMLImageElement>}
 */
export function loadImage(url) {
	if (!images.has(url)) {
		images.set(
			url,
			new Promise((resolve, reject) => {
				const img = new Image();
				img.decoding = 'async';
				img.onload = () => resolve(img);
				img.onerror = () => {
					images.delete(url);
					reject(new Error(`Image failed to load: ${url}`));
				};
				img.src = url;
			}).then((img) => {
				ready.set(url, img);
				return img;
			})
		);
	}
	return images.get(url);
}

/** Images that finished loading, for synchronous rendering. */
const ready = new Map();

/**
 * Returns an already loaded image, or null.
 *
 * @param {string} url Image URL.
 * @return {HTMLImageElement|null}
 */
export const getImage = (url) => ready.get(url) || null;

/** Cache key of a recolored clipart. */
export const clipartKey = (url, color) => `${url}#${color || ''}`;

/**
 * Loads an SVG clipart and recolors every `currentColor` with `color`.
 *
 * @param {string} url   SVG URL.
 * @param {string} color CSS hex color.
 * @return {Promise<HTMLImageElement>}
 */
export async function loadClipart(url, color) {
	const key = clipartKey(url, color);
	if (ready.has(key)) return ready.get(key);
	if (!svgText.has(url)) {
		svgText.set(
			url,
			fetch(url, { credentials: 'same-origin' }).then((r) => {
				if (!r.ok) throw new Error(`Clipart failed to load: ${url}`);
				return r.text();
			})
		);
	}
	const text = await svgText.get(url);
	const safeColor = /^#[0-9a-f]{3,8}$/i.test(color || '') ? color : '#000000';
	const svg = text.replace(/currentColor/g, safeColor);
	const dataUrl = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
	const img = await loadImage(dataUrl);
	ready.set(key, img);
	return img;
}
