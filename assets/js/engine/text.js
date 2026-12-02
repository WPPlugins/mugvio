/**
 * Text layout and drawing (straight multi-line text and curved text).
 *
 * Sizes are in print pixels. Letter spacing is in 1/1000 em (like design tools).
 * Curve goes from -100 (smile) to 100 (arch); 0 = straight.
 *
 * @module mugvio/engine/text
 */

import { familyFor, getFont, resolveWeight } from './fonts.js';

export const LINE_HEIGHT = 1.2;
/** Largest arc (radians) used at curve = ±100. */
const MAX_ARC = Math.PI * 1.5;

const nativeSpacing = typeof CanvasRenderingContext2D !== 'undefined' && 'letterSpacing' in CanvasRenderingContext2D.prototype;

/**
 * CSS font shorthand for a text layer.
 *
 * @param {object} layer Text layer.
 * @return {string}
 */
export function fontString(layer) {
	const font = getFont(layer.font);
	const weight = layer.bold ? resolveWeight(font, 700) : resolveWeight(font, 400);
	// When the font has no bold file, ask for 700 anyway so the browser synthesizes it.
	const cssWeight = layer.bold ? 700 : weight;
	return `${layer.italic ? 'italic ' : ''}${cssWeight} ${Math.max(1, layer.size)}px "${familyFor(layer.font)}", sans-serif`;
}

const spacingPx = (layer) => ((layer.spacing || 0) / 1000) * layer.size;

/**
 * Applies the font and returns a function measuring one string with letter spacing.
 *
 * @param {CanvasRenderingContext2D} ctx   Context.
 * @param {object}                   layer Text layer.
 */
function prepare(ctx, layer) {
	ctx.font = fontString(layer);
	const sp = spacingPx(layer);
	if (nativeSpacing) ctx.letterSpacing = '0px';
	const measure = (str) => {
		if (!str) return 0;
		const chars = [...str];
		return ctx.measureText(str).width + sp * (chars.length - 1);
	};
	return { sp, measure };
}

/**
 * Lines of a text layer (curved text is always one line).
 *
 * @param {object} layer Text layer.
 * @return {string[]}
 */
export function textLines(layer) {
	const text = String(layer.text ?? '');
	if (layer.curve) return [text.replace(/\s*\n\s*/g, ' ')];
	return text.split('\n');
}

/**
 * Measures a text layer. The returned box is centred on the layer position.
 *
 * @param {CanvasRenderingContext2D} ctx   Context.
 * @param {object}                   layer Text layer.
 * @return {{width:number, height:number, lines:Array<{text:string,width:number}>, lineHeight:number, curve?:object}}
 */
export function measureText(ctx, layer) {
	ctx.save();
	const { measure, sp } = prepare(ctx, layer);
	const lineHeight = layer.size * LINE_HEIGHT;
	const lines = textLines(layer).map((t) => ({ text: t, width: measure(t) }));
	let result;
	if (layer.curve) {
		result = measureCurved(ctx, layer, lines[0].text, sp);
	} else {
		const width = Math.max(layer.size * 0.3, ...lines.map((l) => l.width));
		result = { width, height: lines.length * lineHeight, lines, lineHeight };
	}
	ctx.restore();
	return result;
}

/**
 * Glyph placement on an arc.
 */
function measureCurved(ctx, layer, text, sp) {
	const chars = [...text];
	const widths = chars.map((c) => ctx.measureText(c).width);
	const total = widths.reduce((a, b) => a + b, 0) + sp * Math.max(0, chars.length - 1);
	const amount = Math.max(-100, Math.min(100, layer.curve)) / 100;
	const arc = Math.max(0.0001, Math.abs(amount) * MAX_ARC);
	const radius = Math.max(total / arc, layer.size * 0.6);
	const dir = amount > 0 ? 1 : -1; // 1 = arch (centre below), -1 = smile (centre above).
	const half = layer.size * 0.5;

	let s = -total / 2;
	const glyphs = chars.map((ch, i) => {
		const mid = s + widths[i] / 2;
		s += widths[i] + sp;
		const theta = mid / radius;
		return {
			ch,
			x: radius * Math.sin(theta),
			y: dir * (radius - radius * Math.cos(theta)),
			rot: dir * theta,
		};
	});

	// Bounding box of rotated glyph boxes.
	let minX = Infinity;
	let minY = Infinity;
	let maxX = -Infinity;
	let maxY = -Infinity;
	glyphs.forEach((g, i) => {
		const hw = widths[i] / 2;
		const c = Math.cos(g.rot);
		const sn = Math.sin(g.rot);
		[
			[-hw, -half],
			[hw, -half],
			[hw, half],
			[-hw, half],
		].forEach(([px, py]) => {
			const x = g.x + px * c - py * sn;
			const y = g.y + px * sn + py * c;
			minX = Math.min(minX, x);
			maxX = Math.max(maxX, x);
			minY = Math.min(minY, y);
			maxY = Math.max(maxY, y);
		});
	});
	if (!glyphs.length) {
		minX = maxX = minY = maxY = 0;
	}
	const cx = (minX + maxX) / 2;
	const cy = (minY + maxY) / 2;
	glyphs.forEach((g) => {
		g.x -= cx;
		g.y -= cy;
	});
	const width = Math.max(layer.size * 0.3, maxX - minX);
	const height = Math.max(layer.size, maxY - minY);
	return { width, height, lines: [{ text, width: total }], lineHeight: layer.size * LINE_HEIGHT, curve: { glyphs } };
}

/**
 * Draws a text layer centred at (0, 0) of the current transform.
 *
 * @param {CanvasRenderingContext2D} ctx   Context.
 * @param {object}                   layer Text layer.
 * @param {object}                   [metrics] Result of measureText().
 */
export function drawText(ctx, layer, metrics = measureText(ctx, layer)) {
	ctx.save();
	const { measure, sp } = prepare(ctx, layer);
	ctx.fillStyle = layer.color || '#111111';
	ctx.textBaseline = 'middle';

	if (metrics.curve) {
		ctx.textAlign = 'center';
		metrics.curve.glyphs.forEach((g) => {
			ctx.save();
			ctx.translate(g.x, g.y);
			ctx.rotate(g.rot);
			ctx.fillText(g.ch, 0, 0);
			ctx.restore();
		});
		ctx.restore();
		return;
	}

	const { lines, lineHeight, width } = metrics;
	const top = -metrics.height / 2 + lineHeight / 2;
	lines.forEach((line, i) => {
		const y = top + i * lineHeight;
		let x;
		if (layer.align === 'left') x = -width / 2;
		else if (layer.align === 'right') x = width / 2 - line.width;
		else x = -line.width / 2;
		drawSpaced(ctx, line.text, x, y, sp, measure);
	});
	ctx.restore();
}

/**
 * Draws a string left-aligned at x with letter spacing.
 */
function drawSpaced(ctx, text, x, y, sp, measure) {
	ctx.textAlign = 'left';
	if (!sp) {
		ctx.fillText(text, x, y);
		return;
	}
	if (nativeSpacing) {
		ctx.letterSpacing = `${sp}px`;
		ctx.fillText(text, x, y);
		ctx.letterSpacing = '0px';
		return;
	}
	let cx = x;
	for (const ch of text) {
		ctx.fillText(ch, cx, y);
		cx += measure(ch) + sp;
	}
}
