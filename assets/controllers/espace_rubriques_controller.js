import { Controller } from '@hotwired/stimulus';

/*
 * Espace famille : un clic sur une carte (lien « #rubrique ») n'affiche que cette rubrique (sa carte de détail),
 * avec un bouton « Retour à l'accueil ». Fonctionne aussi depuis la barre du bas (/espace#statistiques-12…).
 * Sans JavaScript, toute la page reste visible, comme avant.
 */
export default class extends Controller {
    connect() {
        this.surAncre = () => this.afficher(window.location.hash);
        window.addEventListener('hashchange', this.surAncre);
        this.afficher(window.location.hash);
    }

    disconnect() {
        window.removeEventListener('hashchange', this.surAncre);
    }

    afficher(ancre) {
        const choisie = this.element.querySelector('.rubrique-choisie');
        if (choisie) choisie.classList.remove('rubrique-choisie');
        const cible = ancre && ancre.length > 1 && ancre !== '#accueil' ? this.element.querySelector(`[id="${CSS.escape(ancre.slice(1))}"]`) : null;
        // La rubrique : la carte de détail (enfant direct de la page) qui contient le titre visé.
        let rubrique = cible;
        while (rubrique && rubrique.parentElement !== this.element) {
            rubrique = rubrique.parentElement;
        }
        if (rubrique && rubrique.matches('section')) {
            rubrique.classList.add('rubrique-choisie');
            this.element.classList.add('une-rubrique');
            window.scrollTo(0, 0);
        } else {
            this.element.classList.remove('une-rubrique');
        }
    }

    retour(event) {
        event.preventDefault();
        history.pushState(null, '', window.location.pathname + window.location.search);
        this.afficher('');
        window.scrollTo(0, 0);
    }
}
