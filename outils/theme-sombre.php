<?php
/*
 * Passe la feuille de style assets/styles/app.css au thème sombre (1er décembre 2026), une seule fois :
 * - fonds blancs et gris clair → cartes sombres (var(--carte), var(--carte-2)) ;
 * - fonds pâles de couleur (vert, jaune, rouge, bleu, violet) → teintes sombres de la même couleur ;
 * - textes foncés → clairs (même teinte), sauf dans un bloc dont le fond est une couleur vive (pastille, bouton) ;
 * - bordures claires → var(--bordure) ou teinte ; « color: var(--rouge) » → var(--accent) (couleur du club éclaircie) ;
 * - mélanges « color-mix(…, white) » → mélange avec le bleu nuit.
 * Les jetons de :root et l'impression (toujours claire) sont réglés à la main dans app.css.
 * Usage : php outils/theme-sombre.php [fichier]
 */

$fichier = $argv[1] ?? __DIR__ . '/../assets/styles/app.css';
$css = file_get_contents($fichier);

function rgb(string $hex): array
{
    $h = ltrim($hex, '#');
    if (3 === strlen($h)) { $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2]; }
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
}
function lum(array $c): float { return (0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]) / 255; }
/** Teinte grossière : neutre, vert, jaune, rouge, bleu, violet. */
function teinte(array $c): string
{
    [$r, $g, $b] = $c;
    $max = max($c); $min = min($c);
    if ($max - $min < (lum($c) >= .82 ? 7 : 22)) { return 'neutre'; }
    // Angle de couleur (0 à 360°), comme dans un cercle chromatique.
    $d = $max - $min;
    $h = match (true) {
        $max === $r => 60 * fmod((($g - $b) / $d) + 6, 6),
        $max === $g => 60 * (($b - $r) / $d + 2),
        default => 60 * (($r - $g) / $d + 4),
    };
    return match (true) {
        $h >= 18 && $h < 70 => 'jaune',
        $h >= 70 && $h < 170 => 'vert',
        $h >= 170 && $h < 255 => 'bleu',
        $h >= 255 && $h < 330 => 'violet',
        default => 'rouge',
    };
}
const FONDS = ['neutre' => 'var(--carte)', 'vert' => 'var(--vert-pale)', 'jaune' => 'var(--jaune-pale)', 'rouge' => 'var(--rouge-pale)', 'bleu' => 'var(--bleu-pale)', 'violet' => 'var(--violet-pale)'];
const TEXTES = ['neutre' => 'var(--encre)', 'vert' => '#86dba0', 'jaune' => '#f5c76b', 'rouge' => '#ff9aa4', 'bleu' => '#9cc2ff', 'violet' => '#c9b0ff'];
const BORDS = ['neutre' => 'var(--bordure)', 'vert' => 'rgb(134 219 160 / .35)', 'jaune' => 'rgb(245 199 107 / .4)', 'rouge' => 'rgb(255 154 164 / .4)', 'bleu' => 'rgb(156 194 255 / .4)', 'violet' => 'rgb(201 176 255 / .4)'];

$stats = ['fonds' => 0, 'textes' => 0, 'bords' => 0];
// Traite chaque bloc « sélecteur { déclarations } » (hors :root, réglé à la main).
$css = preg_replace_callback('/([^{}]+)\{([^{}]*)\}/', function (array $m) use (&$stats) {
    [$tout, $selecteur, $corps] = $m;
    if (str_contains($selecteur, ':root') || str_contains($selecteur, '@media print')) { return $tout; }
    // Textes posés sur un fond vif réglé ailleurs (pastilles d'action du match), options des listes, impression : gardés.
    $garderTextes = (bool) preg_match('/pastille-action|option|impression/', $selecteur);
    // Fond « vif » du bloc (pastille, bouton coloré) : ses textes foncés restent foncés.
    $vif = false;
    if (preg_match_all('/background(?:-color)?\s*:[^;]*?(#[0-9a-fA-F]{6}|#[0-9a-fA-F]{3})\b/', $corps, $fs)) {
        foreach ($fs[1] as $h) { $l = lum(rgb($h)); if ($l > .3 && $l < .82) { $vif = true; } }
    }
    $corps = preg_replace_callback('/(^|;|\s)(background(?:-color|-image)?|color|border(?:-[a-z]+)?|outline|box-shadow)(\s*:\s*)([^;]+)/', function (array $d) use (&$stats, $vif, $garderTextes) {
        [$tout, $avant, $prop, $sep, $valeur] = $d;
        $nouvelle = preg_replace_callback('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/', function (array $h) use ($prop, $vif, $garderTextes, &$stats) {
            $c = rgb($h[0]); $l = lum($c); $t = teinte($c);
            if (str_starts_with($prop, 'background')) {
                if ($l >= .82) { $stats['fonds']++; return 'neutre' === $t && $l < .96 ? 'var(--carte-2)' : FONDS[$t]; }
            } elseif ('color' === $prop) {
                if ($l < .33 && !$vif && !$garderTextes) { $stats['textes']++; return TEXTES[$t]; }
            } elseif (str_starts_with($prop, 'border') || 'outline' === $prop) {
                if ($l >= .72) { $stats['bords']++; return BORDS[$t]; }
            }
            return $h[0];
        }, $valeur);
        if (str_starts_with($prop, 'background') && preg_match('/^\s*white\s*$/', $nouvelle)) { $nouvelle = 'var(--carte)'; $stats['fonds']++; }
        if ('color' === $prop && preg_match('/^\s*var\(--rouge\)\s*(!important)?\s*$/', $nouvelle)) { $nouvelle = str_replace('var(--rouge)', 'var(--accent)', $nouvelle); $stats['textes']++; }
        return $avant . $prop . $sep . $nouvelle;
    }, $corps);
    return $selecteur . '{' . $corps . '}';
}, $css);
// Mélanges avec du blanc (teintes pâles de la couleur du club) → avec le bleu nuit.
$css = preg_replace('/color-mix\(in srgb,((?:[^()]|\([^()]*\))*?),\s*white\)/', 'color-mix(in srgb,$1, var(--melange))', $css, -1, $n);
file_put_contents($fichier, $css);
printf("fonds : %d, textes : %d, bordures : %d, mélanges : %d\n", $stats['fonds'], $stats['textes'], $stats['bords'], $n);
