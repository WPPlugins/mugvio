/**
 * Font catalog and lazy font loading.
 *
 * Fonts are bundled WOFF2 files (OFL), split into unicode subsets. Only the subsets needed by
 * the text being drawn are downloaded (the Latin subset is always loaded first). Large CJK fonts
 * keep their subset list in a separate file (`facesUrl`) that is fetched on first use.
 * Each font is registered under a private family name (`Mugvio <id>`) so it never clashes
 * with theme fonts.
 *
 * @module mugvio/engine/fonts
 */

let catalog = [];
let baseUrl = '';
const byId = new Map();
const faceLoads = new Map(); // file → Promise
const faceDone = new Set(); // files loaded (or failed for good)
const faceLists = new Map(); // font id → Promise (facesUrl fetch)
const rangeCache = new Map();

/**
 * Sets the catalog (contents of assets/fonts/fonts.json) and the folder URL of the font files.
 *
 * @param {Array<object>} fonts   Font list.
 * @param {string}        fontUrl Base URL ending with a slash.
 */
export function setFontCatalog(fonts, fontUrl) {
	catalog = Array.isArray(fonts) ? fonts.map((f) => ({ ...f, faces: [...(f.faces || [])] })) : [];
	baseUrl = fontUrl;
	byId.clear();
	rangeCache.clear();
	catalog.forEach((f) => byId.set(f.id, f));
}

/** @return {Array<object>} All fonts. */
export const getFonts = () => catalog;

/** @return {object|undefined} One font. */
export const getFont = (id) => byId.get(id);

/** CSS family name used for a font id. */
export const familyFor = (id) => `Mugvio ${id}`;

/**
 * Picks the closest available weight.
 *
 * @param {object} font   Font entry.
 * @param {number} weight Wanted weight.
 * @return {number}
 */
export function resolveWeight(font, weight) {
	if (!font || !font.weights.length) return 400;
	return font.weights.reduce((best, w) => (Math.abs(w - weight) < Math.abs(best - weight) ? w : best), font.weights[0]);
}

/**
 * Parses "U+0100-02BA,U+02BD" into [[0x100, 0x2ba], [0x2bd, 0x2bd]].
 *
 * @param {string} range CSS unicode-range.
 * @return {Array<[number, number]>}
 */
function parseRange(range) {
	if (!rangeCache.has(range)) {
		rangeCache.set(
			range,
			String(range)
				.split(',')
				.map((part) => part.trim().replace(/^U\+/i, ''))
				.filter(Boolean)
				.map((part) => {
					const [a, b] = part.split('-');
					const start = parseInt(a.replace(/\?/g, '0'), 16);
					const end = b ? parseInt(b, 16) : parseInt(a.replace(/\?/g, 'F'), 16);
					return [start, end];
				})
		);
	}
	return rangeCache.get(range);
}

const codepoints = (text) =>
	[...String(text || '')]
		.filter((ch) => !/\s/.test(ch))
		.map((ch) => ch.codePointAt(0))
		.filter((cp) => cp >= 0x20);

const covers = (face, cp) => parseRange(face.unicodeRange).some(([a, b]) => cp >= a && cp <= b);

/** Whether a font has a lazily fetched face list that is not loaded yet. */
const pendingList = (font) => font.facesUrl && !font.fullFaces;

function loadFaceList(font) {
	if (!pendingList(font)) return Promise.resolve();
	if (!faceLists.has(font.id)) {
		faceLists.set(
			font.id,
			fetch(baseUrl + font.facesUrl, { credentials: 'same-origin' })
				.then((r) => (r.ok ? r.json() : Promise.reject(new Error('faces'))))
				.then((faces) => {
					font.faces = faces;
					font.fullFaces = true;
				})
				.catch(() => {
					faceLists.delete(font.id);
				})
		);
	}
	return faceLists.get(font.id);
}

/** Faces of a weight needed to draw `text` (Latin is always included). */
function neededFaces(font, weight, text) {
	const faces = font.faces.filter((f) => f.weight === weight);
	const cps = codepoints(text);
	return faces.filter((f) => f.subset === 'latin' || cps.some((cp) => covers(f, cp)));
}

function loadFace(font, face) {
	if (!faceLoads.has(face.file)) {
		const url = /^(https?:)?\/\//.test(face.file) ? face.file : baseUrl + face.file;
		const format = face.format || 'woff2';
		const ff = new FontFace(familyFor(font.id), `url(${url}) format("${format}")`, {
			weight: String(face.weight),
			style: 'normal',
			unicodeRange: face.unicodeRange,
			display: 'swap',
		});
		document.fonts.add(ff);
		faceLoads.set(
			face.file,
			ff.load().then(
				() => faceDone.add(face.file),
				(err) => {
					faceLoads.delete(face.file);
					throw err;
				}
			)
		);
	}
	return faceLoads.get(face.file);
}

/**
 * Loads the subsets of a font weight needed for `text`.
 *
 * @param {string} id       Font id.
 * @param {number} [weight] Weight (400).
 * @param {string} [text]   Text that will be drawn.
 * @return {Promise<void>}
 */
export async function ensureFont(id, weight = 400, text = '') {
	const font = byId.get(id);
	if (!font || typeof FontFace === 'undefined') return;
	const w = resolveWeight(font, weight);
	if (pendingList(font) && codepoints(text).some((cp) => cp > 0x24f)) await loadFaceList(font);
	await Promise.all(neededFaces(font, w, text).map((f) => loadFace(font, f)));
}

/**
 * Whether everything needed to draw `text` with a font is loaded.
 *
 * @param {string} id       Font id.
 * @param {number} [weight] Weight.
 * @param {string} [text]   Text.
 * @return {boolean}
 */
export function fontReady(id, weight = 400, text = '') {
	const font = byId.get(id);
	if (!font || typeof FontFace === 'undefined') return true;
	if (pendingList(font) && codepoints(text).some((cp) => cp > 0x24f)) return false;
	return neededFaces(font, resolveWeight(font, weight), text).every((f) => faceDone.has(f.file));
}

/**
 * Characters of `text` that the font cannot display (whitespace ignored).
 * For fonts whose full subset list is not loaded yet, nothing is reported.
 *
 * @param {string} id   Font id.
 * @param {string} text Text to check.
 * @return {string[]} Unique unsupported characters.
 */
export function unsupportedChars(id, text) {
	const font = byId.get(id);
	if (!font || pendingList(font)) return [];
	const missing = new Set();
	for (const ch of String(text)) {
		const cp = ch.codePointAt(0);
		if (/\s/.test(ch) || cp < 0x20) continue;
		if (!font.faces.some((f) => covers(f, cp))) missing.add(ch);
	}
	return [...missing];
}
