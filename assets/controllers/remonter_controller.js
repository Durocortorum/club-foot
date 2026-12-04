import { Controller } from '@hotwired/stimulus';

/*
 * Bouton « ↑ » au-dessus du « ? » d'aide : il apparaît quand on a bien descendu dans la page
 * et remonte en haut d'un clic.
 */
export default class extends Controller {
    connect() {
        this.verifier = this.verifier.bind(this);
        window.addEventListener('scroll', this.verifier, { passive: true });
        this.verifier();
    }

    disconnect() {
        window.removeEventListener('scroll', this.verifier);
    }

    verifier() {
        this.element.hidden = window.scrollY < 700;
    }

    remonter() {
        const doux = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: doux ? 'smooth' : 'auto' });
    }
}
