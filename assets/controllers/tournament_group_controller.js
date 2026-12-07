import { Controller } from '@hotwired/stimulus';

/*
 * Tournament group page: hovering or focusing a player's row in the table highlights the player's games in
 * the list below; a click (or Enter/Space) pins the highlight until clicked again or another player is
 * chosen.
 */
export default class extends Controller {
    static targets = ['player', 'game'];

    connect() {
        this.pinned = null;
    }

    preview(event) {
        this.highlight(event.currentTarget.dataset.entry);
    }

    endPreview() {
        this.highlight(this.pinned);
    }

    toggle(event) {
        if (event.type === 'keydown') {
            event.preventDefault();
        }

        const entry = event.currentTarget.dataset.entry;
        this.pinned = this.pinned === entry ? null : entry;
        this.playerTargets.forEach((row) => row.setAttribute('aria-pressed', String(row.dataset.entry === this.pinned)));
        this.highlight(this.pinned);
    }

    highlight(entry) {
        this.playerTargets.forEach((row) => row.classList.toggle('is-highlighted', row.dataset.entry === entry));
        this.gameTargets.forEach((row) => {
            const involved = entry !== null && row.dataset.entries.split(' ').includes(entry);
            row.classList.toggle('is-highlighted', involved);
        });
    }
}
