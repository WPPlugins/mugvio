/**
 * In-house UI icons (24 px grid, 1.75 px stroke). Returned as SVG markup strings;
 * all are decorative (aria-hidden) — buttons carry their own accessible labels.
 *
 * @module mugvio/editor/icons
 */

const wrap = (body, extra = '') =>
	`<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"${extra}>${body}</svg>`;

export const icons = {
	undo: wrap('<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>'),
	redo: wrap('<path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/>'),
	reset: wrap('<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>'),
	templates: wrap('<rect x="3" y="3" width="7.5" height="9" rx="2"/><rect x="13.5" y="3" width="7.5" height="5" rx="2"/><rect x="13.5" y="11" width="7.5" height="10" rx="2"/><rect x="3" y="15" width="7.5" height="6" rx="2"/>'),
	text: wrap('<path d="M5 6V4.5h14V6"/><path d="M12 4.5v15"/><path d="M9 19.5h6"/>'),
	photo: wrap('<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="9.5" r="1.75"/><path d="m21 15.5-4.6-4.6a1.5 1.5 0 0 0-2.1 0L5 20"/>'),
	clipart: wrap('<path d="M12 3.5c.6 3.6 2.4 5.4 6 6-3.6.6-5.4 2.4-6 6-.6-3.6-2.4-5.4-6-6 3.6-.6 5.4-2.4 6-6Z"/><path d="M18.5 15.5c.3 1.6 1 2.3 2.5 2.5-1.5.2-2.2.9-2.5 2.5-.3-1.6-1-2.3-2.5-2.5 1.5-.2 2.2-.9 2.5-2.5Z"/>'),
	mug: wrap('<path d="M4.5 7h11v8.5A4.5 4.5 0 0 1 11 20H9a4.5 4.5 0 0 1-4.5-4.5Z"/><path d="M15.5 9.5h1.5a2.5 2.5 0 0 1 0 5h-1.5"/><path d="M8 3.5c-.6.8.6 1.2 0 2M11.5 3.5c-.6.8.6 1.2 0 2"/>'),
	eye: wrap('<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/>'),
	eyeOff: wrap('<path d="M3 3l18 18"/><path d="M10.6 5.6A9.8 9.8 0 0 1 12 5.5C18 5.5 21.5 12 21.5 12a17 17 0 0 1-2.4 3.3M6.2 6.6C3.9 8.2 2.5 12 2.5 12S6 18.5 12 18.5c1.6 0 3-.4 4.2-1.1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>'),
	trash: wrap('<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M5.5 7l1 12a2 2 0 0 0 2 1.8h7a2 2 0 0 0 2-1.8l1-12"/><path d="M9 7V4.5h6V7"/>'),
	duplicate: wrap('<rect x="8" y="8" width="12" height="12" rx="2.5"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>'),
	plus: wrap('<path d="M12 5v14M5 12h14"/>'),
	check: wrap('<path d="m5 12.5 4.5 4.5L19 7.5"/>', ' stroke-width="2.5"'),
	warning: wrap('<path d="M10.3 4.2 2.8 17.5A2 2 0 0 0 4.5 20.5h15a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0Z"/><path d="M12 9.5v4M12 17h.01"/>'),
	info: wrap('<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'),
	upload: wrap('<path d="M12 15.5V4"/><path d="m7 8.5 5-4.5 5 4.5"/><path d="M4 15v2.5A2.5 2.5 0 0 0 6.5 20h11a2.5 2.5 0 0 0 2.5-2.5V15"/>'),
	download: wrap('<path d="M12 4v11.5"/><path d="m7 11 5 4.5 5-4.5"/><path d="M4 15v2.5A2.5 2.5 0 0 0 6.5 20h11a2.5 2.5 0 0 0 2.5-2.5V15"/>'),
	saved: wrap('<path d="M7 18.5h10a4.5 4.5 0 0 0 .6-9 6 6 0 0 0-11.5 1.6A3.8 3.8 0 0 0 7 18.5Z"/><path d="m9.5 13.5 2 2 3.5-3.5"/>'),
	alignLeft: wrap('<path d="M4 6h16M4 10h10M4 14h16M4 18h10"/>'),
	alignCenter: wrap('<path d="M4 6h16M7 10h10M4 14h16M7 18h10"/>'),
	alignRight: wrap('<path d="M4 6h16M10 10h10M4 14h16M10 18h10"/>'),
	bold: wrap('<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z"/>', ' stroke-width="2.2"'),
	italic: wrap('<path d="M14 5h-4M14 19h-4M14.5 5l-5 14"/>'),
	curve: wrap('<path d="M4 16c4-7 12-7 16 0"/><circle cx="4" cy="16" r="1.4"/><circle cx="20" cy="16" r="1.4"/>'),
	spacing: wrap('<path d="M4 4v16M20 4v16"/><path d="M9 12h6M9 12l2-2M9 12l2 2M15 12l-2-2M15 12l-2 2"/>'),
	size: wrap('<path d="M4 7V5h10v2M9 5v14M7 19h4"/><path d="M14 12v-1.5h6V12M17 10.5V19M15.5 19h3"/>'),
	rotate: wrap('<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 5v6h-6"/>'),
	zoom: wrap('<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M11 8.5v5M8.5 11h5"/>'),
	crop: wrap('<path d="M6 2v14a2 2 0 0 0 2 2h14"/><path d="M2 6h14a2 2 0 0 1 2 2v14"/>'),
	lock: wrap('<rect x="5" y="11" width="14" height="9.5" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>'),
	forward: wrap('<rect x="8" y="8" width="12" height="12" rx="2.5" fill="currentColor" fill-opacity=".18"/><path d="M4 14V6a2 2 0 0 1 2-2h8"/><path d="M14 12V8.5M12 10.5l2-2 2 2"/>'),
	backward: wrap('<rect x="4" y="4" width="12" height="12" rx="2.5" fill="currentColor" fill-opacity=".18"/><path d="M20 10v8a2 2 0 0 1-2 2h-8"/><path d="M10 8v3.5M8 9.5l2 2 2-2"/>'),
	close: wrap('<path d="M6 6l12 12M18 6 6 18"/>'),
	offline: wrap('<path d="M3 3l18 18"/><path d="M8.5 16.5a5 5 0 0 1 7 0M5 13a10 10 0 0 1 4-2.4M19 13a10 10 0 0 0-2.3-1.7M2 9.5a15 15 0 0 1 4.5-2.8M22 9.5A15 15 0 0 0 11 5.6"/><path d="M12 20h.01"/>'),
};

/**
 * Small mug glyph filled with the given colors (used on mug style cards).
 *
 * @param {string} body   Body color.
 * @param {string} inside Inside color.
 * @param {string} handle Handle color.
 */
export function mugGlyph(body, inside, handle) {
	return `<svg class="mv-card__mug" viewBox="0 0 34 34" aria-hidden="true" focusable="false">
		<path d="M25 12.5h2.2a3.8 3.8 0 0 1 0 7.6H25" fill="none" stroke="${handle}" stroke-width="3.2" stroke-linecap="round"/>
		<path d="M25 12.5h2.2a3.8 3.8 0 0 1 0 7.6H25" fill="none" stroke="rgba(0,0,0,.18)" stroke-width="3.2" stroke-linecap="round" stroke-dasharray="0 0"/>
		<rect x="5" y="8" width="20" height="21" rx="3.5" fill="${body}" stroke="rgba(0,0,0,.14)"/>
		<ellipse cx="15" cy="8.5" rx="10" ry="2.6" fill="${inside}" stroke="rgba(0,0,0,.14)"/>
	</svg>`;
}
