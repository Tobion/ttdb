import { Controller } from '@hotwired/stimulus';

/*
 * Tournament group page: hovering a player's eye column (or focusing its button) highlights the player's
 * games in the list below; a click on the row or its button pins the highlight until clicked again or
 * another player is chosen. The button (aria-pressed) makes it usable with the keyboard and screen readers; a
 * click on the player's name still opens the player page.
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
        if (event.target.closest('a')) {
            return;
        }

        const entry = event.currentTarget.dataset.entry;
        this.pinned = this.pinned === entry ? null : entry;
        this.playerTargets.forEach((row) => {
            row.querySelector('.highlight-toggle')?.setAttribute('aria-pressed', String(row.dataset.entry === this.pinned));
        });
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
