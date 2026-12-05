import { Controller } from '@hotwired/stimulus';

/**
 * Scoresheet photo upload: downscales the photo in the browser before uploading (long edge 1600 px,
 * JPEG) – smaller uploads on hall Wi-Fi, and iPhone HEIC photos become JPEG. Without JavaScript, or if
 * the browser can't decode the photo, the original file is uploaded.
 */
export const MAX_EDGE = 1600;

export function targetSize(width, height, maxEdge = MAX_EDGE) {
    const scale = Math.min(1, maxEdge / Math.max(width, height));

    return { width: Math.round(width * scale), height: Math.round(height * scale) };
}

export default class extends Controller {
    static targets = ['input', 'button', 'progress'];

    async resize() {
        const file = this.inputTarget.files[0];

        if (!file || typeof createImageBitmap !== 'function' || typeof DataTransfer !== 'function') {
            return;
        }

        this.pending = this.#downscale(file);
        await this.pending;
        this.pending = null;
    }

    async submit(event) {
        if (this.pending) {
            event.preventDefault();
            await this.pending;
            this.element.requestSubmit();

            return;
        }

        this.progressTarget.hidden = false;
        // Disabled after the submit event, so the form is still submitted.
        setTimeout(() => (this.buttonTarget.disabled = true));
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
