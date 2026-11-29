import { Controller } from '@hotwired/stimulus';

/*
 * Page Abonnement : prix total calculé en direct (formule + options non comprises dans la formule), au mois ou à la saison.
 * Le serveur refait le calcul à la validation.
 */
export default class extends Controller {
    static targets = ['total', 'inclus'];
    static values = { mois: Number };

    connect() {
        this.calculer();
    }

    calculer() {
        const formule = this.element.querySelector('input[name="formule"]:checked');
        this.inclusTargets.forEach((p) => { p.hidden = true; });
        if (!formule) {
            this.totalTarget.textContent = 'Choisissez une formule.';
            return;
        }
        let total = Number(formule.dataset.prix || 0);
        this.element.querySelectorAll('input[name="options[]"]').forEach((o) => {
            const inclus = (o.dataset.inclus || '').split(',').includes(formule.value);
            const pastille = this.inclusTargets.find((p) => p.dataset.option === o.value);
            if (pastille) pastille.hidden = !inclus;
            if (o.checked && !inclus) total += Number(o.dataset.prix || 0);
        });
        const saison = this.element.querySelector('input[name="periodicite"]:checked')?.value === 'saison';
        this.totalTarget.innerHTML = total === 0
            ? '<strong>Gratuit</strong>'
            : `Total : <strong>${total} € par mois</strong>` + (saison ? ` — soit <strong>${total * this.moisValue} € la saison</strong>` : '');
    }
}
