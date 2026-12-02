/*
 * Story du Match Live (2 décembre 2026) : image au format story (1080 × 1920) d'un moment du match (but, carton,
 * changement, coup d'envoi, mi-temps, fin), aux couleurs et avec le logo du club, à partager sur Instagram ou
 * Facebook depuis le téléphone (menu de partage) ou à télécharger.
 *
 * dessinerStory(canvas, d) — d : { titre, sousTitre?, carton?: 'jaune'|'rouge'|'blanc', changement?: bool,
 *   gauche: { nom, court, logo?: Image }, droite: {…}, score: '1 – 0', minute?: "9'", lignes: [texte, …],
 *   bas: texte, style: 'nuit'|'couleur'|'clair', couleurs: { principale, accent, fond } }
 */

export const STYLES = { nuit: 'Nuit', couleur: 'Couleur du club', clair: 'Clair' };
export const LARGEUR = 1080;
export const HAUTEUR = 1920;
const POLICE = '"Arial Black", "Segoe UI", system-ui, sans-serif';

/** Nom court d'une équipe pour le bandeau du score : « FC Démo des Coteaux » → « FCDC ». */
export function nomCourt(nom) {
    const propre = (nom || '?').trim();
    if (propre.length <= 10) return propre.toUpperCase();
    const petits = ['de', 'des', 'du', 'la', 'le', 'les', 'et', "d'", 'l\''];
    return propre.split(/\s+/).filter((m) => !petits.includes(m.toLowerCase()))
        .map((m) => (m.length <= 3 && m === m.toUpperCase() ? m : m[0])).join('').toUpperCase().slice(0, 6);
}

/** Image chargée (logo), ou null si elle ne se charge pas. */
export function chargerImage(url) {
    return new Promise((resolve) => {
        if (!url) { resolve(null); return; }
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

const clarte = (hex) => {
    const [r, v, b] = [1, 3, 5].map((i) => parseInt((hex || '#000000').slice(i, i + 2), 16));
    return (0.2126 * r + 0.7152 * v + 0.0722 * b) / 255;
};

function rectangleArrondi(ctx, x, y, l, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + l, y, x + l, y + h, r);
    ctx.arcTo(x + l, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + l, y, r);
    ctx.closePath();
}

/** Texte réduit jusqu'à tenir dans la largeur. */
function ajuster(ctx, texte, largeurMax, taille, style = '900', italique = false) {
    let t = taille;
    do {
        ctx.font = `${italique ? 'italic ' : ''}${style} ${t}px ${POLICE}`;
        t -= 4;
    } while (ctx.measureText(texte).width > largeurMax && t > 20);
}

/** Blason rond : logo (fond blanc) ou initiale de l'équipe. */
function blason(ctx, x, y, rayon, equipe, couleurs) {
    ctx.save();
    ctx.beginPath();
    ctx.arc(x, y, rayon, 0, Math.PI * 2);
    ctx.fillStyle = equipe.logo ? '#ffffff' : couleurs.fond;
    ctx.fill();
    ctx.lineWidth = rayon * 0.08;
    ctx.strokeStyle = 'rgba(255,255,255,.85)';
    ctx.stroke();
    if (equipe.logo) {
        const cote = rayon * 1.45;
        const ratio = (equipe.logo.naturalWidth || 1) / (equipe.logo.naturalHeight || 1);
        const [l, h] = ratio >= 1 ? [cote, cote / ratio] : [cote * ratio, cote];
        ctx.drawImage(equipe.logo, x - l / 2, y - h / 2, l, h);
    } else {
        ctx.fillStyle = '#ffffff';
        ctx.font = `900 ${rayon}px ${POLICE}`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText((equipe.nom || '?').trim().slice(0, 1).toUpperCase(), x, y + rayon * 0.05);
    }
    ctx.restore();
}

/** Bandes diagonales (coins haut gauche et bas droit), comme un coup de pinceau. */
function bandes(ctx, couleur) {
    ctx.save();
    ctx.fillStyle = couleur;
    // En bas, plus petites et dans le coin : elles ne passent pas sous les noms ni sous la date.
    [[-80, 0, 1, 380], [LARGEUR + 60, HAUTEUR, -1, 230]].forEach(([x0, y0, sens, taille]) => {
        [[0, 70], [110, 26], [170, 12]].forEach(([decalage, epaisseur]) => {
            ctx.beginPath();
            const d = decalage * sens * (taille / 380);
            const e = epaisseur * (taille / 380);
            ctx.moveTo(x0 + d, y0 + taille * sens);
            ctx.lineTo(x0 + d + taille * sens, y0);
            ctx.lineTo(x0 + d + (taille + e) * sens, y0);
            ctx.lineTo(x0 + d, y0 + (taille + e) * sens);
            ctx.closePath();
            ctx.fill();
        });
    });
    ctx.restore();
}

export function dessinerStory(canvas, d) {
    canvas.width = LARGEUR;
    canvas.height = HAUTEUR;
    const ctx = canvas.getContext('2d');
    const { principale, accent, fond } = d.couleurs;
    const clair = d.style === 'clair';
    const encre = clair ? '#111827' : '#ffffff';
    const touche = d.style === 'couleur' ? (clarte(principale) > 0.6 ? '#111827' : '#ffffff') : (clair ? principale : accent);

    // Fond.
    const degrade = ctx.createLinearGradient(0, 0, 0, HAUTEUR);
    if (d.style === 'couleur') {
        degrade.addColorStop(0, principale);
        degrade.addColorStop(1, fond);
    } else if (clair) {
        degrade.addColorStop(0, '#ffffff');
        degrade.addColorStop(1, '#eef1f6');
    } else {
        degrade.addColorStop(0, fond);
        degrade.addColorStop(1, '#03070f');
    }
    ctx.fillStyle = degrade;
    ctx.fillRect(0, 0, LARGEUR, HAUTEUR);
    // Halo de la couleur du club derrière le titre.
    const halo = ctx.createRadialGradient(LARGEUR / 2, 820, 40, LARGEUR / 2, 820, 760);
    halo.addColorStop(0, clair ? 'rgba(0,0,0,0)' : `${principale}88`);
    halo.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = halo;
    ctx.fillRect(0, 0, LARGEUR, HAUTEUR);
    bandes(ctx, touche);

    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';

    // Club en haut.
    const nous = d.nousAGauche ? d.gauche : d.droite;
    blason(ctx, LARGEUR / 2, 250, 110, nous, d.couleurs);
    ctx.fillStyle = encre;
    ajuster(ctx, nous.nom, 860, 52, '800');
    ctx.fillText(nous.nom, LARGEUR / 2, 430);

    // Carton dessiné au-dessus du titre.
    if (d.carton) {
        ctx.save();
        ctx.translate(LARGEUR / 2, 600);
        ctx.rotate(-0.12);
        ctx.fillStyle = { jaune: '#ffd21f', rouge: '#e5383b', blanc: '#f5f5f5' }[d.carton];
        ctx.shadowColor = 'rgba(0,0,0,.45)';
        ctx.shadowBlur = 30;
        rectangleArrondi(ctx, -70, -100, 140, 200, 16);
        ctx.fill();
        ctx.restore();
    }

    // Titre (« BUT ! »), penché, avec un trait de pinceau dessous.
    ctx.save();
    ctx.translate(LARGEUR / 2, d.carton ? 900 : 860);
    ctx.rotate(-0.07);
    ajuster(ctx, d.titre, 940, d.titre.length <= 6 ? 270 : 170, '900', true);
    ctx.lineWidth = 14;
    ctx.strokeStyle = clair ? 'rgba(0,0,0,.08)' : 'rgba(0,0,0,.35)';
    ctx.strokeText(d.titre, 6, 8);
    ctx.fillStyle = encre;
    ctx.fillText(d.titre, 0, 0);
    ctx.fillStyle = touche;
    const largeurTitre = Math.min(900, ctx.measureText(d.titre).width);
    ctx.beginPath();
    ctx.moveTo(-largeurTitre / 2 + 40, 50);
    ctx.lineTo(largeurTitre / 2, 34);
    ctx.lineTo(largeurTitre / 2 - 20, 62);
    ctx.lineTo(-largeurTitre / 2 + 20, 80);
    ctx.closePath();
    ctx.fill();
    ctx.restore();
    if (d.sousTitre) {
        ctx.fillStyle = encre;
        ajuster(ctx, d.sousTitre, 900, 54, '700');
        ctx.fillText(d.sousTitre, LARGEUR / 2, d.carton ? 1050 : 1010);
    }

    // Bandeau du score.
    const yScore = 1120;
    ctx.save();
    ctx.fillStyle = clair ? 'rgba(17,24,39,.06)' : 'rgba(0,0,0,.38)';
    rectangleArrondi(ctx, 70, yScore, LARGEUR - 140, 250, 36);
    ctx.fill();
    ctx.lineWidth = 3;
    ctx.strokeStyle = clair ? 'rgba(17,24,39,.15)' : 'rgba(255,255,255,.25)';
    ctx.stroke();
    ctx.restore();
    blason(ctx, 190, yScore + 100, 62, d.gauche, d.couleurs);
    blason(ctx, LARGEUR - 190, yScore + 100, 62, d.droite, d.couleurs);
    ctx.fillStyle = encre;
    ajuster(ctx, d.gauche.court, 220, 36, '800');
    ctx.fillText(d.gauche.court, 190, yScore + 215);
    ajuster(ctx, d.droite.court, 220, 36, '800');
    ctx.fillText(d.droite.court, LARGEUR - 190, yScore + 215);
    ajuster(ctx, d.score, 440, 150, '900', true);
    ctx.fillText(d.score, LARGEUR / 2, yScore + 175);

    // Minute et lignes (buteur, passeur, entrant, sortant…).
    let y = 1480;
    if (d.minute) {
        ctx.font = `900 italic 64px ${POLICE}`;
        const l = ctx.measureText(d.minute).width + 70;
        ctx.fillStyle = touche;
        rectangleArrondi(ctx, LARGEUR / 2 - l / 2, y - 62, l, 88, 44);
        ctx.fill();
        ctx.fillStyle = clarte(touche) > 0.55 ? '#111827' : '#ffffff';
        ctx.fillText(d.minute, LARGEUR / 2, y);
        y += 110;
    }
    ctx.fillStyle = encre;
    (d.lignes || []).slice(0, 4).forEach((texte, i) => {
        ajuster(ctx, texte, 920, i === 0 ? 72 : 50, i === 0 ? '900' : '700');
        ctx.fillText(texte, LARGEUR / 2, y);
        y += i === 0 ? 86 : 66;
    });

    // Bas : compétition, date.
    if (d.bas) {
        ctx.fillStyle = clair ? 'rgba(17,24,39,.6)' : 'rgba(255,255,255,.7)';
        ajuster(ctx, d.bas, 900, 34, '600');
        ctx.fillText(d.bas, LARGEUR / 2, HAUTEUR - 90);
    }
}

/** Image PNG du canvas (pour le partage ou le téléchargement). */
export function enFichier(canvas, nom) {
    return new Promise((resolve) => canvas.toBlob((blob) => resolve(new File([blob], nom, { type: 'image/png' })), 'image/png'));
}
