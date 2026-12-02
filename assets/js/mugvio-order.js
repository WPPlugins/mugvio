/**
 * Order screen: re-creates a print file from the saved design with the same render engine
 * used on the product page, then stores it on the server.
 *
 * @module mugvio/order
 */

import { renderPrintFile, setFontCatalog } from './engine/index.js';

const cfg = window.mugvioOrder;

function init() {
	if (!cfg) return;
	setFontCatalog(cfg.fonts, cfg.fontsUrl);
	document.addEventListener('click', async (e) => {
		const btn = e.target.closest('.mugvio-order-item [data-recreate]');
		if (!btn) return;
		e.preventDefault();
		const box = btn.closest('.mugvio-order-item');
		const status = box.querySelector('[data-status]');
		const link = box.querySelector('[data-download]');
		btn.disabled = true;
		status.textContent = cfg.creating;
		try {
			const design = JSON.parse(btn.dataset.design);
			const printSize = JSON.parse(btn.dataset.printSize || '{}');
			const blob = await renderPrintFile(design, { printSize });
			const fd = new FormData();
			fd.append('action', 'mugvio_store_print');
			fd.append('nonce', cfg.nonce);
			fd.append('item', box.dataset.item);
			fd.append('print', blob, 'print.png');
			const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then((r) => r.json());
			if (!res.success) throw new Error(res.data?.message || cfg.failed);
			status.textContent = res.data.status;
			if (link) {
				link.hidden = false;
				link.href = res.data.url;
			}
		} catch (err) {
			status.textContent = err.message || cfg.failed;
		} finally {
			btn.disabled = false;
		}
	});
}

init();
(cfg?.extensions || []).forEach((url) => import(url).then((m) => m.default?.(cfg)).catch(() => {}));
