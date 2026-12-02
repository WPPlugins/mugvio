/**
 * Mug geometry and print wrap sizes.
 *
 * All print coordinates in a design are expressed in print pixels at PRINT_DPI,
 * so the print file is simply the design rendered at scale 1.
 *
 * @module mugvio/engine/mug-specs
 */

export const PRINT_DPI = 300;

/** Safe distance from every print edge, in inches. */
export const SAFE_MARGIN_IN = 0.125;

/**
 * Distance from each short edge of the wrap that ends up next to the handle, in inches.
 * Content here is hard to see and may be cut by the handle seam.
 */
export const HANDLE_ZONE_IN = 0.4;

/**
 * Default mug sizes. Store owners can override the print width/height per product.
 * Wrap sizes follow common sublimation templates:
 *  - 11 oz: 8.5 × 3.5 in → 2550 × 1050 px
 *  - 15 oz: 8.5 × 4.0 in → 2550 × 1200 px
 */
export const MUG_SIZES = Object.freeze({
	'11oz': Object.freeze({ id: '11oz', diameterIn: 3.25, heightIn: 3.8, printWidthIn: 8.5, printHeightIn: 3.5 }),
	'15oz': Object.freeze({ id: '15oz', diameterIn: 3.4, heightIn: 4.5, printWidthIn: 8.5, printHeightIn: 4.0 }),
});

/**
 * Returns a mug spec, optionally with custom print dimensions.
 *
 * @param {string} size      Size id ('11oz' | '15oz').
 * @param {{printWidthIn?: number, printHeightIn?: number}} [overrides]
 * @return {{id:string, diameterIn:number, heightIn:number, printWidthIn:number, printHeightIn:number}}
 */
export function getMugSpec(size, overrides = {}) {
	const base = MUG_SIZES[size] || MUG_SIZES['11oz'];
	const spec = { ...base };
	if (overrides.printWidthIn > 0) spec.printWidthIn = overrides.printWidthIn;
	if (overrides.printHeightIn > 0) spec.printHeightIn = Math.min(overrides.printHeightIn, spec.heightIn);
	return spec;
}

/** Inches → print pixels. */
export const inToPx = (inches) => Math.round(inches * PRINT_DPI);

/**
 * Print canvas size in pixels.
 *
 * @param {object} spec Mug spec.
 * @return {{width:number, height:number}}
 */
export function printPixels(spec) {
	return { width: inToPx(spec.printWidthIn), height: inToPx(spec.printHeightIn) };
}

/** Circumference of the mug in inches. */
export const circumferenceIn = (spec) => Math.PI * spec.diameterIn;

/**
 * Angle (degrees) of the unprinted gap centred on the handle.
 *
 * @param {object} spec Mug spec.
 * @return {number}
 */
export function handleGapDeg(spec) {
	const c = circumferenceIn(spec);
	return Math.max(0, ((c - spec.printWidthIn) / c) * 360);
}

/**
 * Rectangles (print px) used by guides and warnings.
 *
 * @param {object} spec Mug spec.
 */
export function printZones(spec) {
	const { width, height } = printPixels(spec);
	const m = inToPx(SAFE_MARGIN_IN);
	const hz = inToPx(HANDLE_ZONE_IN);
	return {
		width,
		height,
		safe: { x: m, y: m, w: width - 2 * m, h: height - 2 * m },
		handleLeft: { x: 0, y: 0, w: hz, h: height },
		handleRight: { x: width - hz, y: 0, w: hz, h: height },
		/** Centre of the side shown in the "Left side" / "Right side" views. */
		leftCenterX: width / 4,
		rightCenterX: (width * 3) / 4,
	};
}
