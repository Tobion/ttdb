import { Controller } from '@hotwired/stimulus';

/*
 * Local draft of a result form (SPEC §2.2.3 "Local draft and offline entry"): every input is kept in the browser's
 * localStorage until the form is saved, so nothing typed is lost (reload, closed tab, crash, offline). Opening the
 * form again restores the draft – automatically if the form shows the same values as when the draft was started,
 * otherwise (the server's values changed, or a photo prefilled the form) after asking.
 *
 * Values: key (one draft per form and match/group), prefilled (the form shows a photo's reading), submitted (shown
 * again after a rejected save), texts with %date% / %time% placeholders. The CSRF token is never stored.
 */
export default class extends Controller {
    static targets = ['notice', 'warning', 'status', 'restored', 'ask', 'question', 'offline'];

    static values = {
        key: String,
        prefilled: Boolean,
        submitted: Boolean,
        statusText: String,
        restoredText: String,
        askText: String,
    };

    connect() {
        this.storageKey = 'draft:' + this.keyValue;
        this.initial = this.values();
        this.version = hash(this.initial);
        this.timer = null;
        this.save = this.save.bind(this);
        this.offline = this.offline.bind(this);
        this.submitted = this.submitted.bind(this);

        if (!storageWorks()) {
            this.warningTarget.hidden = false;

            return;
        }

        this.noticeTarget.hidden = false;
        this.element.addEventListener('input', this.save);
        this.element.addEventListener('change', this.save);
        this.element.addEventListener('turbo:fetch-request-error', this.offline);
        this.element.addEventListener('turbo:submit-end', this.submitted);

        // Shown again after a rejected save: the server's values count – the user's input with the errors, or
        // the current games after a conflict – and become the draft (restoring would hide the conflict).
        if (this.submittedValue) {
            this.store();

            return;
        }

        this.offer(this.load());
    }

    disconnect() {
        this.element.removeEventListener('input', this.save);
        this.element.removeEventListener('change', this.save);
        this.element.removeEventListener('turbo:fetch-request-error', this.offline);
        this.element.removeEventListener('turbo:submit-end', this.submitted);
        clearTimeout(this.timer);
    }

    /** A draft different from the form: restored right away if the form is as it was then, otherwise asked. */
    offer(draft) {
        if (!draft || sameValues(draft.values, this.initial)) {
            return;
        }

        this.draft = draft;

        if (draft.version === this.version && !this.prefilledValue) {
            this.apply(draft.values);
            this.restoredTarget.querySelector('span').textContent = this.restoredTextValue.replace('%date%', dateTime(draft.savedAt));
            this.restoredTarget.hidden = false;

            return;
        }

        this.questionTarget.textContent = this.askTextValue.replace('%date%', dateTime(draft.savedAt));
        this.askTarget.hidden = false;
    }

    /** "Wiederherstellen": the user takes the draft over the form's current values. */
    restore() {
        this.apply(this.draft.values);
        this.askTarget.hidden = true;
        this.store();
    }

    /** "Verwerfen": back to the values from the server (or the photo) and no draft. */
    discard() {
        this.apply(this.initial);
        this.remove();
        this.restoredTarget.hidden = true;
        this.askTarget.hidden = true;
        this.statusTarget.textContent = '';
    }

    save(event) {
        if (this.applying || isToken(event.target)) {
            return;
        }

        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.store(), 300);
    }

    store() {
        const savedAt = Date.now();

        try {
            localStorage.setItem(this.storageKey, JSON.stringify({ values: this.values(), version: this.version, savedAt }));
        } catch {
            this.warningTarget.hidden = false;

            return;
        }

        this.statusTarget.textContent = this.statusTextValue.replace('%time%', time(savedAt));
    }

    submitted(event) {
        if (event.target === this.element && event.detail.success) {
            clearTimeout(this.timer);
            this.remove();
        }
    }

    /** Saving failed without a connection: the draft stays. */
    offline(event) {
        if (event.target === this.element) {
            this.offlineTarget.hidden = false;
        }
    }

    load() {
        try {
            const draft = JSON.parse(localStorage.getItem(this.storageKey) ?? 'null');

            return draft && Array.isArray(draft.values) ? draft : null;
        } catch {
            return null;
        }
    }

    remove() {
        try {
            localStorage.removeItem(this.storageKey);
        } catch {
            // Nothing stored then.
        }
    }

    /** @returns {Array<[string, string]>} the form's fields without the CSRF token */
    values() {
        return Array.from(this.element.elements)
            .filter((field) => field.name && !isToken(field) && !['submit', 'button', 'file'].includes(field.type))
            .map((field) => [field.name, field.value]);
    }

    apply(values) {
        const byName = new Map(values);
        // The change events below are not the user's input: no draft from them.
        this.applying = true;

        for (const field of this.element.elements) {
            if (!byName.has(field.name) || isToken(field) || field.value === byName.get(field.name)) {
                continue;
            }

            const value = byName.get(field.name);

            if (field.tomselect) {
                // Autocomplete selects (player choice): update the widget too.
                field.tomselect.setValue(value, true);
            } else {
                field.value = value;
            }

            // Restored values in folded sections (e.g. the no-show choice) must be visible.
            if (value !== '') {
                const details = field.closest('details:not([open])');
                details?.setAttribute('open', '');
            }

            field.dispatchEvent(new Event('change', { bubbles: true }));
        }

        this.applying = false;
    }
}

function storageWorks() {
    try {
        localStorage.setItem('draft:test', '1');
        localStorage.removeItem('draft:test');

        return true;
    } catch {
        return false;
    }
}

function isToken(field) {
    return field.name?.endsWith('[_token]') || field.name === '_token' || field.name === '_csrf_token';
}

function sameValues(a, b) {
    return JSON.stringify(a) === JSON.stringify(b);
}

/** A short fingerprint of the form's values (FNV-1a). */
function hash(values) {
    let h = 0x811c9dc5;

    for (const char of JSON.stringify(values)) {
        h ^= char.codePointAt(0);
        h = Math.imul(h, 0x01000193);
    }

    return (h >>> 0).toString(36);
}

function dateTime(timestamp) {
    return new Intl.DateTimeFormat('de-CH', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })
        .format(new Date(timestamp))
        .replace(',', '');
}

function time(timestamp) {
    return new Intl.DateTimeFormat('de-CH', { hour: '2-digit', minute: '2-digit' }).format(new Date(timestamp));
}
