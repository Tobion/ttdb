import { Controller } from '@hotwired/stimulus';
import { gameInput, gameResult, isComplete, setInputs } from '../game_result.js';

/*
 * State of every game in a result form (match report, tournament group), with the values entered so far: the row gets
 * data-state ("open", "valid", "invalid") for the styles and the score pad (score_pad_controller.js) and shows the sets
 * won (.games__tally). The empty set fields of a decided game (3:0, w.o.) are faded and skipped by the tab key; they
 * can still be clicked.
 */
export default class extends Controller {
    static targets = ['game'];

    static values = { setsToWin: Number };

    connect() {
        this.changed = () => this.update();
        this.typed = (event) => this.type(event);
        this.left = (event) => this.leave(event);
        // Also sent for a restored or discarded draft (form_draft_controller.js).
        this.element.addEventListener('change', this.changed);
        this.element.addEventListener('input', this.typed);
        this.element.addEventListener('keydown', this.left);
        this.update();
    }

    disconnect() {
        this.element.removeEventListener('change', this.changed);
        this.element.removeEventListener('input', this.typed);
        this.element.removeEventListener('keydown', this.left);
    }

    /** The rest follows when leaving the field (change). */
    type(event) {
        if (isComplete(event.target.value)) {
            this.update();
        }
    }

    /**
     * The browser chooses the next field before the change event: whether the game is decided must be known by then, also
     * for the shorthand ("5"), which is not counted while typing.
     */
    leave(event) {
        if (event.key === 'Tab') {
            this.update();
        }
    }

    update() {
        for (const row of this.gameTargets) {
            const { state, home = 0, away = 0 } = gameResult(gameInput(row), this.setsToWinValue);
            row.dataset.state = state;
            row.querySelector('.games__tally').textContent = home + away > 0 ? `${home}:${away}` : '';
            skipEmptySets(row, state === 'valid');
        }
    }
}

function skipEmptySets(row, decided) {
    for (const input of setInputs(row)) {
        const skip = decided && input.value.trim() === '';
        input.classList.toggle('is-skipped', skip);

        if (skip) {
            input.tabIndex = -1;
        } else {
            input.removeAttribute('tabindex');
        }
    }
}
