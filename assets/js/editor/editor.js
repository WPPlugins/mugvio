/**
 * Mugvio "Design your mug" editor.
 *
 * Builds the editor UI inside a root element, keeps the design document, and renders it
 * live on the 2D mug preview. Accessible (keyboard, labels, live region) and mobile-first
 * (bottom sheet below 768 px).
 *
 * @module mugvio/editor/editor
 */

import {
	MugPreview,
	MUG_BLACK,
	MUG_WHITE,
	cloneDesign,
	clipartLayer,
	ensureAssets,
	getFont,
	getFonts,
	getMugSpec,
	imageDpi,
	imageLayer,
	luminance,
	printPixels,
	qualityFor,
	renderDesign,
	setFontCatalog,
	textLayer,
	unsupportedChars,
	ensureFont,
	familyFor,
	assetsReady,
	DESIGN_VERSION,
} from '../engine/index.js';
import { icons, mugGlyph } from './icons.js';
import { __, _x, esc, sprintf } from './i18n.js';
import { getTemplates, templateToDesign } from './templates.js';
import { CanvasTools } from './canvas-tools.js';
import { isSvg } from '../engine/renderer.js';
import { prepareImage } from './image-prep.js';

export const TEXT_COLORS = ['#1F2937', '#FFFFFF', '#E11D48', '#DB2777', '#F59E0B', '#16A34A', '#2563EB', '#7C3AED', '#7C5A43', '#0F766E'];
export const MUG_COLORS = ['#E11D48', '#F472B6', '#F59E0B', '#16A34A', '#2563EB', '#7DD3FC', '#7C3AED', '#1C1C1F'];
const TEXTURE_MAX = 1800;

const clamp = (v, a, b) => Math.max(a, Math.min(b, v));

export class MugvioEditor {
	/**
	 * @param {HTMLElement} root   Container (.mugvio).
	 * @param {object}      config Editor configuration (see README in CLAUDE.md / PHP localize).
	 */
	constructor(root, config) {
		this.root = root;
		this.config = {
			sizes: ['11oz', '15oz'],
			defaultSize: '11oz',
			printSize: {},
			maxChars: 40,
			maxUploadMb: 15,
			storageKey: '',
			templateId: '',
			textColors: TEXT_COLORS,
			customColor: true,
			mugStyles: ['white', 'black', 'inside', 'handle'],
			mugColors: MUG_COLORS,
			...config,
		};
		this.handlers = {};
		this.urls = {
			assets: this.config.assetsUrl,
			clipart: `${this.config.assetsUrl}clipart/`,
			fonts: `${this.config.assetsUrl}fonts/`,
		};
		setFontCatalog(this.config.fonts || [], this.urls.fonts);
		this.templates = getTemplates();
		this.tab = 'text';
		this.fontCategory = 'all';
		this.clipCategory = 'all';
		this.past = [];
		this.future = [];
		this.historyTimer = 0;
		this.saveTimer = 0;
		this.renderToken = 0;
		this.pendingUploads = new Map();
		this.design = this.initialDesign();
		this.lastSnapshot = JSON.stringify(this.design);
		this.selectedId = this.design.layers.find((l) => l.type === 'text')?.id || null;

		this.buildShell();
		this.preview = new MugPreview(this.canvas);
		this.preview.onChange((view) => this.syncViewButtons(view));
		this.tools = new CanvasTools(this);
		this.applyMugToPreview();
		this.renderPanel();
		this.renderTexture();
		this.updateHint();
		this.bindSheet();
		window.addEventListener('online', () => this.setOffline(false));
		window.addEventListener('offline', () => this.setOffline(true));
	}

	/**
	 * Subscribes to editor events ('size', 'mug').
	 *
	 * @param {string}   name Event.
	 * @param {Function} fn   Handler.
	 */
	on(name, fn) {
		(this.handlers[name] = this.handlers[name] || []).push(fn);
	}

	emit(name, value) {
		(this.handlers[name] || []).forEach((fn) => fn(value));
	}

	/* ---------------- Design state ---------------- */

	initialDesign() {
		const saved = this.loadSaved();
		if (saved) return saved;
		if (this.config.design) return cloneDesign(this.config.design);
		const template = this.templates.find((t) => t.id === this.config.templateId) || this.templates[0];
		return templateToDesign(template, this.config.defaultSize, this.urls, undefined, this.printOverrides(this.config.defaultSize));
	}

	/** Print size overrides of the current mug size ({printWidthIn, printHeightIn}). */
	printOverrides(size = this.design.size) {
		return (this.config.printSize && this.config.printSize[size]) || {};
	}

	get spec() {
		return getMugSpec(this.design.size, this.printOverrides());
	}

	get selected() {
		return this.design.layers.find((l) => l.id === this.selectedId) || null;
	}

	/**
	 * Applies a change to the design and schedules rendering, history and saving.
	 *
	 * @param {Function} mutator Receives the design.
	 * @param {object}   [opts]
	 * @param {boolean}  [opts.panel=false]  Re-render the panel.
	 * @param {boolean}  [opts.merge=false]  Merge with the previous history step (sliders, typing).
	 */
	change(mutator, { panel = false, merge = false, silent = false } = {}) {
		mutator(this.design);
		this.scheduleHistory(merge);
		this.renderTexture();
		this.scheduleSave();
		if (panel) this.renderPanel();
		else if (!silent) this.refreshLayerList();
		this.tools?.refresh();
		this.updateHint();
	}

	/**
	 * Selects a layer (or none) and optionally opens its tool tab.
	 *
	 * @param {string|null} id Layer id.
	 * @param {{switchTab?: boolean}} [opts]
	 */
	selectLayer(id, { switchTab = false } = {}) {
		this.selectedId = id;
		const layer = this.selected;
		if (layer && switchTab) {
			this.tab = { text: 'text', image: 'photo', clipart: 'clipart' }[layer.type] || this.tab;
		}
		this.renderPanel();
		this.tools?.refresh();
		if (layer) this.announce(this.tools.describe(layer));
	}

	updateHint() {
		if (!this.ref?.hint || !this.tools) return;
		const msg = this.tools.warning();
		const hint = this.ref.hint;
		if (msg) {
			if (hint.dataset.msg !== msg) this.announce(msg);
			hint.innerHTML = `${icons.warning}<span>${esc(msg)}</span>`;
		}
		hint.dataset.msg = msg;
		hint.classList.toggle('is-visible', !!msg);
	}

	updateSelected(patch, opts) {
		const layer = this.selected;
		if (!layer) return;
		this.change(() => Object.assign(layer, patch), opts);
	}

	scheduleHistory(merge) {
		clearTimeout(this.historyTimer);
		const push = () => {
			const snap = JSON.stringify(this.design);
			if (snap === this.lastSnapshot) return;
			this.past.push(this.lastSnapshot);
			if (this.past.length > 60) this.past.shift();
			this.future = [];
			this.lastSnapshot = snap;
			this.syncHistoryButtons();
		};
		if (merge) this.historyTimer = setTimeout(push, 450);
		else push();
	}

	undo() {
		this.flushHistory();
		if (!this.past.length) return;
		this.future.push(this.lastSnapshot);
		this.restore(this.past.pop());
		this.announce(__('Undone', 'mugvio'));
	}

	redo() {
		if (!this.future.length) return;
		this.past.push(this.lastSnapshot);
		this.restore(this.future.pop());
		this.announce(__('Redone', 'mugvio'));
	}

	flushHistory() {
		if (this.historyTimer) {
			clearTimeout(this.historyTimer);
			this.historyTimer = 0;
			this.scheduleHistory(false);
		}
	}

	restore(snap) {
		this.design = JSON.parse(snap);
		this.lastSnapshot = snap;
		if (!this.selected) this.selectedId = this.design.layers[this.design.layers.length - 1]?.id || null;
		this.applyMugToPreview();
		this.renderTexture();
		this.renderPanel();
		this.syncHistoryButtons();
		this.scheduleSave();
	}

	reset() {
		const template = this.templates.find((t) => t.id === (this.design.template || this.config.templateId)) || this.templates[0];
		this.applyTemplate(template, false);
		this.announce(__('Design reset', 'mugvio'));
	}

	applyTemplate(template, announce = true) {
		const design = templateToDesign(template, this.design.size, this.urls, this.design.mug, this.printOverrides());
		this.change((d) => Object.assign(d, design), { panel: true });
		this.selectedId = this.design.layers.find((l) => l.type === 'text')?.id || this.design.layers[0]?.id || null;
		this.renderPanel();
		if (announce) this.toast(sprintf(__('Template applied: %s', 'mugvio'), template.name));
	}

	/* ---------------- Persistence ---------------- */

	loadSaved() {
		if (!this.config.storageKey) return null;
		try {
			const data = JSON.parse(window.localStorage.getItem(this.config.storageKey) || 'null');
			if (data && data.v === DESIGN_VERSION && Array.isArray(data.layers)) {
				// Local photos (blob: URLs) do not survive a reload.
				data.layers = data.layers.filter((l) => !(l.type === 'image' && String(l.src).startsWith('blob:')));
				data.layers.forEach((l) => {
					delete l.uploading;
					delete l.error;
					delete l.progress;
				});
				return data;
			}
		} catch (e) {
			// Storage unavailable or corrupt: start fresh.
		}
		return null;
	}

	scheduleSave() {
		if (!this.config.storageKey) return;
		clearTimeout(this.saveTimer);
		this.saveTimer = setTimeout(() => {
			try {
				window.localStorage.setItem(this.config.storageKey, JSON.stringify(this.design));
				this.setStatus('saved');
			} catch (e) {
				this.setStatus('unsaved');
			}
		}, 400);
	}

	/* ---------------- Rendering ---------------- */

	renderTexture() {
		const token = ++this.renderToken;
		const { width, height } = printPixels(this.spec);
		const scale = Math.min(1, TEXTURE_MAX / width);
		if (!this.texture) this.texture = document.createElement('canvas');
		const draw = () => {
			if (token !== this.renderToken) return;
			const tex = this.texture;
			tex.width = Math.round(width * scale);
			tex.height = Math.round(height * scale);
			const ctx = tex.getContext('2d');
			ctx.clearRect(0, 0, tex.width, tex.height);
			renderDesign(ctx, this.design, { scale });
			this.preview.setTexture(tex);
			this.emit('texture', tex);
		};
		draw();
		if (!assetsReady(this.design)) ensureAssets(this.design).then(draw);
	}

	applyMugToPreview() {
		this.preview.setSpec(this.spec);
		this.preview.setColors(this.design.mug);
		this.emit('mug-preview', { spec: this.spec, colors: this.design.mug });
	}

	/* ---------------- Shell ---------------- */

	buildShell() {
		const t = (s) => esc(s);
		this.root.classList.add('mugvio');
		this.root.innerHTML = `
			<div class="mv-editor">
				<section class="mv-stage" aria-label="${t(__('Mug preview', 'mugvio'))}">
					<div class="mv-stage__bar">
						<div class="mv-stage__title">
							<strong>${t(this.config.title || __('Design your mug', 'mugvio'))}</strong>
							<span data-ref="subtitle"></span>
						</div>
						<div class="mv-toolbar" role="toolbar" aria-label="${t(__('Edit history', 'mugvio'))}">
							<button type="button" class="mv-icon-btn" data-action="undo" aria-label="${t(__('Undo', 'mugvio'))}" title="${t(__('Undo', 'mugvio'))}">${icons.undo}</button>
							<button type="button" class="mv-icon-btn" data-action="redo" aria-label="${t(__('Redo', 'mugvio'))}" title="${t(__('Redo', 'mugvio'))}">${icons.redo}</button>
							<button type="button" class="mv-icon-btn" data-action="reset" aria-label="${t(__('Reset design', 'mugvio'))}" title="${t(__('Reset design', 'mugvio'))}">${icons.reset}</button>
						</div>
					</div>
					<div class="mv-stage__canvas-wrap">
						<canvas class="mv-stage__canvas" role="img" aria-label="" aria-describedby="mv-canvas-help"></canvas>
						<p id="mv-canvas-help" class="mv-sr-only">${t(__('Click or tap a layer to select it. Drag to move, drag a corner to resize, drag the round handle to rotate. With the keyboard: arrow keys move, plus and minus resize, square brackets rotate, Delete removes, Escape deselects.', 'mugvio'))}</p>
						<div class="mv-stage__hint" data-ref="hint" aria-hidden="true"></div>
					</div>
					<div class="mv-stage__bottom">
						<div class="mv-segmented mv-views" role="radiogroup" aria-label="${t(__('Preview side', 'mugvio'))}">
							<button type="button" class="mv-segmented__btn" role="radio" data-view="left">${t(__('Left side', 'mugvio'))}</button>
							<button type="button" class="mv-segmented__btn" role="radio" data-view="right">${t(__('Right side', 'mugvio'))}</button>
							<button type="button" class="mv-segmented__btn" role="radio" data-view="wrap">${t(__('Full wrap', 'mugvio'))}</button>
						</div>
					</div>
					<div class="mv-toasts" data-ref="toasts"></div>
				</section>
				<section class="mv-panel" aria-label="${t(__('Design tools', 'mugvio'))}">
					<button type="button" class="mv-sheet-handle" data-ref="handle" aria-label="${t(__('Expand or collapse the design tools', 'mugvio'))}" aria-expanded="false"></button>
					<div class="mv-tools" role="tablist" aria-label="${t(__('Design tools', 'mugvio'))}">
						${[
							['templates', __('Templates', 'mugvio'), icons.templates],
							['text', __('Text', 'mugvio'), icons.text],
							['photo', __('Photo', 'mugvio'), icons.photo],
							['clipart', __('Clipart', 'mugvio'), icons.clipart],
							['mug', _x('Mug', 'mug options tab', 'mugvio'), icons.mug],
						]
							.map(
								([id, label, icon]) =>
									`<button type="button" class="mv-tool" role="tab" id="mv-tab-${id}" data-tab="${id}" aria-controls="mv-panel-body">${icon}<span>${t(label)}</span></button>`
							)
							.join('')}
					</div>
					<div class="mv-panel__body" id="mv-panel-body" role="tabpanel" tabindex="-1" data-ref="body"></div>
					<div class="mv-panel__footer">
						<span class="mv-status" data-ref="status">${icons.saved}<span>${t(__('Saved on this device', 'mugvio'))}</span></span>
						<span data-ref="quality"></span>
					</div>
				</section>
			</div>
			<div class="mv-sr-only" aria-live="polite" data-ref="live"></div>`;

		this.ref = {};
		this.root.querySelectorAll('[data-ref]').forEach((el) => (this.ref[el.dataset.ref] = el));
		this.applyAccentContrast();
		this.canvas = this.root.querySelector('.mv-stage__canvas');

		this.root.addEventListener('click', (e) => this.onClick(e));
		this.root.addEventListener('input', (e) => this.onInput(e));
		this.root.addEventListener('change', (e) => this.onChangeEvent(e));
		this.root.addEventListener('keydown', (e) => this.onKeydown(e));
		this.bindDrop();
		this.syncViewButtons('left');
		this.syncHistoryButtons();
		this.syncSubtitle();
	}

	/**
	 * Picks dark or white text for accent-colored buttons so it keeps ≥ 4.5:1 contrast
	 * with whatever accent color the theme or the settings provide.
	 */
	applyAccentContrast() {
		const raw = getComputedStyle(this.root).getPropertyValue('--mv-accent').trim();
		if (!raw) return;
		const ctx = document.createElement('canvas').getContext('2d');
		ctx.fillStyle = '#000';
		ctx.fillStyle = raw; // Normalizes any CSS color to #rrggbb.
		const hex = ctx.fillStyle;
		if (!/^#[0-9a-f]{6}$/i.test(hex)) return;
		const ratio = (a, b) => {
			const [x, y] = [luminance(a), luminance(b)].sort((m, n) => n - m);
			return (x + 0.05) / (y + 0.05);
		};
		// Text on accent-filled buttons.
		this.root.style.setProperty('--mv-on-accent', ratio(hex, '#FFFFFF') >= ratio(hex, '#111111') ? '#FFFFFF' : '#111111');
		// Accent used as text / borders on the panel (incl. tinted selections): darken or lighten until ≥ 5:1 against the panel.
		const dark = this.root.dataset.theme === 'dark';
		const bg = dark ? '#18181B' : '#FFFFFF';
		let rgb = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
		const toHex = (c) => '#' + c.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('');
		for (let i = 0; i < 24 && ratio(toHex(rgb), bg) < 5; i++) {
			rgb = rgb.map((v) => (dark ? v + (255 - v) * 0.12 : v * 0.88));
		}
		this.root.style.setProperty('--mv-accent-text', toHex(rgb));
	}

	/**
	 * Adds a button to the view switcher (used by extensions).
	 *
	 * @param {{id: string, label: string}} view View.
	 */
	addView(view) {
		const group = this.root.querySelector('.mv-views');
		if (!group || group.querySelector(`[data-view="${CSS.escape(view.id)}"]`)) return;
		const btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'mv-segmented__btn';
		btn.setAttribute('role', 'radio');
		btn.setAttribute('aria-checked', 'false');
		btn.tabIndex = -1;
		btn.dataset.view = view.id;
		btn.textContent = view.label;
		group.appendChild(btn);
	}

	/**
	 * Switches to a view: built-in 2D views go to the mug preview, others are handled by extensions.
	 *
	 * @param {string} view View id.
	 */
	selectView(view) {
		this.activeView = view;
		this.emit('view', view);
		if (['left', 'right', 'wrap'].includes(view)) this.preview.setView(view);
		else this.syncViewButtons(view);
	}

	syncViewButtons(view) {
		this.root.querySelectorAll('[data-view]').forEach((b) => {
			const on = b.dataset.view === view;
			b.setAttribute('aria-checked', String(on));
			b.tabIndex = on ? 0 : -1;
		});
		const labels = {
			left: __('Preview of your mug, left side', 'mugvio'),
			right: __('Preview of your mug, right side', 'mugvio'),
			wrap: __('Preview of the full print area, unrolled', 'mugvio'),
		};
		this.canvas.setAttribute('aria-label', labels[view] || labels.left);
	}

	syncHistoryButtons() {
		const u = this.root.querySelector('[data-action="undo"]');
		const r = this.root.querySelector('[data-action="redo"]');
		if (u) u.disabled = !this.past.length && !this.historyTimer;
		if (r) r.disabled = !this.future.length;
	}

	syncSubtitle() {
		const size = this.design.size === '15oz' ? __('15 oz', 'mugvio') : __('11 oz', 'mugvio');
		this.ref.subtitle.textContent = sprintf(__('%1$s mug · %2$s', 'mugvio'), size, this.mugStyleLabel());
	}

	setStatus(state) {
		const el = this.ref.status;
		if (state === 'offline') {
			el.innerHTML = `${icons.offline}<span>${esc(__("You're offline — your design is saved on this device.", 'mugvio'))}</span>`;
		} else {
			el.innerHTML = `${icons.saved}<span>${esc(__('Saved on this device', 'mugvio'))}</span>`;
		}
	}

	setOffline(off) {
		this.setStatus(off ? 'offline' : 'saved');
		if (off) this.toast(__("You're offline — your design is saved on this device.", 'mugvio'), 'warning');
	}

	announce(msg) {
		this.ref.live.textContent = '';
		requestAnimationFrame(() => (this.ref.live.textContent = msg));
	}

	toast(msg, type = 'info') {
		const el = document.createElement('div');
		el.className = 'mv-toast';
		el.setAttribute('role', type === 'error' ? 'alert' : 'status');
		el.innerHTML = `${type === 'warning' || type === 'error' ? icons.warning : icons.check}<span>${esc(msg)}</span>`;
		const box = this.ref.toasts;
		box.appendChild(el);
		while (box.children.length > 2) box.firstChild.remove();
		if (type !== 'error') setTimeout(() => el.remove(), 4000);
	}

	/* ---------------- Panel ---------------- */

	setTab(tab, focus = false) {
		this.tab = tab;
		this.renderPanel();
		if (focus) this.ref.body.focus({ preventScroll: true });
	}

	renderPanel() {
		this.root.querySelectorAll('[data-tab]').forEach((b) => {
			const on = b.dataset.tab === this.tab;
			b.setAttribute('aria-selected', String(on));
			b.tabIndex = on ? 0 : -1;
		});
		this.ref.body.setAttribute('aria-labelledby', `mv-tab-${this.tab}`);
		const builders = {
			templates: () => this.panelTemplates(),
			text: () => this.panelText(),
			photo: () => this.panelPhoto(),
			clipart: () => this.panelClipart(),
			mug: () => this.panelMug(),
		};
		this.ref.body.innerHTML = builders[this.tab]();
		this.afterPanel();
		this.syncSubtitle();
		this.syncQuality();
	}

	afterPanel() {
		this.ref.body.querySelectorAll('.mv-range').forEach((r) => this.paintRange(r));
		if (this.tab === 'text') this.loadFontSamples();
		if (this.tab === 'templates') this.drawTemplateThumbs();
		this.checkChars();
	}

	refreshLayerList() {
		const list = this.ref.body.querySelector('[data-ref-list]');
		if (list) list.innerHTML = this.layerItems(list.dataset.refList);
		this.syncQuality();
	}

	layerItems(type) {
		const layers = this.design.layers.filter((l) => l.type === type).slice().reverse();
		if (!layers.length) return '';
		return layers
			.map((l) => {
				const current = l.id === this.selectedId;
				let thumb;
				let name;
				let meta;
				if (l.type === 'text') {
					const L = luminance(l.color);
					const chip = (L + 0.05) / (luminance('#18181B') + 0.05) > 1.05 / (L + 0.05) ? '#18181B' : '#FFFFFF';
					thumb = `<span style="font-family:'${esc(familyFor(l.font))}';color:${esc(l.color)};background:${chip};display:grid;place-items:center;width:100%;height:100%">Aa</span>`;
					name = l.text.trim() || __('Empty text', 'mugvio');
					meta = getFont(l.font)?.name || '';
				} else if (l.type === 'image') {
					thumb = `<img src="${esc(l.src)}" alt="">`;
					name = l.placeholder ? __('Photo placeholder', 'mugvio') : __('Photo', 'mugvio');
					meta = l.placeholder ? __('Tap to add your photo', 'mugvio') : this.qualityText(l);
					if (l.uploading) meta = __('Uploading…', 'mugvio');
					if (l.error) meta = __('Upload failed', 'mugvio');
				} else {
					thumb = `<img src="${esc(l.src)}" alt="">`;
					name = this.clipartName(l.src);
					meta = __('Clipart', 'mugvio');
				}
				return `<li class="mv-layer${l.error ? ' is-error' : ''}" data-action="select" data-id="${esc(l.id)}" aria-current="${current}">
					<span class="mv-layer__thumb" aria-hidden="true">${thumb}</span>
					<span class="mv-layer__text"><button type="button" class="mv-sr-only" data-action="select" data-id="${esc(l.id)}">${esc(sprintf(__('Edit %s', 'mugvio'), name))}</button><span class="mv-layer__name" aria-hidden="true">${esc(name)}</span><span class="mv-layer__meta">${esc(meta)}</span>${
						l.uploading ? `<span class="mv-progress" role="progressbar" aria-label="${esc(__('Upload progress', 'mugvio'))}"><span data-progress="${esc(l.id)}" style="--mv-progress:${Math.round((l.progress || 0) * 100)}%"></span></span>` : ''
					}</span>
					${l.error ? `<button type="button" class="mv-btn mv-btn--ghost mv-btn--sm" data-action="retry-upload" data-id="${esc(l.id)}">${esc(__('Try again', 'mugvio'))}</button>` : ''}
					<span class="mv-layer__actions">
						<button type="button" class="mv-icon-btn" data-action="forward" data-id="${esc(l.id)}" aria-label="${esc(__('Bring forward', 'mugvio'))}" title="${esc(__('Bring forward', 'mugvio'))}" ${this.design.layers[this.design.layers.length - 1].id === l.id ? 'disabled' : ''}>${icons.forward}</button>
						<button type="button" class="mv-icon-btn" data-action="backward" data-id="${esc(l.id)}" aria-label="${esc(__('Send backward', 'mugvio'))}" title="${esc(__('Send backward', 'mugvio'))}" ${this.design.layers[0].id === l.id ? 'disabled' : ''}>${icons.backward}</button>
						<button type="button" class="mv-icon-btn" data-action="toggle-hidden" data-id="${esc(l.id)}" aria-pressed="${l.hidden ? 'true' : 'false'}" aria-label="${esc(l.hidden ? __('Show layer', 'mugvio') : __('Hide layer', 'mugvio'))}">${l.hidden ? icons.eyeOff : icons.eye}</button>
						<button type="button" class="mv-icon-btn" data-action="delete" data-id="${esc(l.id)}" aria-label="${esc(__('Delete layer', 'mugvio'))}">${icons.trash}</button>
					</span>
				</li>`;
			})
			.join('');
	}

	clipartName(src) {
		const item = (this.config.clipart?.items || []).find((i) => (i.url ? i.url === src : src.endsWith(`/${i.file}`)));
		return item ? item.name : __('Clipart', 'mugvio');
	}

	panelTemplates() {
		return `<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label">${esc(__('Start with a template', 'mugvio'))}</span></div>
			<div class="mv-templates" role="radiogroup" aria-label="${esc(__('Templates', 'mugvio'))}">
				${this.templates
					.map(
						(tpl) => `<button type="button" class="mv-template" role="radio" aria-checked="${this.design.template === tpl.id}" data-action="template" data-id="${esc(tpl.id)}">
							<canvas data-template="${esc(tpl.id)}" aria-hidden="true"></canvas><span>${esc(tpl.name)}</span></button>`
					)
					.join('')}
			</div>
			<p class="mv-hint">${esc(__('Templates replace your current design. You can undo at any time.', 'mugvio'))}</p>
		</div>`;
	}

	drawTemplateThumbs() {
		this.ref.body.querySelectorAll('canvas[data-template]').forEach(async (cv) => {
			const tpl = this.templates.find((t) => t.id === cv.dataset.template);
			const design = templateToDesign(tpl, this.design.size, this.urls, this.design.mug, this.printOverrides());
			const { width, height } = printPixels(this.spec);
			const tex = document.createElement('canvas');
			const scale = 600 / width;
			tex.width = 600;
			tex.height = Math.round(height * scale);
			await ensureAssets(design);
			renderDesign(tex.getContext('2d'), design, { scale });
			const p = new MugPreview(cv, { reducedMotion: true });
			p.setSpec(this.spec);
			p.setColors(this.design.mug);
			p.setTexture(tex);
			p.setView('left', { animate: false });
		});
	}

	panelText() {
		const layer = this.selected?.type === 'text' ? this.selected : null;
		let html = `<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label">${esc(__('Text layers', 'mugvio'))}</span></div>
			<ul class="mv-layers" data-ref-list="text">${this.layerItems('text')}</ul>
			<button type="button" class="mv-btn mv-btn--dashed" data-action="add-text" style="margin-top:8px">${icons.plus}${esc(__('Add text', 'mugvio'))}</button>
		</div>`;
		if (!layer) return html;

		const max = layer.maxChars || this.config.maxChars;
		const cats = ['all', 'script', 'serif', 'sans', 'display', 'handwriting'];
		const catLabel = {
			all: __('All', 'mugvio'),
			script: __('Script', 'mugvio'),
			serif: __('Serif', 'mugvio'),
			sans: __('Sans', 'mugvio'),
			display: __('Display', 'mugvio'),
			handwriting: __('Handwriting', 'mugvio'),
		};
		const fonts = getFonts().filter((f) => this.fontCategory === 'all' || f.category === this.fontCategory);

		html += `<div class="mv-section">
			<label class="mv-label" for="mv-text-input">${esc(__('Your text', 'mugvio'))}</label>
			<div class="mv-field" style="margin-top:8px">
				<textarea id="mv-text-input" class="mv-textarea" rows="2" maxlength="${max}" data-prop="text" aria-describedby="mv-text-count mv-text-warn">${esc(layer.text)}</textarea>
				<span class="mv-counter" id="mv-text-count" data-ref-counter></span>
			</div>
			<div id="mv-text-warn" data-ref-charwarn></div>
		</div>
		<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label" id="mv-font-label">${esc(__('Font', 'mugvio'))}</span></div>
			<div class="mv-chips" role="group" aria-label="${esc(__('Font categories', 'mugvio'))}">
				${cats.map((c) => `<button type="button" class="mv-chip" data-action="font-cat" data-cat="${c}" aria-pressed="${this.fontCategory === c}">${esc(catLabel[c])}</button>`).join('')}
			</div>
			<div class="mv-fonts" role="radiogroup" aria-labelledby="mv-font-label">
				${fonts
					.map((f) => {
						const missing = unsupportedChars(f.id, layer.text).length > 0;
						return `<button type="button" class="mv-font" role="radio" aria-checked="${layer.font === f.id}" data-action="font" data-id="${esc(f.id)}">
							<span class="mv-font__sample" style="font-family:'${esc(familyFor(f.id))}', system-ui">${esc(layer.text.split('\n')[0].slice(0, 14) || f.name)}</span>
							<span class="mv-font__name">${esc(f.name)}${missing ? ` · ${esc(__('missing characters', 'mugvio'))}` : ''}</span>
							${missing ? `<span class="mv-font__warn">${icons.warning}</span>` : `<span class="mv-font__check">${icons.check}</span>`}
						</button>`;
					})
					.join('')}
			</div>
		</div>
		<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label" id="mv-color-label">${esc(__('Color', 'mugvio'))}</span></div>
			${this.swatches(this.config.textColors, layer.color, 'color', 'mv-color-label', this.config.customColor)}
		</div>
		<div class="mv-section mv-grid-2">
			${this.range('size', __('Size', 'mugvio'), layer.size, 40, Math.round(printPixels(this.spec).height * 0.6), 2, 'px')}
			${this.range('spacing', __('Letter spacing', 'mugvio'), layer.spacing, -100, 600, 10, '')}
		</div>
		<div class="mv-section">
			${this.range('curve', __('Curve', 'mugvio'), layer.curve, -100, 100, 1, '')}
		</div>
		<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label">${esc(__('Style', 'mugvio'))}</span></div>
			<div class="mv-row">
				<div class="mv-segmented mv-segmented--block" role="radiogroup" aria-label="${esc(__('Alignment', 'mugvio'))}">
					${[
						['left', __('Align left', 'mugvio'), icons.alignLeft],
						['center', __('Align center', 'mugvio'), icons.alignCenter],
						['right', __('Align right', 'mugvio'), icons.alignRight],
					]
						.map(
							([v, l, i]) =>
								`<button type="button" class="mv-segmented__btn" role="radio" aria-checked="${layer.align === v}" data-action="align" data-value="${v}" aria-label="${esc(l)}" title="${esc(l)}">${i}</button>`
						)
						.join('')}
				</div>
				<div class="mv-segmented mv-segmented--block" role="group" aria-label="${esc(__('Text style', 'mugvio'))}" style="flex:.7">
					<button type="button" class="mv-segmented__btn" aria-pressed="${!!layer.bold}" data-action="toggle" data-prop="bold" aria-label="${esc(__('Bold', 'mugvio'))}" title="${esc(__('Bold', 'mugvio'))}">${icons.bold}</button>
					<button type="button" class="mv-segmented__btn" aria-pressed="${!!layer.italic}" data-action="toggle" data-prop="italic" aria-label="${esc(__('Italic', 'mugvio'))}" title="${esc(__('Italic', 'mugvio'))}">${icons.italic}</button>
				</div>
			</div>
		</div>`;
		return html;
	}

	panelPhoto() {
		const layer = this.selected?.type === 'image' ? this.selected : null;
		const H = printPixels(this.spec).height;
		let html = `<div class="mv-section">
			<label class="mv-drop" data-ref-drop>
				<span class="mv-drop__icon">${icons.upload}</span>
				<strong>${esc(__('Add a photo', 'mugvio'))}</strong>
				<span>${esc(sprintf(__('Drag & drop or browse · JPG, PNG or WEBP · up to %d MB', 'mugvio'), this.config.maxUploadMb))}</span>
				<input type="file" class="mv-sr-only" accept="image/jpeg,image/png,image/webp" data-action="upload">
			</label>
		</div>
		<div class="mv-section">
			<ul class="mv-layers" data-ref-list="image">${this.layerItems('image')}</ul>
		</div>`;
		if (!layer) return html;
		const masks = [
			['none', __('Square', 'mugvio')],
			['rounded', __('Rounded', 'mugvio')],
			['circle', __('Circle', 'mugvio')],
			['heart', __('Heart', 'mugvio')],
		];
		html += `<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label">${esc(__('Print quality', 'mugvio'))}</span>${layer.placeholder ? '' : this.qualityPill(layer)}</div>
			<p class="mv-hint" style="margin-top:0">${esc(layer.placeholder ? __('Add your photo to replace the placeholder.', 'mugvio') : this.qualityHelp(layer))}</p>
		</div>
		<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label">${esc(__('Shape', 'mugvio'))}</span></div>
			<div class="mv-segmented mv-segmented--block" role="radiogroup" aria-label="${esc(__('Shape', 'mugvio'))}">
				${masks.map(([v, l]) => `<button type="button" class="mv-segmented__btn" role="radio" aria-checked="${(layer.mask || 'none') === v}" data-action="mask" data-value="${v}">${esc(l)}</button>`).join('')}
			</div>
		</div>
		<div class="mv-section mv-grid-2">
			${this.range('photo-size', __('Size', 'mugvio'), Math.round((layer.h / H) * 100), 15, 130, 1, '%')}
			${this.range('rotation', __('Rotate', 'mugvio'), Math.round(layer.rotation), -180, 180, 1, '°')}
		</div>`;
		return html;
	}

	panelClipart() {
		const cat = this.config.clipart || { categories: [], items: [] };
		const layer = this.selected?.type === 'clipart' ? this.selected : null;
		const items = cat.items.filter((i) => this.clipCategory === 'all' || i.category === this.clipCategory);
		let html = `<div class="mv-section">
			<div class="mv-chips" role="group" aria-label="${esc(__('Clipart categories', 'mugvio'))}">
				<button type="button" class="mv-chip" data-action="clip-cat" data-cat="all" aria-pressed="${this.clipCategory === 'all'}">${esc(__('All', 'mugvio'))}</button>
				${cat.categories.map((c) => `<button type="button" class="mv-chip" data-action="clip-cat" data-cat="${esc(c.id)}" aria-pressed="${this.clipCategory === c.id}">${esc(c.name)}</button>`).join('')}
			</div>
			<div class="mv-clipart">
				${items.map((i) => `<button type="button" class="mv-clip" data-action="add-clipart" data-src="${esc(i.url || this.urls.clipart + i.file)}" aria-label="${esc(sprintf(__('Add %s', 'mugvio'), i.name))}" title="${esc(i.name)}"><img src="${esc(i.url || this.urls.clipart + i.file)}" alt="" loading="lazy"></button>`).join('')}
			</div>
		</div>
		<div class="mv-section"><ul class="mv-layers" data-ref-list="clipart">${this.layerItems('clipart')}</ul></div>`;
		if (!layer) return html;
		const H = printPixels(this.spec).height;
		html += `${
			isSvg(layer.src)
				? `<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label" id="mv-clip-color">${esc(__('Color', 'mugvio'))}</span></div>
			${this.swatches(this.config.textColors, layer.color, 'color', 'mv-clip-color', this.config.customColor)}
		</div>`
				: ''
		}
		<div class="mv-section mv-grid-2">
			${this.range('clip-size', __('Size', 'mugvio'), Math.round((layer.h / H) * 100), 5, 100, 1, '%')}
			${this.range('rotation', __('Rotate', 'mugvio'), Math.round(layer.rotation), -180, 180, 1, '°')}
		</div>`;
		return html;
	}

	mugStyle() {
		const { body, inside, handle } = this.design.mug;
		if (body === MUG_BLACK) return 'black';
		if (handle !== body) return 'handle';
		if (inside !== body) return 'inside';
		return 'white';
	}

	mugStyleLabel() {
		return {
			white: __('White', 'mugvio'),
			black: __('Black', 'mugvio'),
			inside: __('Color inside', 'mugvio'),
			handle: __('Color inside & handle', 'mugvio'),
		}[this.mugStyle()];
	}

	panelMug() {
		const style = this.mugStyle();
		const accent = style === 'inside' || style === 'handle' ? this.design.mug.inside : this.config.mugColors[0] || MUG_COLORS[0];
		const styles = [
			['white', __('White', 'mugvio'), __('Classic glossy', 'mugvio'), [MUG_WHITE, MUG_WHITE, MUG_WHITE]],
			['black', __('Black', 'mugvio'), __('Bold and dark', 'mugvio'), [MUG_BLACK, MUG_BLACK, MUG_BLACK]],
			['inside', __('Color inside', 'mugvio'), __('A pop of color', 'mugvio'), [MUG_WHITE, accent, MUG_WHITE]],
			['handle', __('Inside & handle', 'mugvio'), __('Two-tone', 'mugvio'), [MUG_WHITE, accent, accent]],
		];
		const sizes = this.config.sizes;
		return `<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label">${esc(__('Size', 'mugvio'))}</span></div>
			<div class="mv-segmented mv-segmented--block" role="radiogroup" aria-label="${esc(__('Mug size', 'mugvio'))}">
				${sizes.map((s) => `<button type="button" class="mv-segmented__btn" role="radio" aria-checked="${this.design.size === s}" data-action="size" data-value="${s}">${esc(s === '15oz' ? __('15 oz', 'mugvio') : __('11 oz', 'mugvio'))}</button>`).join('')}
			</div>
		</div>
		<div class="mv-section">
			<div class="mv-section__head"><span class="mv-label" id="mv-style-label">${esc(__('Mug style', 'mugvio'))}</span></div>
			<div class="mv-cards" role="radiogroup" aria-labelledby="mv-style-label">
				${styles
					.filter(([id]) => this.config.mugStyles.includes(id))
					.map(
						([id, label, sub, c]) => `<button type="button" class="mv-card" role="radio" aria-checked="${style === id}" data-action="mug-style" data-value="${id}">
							${mugGlyph(...c)}<span>${esc(label)}<small>${esc(sub)}</small></span></button>`
					)
					.join('')}
			</div>
		</div>
		${
			style === 'inside' || style === 'handle'
				? `<div class="mv-section"><div class="mv-section__head"><span class="mv-label" id="mv-accent-label">${esc(__('Accent color', 'mugvio'))}</span></div>${this.swatches(this.config.mugColors, accent, 'mug-accent', 'mv-accent-label', false)}</div>`
				: ''
		}`;
	}

	swatches(colors, current, prop, labelId, custom = true) {
		const cur = String(current || '').toUpperCase();
		return `<div class="mv-swatches" role="radiogroup" aria-labelledby="${labelId}">
			${colors
				.map(
					(c) =>
						`<button type="button" class="mv-swatch" role="radio" aria-checked="${cur === c}" data-action="swatch" data-prop="${prop}" data-value="${c}" style="--mv-swatch:${c};--mv-check:${luminance(c) > 0.6 ? '#111' : '#fff'}" aria-label="${esc(c)}"></button>`
				)
				.join('')}
			${custom ? `<label class="mv-swatch mv-swatch--custom" title="${esc(__('Custom color', 'mugvio'))}"><span class="mv-sr-only">${esc(__('Custom color', 'mugvio'))}</span><input type="color" data-prop="${prop}" value="${esc(/^#[0-9a-f]{6}$/i.test(current) ? current : '#000000')}"></label>` : ''}
		</div>`;
	}

	range(prop, label, value, min, max, step, unit) {
		const id = `mv-range-${prop}`;
		return `<div class="mv-range-row">
			<label class="mv-label" for="${id}">${esc(label)}</label>
			<output for="${id}" data-out="${prop}">${esc(this.formatValue(prop, value, unit))}</output>
			<input id="${id}" class="mv-range" type="range" min="${min}" max="${max}" step="${step}" value="${value}" data-range="${prop}" data-unit="${unit}" aria-valuetext="${esc(this.formatValue(prop, value, unit))}">
		</div>`;
	}

	formatValue(prop, value, unit) {
		if (prop === 'curve' && Number(value) === 0) return __('Off', 'mugvio');
		if (prop === 'size') return String(Math.round((value / 300) * 72)) + ' pt';
		return `${value}${unit}`;
	}

	paintRange(r) {
		const pct = ((r.value - r.min) / (r.max - r.min)) * 100;
		r.style.setProperty('--mv-fill', `${pct}%`);
	}

	/* ---------------- Fonts ---------------- */

	loadFontSamples() {
		const io = new IntersectionObserver((entries) => {
			entries.forEach((en) => {
				if (!en.isIntersecting) return;
				io.unobserve(en.target);
				ensureFont(en.target.dataset.id, 400).catch(() => {});
			});
		});
		this.ref.body.querySelectorAll('.mv-font').forEach((b) => io.observe(b));
	}

	checkChars() {
		const layer = this.selected;
		const box = this.ref.body.querySelector('[data-ref-charwarn]');
		const counter = this.ref.body.querySelector('[data-ref-counter]');
		if (!layer || layer.type !== 'text') return;
		const max = layer.maxChars || this.config.maxChars;
		const len = [...layer.text].length;
		if (counter) {
			counter.textContent = `${len}/${max}`;
			counter.classList.toggle('is-near', len >= max * 0.9);
		}
		if (!box) return;
		const missing = unsupportedChars(layer.font, layer.text);
		box.innerHTML = missing.length
			? `<div class="mv-notice mv-notice--warning" role="status">${icons.warning}<span>${esc(
					sprintf(__('This font can’t display: %s. Try another font.', 'mugvio'), missing.join(' '))
			  )}</span></div>`
			: '';
	}

	/* ---------------- Quality ---------------- */

	qualityText(layer) {
		const q = qualityFor(imageDpi(layer));
		return { good: __('Great print quality', 'mugvio'), fair: __('OK print quality', 'mugvio'), poor: __('Low print quality', 'mugvio') }[q];
	}

	qualityHelp(layer) {
		const q = qualityFor(imageDpi(layer));
		if (q === 'good') return __('Your photo will print sharp and clear.', 'mugvio');
		if (q === 'fair') return __('It will print fine. For the sharpest result, make the photo a little smaller.', 'mugvio');
		return __('This photo may look blurry. Make it smaller or choose a larger photo.', 'mugvio');
	}

	qualityPill(layer) {
		const dpi = imageDpi(layer);
		const q = qualityFor(dpi);
		const bars = q === 'good' ? 3 : q === 'fair' ? 2 : 1;
		return `<span class="mv-quality mv-quality--${q}" role="status"><span class="mv-meter" aria-hidden="true">${[1, 2, 3]
			.map((i) => `<i class="${i <= bars ? 'is-on' : ''}"></i>`)
			.join('')}</span>${esc(this.qualityText(layer))} · ${esc(sprintf(__('%d DPI', 'mugvio'), dpi))}</span>`;
	}

	syncQuality() {
		const photos = this.design.layers.filter((l) => l.type === 'image' && !l.placeholder && !l.hidden);
		if (!photos.length) {
			this.ref.quality.innerHTML = '';
			return;
		}
		const worst = photos.reduce((a, b) => (imageDpi(a) < imageDpi(b) ? a : b));
		this.ref.quality.innerHTML = this.qualityPill(worst);
	}

	/* ---------------- Layers ---------------- */

	viewCenterX() {
		const { width } = printPixels(this.spec);
		return this.preview.view === 'right' ? width * 0.75 : width * 0.25;
	}

	/**
	 * Index where photos and clipart are inserted: below every text layer, so text stays readable.
	 *
	 * @return {number}
	 */
	belowTextIndex() {
		const i = this.design.layers.findIndex((l) => l.type === 'text');
		return i < 0 ? this.design.layers.length : i;
	}

	/**
	 * Moves a layer one step up (towards the front) or down.
	 *
	 * @param {string} id  Layer id.
	 * @param {number} dir +1 forward, -1 backward.
	 */
	moveLayer(id, dir) {
		const i = this.design.layers.findIndex((l) => l.id === id);
		const j = i + dir;
		if (i < 0 || j < 0 || j >= this.design.layers.length) return;
		this.change((d) => {
			const [layer] = d.layers.splice(i, 1);
			d.layers.splice(j, 0, layer);
		}, { panel: true });
		this.announce(dir > 0 ? __('Moved forward', 'mugvio') : __('Moved backward', 'mugvio'));
	}

	addText() {
		const { height } = printPixels(this.spec);
		const size = Math.round(height * 0.14);
		const spot = this.tools.findFreeSpot(size * 5, size * 1.3);
		const layer = textLayer({ text: __('Your text', 'mugvio'), font: 'montserrat', bold: true, size, ...spot });
		this.selectedId = layer.id;
		this.change((d) => d.layers.push(layer), { panel: true });
		const input = this.ref.body.querySelector('#mv-text-input');
		if (input) {
			input.focus();
			input.select();
		}
		this.announce(__('Text added', 'mugvio'));
	}

	addClipart(src) {
		const { height } = printPixels(this.spec);
		const size = height * 0.32;
		const layer = clipartLayer({ src, color: this.config.textColors[2] || '#E11D48', w: size, h: size, ...this.tools.findFreeSpot(size, size) });
		this.selectedId = layer.id;
		this.change((d) => d.layers.splice(this.belowTextIndex(), 0, layer), { panel: true });
		this.announce(__('Clipart added', 'mugvio'));
	}

	/**
	 * Adds a photo: checks it, fixes orientation / size in the browser, shows it immediately
	 * and uploads it in the background (when an uploader is configured).
	 *
	 * @param {File} file Image file.
	 */
	async addPhoto(file) {
		if (!file) return;
		const allowed = ['image/jpeg', 'image/png', 'image/webp'];
		if (/hei[cf]/i.test(file.type) || /\.hei[cf]$/i.test(file.name)) {
			this.toast(__("HEIC photos aren't supported yet — please choose a JPG or PNG.", 'mugvio'), 'error');
			return;
		}
		if (!allowed.includes(file.type)) {
			this.toast(__('Please choose a JPG, PNG or WEBP image.', 'mugvio'), 'error');
			return;
		}
		if (file.size > this.config.maxUploadMb * 1024 * 1024) {
			this.toast(sprintf(__('This photo is too large. The limit is %d MB.', 'mugvio'), this.config.maxUploadMb), 'error');
			return;
		}
		let prepared;
		try {
			prepared = await prepareImage(file);
		} catch (e) {
			this.toast(__('This file could not be read as an image.', 'mugvio'), 'error');
			return;
		}
		const url = URL.createObjectURL(prepared.blob);
		const { height } = printPixels(this.spec);
		const placeholder = this.design.layers.find((l) => l.type === 'image' && l.placeholder);
		const box = placeholder ? Math.max(placeholder.w, placeholder.h) : height * 0.7;
		const ratio = prepared.width / prepared.height;
		const props = {
			src: url,
			naturalWidth: prepared.width,
			naturalHeight: prepared.height,
			w: ratio >= 1 ? box : box * ratio,
			h: ratio >= 1 ? box / ratio : box,
			crop: { x: 0, y: 0, w: 1, h: 1 },
			uploading: !!this.config.upload,
			progress: 0,
			error: false,
		};
		if (placeholder?.mask && placeholder.mask !== 'none') {
			// Fill the mask: crop the photo to the placeholder's aspect.
			const target = placeholder.w / placeholder.h;
			const crop = ratio > target ? { x: (1 - target / ratio) / 2, y: 0, w: target / ratio, h: 1 } : { x: 0, y: (1 - ratio / target) / 2, w: 1, h: ratio / target };
			Object.assign(props, { w: placeholder.w, h: placeholder.h, crop });
		}
		let layer;
		if (placeholder) {
			layer = placeholder;
			this.selectedId = placeholder.id;
			this.change(() => Object.assign(placeholder, props, { placeholder: false }), { panel: true });
		} else {
			layer = imageLayer({ ...props, ...this.tools.findFreeSpot(props.w, props.h) });
			this.selectedId = layer.id;
			this.change((d) => d.layers.splice(this.belowTextIndex(), 0, layer), { panel: true });
		}
		this.toast(__('Photo added', 'mugvio'));
		if (this.config.upload) {
			this.pendingUploads.set(layer.id, prepared);
			this.uploadPhoto(layer.id);
		}
	}

	/**
	 * Uploads (or re-uploads) a prepared photo for a layer.
	 *
	 * @param {string} id Layer id.
	 */
	async uploadPhoto(id) {
		const prepared = this.pendingUploads.get(id);
		const find = () => this.design.layers.find((l) => l.id === id);
		if (!prepared || !find()) return;
		Object.assign(find(), { uploading: true, error: false, progress: 0 });
		this.refreshLayerList();
		try {
			const res = await this.config.upload(prepared.blob, prepared.type, (p) => {
				const layer = find();
				if (!layer) return;
				layer.progress = p;
				const bar = this.root.querySelector(`[data-progress="${id}"]`);
				if (bar) bar.style.setProperty('--mv-progress', `${Math.round(p * 100)}%`);
			});
			const layer = find();
			if (!layer) return;
			const local = layer.src;
			this.change(() => Object.assign(layer, { src: res.url, file: res.id, uploading: false, progress: 1 }));
			this.pendingUploads.delete(id);
			// Keep the decoded local image until the server copy is cached.
			setTimeout(() => URL.revokeObjectURL(local), 30000);
		} catch (err) {
			const layer = find();
			if (layer) Object.assign(layer, { uploading: false, error: true });
			this.refreshLayerList();
			const msg = !navigator.onLine
				? __("You're offline. Your photo will upload when you try again.", 'mugvio')
				: err?.message || __('Your photo could not be uploaded. Please try again.', 'mugvio');
			this.toast(msg, 'error');
		}
	}

	/**
	 * Checks the design before it is added to the cart.
	 *
	 * @return {{layerId: string|null, tab: string, message: string}|null} First problem or null.
	 */
	validate() {
		const layers = this.design.layers.filter((l) => !l.hidden);
		const photos = layers.filter((l) => l.type === 'image');
		const texts = layers.filter((l) => l.type === 'text');
		const uploading = photos.find((l) => l.uploading);
		if (uploading) return { layerId: uploading.id, tab: 'photo', message: __('Please wait until your photo has finished uploading.', 'mugvio') };
		const failed = photos.find((l) => l.error);
		if (failed) return { layerId: failed.id, tab: 'photo', message: __('One of your photos could not be uploaded. Please try again.', 'mugvio') };
		const missing = photos.find((l) => l.placeholder && (l.required || this.config.requirePhoto));
		if (missing) return { layerId: missing.id, tab: 'photo', message: __('Please add your photo.', 'mugvio') };
		if (this.config.requirePhoto && !photos.some((l) => !l.placeholder)) return { layerId: null, tab: 'photo', message: __('Please add your photo.', 'mugvio') };
		const emptyText = texts.find((l) => l.required && !String(l.text).trim());
		if (emptyText) return { layerId: emptyText.id, tab: 'text', message: __('Please fill in your text.', 'mugvio') };
		if (this.config.requireText && !texts.some((l) => String(l.text).trim())) return { layerId: texts[0]?.id || null, tab: 'text', message: __('Please add your text.', 'mugvio') };
		if (!layers.some((l) => (l.type === 'text' ? String(l.text).trim() : !l.placeholder))) {
			return { layerId: null, tab: 'templates', message: __('Your mug is still empty. Add some text or a photo first.', 'mugvio') };
		}
		return null;
	}

	/**
	 * Brings a validation problem into view: opens the tab, selects the layer, scrolls and focuses.
	 *
	 * @param {{layerId: string|null, tab: string, message: string}} problem Problem.
	 */
	showProblem(problem) {
		this.tab = problem.tab;
		this.selectedId = problem.layerId || this.selectedId;
		this.renderPanel();
		this.tools.refresh();
		const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
		this.root.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
		this.toast(problem.message, 'error');
		const target = this.ref.body.querySelector(problem.tab === 'text' ? '#mv-text-input' : problem.tab === 'photo' ? '[data-ref-drop]' : '.mv-template, .mv-tool');
		if (target) {
			target.classList.add('mv-attention');
			setTimeout(() => target.classList.remove('mv-attention'), 1200);
			(target.matches('label') ? target.querySelector('input') || target : target).focus?.({ preventScroll: true });
		}
	}

	deleteLayer(id) {
		const idx = this.design.layers.findIndex((l) => l.id === id);
		if (idx < 0) return;
		this.change((d) => d.layers.splice(idx, 1), { panel: false });
		if (this.selectedId === id) this.selectedId = null;
		this.renderPanel();
		this.tools.refresh();
		this.announce(__('Layer deleted', 'mugvio'));
	}

	/* ---------------- Events ---------------- */

	onClick(e) {
		const btn = e.target.closest('[data-action],[data-tab],[data-view]');
		if (!btn || !this.root.contains(btn)) return;
		if (btn.dataset.tab) return this.setTab(btn.dataset.tab);
		if (btn.dataset.view) return this.selectView(btn.dataset.view);
		const { action } = btn.dataset;
		const id = btn.dataset.id;
		switch (action) {
			case 'undo':
				return this.undo();
			case 'redo':
				return this.redo();
			case 'reset':
				return this.reset();
			case 'select':
				if (e.target.closest('.mv-layer__actions')) return;
				return this.selectLayer(id);
			case 'toggle-hidden': {
				const layer = this.design.layers.find((l) => l.id === id);
				if (layer) this.change(() => (layer.hidden = !layer.hidden));
				return;
			}
			case 'delete':
				return this.deleteLayer(id);
			case 'forward':
				return this.moveLayer(id, 1);
			case 'backward':
				return this.moveLayer(id, -1);
			case 'retry-upload':
				return this.uploadPhoto(id);
			case 'add-text':
				return this.addText();
			case 'font':
				this.updateSelected({ font: id }, { panel: false });
				this.ref.body.querySelectorAll('.mv-font').forEach((b) => b.setAttribute('aria-checked', String(b.dataset.id === id)));
				ensureFont(id, this.selected?.bold ? 700 : 400, this.selected?.text).then(() => this.renderTexture(), () => {});
				return this.checkChars();
			case 'font-cat':
				this.fontCategory = btn.dataset.cat;
				return this.renderPanel();
			case 'clip-cat':
				this.clipCategory = btn.dataset.cat;
				return this.renderPanel();
			case 'swatch':
				return this.applySwatch(btn.dataset.prop, btn.dataset.value, btn);
			case 'align':
				this.updateSelected({ align: btn.dataset.value });
				return this.markGroup(btn, 'aria-checked');
			case 'toggle': {
				const prop = btn.dataset.prop;
				const val = !this.selected?.[prop];
				this.updateSelected({ [prop]: val });
				btn.setAttribute('aria-pressed', String(val));
				return;
			}
			case 'mask':
				this.updateSelected({ mask: btn.dataset.value });
				return this.markGroup(btn, 'aria-checked');
			case 'add-clipart':
				return this.addClipart(btn.dataset.src);
			case 'template': {
				const tpl = this.templates.find((t) => t.id === id);
				if (tpl) this.applyTemplate(tpl);
				return;
			}
			case 'size':
				return this.setSize(btn.dataset.value);
			case 'mug-style':
				return this.setMugStyle(btn.dataset.value);
			default:
		}
	}

	markGroup(btn, attr) {
		btn.parentElement.querySelectorAll(`[${attr}]`).forEach((b) => b.setAttribute(attr, String(b === btn)));
	}

	applySwatch(prop, value, btn) {
		if (prop === 'mug-accent') {
			const style = this.mugStyle();
			this.change((d) => {
				d.mug.inside = value;
				if (style === 'handle') d.mug.handle = value;
			});
			this.applyMugToPreview();
			this.emit('mug', this.design.mug);
		} else {
			this.updateSelected({ [prop]: value });
		}
		if (btn) this.markGroup(btn, 'aria-checked');
	}

	setSize(size) {
		if (size === this.design.size) return;
		const before = printPixels(this.spec);
		this.change(
			(d) => {
				d.size = size;
				const after = printPixels(getMugSpec(size, this.printOverrides(size)));
				const dy = (after.height - before.height) / 2;
				d.layers.forEach((l) => (l.y += dy));
			},
			{ panel: true }
		);
		this.applyMugToPreview();
		this.emit('size', size);
		this.announce(sprintf(__('Mug size: %s', 'mugvio'), size === '15oz' ? __('15 oz', 'mugvio') : __('11 oz', 'mugvio')));
	}

	setMugStyle(style) {
		const accent = this.design.mug.inside !== this.design.mug.body && this.design.mug.body === MUG_WHITE ? this.design.mug.inside : this.config.mugColors[0] || MUG_COLORS[0];
		const map = {
			white: { body: MUG_WHITE, inside: MUG_WHITE, handle: MUG_WHITE },
			black: { body: MUG_BLACK, inside: MUG_BLACK, handle: MUG_BLACK },
			inside: { body: MUG_WHITE, inside: accent, handle: MUG_WHITE },
			handle: { body: MUG_WHITE, inside: accent, handle: accent },
		};
		this.change((d) => (d.mug = { ...map[style] }), { panel: true });
		this.applyMugToPreview();
		this.emit('mug', this.design.mug);
	}

	/**
	 * Applies a mug style and accent color (used by WooCommerce variation sync).
	 *
	 * @param {string} style Style id.
	 * @param {string} [color] Accent color for colored styles.
	 */
	setMug(style, color) {
		const accent = /^#[0-9a-f]{6}$/i.test(color || '') ? color.toUpperCase() : this.config.mugColors[0] || MUG_COLORS[0];
		const map = {
			white: { body: MUG_WHITE, inside: MUG_WHITE, handle: MUG_WHITE },
			black: { body: MUG_BLACK, inside: MUG_BLACK, handle: MUG_BLACK },
			inside: { body: MUG_WHITE, inside: accent, handle: MUG_WHITE },
			handle: { body: MUG_WHITE, inside: accent, handle: accent },
		};
		if (!map[style]) return;
		const next = map[style];
		const cur = this.design.mug;
		if (cur.body === next.body && cur.inside === next.inside && cur.handle === next.handle) return;
		this.change((d) => (d.mug = { ...next }), { panel: this.tab === 'mug' });
		this.applyMugToPreview();
		this.syncSubtitle();
	}

	onInput(e) {
		const el = e.target;
		if (el.dataset.range) return this.onRange(el);
		const prop = el.dataset.prop;
		if (!prop || !this.selected) return;
		if (prop === 'text') {
			const max = this.selected.maxChars || this.config.maxChars;
			const value = [...el.value].slice(0, max).join('');
			this.updateSelected({ text: value }, { merge: true });
			this.checkChars();
			this.refreshFontSamples(value);
		} else if (el.type === 'color') {
			if (prop === 'mug-accent') this.applySwatch(prop, el.value.toUpperCase());
			else this.updateSelected({ [prop]: el.value.toUpperCase() }, { merge: true });
		}
	}

	onChangeEvent(e) {
		const el = e.target;
		if (el.dataset.action === 'upload') {
			this.addPhoto(el.files?.[0]);
			el.value = '';
		}
	}

	refreshFontSamples(text) {
		const sample = text.split('\n')[0].slice(0, 14);
		this.ref.body.querySelectorAll('.mv-font').forEach((b) => {
			const s = b.querySelector('.mv-font__sample');
			const f = getFont(b.dataset.id);
			if (s) s.textContent = sample || f?.name || '';
		});
	}

	onRange(el) {
		const v = Number(el.value);
		const prop = el.dataset.range;
		const layer = this.selected;
		if (!layer) return;
		const H = printPixels(this.spec).height;
		if (prop === 'photo-size' || prop === 'clip-size') {
			const ratio = layer.w / layer.h;
			const h = (v / 100) * H;
			this.updateSelected({ h, w: h * ratio }, { merge: true });
		} else {
			this.updateSelected({ [prop]: v }, { merge: true });
		}
		const out = this.ref.body.querySelector(`[data-out="${prop}"]`);
		const text = this.formatValue(prop, v, el.dataset.unit);
		if (out) out.textContent = text;
		el.setAttribute('aria-valuetext', text);
		this.paintRange(el);
		if (prop === 'photo-size' && layer.type === 'image') {
			const head = el.closest('.mv-panel__body').querySelector('.mv-quality');
			if (head) head.outerHTML = this.qualityPill(layer);
		}
	}

	onKeydown(e) {
		const mod = e.metaKey || e.ctrlKey;
		if (mod && e.key.toLowerCase() === 'z' && !e.target.matches('textarea, input[type="text"]')) {
			e.preventDefault();
			if (e.shiftKey) this.redo();
			else this.undo();
			return;
		}
		// Roving focus in tab lists and radio groups.
		const group = e.target.closest('[role="tablist"],[role="radiogroup"]');
		if (group && ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(e.key)) {
			const items = [...group.querySelectorAll('[role="tab"],[role="radio"]')];
			const i = items.indexOf(e.target.closest('[role="tab"],[role="radio"]'));
			if (i < 0) return;
			e.preventDefault();
			let n = i;
			if (e.key === 'Home') n = 0;
			else if (e.key === 'End') n = items.length - 1;
			else n = (i + (e.key === 'ArrowLeft' || e.key === 'ArrowUp' ? -1 : 1) + items.length) % items.length;
			items[n].focus();
			items[n].click();
		}
	}

	bindDrop() {
		this.root.addEventListener('dragover', (e) => {
			const drop = e.target.closest?.('[data-ref-drop]');
			if (!drop) return;
			e.preventDefault();
			drop.classList.add('is-over');
		});
		this.root.addEventListener('dragleave', (e) => e.target.closest?.('[data-ref-drop]')?.classList.remove('is-over'));
		this.root.addEventListener('drop', (e) => {
			const drop = e.target.closest?.('[data-ref-drop]');
			if (!drop) return;
			e.preventDefault();
			drop.classList.remove('is-over');
			this.addPhoto(e.dataTransfer.files?.[0]);
		});
	}

	/* ---------------- Mobile bottom sheet ---------------- */

	bindSheet() {
		const handle = this.ref.handle;
		const editor = this.root.querySelector('.mv-editor');
		const snaps = [0.47, 0.18];
		let current = 0;
		const apply = (i) => {
			current = i;
			editor.style.setProperty('--mv-sheet-top', `${snaps[i] * 100}%`);
			editor.style.setProperty('--mv-stage-h', `calc(${snaps[i] * 100}% + 24px)`);
			editor.classList.toggle('is-expanded', i === 1);
			handle.setAttribute('aria-expanded', String(i === 1));
		};
		handle.addEventListener('click', () => apply(current === 0 ? 1 : 0));
		let startY = 0;
		let moved = false;
		handle.addEventListener('pointerdown', (e) => {
			startY = e.clientY;
			moved = false;
			handle.setPointerCapture(e.pointerId);
		});
		handle.addEventListener('pointermove', (e) => {
			if (!handle.hasPointerCapture(e.pointerId)) return;
			if (Math.abs(e.clientY - startY) > 24 && !moved) {
				moved = true;
				apply(e.clientY < startY ? 1 : 0);
			}
		});
		// Keep the preview visible when the on-screen keyboard opens.
		if (window.visualViewport) {
			window.visualViewport.addEventListener('resize', () => {
				const kb = window.innerHeight - window.visualViewport.height > 120;
				editor.classList.toggle('is-keyboard', kb);
				if (kb) editor.style.setProperty('--mv-editor-h', `${window.visualViewport.height}px`);
				else editor.style.removeProperty('--mv-editor-h');
			});
		}
	}

	/* ---------------- Public API ---------------- */

	/** Current design (deep copy). */
	getDesign() {
		return cloneDesign(this.design);
	}
}
