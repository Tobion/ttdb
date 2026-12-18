/*
 * Service worker for entering results offline (SPEC §2.2.3 "Local draft and offline entry"). Registered only by
 * the two result forms, with the scopes /match/ and /tournament-group/: the result form pages are network first
 * (online from the server, the copy updated; offline the copy), the versioned assets they load cache first.
 * Everything else passes through. The forms' drafts live in localStorage (form_draft_controller.js).
 */
const PAGES = 'result-forms-v1';
const ASSETS = 'result-assets-v1';
const FORM = /^\/(match|tournament-group)\/[0-9a-f-]{36}\/edit$/;

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        // The network request for a page starts while the worker boots: no delay for pages passed through.
        await self.registration.navigationPreload?.enable();

        for (const name of await caches.keys()) {
            if (![PAGES, ASSETS].includes(name)) {
                await caches.delete(name);
            }
        }

        await self.clients.claim();
    })());
});

// The page that registered the worker wasn't controlled by it yet: it sends its URL and the assets it loaded.
self.addEventListener('message', (event) => {
    if (event.data?.type === 'cache') {
        event.waitUntil(remember(event.data.page, event.data.assets ?? []));
    }
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (FORM.test(url.pathname)) {
        event.respondWith(page(event, url));
    } else if (isAsset(url)) {
        event.respondWith(asset(request));
    }
});

async function page(event, url) {
    try {
        const response = (await event.preloadResponse) ?? (await fetch(event.request));

        // The form as loaded without a photo's prefill (?photo=1) is the offline copy.
        if (response.ok && !response.redirected && '' === url.search) {
            const cache = await caches.open(PAGES);
            await cache.put(url.pathname, response.clone());
        }

        return response;
    } catch (error) {
        const copy = await caches.match(url.pathname, { cacheName: PAGES });

        if (copy) {
            return copy;
        }

        throw error;
    }
}

async function asset(request) {
    const cached = await caches.match(request, { cacheName: ASSETS });

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        const cache = await caches.open(ASSETS);
        await cache.put(request, response.clone());
    }

    return response;
}

async function remember(page, assets) {
    const url = new URL(page, self.location.origin);

    if (FORM.test(url.pathname)) {
        const response = await fetch(url.pathname, { credentials: 'same-origin' });

        if (response.ok && !response.redirected) {
            await (await caches.open(PAGES)).put(url.pathname, response);
        }
    }

    const cache = await caches.open(ASSETS);

    await Promise.all(assets
        .map((asset) => new URL(asset, self.location.origin))
        .filter((asset) => asset.origin === self.location.origin && isAsset(asset))
        .map(async (asset) => {
            if (!(await cache.match(asset.href))) {
                await cache.add(asset.href).catch(() => {});
            }
        }));
}

/** Versioned AssetMapper files, icons and the manifest (never change under the same URL, or rarely). */
function isAsset(url) {
    return url.pathname.startsWith('/assets/') || /^\/(favicon[^/]*|icon-\d+\.png|logo[^/]*\.svg|site\.webmanifest)$/.test(url.pathname);
}
