import { Controller } from '@hotwired/stimulus';
import { setInputs } from '../game_result.js';

const STORAGE_KEY = 'set-input';
/** A second tap this soon after the pad opened or closed was meant for what lay there before (double tap). */
const DOUBLE_TAP = 300;
const UNDO_TIME = 8000;

/*
 * Score pad of the result forms (match report, tournament group; SPEC §2.2.1): on touch devices the results of a set are
 * chosen instead of typed.
 * A tap on a game opens the pad for its next set, a tap on a result enters it and closes the pad – always one set only,
 * as several games are played at the same time. A tap on an entered set changes it. The pad fills in the normal set
 * fields, so everything else (live result, draft, saving) works as with typing.
 *
 * Used by default where a finger is the main input (pointer: coarse); on every device the user can choose otherwise
 * ("Tastatur" in the pad or the switches under "Alternative Eingaben"). While it is used, the element has the class
 * "has-score-pad" and the set fields are read-only: no phone keyboard opens.
 *
 * Targets:
 * - game: row of a game, with data-state ("open", "valid", "invalid"; game_state_controller.js) and, in a match, the
 *   data-label "A-X"; its element [data-home-name] has the players' names (in a match: game_players_controller.js)
 * - pad: the popover, with title, names and per side a heading (side) and results (result: data-side, data-points –
 *   the loser's points, 10 more after "ab 12:10", the button more)
 * - clear: empties the set, only for an entered one
 * - done, doneText: the last entry with "Rückgängig"
 * - padSwitch, keyboardSwitch: buttons under "Alternative Eingaben" to use the pad or the keyboard
 */
export default class extends Controller {
    static targets = [
        'game',
        'pad',
        'title',
        'names',
        'side',
        'result',
        'more',
        'clear',
        'done',
        'doneText',
        'padSwitch',
        'keyboardSwitch',
    ];

    static values = {
        homeName: String,
        awayName: String,
        setText: String,
        sideText: String,
        moreText: String,
        lessText: String,
        clearedText: String,
    };

    connect() {
        this.touch = matchMedia('(pointer: coarse)');
        this.apply = this.apply.bind(this);
        this.touch.addEventListener('change', this.apply);
        this.changedAt = -Infinity;
        this.doneTarget.hidden = true;
        this.apply();
    }

    disconnect() {
        this.touch.removeEventListener('change', this.apply);
        clearTimeout(this.timer);
        this.use(false);
    }

    apply() {
        this.choice ??= storedChoice();
        this.use((this.choice ?? (this.touch.matches ? 'pad' : 'keyboard')) === 'pad');
    }

    use(pad) {
        const supported = 'popover' in HTMLElement.prototype;
        this.active = pad && supported;
        this.element.classList.toggle('has-score-pad', this.active);
        this.padSwitchTarget.hidden = this.active || !supported;
        this.keyboardSwitchTarget.hidden = !this.active;

        for (const input of this.gameTargets.flatMap(setInputs)) {
            input.readOnly = this.active;

            if (this.active) {
                input.setAttribute('aria-haspopup', 'dialog');
            } else {
                input.removeAttribute('aria-haspopup');
            }
        }

        if (!this.active) {
            this.close();
        }
    }

    /** "Resultate auswählen statt mit der Tastatur eingeben" */
    usePad() {
        this.choose('pad');
        this.keyboardSwitchTarget.focus();
    }

    /** "Resultate mit der Tastatur eingeben statt auswählen": no set is chosen yet, the focus stays on the switches. */
    leavePad() {
        this.choose('keyboard');
        this.padSwitchTarget.focus();
    }

    /** "Tastatur": goes on typing in the same set. */
    useKeyboard() {
        const input = this.input;
        this.choose('keyboard');
        input.focus();
        input.select();
    }

    choose(choice) {
        this.choice = choice;

        try {
            localStorage.setItem(STORAGE_KEY, choice);
        } catch {
            // Storage blocked (e.g. private mode): the choice applies to this page only.
        }

        this.apply();
    }

    /** A tap anywhere on a game, except on its other fields and links. */
    tap(event) {
        const field = event.target.closest('input, select, a, button, label');
        const row = event.currentTarget;
        const isSet = setInputs(row).includes(field);

        if (!this.active || (field && !isSet) || event.timeStamp - this.changedAt < DOUBLE_TAP) {
            return;
        }

        this.select(row, isSet ? field : null, event.timeStamp);
    }

    /** Enter or space in a set field: like a tap (Enter would save the form). */
    key(event) {
        const row = event.currentTarget;

        if (this.active && ['Enter', ' '].includes(event.key) && setInputs(row).includes(event.target)) {
            event.preventDefault();
            this.select(row, event.target, -Infinity);
        }
    }

    /** An entered set is changed; otherwise the next set of the game, wherever the row was tapped, if there is one. */
    select(row, input, time) {
        if (input && input.value.trim() !== '') {
            this.open(row, input, time);

            return;
        }

        const next = setInputs(row).find((field) => field.value.trim() === '');

        // No parent to be positioned against: hidden, only the set results are entered (set_columns_controller.js).
        if (next?.offsetParent && row.dataset.state === 'open') {
            this.open(row, next, time);
        }
    }

    open(row, input, time) {
        this.close();
        this.hideDone();
        this.input = input;
        this.changedAt = time;

        const names = this.names(row);
        this.titleTarget.textContent = this.label(input, row.dataset.label);
        this.namesTarget.textContent = `${names.home} – ${names.away}`;
        this.sideTargets.forEach((side) => {
            side.textContent = this.sideTextValue.replace('%name%', names[side.dataset.side]);
        });
        this.clearTarget.hidden = input.value.trim() === '';
        this.deuce = Math.min(...input.value.split(':').map(Number)) >= 10 && input.value !== '';
        this.showResults();

        row.classList.add('is-selected');
        input.classList.add('is-selected');
        this.padTarget.showPopover();
        // The game stays visible between the title and the pad.
        document.documentElement.style.scrollPaddingBlockEnd = `${this.padTarget.offsetHeight + 8}px`;
        row.scrollIntoView({
            block: 'nearest',
            behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        });
    }

    close() {
        if (this.padTarget.matches(':popover-open')) {
            this.padTarget.hidePopover();
        }

        this.deselect();
    }

    /** Also closed by the browser: a tap outside, Escape, the back button of Android. */
    toggled(event) {
        if (event.newState === 'closed' && !this.padTarget.matches(':popover-open')) {
            this.deselect();
        }
    }

    deselect() {
        document.documentElement.style.scrollPaddingBlockEnd = '';
        this.element.querySelectorAll('.is-selected').forEach((element) => element.classList.remove('is-selected'));
    }

    /** "ab 12:10" / "bis 11:9" */
    toggleDeuce() {
        this.deuce = !this.deuce;
        this.showResults();
    }

    /** The texts of the result buttons: 11:0 to 11:9 or 12:10 to 21:19. */
    showResults() {
        this.resultTargets.forEach((button) => {
            const score = this.score(button);
            button.textContent = score;
            button.setAttribute('aria-pressed', String(score === this.input.value));
        });
        this.moreTargets.forEach((button) => {
            const [text, points] = this.deuce ? [this.lessTextValue, 9] : [this.moreTextValue, 10];
            button.textContent = text.replace('%score%', setScore(button.dataset.side, points));
        });
    }

    score(button) {
        return setScore(button.dataset.side, Number(button.dataset.points) + (this.deuce ? 10 : 0));
    }

    enter(event) {
        if (event.timeStamp - this.changedAt >= DOUBLE_TAP) {
            this.change(this.score(event.currentTarget), event.timeStamp);
        }
    }

    clear(event) {
        this.change('', event.timeStamp);
    }

    change(value, time) {
        const input = this.input;
        this.previous = { input, value: input.value };
        this.changedAt = time;
        fill(input, value);
        this.close();
        const row = input.closest('tr');
        const names = this.names(row);
        const label = this.label(input, row.dataset.label ?? `${names.home} – ${names.away}`);
        this.doneTextTarget.textContent = `${label}: ${value === '' ? this.clearedTextValue : value}`;
        this.doneTarget.hidden = false;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.hideDone(), UNDO_TIME);
    }

    undo() {
        fill(this.previous.input, this.previous.value);
        this.hideDone();
    }

    hideDone() {
        clearTimeout(this.timer);
        this.doneTarget.hidden = true;
    }

    /** The players' names, or the teams' as long as not all players of a side are selected. */
    names(row) {
        const { homeName, awayName } = row.querySelector('[data-home-name]')?.dataset ?? {};

        return { home: homeName || this.homeNameValue, away: awayName || this.awayNameValue };
    }

    /** "B-Y, 2. Satz", without a game "2. Satz" */
    label(input, game) {
        const number = setInputs(input.closest('tr')).indexOf(input) + 1;

        return [game, this.setTextValue.replace('%number%', number)].filter(Boolean).join(', ');
    }
}

/** The set won by the side with the loser's points: 11:5 for 5, 12:10 for 10 (like the PHP class SetScore). */
function setScore(side, points) {
    const winner = Math.max(11, points + 2);

    return side === 'home' ? `${winner}:${points}` : `${points}:${winner}`;
}

/** The change event updates the live result and the draft; the field lights up in the accent colour. */
function fill(input, value) {
    input.value = value;
    input.dispatchEvent(new Event('change', { bubbles: true }));

    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
        input.animate(
            [
                {
                    color: 'var(--color-accent-contrast)',
                    backgroundColor: 'var(--color-accent)',
                    borderColor: 'var(--color-accent)',
                    offset: 0.4,
                },
                {},
            ],
            { duration: 1500, easing: 'ease-out' },
        );
    }
}

function storedChoice() {
    try {
        return localStorage.getItem(STORAGE_KEY);
    } catch {
        return null;
    }
}
