import { Controller } from '@hotwired/stimulus';

/*
 * Match report form (SPEC §2.2): a team that did not turn up is a forfeit – the lineup and games are hidden
 * then (the server ignores them).
 */
export default class extends Controller {
    static targets = ['played'];

    toggle(event) {
        this.playedTargets.forEach((element) => {
            element.hidden = event.target.value !== '';
        });
    }
}
