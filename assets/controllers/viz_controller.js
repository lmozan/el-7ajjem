import { Controller } from '@hotwired/stimulus';

/*
 * Dimensionne les barres des graphiques du tableau de bord.
 *
 * La hauteur/largeur est passée dans data-viz-pct au lieu d'un attribut style="..."
 * pour que la Content-Security-Policy puisse interdire tout style inline.
 * (Modifier element.style depuis un script autorisé reste permis par la CSP.)
 */
export default class extends Controller {
    connect() {
        this.element.querySelectorAll('[data-viz-pct]').forEach((el) => {
            const pct = Math.max(0, Math.min(100, parseFloat(el.dataset.vizPct) || 0));
            if (el.classList.contains('viz-hbar')) {
                el.style.width = pct + '%';
            } else {
                el.style.height = pct + '%';
            }
        });
    }
}
