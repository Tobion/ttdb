import { Controller } from '@hotwired/stimulus';

/**
 * Scoresheet photo button on the match page: choosing a photo uploads it right away. The photo is
 * downscaled in the browser first (long edge 1600 px, JPEG) – smaller uploads on hall Wi-Fi, and iPhone
 * HEIC photos become JPEG. Without JavaScript the submit button stays visible and the original file is
 * uploaded; if the browser can't decode the photo, the original is uploaded too.
 */
export const MAX_EDGE = 1600;

export function targetSize(width, height, maxEdge = MAX_EDGE) {
    const scale = Math.min(1, maxEdge / Math.max(width, height));

    return { width: Math.round(width * scale), height: Math.round(height * scale) };
}

export default class extends Controller {
    static targets = ['input', 'button', 'label', 'progress'];

    connect() {
        // With JavaScript, choosing a photo is enough.
        this.buttonTarget.hidden = true;
    }

    async upload() {
        const file = this.inputTarget.files[0];

        if (!file) {
            return;
        }

        if (typeof createImageBitmap === 'function' && typeof DataTransfer === 'function') {
            await this.#downscale(file);
        }

        this.element.requestSubmit();
    }

    submit() {
        this.progressTarget.hidden = false;
        this.labelTarget.setAttribute('aria-disabled', 'true');
        this.labelTarget.classList.add('is-busy');
        // Disabled after the submit event, so the form is still submitted.
        setTimeout(() => (this.inputTarget.disabled = true));
    }

    async #downscale(file) {
        try {
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const { width, height } = targetSize(bitmap.width, bitmap.height);
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            canvas.getContext('2d').drawImage(bitmap, 0, 0, width, height);
            bitmap.close();
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

            if (!blob) {
                return;
            }

            const transfer = new DataTransfer();
            transfer.items.add(new File([blob], 'matchblatt.jpg', { type: 'image/jpeg' }));
            this.inputTarget.files = transfer.files;
        } catch {
            // Keep the original file; the server validates it.
        }
    }
}
