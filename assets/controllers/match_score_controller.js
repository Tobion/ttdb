import { Controller } from '@hotwired/stimulus';
import { expandSetScore } from './set_score_controller.js';

/*
 * Live result beside the save button of the match report form (SPEC §2.2.1): the games and sets won with the values
 * entered so far, so the user can compare them with the paper sheet before saving. Only complete, valid games count;
 * the others are listed as open or to be checked. Only a preview: the server calculates the stored result
 * (GameInputParser, GameResult – the rules here are the same).
 *
 * Values: setsToWin, texts with %count% / %games% / %sets% placeholders. Hidden without JavaScript.
 */
export default class extends Controller {
    static targets = ['result', 'home', 'away', 'score', 'details', 'game', 'noShow'];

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
        // Also sent for a restored or discarded draft (form_draft_controller.js).
        this.element.addEventListener('change', this.changed);
        this.element.addEventListener('input', this.typed);
        this.resultTarget.hidden = false;
        this.update();
    }

    disconnect() {
        this.element.removeEventListener('change', this.changed);
        this.element.removeEventListener('input', this.typed);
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
        // Unchanged texts are not set again: screen readers would repeat them.
        setText(this.scoreTarget, `${home}:${away}`);
        setText(this.detailsTarget, details.join(' · '));
        this.homeTarget.classList.toggle('live-result__winner', home > away);
        this.awayTarget.classList.toggle('live-result__winner', away > home);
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
 * The sets won in a game: { state: 'valid', home, away }, or { state: 'open' } if nothing or not all sets are entered
 * yet, { state: 'invalid' } if the server would reject the input.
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

    return Math.max(home, away) === setsToWin ? { state: 'valid', home, away } : { state: 'open' };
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

function setText(element, text) {
    if (element.textContent !== text) {
        element.textContent = text;
    }
}
