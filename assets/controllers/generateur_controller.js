import { Controller } from '@hotwired/stimulus';

/*
 * Générateur de séances : boutons − / + de la durée (parmi les durées proposées) et du nombre de joueurs (2 à 40),
 * et liste des thèmes sélectionnés mise à jour quand on coche une tuile. Sans JavaScript, la liste déroulante et
 * le champ nombre restent utilisables.
 */
export default class extends Controller {
    static targets = ['duree', 'joueurs', 'choisis', 'nombre', 'ecran'];
    static values = { durees: Array };

    // Écran étroit (une seule colonne) : après l'assistant, le serveur ouvre directement la séance.
    connect() {
        if (this.hasEcranTarget) {
            this.ecranTarget.value = window.matchMedia('(max-width: 1099px)').matches ? 'etroit' : 'large';
        }
    }

    moinsDuree() {
        this.decalerDuree(-1);
    }

    plusDuree() {
        this.decalerDuree(1);
    }

    decalerDuree(sens) {
        const liste = this.dureesValue;
        const i = liste.indexOf(Number(this.dureeTarget.value));
        const j = Math.min(liste.length - 1, Math.max(0, (i < 0 ? 0 : i) + sens));
        this.dureeTarget.value = String(liste[j]);
    }

    moinsJoueurs() {
        this.decalerJoueurs(-1);
    }

    plusJoueurs() {
        this.decalerJoueurs(1);
    }

    decalerJoueurs(sens) {
        const actuel = Number(this.joueursTarget.value) || 12;
        this.joueursTarget.value = String(Math.min(40, Math.max(2, actuel + sens)));
    }

    themes() {
        const coches = Array.from(this.element.querySelectorAll('input[name="themes[]"]:checked'));
        this.nombreTarget.textContent = String(coches.length);
        this.choisisTarget.replaceChildren(...coches.map((c) => {
            const puce = document.createElement('span');
            puce.className = 'gen-puce';
            puce.textContent = c.dataset.libelle;
            return puce;
        }));
    }
}
