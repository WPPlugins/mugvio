/**
 * Built-in templates (Free). Positions are normalized so a template fits any wrap size:
 *   x: 0–1 of print width (0.25 = centre of the left side, 0.75 = right side)
 *   y: 0–1 of print height
 *   size / w / h: fraction of print height
 *
 * Strings that are shown to shoppers are translatable; sample texts are placeholders
 * the shopper replaces.
 *
 * @module mugvio/editor/templates
 */

import { __ } from './i18n.js';
import { clipartLayer, createDesign, imageLayer, textLayer } from '../engine/design.js';
import { getMugSpec, printPixels } from '../engine/mug-specs.js';

export const PHOTO_PLACEHOLDER = 'mugs/photo-placeholder.svg';

const extra = [];

/**
 * Adds templates (used by extensions). Same shape as getTemplates() entries.
 *
 * @param {Array<object>} list Templates.
 */
export function registerTemplates(list) {
	extra.push(...list);
}

/** @return {Array<{id:string, name:string, layers:Array<object>}>} */
export function getTemplates() {
	const base = [
		{
			id: 'name',
			name: __('Name mug', 'mugvio'),
			layers: [
				{ type: 'text', text: 'Emma', font: 'pacifico', size: 0.3, color: '#1F2937', x: 0.25, y: 0.46 },
				{ type: 'text', text: __('COFFEE FIRST', 'mugvio'), font: 'montserrat', bold: true, size: 0.065, spacing: 300, color: '#6B7280', x: 0.25, y: 0.7 },
				{ type: 'text', text: 'Emma', font: 'pacifico', size: 0.3, color: '#1F2937', x: 0.75, y: 0.5 },
			],
		},
		{
			id: 'photo',
			name: __('Photo mug', 'mugvio'),
			layers: [
				{ type: 'image', src: PHOTO_PLACEHOLDER, naturalWidth: 1200, naturalHeight: 1200, mask: 'circle', w: 0.78, h: 0.78, x: 0.25, y: 0.5, required: true },
				{ type: 'text', text: __('Family', 'mugvio'), font: 'dancing-script', bold: true, size: 0.24, color: '#1F2937', x: 0.75, y: 0.44 },
				{ type: 'text', text: __('IS EVERYTHING', 'mugvio'), font: 'montserrat', bold: true, size: 0.06, spacing: 300, color: '#6B7280', x: 0.75, y: 0.66 },
			],
		},
		{
			id: 'birthday',
			name: __('Birthday', 'mugvio'),
			layers: [
				{ type: 'text', text: __('Happy Birthday', 'mugvio'), font: 'pacifico', size: 0.135, curve: 34, color: '#DB2777', x: 0.25, y: 0.38 },
				{ type: 'text', text: 'SOPHIE', font: 'bebas-neue', size: 0.27, spacing: 80, color: '#1F2937', x: 0.25, y: 0.68 },
				{ type: 'clipart', src: 'celebration/cake.svg', color: '#F59E0B', w: 0.42, h: 0.42, x: 0.75, y: 0.56 },
				{ type: 'clipart', src: 'celebration/balloon.svg', color: '#6366F1', w: 0.26, h: 0.26, x: 0.66, y: 0.3, rotation: -12 },
				{ type: 'clipart', src: 'celebration/star.svg', color: '#F59E0B', w: 0.13, h: 0.13, x: 0.84, y: 0.28 },
			],
		},
		{
			id: 'mothers-day',
			name: __("Mother's Day", 'mugvio'),
			layers: [
				{ type: 'clipart', src: 'love/heart.svg', color: '#E11D48', w: 0.1, h: 0.1, x: 0.25, y: 0.2 },
				{ type: 'text', text: __('Best Mom Ever', 'mugvio'), font: 'pacifico', size: 0.13, curve: 26, color: '#E11D48', x: 0.25, y: 0.46 },
				{ type: 'text', text: __('LOVE YOU ALWAYS', 'mugvio'), font: 'montserrat', bold: true, size: 0.055, spacing: 240, color: '#374151', x: 0.25, y: 0.71 },
				{ type: 'clipart', src: 'nature/flower.svg', color: '#F472B6', w: 0.42, h: 0.42, x: 0.75, y: 0.5 },
			],
		},
		{
			id: 'love',
			name: __('Love', 'mugvio'),
			layers: [
				{ type: 'clipart', src: 'love/hearts.svg', color: '#E11D48', w: 0.5, h: 0.5, x: 0.25, y: 0.5 },
				{ type: 'text', text: __('You & Me', 'mugvio'), font: 'dancing-script', bold: true, size: 0.22, color: '#9F1239', x: 0.75, y: 0.42 },
				{ type: 'text', text: __('FOREVER', 'mugvio'), font: 'montserrat', size: 0.065, spacing: 400, color: '#6B7280', x: 0.75, y: 0.66 },
			],
		},
		{
			id: 'coffee',
			name: __('Coffee quote', 'mugvio'),
			layers: [
				{ type: 'text', text: __('But first,', 'mugvio'), font: 'caveat', bold: true, size: 0.17, color: '#7C5A43', x: 0.25, y: 0.32 },
				{ type: 'text', text: __('COFFEE', 'mugvio'), font: 'bebas-neue', size: 0.36, spacing: 60, color: '#3F2A1D', x: 0.25, y: 0.6 },
				{ type: 'clipart', src: 'coffee/cup.svg', color: '#7C5A43', w: 0.46, h: 0.46, x: 0.75, y: 0.5 },
				{ type: 'clipart', src: 'coffee/bean.svg', color: '#3F2A1D', w: 0.1, h: 0.1, x: 0.87, y: 0.75, rotation: 20 },
			],
		},
	];
	return base.concat(extra);
}

/**
 * Converts a template into a design for a mug size.
 *
 * @param {object} template   Template.
 * @param {string} size       Mug size id.
 * @param {object} urls       { clipart: base URL, assets: base URL of /assets/ }.
 * @param {object} [mug]      Current mug colors to keep.
 * @param {object} [printSize] Product print size overrides.
 */
export function templateToDesign(template, size, urls, mug, printSize) {
	const { width: W, height: H } = printPixels(getMugSpec(size, printSize));
	const design = createDesign(size);
	if (mug) design.mug = { ...mug };
	design.template = template.id;
	design.layers = template.layers.map((t) => {
		const common = { x: t.x * W, y: t.y * H, rotation: t.rotation || 0 };
		if (t.type === 'text') {
			return textLayer({ ...t, ...common, size: Math.round(t.size * H) });
		}
		if (t.type === 'image') {
			return imageLayer({ ...t, ...common, src: urls.assets + t.src, w: t.w * H, h: t.h * H, placeholder: true });
		}
		return clipartLayer({ ...t, ...common, src: urls.clipart + t.src, w: t.w * H, h: t.h * H });
	});
	return design;
}
