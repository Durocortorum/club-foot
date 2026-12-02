import { Controller } from '@hotwired/stimulus';

/*
 * Page « Importer depuis la FFF » : reçoit dans l'ancre de l'adresse (#type=…&texte=…&src=…&titre=…)
 * ce que le bouton « ➜ Club Foot » a lu sur la page FFF, fait choisir l'équipe (retenue par page FFF
 * dans ce navigateur), puis envoie le texte à l'import des matchs ou du classement habituel.
 */
export default class extends Controller {
    static targets = ['recu', 'titre', 'resume', 'formulaire', 'jeton', 'texte', 'action', 'categorie', 'source', 'favori', 'copie'];
    static values = { calendrier: String, classement: String, unique: String, pages: Object };

    connect() {
        const p = new URLSearchParams(window.location.hash.slice(1));
        const type = p.get('type');
        const texte = p.get('texte');
        if (!texte || !['calendrier', 'classement', 'page'].includes(type)) {
            return;
        }
        this.src = p.get('src') || '';
        if ('page' === type) {
            this.pageEntiere(texte, p.get('titre'));
            return;
        }
        const calendrier = type === 'calendrier';
        this.formulaireTarget.action = (calendrier ? this.calendrierValue : this.classementValue) + (calendrier ? '#apercu' : '#apercu-classement');
        this.jetonTarget.value = this.jetonTarget.dataset[type];
        this.actionTarget.value = calendrier ? 'analyser' : 'lire';
        this.texteTarget.value = texte;
        // Page FFF de l'équipe : retenue par Club Foot pour le rappel de mise à jour (bouton « Ouvrir la page FFF »).
        this.sourceTarget.value = this.src;
        const nombre = calendrier ? texte.split(/\n\s*\n/).length : texte.split('\n').length;
        this.titreTarget.textContent = calendrier ? 'Calendrier reçu de la FFF' : 'Classement reçu de la FFF';
        this.resumeTarget.textContent = (p.get('titre') ? p.get('titre') + ' · ' : '')
            + nombre + (calendrier ? (nombre > 1 ? ' matchs' : ' match') : ' équipes') + ' lus sur la page.';
        try {
            const equipe = localStorage.getItem('fff-equipe:' + this.cle());
            if (equipe && this.categorieTarget.querySelector(`option[value="${CSS.escape(equipe)}"]`)) {
                this.categorieTarget.value = equipe;
            }
        } catch (e) { /* stockage indisponible : on choisit à chaque fois */ }
        this.recuTarget.hidden = false;
        this.recuTarget.scrollIntoView({ block: 'start' });
    }

    /*
     * Toute la page FFF (nouveau bouton) : import unique de la page Championnat (classement, matchs, poule).
     * L'équipe est reconnue par l'adresse de la page FFF enregistrée pour elle : l'import part alors tout seul.
     */
    pageEntiere(texte, titre) {
        this.formulaireTarget.action = this.uniqueValue;
        this.jetonTarget.value = this.jetonTarget.dataset.page;
        this.texteTarget.value = texte;
        this.sourceTarget.value = this.src;
        this.titreTarget.textContent = 'Page reçue de la FFF';
        const bouton = this.formulaireTarget.querySelector('button[type="submit"]');
        if (bouton) {
            bouton.textContent = 'Importer'; // import direct, sans aperçu
        }
        const sansFin = (u) => u.replace(/\/+$/, '');
        const base = (u) => sansFin(u).replace(/\/[^/]*$/, '');
        const pages = this.pagesValue || {};
        const ids = Object.keys(pages);
        const reconnue = ids.find((id) => pages[id].some((u) => sansFin(u) === sansFin(this.src)))
            || ids.find((id) => pages[id].some((u) => base(u) === base(this.src)));
        let equipe = reconnue || '';
        if (!equipe) {
            try {
                equipe = localStorage.getItem('fff-equipe:' + this.cle()) || '';
            } catch (e) { /* stockage indisponible */ }
        }
        let option = equipe ? this.categorieTarget.querySelector(`option[value="${CSS.escape(equipe)}"]`) : null;
        if (!option && titre) {
            // Équipe pas encore connue : celle dont le nom figure dans le titre de la page FFF (« U15 RÉGIONAL 2 » → U15).
            const mot = (nom) => new RegExp('(^|[^A-Z0-9])' + nom.toUpperCase().replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '($|[^A-Z0-9])');
            option = Array.from(this.categorieTarget.options).filter((o) => o.value && mot(o.textContent.trim()).test(titre.toUpperCase()))
                .sort((a, b) => b.textContent.length - a.textContent.length)[0] || null;
            equipe = option ? option.value : '';
        }
        if (option) {
            this.categorieTarget.value = equipe;
        }
        this.recuTarget.hidden = false;
        if (reconnue && option) {
            this.resumeTarget.textContent = (titre ? titre + ' · ' : '') + 'équipe ' + option.textContent + ' : import en cours…';
            this.envoyer();
            this.formulaireTarget.requestSubmit();
            return;
        }
        this.resumeTarget.textContent = (titre ? titre + ' · ' : '') + 'choisissez l\'équipe du club (la première fois seulement), puis continuez.';
        this.recuTarget.scrollIntoView({ block: 'start' });
    }

    envoyer() {
        try {
            localStorage.setItem('fff-equipe:' + this.cle(), this.categorieTarget.value);
        } catch (e) { /* rien */ }
    }

    // Le bouton est fait pour la barre de favoris : cliqué ici, il expliquerait mal ce qu'il fait.
    pasIci(event) {
        event.preventDefault();
        alert('Faites glisser ce bouton dans la barre de favoris (sans relâcher le clic), puis utilisez-le sur une page du site de la FFF.');
    }

    // Sur téléphone (pas de barre de favoris) : le code du bouton est copié, à coller comme adresse d'un favori.
    async copierCode() {
        const code = this.favoriTarget.getAttribute('href');
        try {
            await navigator.clipboard.writeText(code);
        } catch (e) {
            // Copie refusée : le code est mis dans une case, sélectionné, à copier à la main.
            window.prompt('Copiez ce code (appui long, Tout sélectionner, Copier) :', code);
            return;
        }
        this.copieTarget.hidden = false;
    }

    // Une page FFF par équipe : on retient l'équipe sans le type de page (calendrier ou classement).
    cle() {
        return this.src.replace(/\/(resultat-calendrier|classement|calendrier|resultats?)\/?$/, '');
    }
}
