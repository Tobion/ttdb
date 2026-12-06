import { Controller } from '@hotwired/stimulus';

/*
 * Search field with suggestions (SPEC §4.2): fetches the suggestion fragment while typing (debounced) and
 * implements the ARIA combobox pattern – arrow keys move through the options, Enter opens the active one
 * (or submits the form for the results page), Escape closes the list. Without JavaScript the form simply
 * submits to the results page.
 */
export default class extends Controller {
    static targets = ['input', 'list', 'status'];
    static values = { url: String, minLength: { type: Number, default: 2 }, delay: { type: Number, default: 200 } };

    connect() {
        this.timer = null;
        this.request = null;
        this.closeOnOutside = (event) => {
            if (!this.element.contains(event.target)) {
                this.close();
            }
        };
        document.addEventListener('click', this.closeOnOutside);
    }

    disconnect() {
        document.removeEventListener('click', this.closeOnOutside);
        clearTimeout(this.timer);
        this.request?.abort();
    }

    update() {
        clearTimeout(this.timer);
        const query = this.inputTarget.value.trim();

        if (query.length < this.minLengthValue) {
            this.close();
            return;
        }

        this.timer = setTimeout(() => this.fetch(query), this.delayValue);
    }

    async fetch(query) {
        this.request?.abort();
        this.request = new AbortController();

        try {
            const response = await fetch(`${this.urlValue}?q=${encodeURIComponent(query)}`, {
                signal: this.request.signal,
                headers: { Accept: 'text/html' },
            });

            if (!response.ok || query !== this.inputTarget.value.trim()) {
                return;
            }

            this.listTarget.innerHTML = await response.text();
            this.open();
            const status = this.listTarget.querySelector('[data-search-status]')?.dataset.searchStatus ?? '';
            this.statusTarget.textContent = status;
        } catch (error) {
            if (error.name !== 'AbortError') {
                throw error;
            }
        }
    }

    navigate(event) {
        const options = this.options();

        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowUp': {
                if (this.listTarget.hidden || options.length === 0) {
                    return;
                }
                event.preventDefault();
                const current = options.indexOf(this.active());
                const step = event.key === 'ArrowDown' ? 1 : -1;
                this.activate(options[(current + step + options.length) % options.length]);
                break;
            }
            case 'Enter': {
                const active = this.active();
                if (active && !this.listTarget.hidden) {
                    event.preventDefault();
                    active.click();
                }
                break;
            }
            case 'Escape':
                if (!this.listTarget.hidden) {
                    event.preventDefault();
                    this.close();
                }
                break;
        }
    }

    // Keeps the focus in the field while an option is clicked (the list would otherwise close first).
    keepFocus(event) {
        event.preventDefault();
    }

    options() {
        return Array.from(this.listTarget.querySelectorAll('[role="option"]'));
    }

    active() {
        return this.listTarget.querySelector('[aria-selected="true"]');
    }

    activate(option) {
        this.options().forEach((element) => element.setAttribute('aria-selected', String(element === option)));
        this.inputTarget.setAttribute('aria-activedescendant', option.id);
        option.scrollIntoView({ block: 'nearest' });
    }

    open() {
        this.listTarget.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
        this.inputTarget.removeAttribute('aria-activedescendant');
    }

    close() {
        this.listTarget.hidden = true;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
        this.statusTarget.textContent = '';
    }
}
