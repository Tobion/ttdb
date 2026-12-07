import './stimulus_bootstrap.js';
import './styles/app.css';

// Turbo changes the URL via history.pushState, which does not update CSS :target: mark the element of the
// URL fragment (e.g. a venue linked from a match) with a class instead.
document.addEventListener('turbo:load', () => {
    document.querySelectorAll('.is-target').forEach((element) => element.classList.remove('is-target'));
    const id = decodeURIComponent(window.location.hash.slice(1));
    if (id) {
        document.getElementById(id)?.classList.add('is-target');
    }
});
