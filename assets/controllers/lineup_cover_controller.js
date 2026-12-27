import { Controller } from '@hotwired/stimulus';

/*
 * Covered lineups in the match report form (SPEC §2.2.1): on a shared device, the team that chooses first covers its
 * players until the other team has chosen too. Singles and doubles are covered on their own; everything happens in the
 * browser, against accidental peeking only. Without JavaScript the players are always shown.
 *
 * Targets:
 * - part: the singles or doubles of a side (data-side "home"/"away", data-part "singles"/"doubles"), with the elements
 *   data-cover="state": hidden field, "1" while covered – a form field, so the local draft (form_draft_controller.js)
 *   keeps it; "covered": the box shown over the player selects, which keep their room; "reveal": button in it
 * - cover: button in the header of the side for one of its parts (data-side, data-part), one at a time
 * - choose: link from the doubles game up to the doubles, until both pairs are chosen and shown
 *
 * Dispatches "lineup-cover:changed" after covering or revealing (game_players_controller.js).
 */
export default class extends Controller {
    static targets = ['part', 'cover', 'choose'];

    static values = {
        revealText: String,
        revealEarlyText: String,
        confirmText: String,
    };

    connect() {
        this.update = this.update.bind(this);
        // Also sent for a restored or discarded draft.
        this.element.addEventListener('change', this.update);
        this.update();
    }

    disconnect() {
        this.element.removeEventListener('change', this.update);
    }

    cover(event) {
        const part = this.partFor(event.currentTarget);
        this.setState(part, true);
        find(part, 'reveal').focus();
    }

    reveal(event) {
        const part = this.partOf(event);
        const early = !complete(this.other(part));

        if (early && !window.confirm(this.confirmTextValue)) {
            return;
        }

        this.setState(part, false);
        part.focus();
    }

    /** The change event updates this controller and the draft. */
    setState(part, covered) {
        const state = find(part, 'state');
        state.value = covered ? '1' : '';
        state.dispatchEvent(new Event('change', { bubbles: true }));
    }

    update() {
        for (const part of this.partTargets) {
            const chosen = complete(part);
            const otherChosen = complete(this.other(part));
            // An incomplete part is never covered: its team still has to choose.
            const covered = chosen && find(part, 'state').value === '1';
            const reveal = find(part, 'reveal');

            part.toggleAttribute('data-covered', covered);
            find(part, 'covered').hidden = !covered;
            reveal.textContent = otherChosen ? this.revealTextValue : this.revealEarlyTextValue;
            reveal.classList.toggle('button--secondary', !otherChosen);
        }

        this.updateButtons();
        this.updateLink();
        this.dispatch('changed');
    }

    /** One button per side, the singles first: there is no room for two beside the team's name on a phone. */
    updateButtons() {
        const shown = new Set();

        for (const button of this.coverTargets) {
            const { side } = button.dataset;
            const part = this.partFor(button);
            // Once the other team has chosen, there is nothing left to hide from it.
            const useful = complete(part) && !part.hasAttribute('data-covered') && !complete(this.other(part));

            button.hidden = !useful || shown.has(side);

            if (useful) {
                shown.add(side);
            }
        }
    }

    /** To the pair to be chosen or revealed next. */
    updateLink() {
        if (!this.hasChooseTarget) {
            return;
        }

        const doubles = this.partTargets.filter((part) => part.dataset.part === 'doubles');
        const next = doubles.find((part) => !complete(part)) ?? doubles.find((part) => part.hasAttribute('data-covered'));

        this.chooseTarget.hidden = !next;

        if (next) {
            this.chooseTarget.setAttribute('href', `#${next.id}`);
        }
    }

    /** Scrolls itself: Turbo would load the page again for the link, and the input of the last moment would be lost. */
    jump(event) {
        event.preventDefault();
        const part = document.getElementById(event.currentTarget.hash.slice(1));
        part.scrollIntoView();
        part.focus({ preventScroll: true });
    }

    partFor(button) {
        const { side, part: name } = button.dataset;

        return this.partTargets.find((part) => part.dataset.side === side && part.dataset.part === name);
    }

    partOf(event) {
        return this.partTargets.find((part) => part.contains(event.currentTarget));
    }

    other(part) {
        return this.partTargets.find(
            (other) => other.dataset.part === part.dataset.part && other.dataset.side !== part.dataset.side,
        );
    }
}

function find(part, name) {
    return part.querySelector(`[data-cover="${name}"]`);
}

function complete(part) {
    return Array.from(part.querySelectorAll('select')).every((select) => select.value !== '');
}
