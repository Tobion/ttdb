/*
 * Autocomplete selects (Symfony UX Autocomplete / Tom Select) on touch devices: opening the list does not open the
 * phone's keyboard, which would cover most of it. The button "Suchen" above the options does, for this one time.
 * A physical keyboard can always be used to search. The button's text is in data-select-search of the body.
 *
 * Registered on the document before Stimulus starts, like registerPlayerSelect().
 */
export function registerTouchSelect() {
    document.addEventListener('autocomplete:connect', ({ detail: { tomSelect } }) => {
        if (!matchMedia('(pointer: coarse)').matches) {
            return;
        }

        const input = tomSelect.control_input;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'select-search';
        button.textContent = document.body.dataset.selectSearch;
        // The focus stays in the field.
        button.tabIndex = -1;
        tomSelect.dropdown.prepend(button);

        const useKeyboard = (use) => {
            input.inputMode = use ? 'text' : 'none';
            button.hidden = use;
        };

        button.addEventListener('click', () => {
            // Phones only look at the input mode when a field gets the focus. Leaving it closes the list, coming back opens it.
            input.blur();
            useKeyboard(true);
            input.focus();
        });
        // Without the keyboard the browser does not scroll to the field: the list could open below the window's edge.
        tomSelect.on('dropdown_open', () => tomSelect.dropdown.scrollIntoView({ block: 'nearest' }));
        // Chosen or left: the keyboard closes and stays closed the next time.
        tomSelect.on('dropdown_close', () => {
            if (button.hidden) {
                input.blur();
            }

            useKeyboard(false);
        });
        useKeyboard(false);
    });
}
