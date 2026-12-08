import { Controller } from '@hotwired/stimulus';

/*
 * Submits the form when a field changes (e.g. the season selector). Without JavaScript the form keeps
 * its submit button (<noscript>). Replaces inline `onchange` handlers, which the Content Security Policy
 * does not allow.
 */
export default class extends Controller {
    submit() {
        this.element.requestSubmit();
    }
}
