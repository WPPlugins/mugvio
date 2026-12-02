/**
 * Product page entry: mounts the editor and connects it to the WooCommerce add-to-cart form.
 *
 * Flow on "Add to cart":
 *  1. validate the design (required photo/text, uploads finished),
 *  2. render the cart thumbnail and the 300 DPI print file in the browser,
 *  3. send them with the design JSON to the server (nonce-protected AJAX),
 *  4. put the returned design token in the form and let WooCommerce continue.
 *
 * Configuration comes from `window.mugvioProduct` (printed by PHP with wp_json_encode).
 *
 * @module mugvio/product
 */

import { MugvioEditor } from './editor/editor.js';
import { renderMugThumbnail, renderPrintFile } from './engine/index.js';
import { __ } from './editor/i18n.js';

const cfg = window.mugvioProduct;

/**
 * POSTs FormData to admin-ajax with upload progress.
 *
 * @param {FormData} data       Payload (action + nonce added here).
 * @param {string}   action     AJAX action.
 * @param {Function} [progress] Receives 0–1.
 * @return {Promise<object>} `data` of a successful wp_send_json_success response.
 */
function post(data, action, progress) {
	data.append('action', action);
	data.append('nonce', cfg.nonce);
	data.append('product_id', String(cfg.productId));
	return new Promise((resolve, reject) => {
		const xhr = new XMLHttpRequest();
		xhr.open('POST', cfg.ajaxUrl);
		xhr.responseType = 'json';
		xhr.timeout = 120000;
		if (progress) xhr.upload.addEventListener('progress', (e) => e.lengthComputable && progress(e.loaded / e.total));
		xhr.addEventListener('load', () => {
			const res = xhr.response;
			if (xhr.status >= 200 && xhr.status < 300 && res && res.success) resolve(res.data);
			else reject(new Error(res?.data?.message || __('Something went wrong. Please try again.', 'mugvio')));
		});
		xhr.addEventListener('error', () => reject(new Error(__('Connection lost. Please check your internet and try again.', 'mugvio'))));
		xhr.addEventListener('timeout', () => reject(new Error(__('The upload took too long. Please try again.', 'mugvio'))));
		xhr.send(data);
	});
}

function uploadPhoto(blob, type, progress) {
	const fd = new FormData();
	fd.append('photo', blob, type === 'image/png' ? 'photo.png' : 'photo.jpg');
	return post(fd, 'mugvio_upload_photo', progress);
}

async function mount() {
	const root = document.getElementById('mugvio-designer');
	if (!root || !cfg) return;
	// Optional extension modules (URLs provided by PHP through the `mugvio_editor_config` filter).
	const extensions = await Promise.all((cfg.extensions || []).map((url) => import(url).catch(() => null)));
	if (root.dataset.theme === 'auto') {
		const mq = window.matchMedia('(prefers-color-scheme: dark)');
		const apply = () => (root.dataset.theme = mq.matches ? 'dark' : 'light');
		apply();
		mq.addEventListener?.('change', () => {
			apply();
			window.mugvio?.editor?.applyAccentContrast();
		});
	}

	const editor = new MugvioEditor(root, {
		...cfg.editor,
		upload: uploadPhoto,
	});
	root.classList.add('is-ready');
	window.mugvio = { editor };
	extensions.forEach((mod) => mod && typeof mod.default === 'function' && mod.default(editor, cfg));

	const form = document.querySelector('form.cart');
	if (!form) return;
	syncVariations(form, editor, cfg.variationMap || {});
	let tokenInput = form.querySelector('input[name="mugvio_token"]');
	if (!tokenInput) {
		tokenInput = document.createElement('input');
		tokenInput.type = 'hidden';
		tokenInput.name = 'mugvio_token';
		form.appendChild(tokenInput);
	}

	let ready = false;
	let busy = false;
	let lastButton = null;

	const setBusy = (button, on) => {
		busy = on;
		if (!button) return;
		button.classList.toggle('mugvio-busy', on);
		button.setAttribute('aria-busy', on ? 'true' : 'false');
		if (on) {
			button.dataset.mugvioLabel = button.innerHTML;
			button.textContent = __('Saving your design…', 'mugvio');
		} else if (button.dataset.mugvioLabel) {
			button.innerHTML = button.dataset.mugvioLabel;
		}
	};

	async function prepare(button) {
		const problem = editor.validate();
		if (problem) {
			editor.showProblem(problem);
			return false;
		}
		setBusy(button, true);
		try {
			const design = editor.getDesign();
			const printSize = editor.printOverrides();
			const [thumb, print] = await Promise.all([
				renderMugThumbnail(design, { printSize }),
				renderPrintFile(design, { printSize }).catch(() => null),
			]);
			const fd = new FormData();
			fd.append('design', JSON.stringify(design));
			fd.append('preview', thumb, 'preview.jpg');
			if (print) fd.append('print', print, 'print.png');
			const res = await post(fd, 'mugvio_save_design');
			tokenInput.value = res.token;
			return true;
		} catch (err) {
			editor.toast(err.message, 'error');
			return false;
		} finally {
			setBusy(button, false);
		}
	}

	const intercept = async (e) => {
		if (ready) return;
		const button = e.type === 'click' ? e.currentTarget : e.submitter || form.querySelector('[type="submit"][name="add-to-cart"], .single_add_to_cart_button');
		if (button?.disabled || button?.classList.contains('disabled')) return;
		e.preventDefault();
		e.stopImmediatePropagation();
		if (busy) return;
		lastButton = button;
		if (await prepare(button)) {
			ready = true;
			// Re-trigger so the theme's own (AJAX) add-to-cart handlers run with the token in place.
			if (lastButton && typeof lastButton.click === 'function') lastButton.click();
			else form.requestSubmit ? form.requestSubmit() : form.submit();
			setTimeout(() => {
				ready = false;
			}, 0);
		}
	};

	form.addEventListener('submit', intercept, true);
	form.querySelectorAll('.single_add_to_cart_button').forEach((b) => b.addEventListener('click', intercept, true));
}

/**
 * Two-way sync between WooCommerce variation dropdowns and the editor's size / mug style.
 *
 * @param {HTMLFormElement} form   Add-to-cart form.
 * @param {MugvioEditor}    editor Editor.
 * @param {object}          map    { size: {attribute, values: {value: '11oz'}}, mug: {attribute, values: {value: {style, color}}} }
 */
function syncVariations(form, editor, map) {
	const field = (name) => (name ? form.querySelector(`select[name="${CSS.escape(name)}"]`) : null);
	const sizeSelect = field(map.size?.attribute);
	const mugSelect = field(map.mug?.attribute);
	const setSelect = (select, value) => {
		if (!select || value === undefined || select.value === value) return;
		if (![...select.options].some((o) => o.value === value)) return;
		select.value = value;
		select.dispatchEvent(new Event('change', { bubbles: true }));
	};

	if (sizeSelect) {
		const fromSelect = () => {
			const size = map.size.values[sizeSelect.value];
			if (size && size !== editor.design.size) editor.setSize(size);
		};
		sizeSelect.addEventListener('change', fromSelect);
		fromSelect();
		editor.on('size', (size) => setSelect(sizeSelect, Object.keys(map.size.values).find((v) => map.size.values[v] === size)));
	}
	if (mugSelect) {
		const fromSelect = () => {
			const m = map.mug.values[mugSelect.value];
			if (m) editor.setMug(m.style, m.color);
		};
		mugSelect.addEventListener('change', fromSelect);
		fromSelect();
		editor.on('mug', (mug) => {
			const style = editor.mugStyle();
			const match = Object.keys(map.mug.values).find((v) => {
				const m = map.mug.values[v];
				return m.style === style && (style === 'white' || style === 'black' || !m.color || m.color.toUpperCase() === mug.inside.toUpperCase());
			});
			setSelect(mugSelect, match);
		});
	}
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount);
else mount();
