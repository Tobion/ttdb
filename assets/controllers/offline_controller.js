import { Controller } from '@hotwired/stimulus';

/*
 * Offline entry of a result form (SPEC §2.2.3): registers the service worker (public/sw.js) for the form's area
 * (/match/ or /tournament-group/), so the form can be reopened without a connection, hands it the page and its
 * assets to keep, and shows a banner while offline.
 */
export default class extends Controller {
    static targets = ['banner'];

    connect() {
        this.update = this.update.bind(this);
        window.addEventListener('online', this.update);
        window.addEventListener('offline', this.update);
        this.update();
        this.register();
    }

    disconnect() {
        window.removeEventListener('online', this.update);
        window.removeEventListener('offline', this.update);
    }

    update() {
        this.bannerTarget.hidden = navigator.onLine;
    }

    async register() {
        if (!('serviceWorker' in navigator) || !navigator.onLine) {
            return;
        }

        const scope = '/' + window.location.pathname.split('/')[1] + '/';

        try {
            const registration = await navigator.serviceWorker.register('/sw.js', { scope });
            const worker = registration.active ?? (await navigator.serviceWorker.ready).active;
            worker?.postMessage({
                type: 'cache',
                page: window.location.pathname,
                assets: performance.getEntriesByType('resource').map((entry) => entry.name),
            });
        } catch {
            // Without a service worker the draft still keeps the input (only reopening offline doesn't work).
        }
    }
}
