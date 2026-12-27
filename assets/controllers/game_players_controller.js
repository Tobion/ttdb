import { Controller } from '@hotwired/stimulus';

/*
 * First names of the players below the label of every game in the match report form (SPEC §2.2.1): "A-X" with
 * "Tobias – Karl", as soon as one of them is selected in the lineup; "?" for a player not selected yet or covered
 * (lineup_cover_controller.js). The names come
 * from the options' data-first-name. Nothing is shown without JavaScript.
 *
 * Target "names": data-home and data-away with the player fields of the side, e.g. "[lineup][A]", separated by spaces.
 */
export default class extends Controller {
    static targets = ['names'];

    connect() {
        this.changed = () => this.update();
        // Also sent for a restored or discarded draft (form_draft_controller.js).
        this.element.addEventListener('change', this.changed);
        this.element.addEventListener('lineup-cover:changed', this.changed);
        this.update();
    }

    disconnect() {
        this.element.removeEventListener('change', this.changed);
        this.element.removeEventListener('lineup-cover:changed', this.changed);
    }

    update() {
        for (const target of this.namesTargets) {
            const sides = [target.dataset.home, target.dataset.away].map((fields) =>
                fields.split(' ').map((field) => this.firstName(field)),
            );

            // Zero-width space: a long doubles pair may break after the slash.
            target.textContent = sides.flat().some((name) => name !== null)
                ? sides.map((names) => names.map((name) => name ?? '?').join('/\u200b')).join(' – ')
                : '';
        }
    }

    firstName(field) {
        const select = this.element.querySelector(`select[name$="${field}"]`);

        // Covered until the other team has chosen
        if (select?.closest('[data-covered]')) {
            return null;
        }

        return select?.selectedOptions[0]?.dataset.firstName ?? null;
    }
}
