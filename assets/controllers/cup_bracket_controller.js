import { Controller } from '@hotwired/stimulus';

/*
 * Cup bracket: hovering (or focusing) the eye in front of a first-round team highlights the team in every
 * round; a click on a team line in any round (or the eye) pins the highlight until clicked again or another
 * team is chosen. A click on the team name still opens the team page. Same behaviour as tournament_group_controller.js.
 */
export default class extends Controller {
    static targets = ['team'];

    connect() {
        this.pinned = null;
    }

    preview(event) {
        this.highlight(event.currentTarget.dataset.team);
    }

    endPreview() {
        this.highlight(this.pinned);
    }

    toggle(event) {
        if (event.target.closest('a')) {
            return;
        }

        const team = event.currentTarget.dataset.team;
        this.pinned = this.pinned === team ? null : team;
        this.element.querySelectorAll('.highlight-toggle').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.team === this.pinned));
        });
        this.highlight(this.pinned);
    }

    highlight(team) {
        this.teamTargets.forEach((line) => line.classList.toggle('is-highlighted', line.dataset.team === team));
    }
}
