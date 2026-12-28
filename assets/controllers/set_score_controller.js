import { Controller } from '@hotwired/stimulus';

/*
 * Expands the set shorthand when leaving a set input (SPEC §2.2.1): only the loser's points with a sign,
 * "5" → "11:5" (home won), "-5" → "5:11" (away won), from 10 on deuce ("10" → "12:10", "-13" → "13:15").
 * Separators of number keyboards ("11.5", "11,5", "11 5", "11-5") become "11:5".
 * While typing, the point or comma of a phone's number keyboard (it has no colon, on iPhones no minus either) becomes
 * the colon after the first number ("11." → "11:") and the minus of the shorthand at the start (",5" → "-5").
 * The input is handled as text so that "-0" keeps its sign. The server accepts all of these as well.
 */
export default class extends Controller {
    separate(event) {
        const input = event.target;
        const value = separateSetScore(input.value);

        if (value !== input.value) {
            // Same length: the cursor stays where it was.
            const cursor = input.selectionStart;
            input.value = value;
            input.setSelectionRange(cursor, cursor);
        }
    }

    expand(event) {
        event.target.value = expandSetScore(event.target.value);
    }
}

export function separateSetScore(value) {
    return value.replace(/^[.,]/, '-').replace(/^(\d{1,2})[-., ]/, '$1:');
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
