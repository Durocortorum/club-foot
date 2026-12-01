import { Controller } from '@hotwired/stimulus';

/*
 * Espace famille : un clic sur une carte (lien « #rubrique ») n'affiche que cette rubrique (sa carte de détail),
 * avec un bouton « Retour à l'accueil ». Fonctionne aussi depuis la barre du bas (/espace#statistiques-12…).
 * Sur l'accueil (sans rubrique choisie), le détail des rubriques est masqué : les cartes y mènent déjà.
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
            this.element.classList.remove('vue-accueil');
            window.scrollTo(0, 0);
        } else {
            // Accueil : seulement le haut de l'espace et les cartes ; le détail des rubriques s'ouvre depuis sa carte.
            this.element.classList.remove('une-rubrique');
            this.element.classList.add('vue-accueil');
        }
    }

    retour(event) {
        event.preventDefault();
        history.pushState(null, '', window.location.pathname + window.location.search);
        this.afficher('');
        window.scrollTo(0, 0);
    }
}
