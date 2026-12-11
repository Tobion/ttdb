import { Controller } from '@hotwired/stimulus';

/*
 * Elo graph on the career page: shows the tooltip of the playing day nearest to the pointer right away
 * (native SVG <title> tooltips only appear after a browser delay), with a marker on the line. Works with
 * mouse, pen and touch.
 */
export default class extends Controller {
    static targets = ['svg', 'dot', 'marker', 'tooltip'];

    show(event) {
        const dot = this.nearest(event);

        if (!dot) {
            return;
        }

        const x = Number(dot.getAttribute('cx'));
        const y = Number(dot.getAttribute('cy'));
        this.markerTarget.setAttribute('cx', x);
        this.markerTarget.setAttribute('cy', y);
        this.markerTarget.removeAttribute('hidden');

        // SVG coordinates → position within the wrapper
        const point = this.svgTarget.createSVGPoint();
        point.x = x;
        point.y = y;
        const screen = point.matrixTransform(this.svgTarget.getScreenCTM());
        const box = this.element.getBoundingClientRect();
        const tooltip = this.tooltipTarget;
        tooltip.textContent = dot.dataset.label;
        tooltip.hidden = false;
        const left = screen.x - box.left;
        const maxLeft = this.element.clientWidth - tooltip.offsetWidth;
        tooltip.style.left = `${Math.max(0, Math.min(left - tooltip.offsetWidth / 2, maxLeft))}px`;
        tooltip.style.top = `${screen.y - box.top - tooltip.offsetHeight - 10}px`;
    }

    hide() {
        this.tooltipTarget.hidden = true;
        this.markerTarget.setAttribute('hidden', '');
    }

    nearest(event) {
        const matrix = this.svgTarget.getScreenCTM();

        if (!matrix || this.dotTargets.length === 0) {
            return null;
        }

        const point = this.svgTarget.createSVGPoint();
        point.x = event.clientX;
        point.y = event.clientY;
        const { x } = point.matrixTransform(matrix.inverse());
        let nearest = null;
        let distance = Infinity;

        for (const dot of this.dotTargets) {
            const d = Math.abs(Number(dot.getAttribute('cx')) - x);

            if (d < distance) {
                distance = d;
                nearest = dot;
            }
        }

        return nearest;
    }
}
