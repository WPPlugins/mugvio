/**
 * Thin wrapper around wp.i18n so editor modules also work outside WordPress (local demo).
 * Calls keep the `__( 'Text', 'mugvio' )` shape so `wp i18n make-pot` extracts them.
 *
 * @module mugvio/editor/i18n
 */

const wpI18n = typeof window !== 'undefined' && window.wp && window.wp.i18n ? window.wp.i18n : null;

/** Translate. */
export const __ = (text, domain) => (wpI18n ? wpI18n.__(text, domain) : text);

/** Translate with plural forms. */
export const _n = (single, plural, number, domain) => (wpI18n ? wpI18n._n(single, plural, number, domain) : number === 1 ? single : plural);

/** Translate with context. */
export const _x = (text, context, domain) => (wpI18n ? wpI18n._x(text, context, domain) : text);

/** Minimal sprintf supporting %s, %d and %1$s style placeholders. */
export function sprintf(format, ...args) {
	if (wpI18n && wpI18n.sprintf) return wpI18n.sprintf(format, ...args);
	let i = 0;
	return String(format).replace(/%(?:(\d+)\$)?([sd])/g, (_, pos, type) => {
		const value = pos ? args[Number(pos) - 1] : args[i++];
		return type === 'd' ? String(parseInt(value, 10)) : String(value);
	});
}

/** Escapes text for safe insertion into HTML. */
export const esc = (value) =>
	String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
