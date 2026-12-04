import { Controller } from '@hotwired/stimulus';

/*
 * Amène l'élément en haut de l'écran à l'ouverture de la page (ex. premier exercice d'une séance créée par
 * l'assistant sur téléphone). Le lien « #ancre » d'une redirection est perdu par Turbo : on fait défiler ici,
 * après le retour en haut que fait Turbo.
 */
export default class extends Controller {
    connect() {
        setTimeout(() => this.element.scrollIntoView({ block: 'start' }), 150);
    }
}
