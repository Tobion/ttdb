import { expandSetScore } from './controllers/set_score_controller.js';

/*
 * The result of a game from the fields of its row in a result form, as a preview: the server calculates the stored result
 * (GameInputParser, GameResult – the rules here are the same).
 */

export function setInputs(row) {
    return [1, 2, 3, 4, 5].map((set) => row.querySelector(`[name$="[set${set}]"]`));
}

export function gameInput(row) {
    return {
        sets: setInputs(row).map((input) => input.value),
        setScore: row.querySelector('[name$="[setScore]"]').value,
        outcome: row.querySelector('[name$="[outcome]"]').value,
    };
}

/** While typing: a complete result or empty. "1" on the way to "11:5" would count as the shorthand for 11:1. */
export function isComplete(input) {
    const value = input.trim();

    return value === '' || /^\d{1,2}\s*[:\-., ]\s*\d{1,2}$/.test(value);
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
