/*
 * Player selects, e.g. of the match report (Symfony UX Autocomplete / Tom Select): shows the licence number on
 * the right of each player; searching by it works through the "searchField" option set in PHP. The licence
 * comes from the option's data-licence attribute (Tom Select copies data-* attributes into the option data).
 * The option text ends with the licence in brackets for browsers without JavaScript; it is stripped here.
 *
 * Registered on the document before Stimulus starts: a listener on a Stimulus controller could be
 * connected after the autocomplete controllers have already dispatched "autocomplete:pre-connect".
 */
const nameOf = (data) => (data.licence ? data.text.replace(` (${data.licence})`, '') : data.text);

export function registerPlayerSelect() {
    document.addEventListener('autocomplete:pre-connect', (event) => {
        if (!event.target.querySelector('option[data-licence]')) {
            return;
        }

        const { options } = event.detail;
        const option = (data, escape) =>
            `<div class="player-option"><span>${escape(nameOf(data))}</span>` +
            (data.licence ? `<span class="player-option__licence">${escape(data.licence)}</span>` : '') +
            '</div>';
        const item = (data, escape) => `<div>${escape(nameOf(data))}</div>`;

        options.render = { ...options.render, option, item };
    });
}
