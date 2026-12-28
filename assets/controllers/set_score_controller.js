import { Controller } from '@hotwired/stimulus';

/*
 * Expands the set shorthand when leaving a set input (SPEC §2.2.1): only the loser's points with a sign,
 * "5" → "11:5" (home won), "-5" → "5:11" (away won), from 10 on deuce ("10" → "12:10", "-13" → "13:15").
 * Separators of number keyboards ("11.5", "11,5", "11 5", "11-5") become "11:5".
 * While typing, the colon is added by itself ("115" → "11:5"). The point or comma of a phone's number keyboard (it has
 * no colon, on iPhones no minus either) becomes the colon after the first number ("11." → "11:") and the minus of the
 * shorthand at the start (",5" → "-5").
 * The input is handled as text so that "-0" keeps its sign. The server accepts all of these as well.
 */
export default class extends Controller {
    separate(event) {
        this.replace(event.target, separateSetScore);
    }

    /** The field for the sets only: "31" → "3:1". */
    separateSets(event) {
        this.replace(event.target, (value) => value.replace(/^(\d)[-., ]?(\d)$/, '$1:$2').replace(/^(\d)[-., ]$/, '$1:'));
    }

    replace(input, separate) {
        const cursor = input.selectionStart;
        const atEnd = cursor === input.value.length;
        const value = separate(input.value);

        // A colon is only added while typing at the end, not when correcting something in the middle.
        if (value !== input.value && (atEnd || value.length === input.value.length)) {
            input.value = value;
            input.setSelectionRange(atEnd ? value.length : cursor, atEnd ? value.length : cursor);
        }
    }

    expand(event) {
        event.target.value = expandSetScore(event.target.value);
    }
}

/**
 * Digits only: one or two can be the shorthand, from the third on the colon is clear, as the winner has at least 11
 * points: "115" → "11:5", "511" → "5:11", "1113" → "11:13". "111" is read as 11:1 (1:11 is "-1" or "1:11").
 */
export function separateSetScore(value) {
    return value
        .replace(/^[.,]/, '-')
        .replace(/^(\d{1,2})[-., ]/, '$1:')
        .replace(/^(1\d)(\d)$/, '$1:$2')
        .replace(/^([02-9])(\d\d)$/, '$1:$2')
        // "201" was "2:01" until the fourth digit: 20:18.
        .replace(/^(\d):?(\d):?(\d\d)$/, '$1$2:$3');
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
