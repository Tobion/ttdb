import { Controller } from '@hotwired/stimulus';

/*
 * Set columns of a result form (templates/_set_columns.html.twig): the points per set or only the set result.
 * The mode is reflected in the data-set-columns-mode-value attribute, which the CSS uses to hide the other columns
 * and help text. Switching to a mode whose hidden columns have values shows both instead.
 */
export default class extends Controller {
    static values = { mode: String };

    connect() {
        this.reveal = this.reveal.bind(this);
        this.element.addEventListener('change', this.reveal);
        this.fit();
    }

    /**
     * The mode for the values the form shows when the controller connects – as the server chooses it, but also for
     * a draft restored just before (form_draft_controller.js on the form connects first): set results only →
     * score, both → both, set points → points; nothing entered → as rendered.
     */
    fit() {
        const points = this.filled(/\[set\d\]$/);
        const score = this.filled(/\[setScore\]$/);

        if (points && score) {
            this.modeValue = 'both';
        } else if (score) {
            this.modeValue = 'score';
        } else if (points) {
            this.modeValue = 'points';
        }
    }

    filled(pattern) {
        return Array.from(this.element.querySelectorAll('input')).some(
            (field) => field.value.trim() !== '' && pattern.test(field.name),
        );
    }

    disconnect() {
        this.element.removeEventListener('change', this.reveal);
    }

    /** A value put into a hidden column (e.g. a restored draft): show both, nothing entered stays hidden. */
    reveal(event) {
        const field = event.target;
        const hidden = 'points' === this.modeValue ? /\[setScore\]$/ : /\[set\d\]$/;

        if ('both' !== this.modeValue && field.value && hidden.test(field.name ?? '')) {
            this.modeValue = 'both';
        }
    }

    points() {
        this.switchTo('points', /\[setScore\]$/, 'input[name$="[set1]"]');
    }

    score() {
        this.switchTo('score', /\[set\d\]$/, 'input[name$="[setScore]"]');
    }

    /**
     * Values in the columns the mode would hide stay visible (both): a game can't be saved with set points and a
     * set result, so the user must see what to clear.
     */
    switchTo(mode, hidden, firstField) {
        this.modeValue = this.filled(hidden) ? 'both' : mode;
        this.element.querySelector(firstField)?.focus();
    }
}
