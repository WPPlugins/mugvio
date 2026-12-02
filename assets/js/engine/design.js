/**
 * Design document model.
 *
 * A design is plain JSON so it can be stored with the cart item / order and re-rendered later:
 * {
 *   v: 1,
 *   size: '11oz',
 *   mug: { body: '#F6F6F4', inside: '#F6F6F4', handle: '#F6F6F4' },
 *   layers: [ TextLayer | ImageLayer | ClipartLayer ]   // bottom → top
 * }
 * Positions (x, y = layer centre), sizes and font sizes are in print pixels (300 DPI).
 *
 * @module mugvio/engine/design
 */

import { getMugSpec, printPixels } from './mug-specs.js';

export const DESIGN_VERSION = 1;

export const MUG_WHITE = '#F6F6F4';
export const MUG_BLACK = '#1C1C1F';

let counter = 0;
/** Short unique layer id. */
export const newId = (prefix = 'l') => `${prefix}${Date.now().toString(36)}${(counter++).toString(36)}`;

/**
 * Empty design for a mug size.
 *
 * @param {string} [size='11oz']
 */
export function createDesign(size = '11oz') {
	return { v: DESIGN_VERSION, size, mug: { body: MUG_WHITE, inside: MUG_WHITE, handle: MUG_WHITE }, layers: [] };
}

const base = (type, props) => ({ id: newId(type[0]), type, x: 0, y: 0, rotation: 0, opacity: 1, hidden: false, locked: false, ...props });

/**
 * Text layer factory.
 *
 * @param {object} props Overrides.
 */
export const textLayer = (props = {}) =>
	base('text', {
		text: 'Your text',
		font: 'montserrat',
		size: 160,
		color: '#1F2937',
		align: 'center',
		bold: false,
		italic: false,
		spacing: 0,
		curve: 0,
		maxChars: 0,
		required: false,
		...props,
	});

/**
 * Photo layer factory. `crop` is normalized (0–1) in the source image.
 *
 * @param {object} props Overrides; needs src, naturalWidth, naturalHeight.
 */
export const imageLayer = (props = {}) =>
	base('image', {
		src: '',
		naturalWidth: 1,
		naturalHeight: 1,
		w: 600,
		h: 600,
		crop: { x: 0, y: 0, w: 1, h: 1 },
		flipX: false,
		mask: 'none', // none | circle | rounded | heart
		required: false,
		...props,
	});

/**
 * Clipart layer factory.
 *
 * @param {object} props Overrides; needs src.
 */
export const clipartLayer = (props = {}) => base('clipart', { src: '', color: '#E11D48', w: 300, h: 300, flipX: false, ...props });

/** Deep copy of a design (designs are plain JSON). */
export const cloneDesign = (design) => JSON.parse(JSON.stringify(design));

/**
 * Print size of a design in pixels.
 *
 * @param {object} design Design.
 * @param {object} [overrides] Print size overrides from the product.
 */
export const designPixels = (design, overrides) => printPixels(getMugSpec(design.size, overrides));

/**
 * Effective print resolution of a photo layer in DPI.
 *
 * @param {object} layer Image layer.
 * @return {number}
 */
export function imageDpi(layer) {
	const srcW = layer.naturalWidth * layer.crop.w;
	const srcH = layer.naturalHeight * layer.crop.h;
	// Print pixels are 300 DPI: source px per print px × 300.
	return Math.round(Math.min(srcW / layer.w, srcH / layer.h) * 300);
}

/**
 * Print quality bucket for a DPI value.
 *
 * @param {number} dpi DPI.
 * @return {'good'|'fair'|'poor'}
 */
export const qualityFor = (dpi) => (dpi >= 250 ? 'good' : dpi >= 150 ? 'fair' : 'poor');
