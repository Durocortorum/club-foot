import { Controller } from '@hotwired/stimulus';

/*
 * Chiffre sur l'icône de l'application installée (téléphone, ordinateur) : nombre de choses à faire de l'espace
 * famille (convocations sans réponse, état de forme, séances à noter, amendes, cotisation, tâches, messages non lus).
 * Rien n'est affiché à zéro. Sans prise en charge par le navigateur, rien ne se passe.
 */
export default class extends Controller {
    static values = { nombre: Number };

    connect() {
        if (!('setAppBadge' in navigator)) {
            return;
        }
        const action = this.nombreValue > 0 ? navigator.setAppBadge(this.nombreValue) : navigator.clearAppBadge();
        action.catch(() => {});
    }
}
