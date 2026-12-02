/**
 * Prepares a customer photo in the browser before upload:
 *  - applies the EXIF orientation (phone photos come out the right way up),
 *  - downsizes very large photos (faster upload, still sharp at 300 DPI),
 *  - re-encodes the pixels, which removes EXIF metadata such as GPS location.
 *
 * @module mugvio/editor/image-prep
 */

const MAX_SIDE = 4000;

async function decode(file) {
	if (typeof createImageBitmap === 'function') {
		try {
			return await createImageBitmap(file, { imageOrientation: 'from-image' });
		} catch (e) {
			// Fall back to <img> decoding below.
		}
	}
	const url = URL.createObjectURL(file);
	try {
		const img = new Image();
		img.src = url;
		await img.decode();
		return img;
	} finally {
		URL.revokeObjectURL(url);
	}
}

function hasTransparency(source, w, h) {
	const c = document.createElement('canvas');
	const s = Math.min(1, 256 / Math.max(w, h));
	c.width = Math.max(1, Math.round(w * s));
	c.height = Math.max(1, Math.round(h * s));
	const ctx = c.getContext('2d', { willReadFrequently: true });
	ctx.drawImage(source, 0, 0, c.width, c.height);
	const data = ctx.getImageData(0, 0, c.width, c.height).data;
	for (let i = 3; i < data.length; i += 4) if (data[i] < 250) return true;
	return false;
}

/**
 * @param {File} file JPG, PNG or WEBP.
 * @return {Promise<{blob: Blob, width: number, height: number, type: string}>}
 */
export async function prepareImage(file) {
	const source = await decode(file);
	const w0 = source.width || source.naturalWidth;
	const h0 = source.height || source.naturalHeight;
	if (!w0 || !h0) throw new Error('decode');
	const k = Math.min(1, MAX_SIDE / Math.max(w0, h0));
	const width = Math.round(w0 * k);
	const height = Math.round(h0 * k);
	const canvas = document.createElement('canvas');
	canvas.width = width;
	canvas.height = height;
	const ctx = canvas.getContext('2d');
	ctx.imageSmoothingQuality = 'high';
	ctx.drawImage(source, 0, 0, width, height);
	const alpha = file.type !== 'image/jpeg' && hasTransparency(source, w0, h0);
	if (source.close) source.close();
	const type = alpha ? 'image/png' : 'image/jpeg';
	const blob = await new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('encode'))), type, 0.92));
	return { blob, width, height, type };
}
