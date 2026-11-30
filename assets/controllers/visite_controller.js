import { Controller } from '@hotwired/stimulus';

/*
 * Visite guidée de l'application (accueil) : diapositives animées, une à la fois, avec Suivant / Précédent,
 * les points de progression, les flèches du clavier et le glissement du doigt sur téléphone.
 * S'ouvre toute seule à la première visite d'un nouveau club (valeur « auto »), puis plus jamais pour ce compte
 * sur ce navigateur (mémorisé dans le navigateur) ; le bouton « Découvrir l'application » la rouvre.
 */
export default class extends Controller {
    static targets = ['dialogue', 'diapo', 'point', 'precedent', 'suivant'];
    static values = { cle: String, auto: Boolean };

    connect() {
        this.index = 0;
        this.afficher();
        if (this.autoValue && !this.dejaVue()) {
            this.minuterie = setTimeout(() => this.ouvrir(), 500);
        }
    }

    disconnect() {
        clearTimeout(this.minuterie);
    }

    dejaVue() {
        try {
            return '1' === localStorage.getItem(this.cleValue);
        } catch {
            return false;
        }
    }

    marquer() {
        try {
            localStorage.setItem(this.cleValue, '1');
        } catch {
            // Navigation privée ou stockage bloqué : la visite se rouvrira, ce n'est pas grave.
        }
    }

    ouvrir(evenement) {
        evenement?.preventDefault();
        this.index = 0;
        this.afficher();
        if (!this.dialogueTarget.open) {
            this.dialogueTarget.showModal();
        }
    }

    fermer() {
        this.marquer();
        if (this.dialogueTarget.open) {
            this.dialogueTarget.close();
        }
    }

    suivant() {
        if (this.index < this.diapoTargets.length - 1) {
            this.index++;
            this.afficher();
        } else {
            this.fermer();
        }
    }

    precedent() {
        if (this.index > 0) {
            this.index--;
            this.afficher();
        }
    }

    aller(evenement) {
        this.index = Number(evenement.currentTarget.dataset.index);
        this.afficher();
    }

    clavier(evenement) {
        if ('ArrowRight' === evenement.key) {
            this.suivant();
        } else if ('ArrowLeft' === evenement.key) {
            this.precedent();
        }
    }

    debutGlisse(evenement) {
        this.depart = evenement.touches[0];
    }

    finGlisse(evenement) {
        const fin = evenement.changedTouches[0];
        if (!this.depart || !fin) return;
        const dx = fin.clientX - this.depart.clientX;
        const dy = fin.clientY - this.depart.clientY;
        if (Math.abs(dx) > 50 && Math.abs(dx) > 2 * Math.abs(dy)) {
            dx < 0 ? this.suivant() : this.precedent();
        }
        this.depart = null;
    }

    afficher() {
        this.diapoTargets.forEach((diapo, i) => {
            const active = i === this.index;
            diapo.classList.toggle('active', active);
            diapo.classList.toggle('avant', i < this.index);
            diapo.inert = !active;
        });
        this.pointTargets.forEach((point, i) => {
            point.classList.toggle('actif', i === this.index);
            point.setAttribute('aria-current', i === this.index ? 'step' : 'false');
        });
        this.precedentTarget.disabled = 0 === this.index;
        this.suivantTarget.textContent = this.index === this.diapoTargets.length - 1 ? 'C\'est parti !' : 'Suivant →';
    }
}
