<?php
/*
 * Réglages du thème sombre, après outils/theme-sombre.php (même fichier app.css) :
 * jetons de couleur (fond, cartes, teintes, touche jaune par défaut), fond de page, cartes calculées depuis le fond
 * du club, touche du « Coin Joueur » et du générateur, textes sur la touche, textes de la couleur du club et des
 * alertes éclaircis, impression toujours claire.
 * Usage : php outils/theme-sombre-reglages.php [fichier]
 */

$fichier = $argv[1] ?? __DIR__ . '/../assets/styles/app.css';
$s = file_get_contents($fichier);
$e = str_contains($s, "\r\n") ? "\r\n" : "\n";
$n = 0;
$remplacer = function (string $avant, string $apres, bool $tous = false) use (&$s, &$n) {
    $c = substr_count($s, $avant);
    if (0 === $c || (!$tous && $c > 1)) {
        fwrite(STDERR, "Introuvable ou en double ($c) : " . substr($avant, 0, 70) . "\n");
        exit(1);
    }
    $s = str_replace($avant, $apres, $s);
    $n += $c;
};

// Jetons de :root.
$remplacer('    --danger-clair: #fde8eb;', '    --danger-clair: #3a1d27;');
$remplacer('    --encre: #1d1d1f;', '    --encre: #e9eef7;');
$remplacer('    --gris: #6b6b72;', '    --gris: #a8b3c7;');
$remplacer('    --bordure: #e3e3e8;', '    --bordure: rgb(255 255 255 / .13);');
$remplacer('    --fond: #f5f5f7;', '    --fond: #0b1730;');
$remplacer('    --carte: #ffffff;', implode($e, [
    '    --carte: #13213f;',
    '    /* Thème sombre : cartes, teintes des états, touche de couleur (jaune par défaut, réglable dans Apparence). */',
    '    --carte-2: #1a2a4d;',
    '    --melange: #13213f;',
    '    --vert-pale: #16352b;',
    '    --jaune-pale: #3a3118;',
    '    --rouge-pale: #3a1d27;',
    '    --bleu-pale: #172e57;',
    '    --violet-pale: #2a2350;',
    '    --accent: #f5c518;',
    '    --sur-accent: #1a1a1a;',
    '    --danger-texte: #ff8a92;',
    '    color-scheme: dark;',
]));
$remplacer('    --succes: #1e7b3a;', '    --succes: #3fae68;');

// Fond de page et cartes calculées depuis le fond du club (porté par le <body>).
$remplacer('body { margin: 0; background: var(--fond); line-height: 1.45; }', implode($e, [
    'body { margin: 0; background: var(--fond); line-height: 1.45; }',
    '/* Fond et cartes (bleu nuit par défaut, réglables dans Apparence : le <body> porte les couleurs du club) ; 2e niveau de carte calculé. */',
    'body { --carte: color-mix(in srgb, var(--fond) 92%, #ffffff); --carte-2: color-mix(in srgb, var(--carte) 93%, #ffffff); --melange: var(--carte);',
    '    --rouge-clair: color-mix(in srgb, var(--rouge) 24%, var(--melange)); --rouge-texte: color-mix(in srgb, var(--rouge) 45%, #ffffff);',
    '    background: radial-gradient(90% 60% at 100% 0, color-mix(in srgb, var(--rouge) 22%, transparent) 0, transparent 60%),',
    '        linear-gradient(180deg, color-mix(in srgb, var(--fond) 88%, #4a7bd0) 0, var(--fond) 40rem) fixed;',
    '    background-color: var(--fond); }',
]));

// Textes de la couleur foncée du club et des alertes : éclaircis sur le fond sombre.
$remplacer('color: var(--rouge-fonce)', 'color: var(--rouge-texte)', true);
$remplacer('color: var(--danger-fonce)', 'color: var(--danger-texte)', true);

// « Coin Joueur » et générateur : touche et fond du club ; texte posé sur la touche.
$remplacer('.coin-joueur { --cj-accent: #f5c518; --cj-fond: #0b1730;', '.coin-joueur { --cj-accent: var(--accent); --cj-fond: var(--fond);');
foreach (['.6' => '60', '.12' => '14', '.1' => '12', '.25' => '28'] as $alpha => $pct) {
    $s = str_replace("rgb(245 197 24 / $alpha)", "color-mix(in srgb, var(--cj-accent) $pct%, transparent)", $s);
}
$lignes = explode("\n", $s);
foreach ($lignes as $i => $l) {
    foreach (['.cj-badge {', '.cj-bouton {', '.gen-onglets a.actif {', '.gen-coche {', '.gen-generer {'] as $sel) {
        if (str_starts_with($l, $sel)) {
            $lignes[$i] = preg_replace('/(?<![-\w])color: (#1a1a1a|var\(--encre\))/', 'color: var(--sur-accent)', $l);
        }
    }
}
$s = implode("\n", $lignes);

// Apparence : aperçu de la touche ; impression toujours claire.
$s = rtrim($s) . $e . implode($e, [
    '/* Apparence : aperçu de la touche de couleur. */',
    '.apercu-touche { display: flex; gap: .6rem; align-items: center; margin: .2rem 0 1rem; }',
    '.bouton-touche { padding: .5rem .9rem; border-radius: 10px; background: var(--accent); color: var(--sur-accent); font-weight: 700; }',
    '.pastille-touche { padding: .2rem .6rem; border: 1px solid var(--accent); border-radius: 99px; color: var(--accent); font-size: .85rem; font-weight: 600; }',
    '/* Impression et PDF : toujours en clair, sur fond blanc. */',
    '@media print {',
    '    :root { color-scheme: light; --encre: #1d1d1f; --gris: #6b6b72; --bordure: #e3e3e8; --vert-pale: #e5f4ea; --jaune-pale: #fff4d6; --rouge-pale: #fde8eb;',
    '        --bleu-pale: #e8f0fe; --violet-pale: #efe8fd; --danger-clair: #fde8eb; --danger-texte: #9e0b23; --succes: #1e7b3a; }',
    '    body { background: #fff !important; --fond: #fff !important; --carte: #fff !important; --carte-2: #f6f6f8 !important; --melange: #fff !important;',
    '        --accent: var(--rouge) !important; --rouge-clair: #f3e7ea !important; --rouge-texte: var(--rouge-fonce) !important; }',
    '}',
]) . $e;

file_put_contents($fichier, $s);
echo "$n remplacements\n";
