import { Controller } from '@hotwired/stimulus';

/*
 * Expands the set shorthand when leaving a set input (SPEC §2.2.1): only the loser's points with a sign,
 * "5" → "11:5" (home won), "-5" → "5:11" (away won), from 10 on deuce ("10" → "12:10", "-13" → "13:15").
 * Separators of number keyboards ("11.5", "11,5", "11 5", "11-5") become "11:5".
 * The input is handled as text so that "-0" keeps its sign. The server accepts all of these as well.
 */
export default class extends Controller {
    expand(event) {
        event.target.value = expandSetScore(event.target.value);
    }
}

export function expandSetScore(value) {
    const input = value.trim();

    const shorthand = input.match(/^([+-]?)\s*(\d{1,2})$/);
    if (shorthand) {
        const loser = parseInt(shorthand[2], 10);
        const winner = Math.max(11, loser + 2);

        return shorthand[1] === '-' ? `${loser}:${winner}` : `${winner}:${loser}`;
    }

    const full = input.match(/^(\d{1,2})\s*[:\-., ]\s*(\d{1,2})$/);
    if (full) {
        return `${parseInt(full[1], 10)}:${parseInt(full[2], 10)}`;
    }

    return value;
}
