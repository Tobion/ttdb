import { Controller } from '@hotwired/stimulus';

/*
 * Light/dark mode switch in the footer: "auto" follows the system setting (CSS color-scheme: light dark),
 * "light" and "dark" fix it via data-theme on <html>. The choice is kept in localStorage; an inline script in
 * the <head> (base.html.twig) applies it before the page is drawn.
 */
export default class extends Controller {
    static targets = ['option'];

    connect() {
        this.element.hidden = false;
        this.mark(document.documentElement.dataset.theme ?? 'auto');
    }

    choose({ params: { value } }) {
        if (value === 'auto') {
            delete document.documentElement.dataset.theme;
        } else {
            document.documentElement.dataset.theme = value;
        }

        try {
            if (value === 'auto') {
                localStorage.removeItem('theme');
            } else {
                localStorage.setItem('theme', value);
            }
        } catch {
            // Storage blocked (e.g. private mode): the choice applies to this page only.
        }

        this.mark(value);
    }

    mark(value) {
        this.optionTargets.forEach((option) => {
            option.setAttribute('aria-pressed', String(option.dataset.themeValueParam === value));
        });
    }
}
