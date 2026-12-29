import { Controller } from '@hotwired/stimulus';
import { expandSetScore } from './set_score_controller.js';

/*
 * Live result of the match report form (SPEC §2.2.1): the games won in the title, which stays visible while scrolling,
 * the sets won and the open games beside the save button – with the values entered so far, so the user can compare them with the paper sheet before saving. Only complete, valid games count;
 * the others are listed as open or to be checked. Every game shows the sets won so far (.games__tally). Only a preview: the server calculates the stored result
 * (GameInputParser, GameResult – the rules here are the same).
 *
 * The empty set fields of a decided game (3:0, w.o.) are faded and skipped by the tab key; they can still be clicked.
 *
 * Values: setsToWin, texts with %count% / %games% / %sets% placeholders. Hidden without JavaScript.
 */
export default class extends Controller {
    static targets = [
        'scoreboard',
        'home',
        'away',
        'score',
        'result',
        'spoken',
        'details',
        'game',
        'noShow',
    ];

    static values = {
        setsToWin: Number,
        setsText: String,
        openText: String,
        checkText: String,
        forfeitText: String,
    };

    connect() {
        this.changed = () => this.update();
        this.typed = (event) => this.type(event);
        this.left = (event) => this.leave(event);
        // Also sent for a restored or discarded draft (form_draft_controller.js).
        this.element.addEventListener('change', this.changed);
        this.element.addEventListener('input', this.typed);
        this.element.addEventListener('keydown', this.left);
        this.resultTarget.hidden = false;
        // The title sticks to the top once a line 1px above the window's top edge crosses it: a border then.
        this.observer = new IntersectionObserver(
            ([entry]) => this.scoreboardTarget.classList.toggle('is-stuck', entry.intersectionRatio < 1),
            { rootMargin: '-1px 0px 0px 0px', threshold: 1 },
        );
        this.observer.observe(this.scoreboardTarget);
        this.update();
    }

    disconnect() {
        this.element.removeEventListener('change', this.changed);
        this.element.removeEventListener('input', this.typed);
        this.element.removeEventListener('keydown', this.left);
        this.observer.disconnect();
    }

    /**
     * While typing only once the field is a complete result or empty: "1" on the way to "11:5" would count as the
     * shorthand for 11:1. The rest follows when leaving the field (change).
     */
    type(event) {
        const value = event.target.value.trim();

        if (value === '' || /^\d{1,2}\s*[:\-., ]\s*\d{1,2}$/.test(value)) {
            this.update();
        }
    }

    /**
     * The browser chooses the next field before the change event: whether the game is decided must be known by then, also
     * for the shorthand ("5"), which is not counted while typing.
     */
    leave(event) {
        if (event.key === 'Tab' && event.target.closest('[data-match-score-target="game"]')) {
            this.update();
        }
    }

    update() {
        const noShow = this.noShowTarget.value;

        if (noShow !== '') {
            // Forfeit: all games for the opponent of the team that did not turn up.
            const all = this.gameTargets.length;
            this.show(noShow === 'home' ? 0 : all, noShow === 'away' ? 0 : all, [this.forfeitTextValue]);

            return;
        }

        const games = { home: 0, away: 0 };
        const sets = { home: 0, away: 0 };
        const check = [];
        let open = 0;

        for (const row of this.gameTargets) {
            const game = gameResult(this.input(row), this.setsToWinValue);
            // For the styles and the score pad (score_pad_controller.js)
            row.dataset.state = game.state;
            skipEmptySets(row, game.state === 'valid');
            setText(
                row.querySelector('.games__tally'),
                game.home + game.away > 0 ? `${game.home}:${game.away}` : '',
            );

            if (game.state === 'open') {
                ++open;
            } else if (game.state === 'invalid') {
                check.push(row.dataset.label);
            } else {
                sets.home += game.home;
                sets.away += game.away;
                games.home += game.home > game.away ? 1 : 0;
                games.away += game.away > game.home ? 1 : 0;
            }
        }

        const details = [this.setsTextValue.replace('%sets%', `${sets.home}:${sets.away}`)];

        if (open > 0) {
            details.push(this.openTextValue.replace('%count%', open));
        }

        if (check.length > 0) {
            details.push(this.checkTextValue.replace('%games%', check.join(', ')));
        }

        this.show(games.home, games.away, details);
    }

    show(home, away, details) {
        const started = home + away > 0;
        // Unchanged texts are not set again: screen readers would repeat them.
        const [homeNumber, awayNumber] = this.scoreTarget.querySelectorAll('.scoreboard__number');
        rollTo(homeNumber, started ? home : '–');
        rollTo(awayNumber, started ? away : '–');
        this.scoreTarget.classList.toggle('scoreboard__score--open', !started);
        setText(this.spokenTarget, `${home}:${away}`);
        setText(this.detailsTarget, details.join(' · '));
        this.homeTarget.classList.toggle('scoreboard__team--winner', home > away);
        this.awayTarget.classList.toggle('scoreboard__team--winner', away > home);
    }

    input(row) {
        const value = (name) => row.querySelector(`[name$="[${name}]"]`).value;

        return {
            sets: [1, 2, 3, 4, 5].map((set) => value(`set${set}`)),
            setScore: value('setScore'),
            outcome: value('outcome'),
        };
    }
}

/**
 * The sets won in a game: { state: 'valid', home, away }, or { state: 'open', home, away } if nothing or not all sets
 * are entered yet, { state: 'invalid' } if the server would reject the input.
 */
export function gameResult({ sets, setScore, outcome }, setsToWin) {
    const entered = sets.map((set) => set.trim()).filter((set) => set !== '');
    const count = setScore.trim();

    if (outcome !== '') {
        if (entered.length > 0 || count !== '') {
            return { state: 'invalid' };
        }

        return {
            state: 'valid',
            home: outcome === 'walkover_home' ? setsToWin : 0,
            away: outcome === 'walkover_away' ? setsToWin : 0,
        };
    }

    if (count !== '') {
        const match = count.match(/^(\d)\s*[:\-., ]\s*(\d)$/);

        if (entered.length > 0 || !match) {
            return { state: 'invalid' };
        }

        const home = parseInt(match[1], 10);
        const away = parseInt(match[2], 10);

        return Math.max(home, away) === setsToWin && home !== away
            ? { state: 'valid', home, away }
            : { state: 'invalid' };
    }

    let home = 0;
    let away = 0;

    for (const set of entered) {
        const winner = setWinner(set);

        // Not a set result, or a set after the game was decided
        if (winner === null || Math.max(home, away) === setsToWin) {
            return { state: 'invalid' };
        }

        home += winner === 'home' ? 1 : 0;
        away += winner === 'away' ? 1 : 0;
    }

    return Math.max(home, away) === setsToWin ? { state: 'valid', home, away } : { state: 'open', home, away };
}

/** 11 points with a lead of at least 2, from 10:10 on exactly 2 (like the PHP class SetScore); null: invalid. */
function setWinner(input) {
    const match = expandSetScore(input).match(/^(\d+):(\d+)$/);

    if (!match) {
        return null;
    }

    const home = parseInt(match[1], 10);
    const away = parseInt(match[2], 10);
    const winner = Math.max(home, away);
    const lead = Math.abs(home - away);

    if (!((winner === 11 && lead >= 2) || (winner > 11 && lead === 2))) {
        return null;
    }

    return home > away ? 'home' : 'away';
}

/**
 * Shows the number ("–" before the first game); a changed one rolls like a scoreboard: upwards if it increases, downwards if it decreases. The old
 * number only stays for the animation, hidden from screen readers.
 */
function rollTo(element, number) {
    const text = String(number);
    const before = element.querySelector('span:not([aria-hidden])');

    if (before.textContent === text) {
        return;
    }

    const width = element.getBoundingClientRect().width;
    const after = document.createElement('span');
    after.textContent = text;
    // Also drops an old number still moving out (several changes in a row).
    element.replaceChildren(after);

    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const way = (Number(text) || 0) > (Number(before.textContent) || 0) ? 1 : -1;
    const timing = { duration: 900, easing: 'cubic-bezier(0.3, 0, 0.1, 1)' };
    // The new number swings a little past its place.
    const swing = { ...timing, easing: 'cubic-bezier(0.3, 1.35, 0.5, 1)' };
    before.setAttribute('aria-hidden', 'true');
    element.append(before);
    after.animate([{ translate: `0 ${way * 100}%`, opacity: 0 }, {}], swing);
    // "9" to "10": the team's name beside it glides along.
    element.animate([{ inlineSize: `${width}px` }, { inlineSize: `${after.getBoundingClientRect().width}px` }], timing);
    before
        .animate([{}, { translate: `0 ${way * -100}%`, opacity: 0 }], { ...timing, fill: 'forwards' })
        .finished.then(() => before.remove(), () => {});
    // The box around both numbers pops in the accent colour (.scoreboard__score in app.css).
    const box = element.parentElement;
    const popped = {
        scale: 1.18,
        color: 'var(--color-accent-contrast)',
        backgroundColor: 'var(--color-accent)',
        borderColor: 'var(--color-accent)',
    };
    box.getAnimations().forEach((animation) => animation.cancel());
    box.animate(
        [
            {},
            { ...popped, offset: 0.25 },
            { ...popped, offset: 0.5 },
            {},
        ],
        { duration: 1200, easing: 'ease-in-out' },
    );
}

function skipEmptySets(row, decided) {
    for (const input of row.querySelectorAll('.games__set input')) {
        const skip = decided && input.value.trim() === '';
        input.classList.toggle('is-skipped', skip);

        if (skip) {
            input.tabIndex = -1;
        } else {
            input.removeAttribute('tabindex');
        }
    }
}

function setText(element, text) {
    if (element.textContent !== text) {
        element.textContent = text;
    }
}
