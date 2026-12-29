import { Controller } from '@hotwired/stimulus';

/*
 * First names of the players beside the label of every game in the match report form (SPEC §2.2.1): "A-X" with
 * "Tobias – Karl", as soon as one of them is selected in the lineup; "?" for a player not selected yet or covered
 * (lineup_cover_controller.js). The names come
 * from the options' data-first-name. Nothing is shown without JavaScript.
 *
 * The names of each side are also kept in data-home-name and data-away-name, empty until all of them are known, for the
 * score pad (score_pad_controller.js).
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

            [target.dataset.homeName, target.dataset.awayName] = sides.map((names) =>
                names.includes(null) ? '' : names.join('/'),
            );

            // Doubles: a line for each pair
            const doubles = sides[0].length > 1;
            target.classList.toggle('games__players--doubles', doubles);
            target.textContent = sides.flat().some((name) => name !== null)
                ? sides.map((names) => names.map((name) => name ?? '?').join('/')).join(doubles ? ' –\n' : ' – ')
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
