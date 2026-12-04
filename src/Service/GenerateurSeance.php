<?php

namespace App\Service;

use App\Entity\Categorie;
use App\Entity\Exercice;
use App\Entity\Seance;

/**
 * Séance automatique : à partir de l'équipe, de la durée et des thèmes choisis, compose une séance avec les exercices
 * types de la bibliothèque (niveau de l'équipe d'abord) : échauffement, 2 ou 3 exercices sur les thèmes, jeu final.
 * La séance est ensuite modifiable comme une autre (exercices, durées, consignes, schémas).
 */
class GenerateurSeance
{
    /** Thèmes proposés dans le formulaire. */
    public const THEMES = [
        'passes' => 'Passes et conservation',
        'finition' => 'Finition et frappe',
        'duels' => 'Duels (1 contre 1)',
        'defense' => 'Défense et placement',
        'transition' => 'Transition et contre-attaque',
        'pressing' => 'Pressing et récupération',
        'cpa' => 'Coups de pied arrêtés',
        'dribble' => 'Conduite et dribble',
        'physique' => 'Physique avec ballon',
        // Thèmes tactiques (1er décembre).
        'defendre_bloc' => 'Défendre en bloc',
        'defendre_avancant' => 'Défendre en avançant',
        'profondeur' => 'Gestion de la profondeur',
        'ressortie' => 'Ressortie de balle',
        'ailes' => 'Jeu sur les ailes',
        'changement_aile' => 'Changement d\'aile',
        'fixation' => 'Travail de fixation',
        'deplacements' => 'Déplacements offensifs',
        'centres' => 'Centres',
        'technique' => 'Qualité technique',
        'devant_but' => 'Travail devant le but',
        // Vivacité et coordination (4 décembre).
        'vivacite' => 'Vivacité et coordination',
        // Ateliers du gardien (4 décembre) : rôle g dans la bibliothèque.
        'gardien' => 'Spécifique gardien',
    ];

    /** Thèmes rangés par famille, pour l'écran de la séance automatique (chaque thème dans une seule famille). */
    public const FAMILLES = [
        'Attaque' => ['finition', 'devant_but', 'ailes', 'centres', 'changement_aile', 'fixation', 'profondeur', 'deplacements'],
        'Défense' => ['defense', 'defendre_bloc', 'defendre_avancant', 'pressing', 'duels'],
        'Construction du jeu' => ['passes', 'ressortie', 'transition'],
        'Technique' => ['technique', 'dribble'],
        'Physique' => ['physique', 'vivacite'],
        'Coups de pied arrêtés' => ['cpa'],
        'Gardien de but' => ['gardien'],
    ];

    /**
     * Thèmes tactiques ajoutés aux exercices qui existaient déjà (en plus de leurs thèmes d'origine), pour que chaque
     * nouveau thème trouve des exercices à tous les niveaux. Les nouveaux exercices ont leurs thèmes dans la bibliothèque.
     */
    private const THEMES_AJOUTES = [
        'defense_coulisser' => ['defendre_bloc'], 'for_bloc_median' => ['defendre_bloc'], 'sen_bloc_bas' => ['defendre_bloc', 'devant_but'],
        'pre_defendre_surface' => ['defendre_bloc'], 'repli_defensif' => ['defendre_bloc'], 'couverture' => ['defendre_bloc', 'defendre_avancant'],
        'eco_defendre_porte' => ['defendre_bloc'],
        'pressing_haut' => ['defendre_avancant'], 'sen_pressing_442' => ['defendre_avancant'], 'for_declencheur_pressing' => ['defendre_avancant'],
        'pre_pressing_trois' => ['defendre_avancant'], 'contre_pressing' => ['defendre_avancant'], 'eco_chasse_ballon' => ['defendre_avancant'],
        'for_1c1_defensif' => ['defendre_avancant'], 'eco_recupere_marque' => ['defendre_avancant'],
        'appel_profondeur' => ['profondeur', 'deplacements'], 'sen_attaque_rapide' => ['profondeur'], 'contre3c2' => ['profondeur', 'fixation'],
        'for_contre_4c3' => ['profondeur', 'fixation'], 'jeu_long' => ['profondeur', 'changement_aile'], 'eco_passe_sprint' => ['profondeur'],
        'sortie_balle' => ['ressortie'], 'positionnel' => ['ressortie', 'technique'], 'possession' => ['ressortie'], 'sen_conserver_renverser' => ['ressortie', 'changement_aile'],
        'chevauchement' => ['ailes', 'centres'], 'sen_1c1_aile' => ['ailes', 'centres'], 'pre_1c1_couloir_centre' => ['ailes', 'centres'],
        'for_match_couloirs' => ['ailes', 'centres'], 'centre' => ['ailes', 'centres', 'devant_but'], 'retrait_frappe' => ['ailes', 'centres', 'devant_but'],
        'eco_corner_poteau' => ['centres'], 'pre_jeu_tete' => ['centres', 'devant_but'], 'sen_finition_variee' => ['centres', 'devant_but'],
        'for_fixer_renverser' => ['changement_aile', 'fixation'],
        'deux_contre_un' => ['fixation'], 'finition2c1' => ['fixation', 'devant_but'], 'pre_vagues' => ['fixation'], 'eco_transition_3c2' => ['fixation'],
        'pre_2c2_appui' => ['fixation', 'deplacements'],
        'troisieme_homme' => ['deplacements', 'technique'], 'une_deux' => ['deplacements'], 'sen_carre_dynamique' => ['deplacements', 'technique'], 'losange' => ['deplacements', 'technique'],
        'carre_passes' => ['technique'], 'passes_y' => ['technique'], 'rondo4c1' => ['technique'], 'rondo5c2' => ['technique'], 'sen_rondo_6c3' => ['technique'],
        'for_triangle_une_touche' => ['technique'], 'slalom' => ['technique'], 'pre_feintes_plot' => ['technique'], 'for_conduite_vitesse' => ['technique'],
        'eco_feu_rouge' => ['technique'], 'portes' => ['technique'], 'eco_passes_cercle' => ['technique'], 'controle_frappe' => ['technique', 'devant_but'],
        'sen_duels_surface' => ['devant_but'], 'for_eliminer_frapper' => ['devant_but'], 'pre_frappe_loin' => ['devant_but'], 'eco_frappe_zones' => ['devant_but'],
        'eco_tir_passe' => ['devant_but'], 'duel1c1' => ['devant_but'], 'conduite_tir' => ['devant_but'],
    ];

    public const DUREES = [60, 75, 90, 105];

    /**
     * Rôle de chaque exercice type (e : échauffement, c : corps de séance, j : jeu final) et ses thèmes.
     * Un exercice ajouté plus tard à la bibliothèque sans classement compte comme exercice de corps de séance.
     */
    private const CLASSEMENT = [
        // École de foot
        'slalom' => ['e', ['dribble']],
        'demenageurs' => ['e', ['dribble', 'physique']],
        'portes' => ['e', ['passes']],
        'carre_passes' => ['e', ['passes']],
        'crocodiles' => ['e', ['dribble', 'duels']],
        'conduite_tir' => ['c', ['finition', 'dribble']],
        'beret' => ['c', ['duels', 'physique']],
        'miroir' => ['c', ['duels', 'dribble']],
        'deux_contre_un' => ['c', ['finition', 'duels', 'passes']],
        'match3c3' => ['j', ['duels', 'finition', 'passes']],
        // Préformation
        'rondo4c1' => ['e', ['passes', 'pressing']],
        'losange' => ['e', ['passes']],
        'conservation' => ['c', ['passes', 'pressing']],
        'centre' => ['c', ['finition']],
        'duel1c1' => ['c', ['duels', 'finition', 'defense']],
        'controle_frappe' => ['c', ['finition', 'passes']],
        'couverture' => ['c', ['defense', 'duels']],
        'appel_profondeur' => ['c', ['passes', 'finition']],
        'retrait_frappe' => ['c', ['finition']],
        'quatre_minibuts' => ['j', ['passes', 'transition']],
        // Formation
        'rondo5c2' => ['e', ['passes', 'pressing']],
        'transition' => ['c', ['transition', 'defense']],
        'possession' => ['c', ['passes', 'pressing']],
        'finition2c1' => ['c', ['finition', 'duels']],
        'une_deux' => ['c', ['passes', 'finition']],
        'sortie_balle' => ['c', ['passes', 'pressing']],
        'defense_coulisser' => ['c', ['defense']],
        'contre_pressing' => ['c', ['pressing', 'transition']],
        'coup_franc' => ['c', ['cpa', 'finition']],
        'trois_contre_trois' => ['j', ['duels', 'finition', 'physique']],
        // Seniors
        'passes_y' => ['e', ['passes']],
        'troisieme_homme' => ['c', ['passes']],
        'positionnel' => ['c', ['passes', 'pressing']],
        'fractionne' => ['c', ['physique']],
        'corner' => ['c', ['cpa']],
        'contre3c2' => ['c', ['transition', 'finition']],
        'pressing_haut' => ['c', ['pressing', 'defense']],
        'repli_defensif' => ['c', ['defense', 'transition']],
        'chevauchement' => ['c', ['finition', 'passes']],
        'jeu_long' => ['c', ['passes', 'duels']],
    ];

    /** Groupes de la bibliothèque du plus jeune au plus âgé (pour chercher au niveau voisin). */
    private const ORDRE_GROUPES = ['ecole_foot', 'preformation', 'formation', 'seniors'];

    public function __construct(private readonly BibliothequeExercices $bibliotheque)
    {
    }

    /** Début de la ligne ajoutée aux consignes : répartition des joueurs présents (remplacée à chaque adaptation). */
    public const LIGNE_EFFECTIF = 'Effectif du jour : ';

    /**
     * Compose la séance (non enregistrée).
     *
     * @param list<string> $themes  clés de THEMES (au moins une)
     * @param list<string> $recents titres des exercices des dernières séances de l'équipe (évités si possible)
     * @param int|null     $joueurs joueurs présents (gardiens compris) : exercices trop gros écartés, répartition indiquée
     * @param Exercice|null $surMesure exercice inventé par l'assistant (AssistantEntraineur) : premier exercice du cœur
     *                                 de séance, avec sa durée ; la bibliothèque complète le reste
     */
    public function composer(Categorie $categorie, \DateTimeImmutable $date, int $duree, array $themes, ?string $objectif, array $recents = [], ?int $joueurs = null, ?Exercice $surMesure = null): Seance
    {
        $themes = array_values(array_intersect(array_keys(self::THEMES), $themes)) ?: ['passes'];
        // Temps : échauffement ~15 %, jeu final ~20 %, le reste pour le cœur de séance.
        $echauffementMin = $this->arrondi($duree * .15, 10);
        $jeuMin = $this->arrondi($duree * .2, 10);
        // Séance spécifique gardien (seul thème) : que des ateliers du gardien, sans jeu final d'équipe.
        $gardienSeul = ['gardien'] === $themes;
        if ($gardienSeul) {
            $jeuMin = 0;
        }
        $corpsMin = $duree - $echauffementMin - $jeuMin;
        $nbCorps = $corpsMin > 40 ? 3 : 2;
        if ($surMesure) {
            // Durée demandée pour l'exercice sur mesure ; s'il reste moins de 10 minutes, il prend tout le cœur de séance.
            $surMesureMin = min($corpsMin, max(10, (int) ($surMesure->getDuree() ?: 20)));
            if ($corpsMin - $surMesureMin < 10) {
                $surMesureMin = $corpsMin;
            }
            $surMesure->setDuree($surMesureMin);
            $corpsMin -= $surMesureMin;
            $nbCorps = 0 === $corpsMin ? 0 : ($corpsMin > 25 ? 2 : 1);
        }

        $choisis = [];
        $prendre = function (string $role, ?string $theme = null) use ($categorie, $themes, $recents, $joueurs, &$choisis): ?string {
            $cle = $this->choisir($categorie, $role, $themes, $theme, $choisis, $recents, $joueurs);
            if ($cle) {
                $choisis[] = $cle;
            }

            return $cle;
        };

        $echauffement = $prendre($gardienSeul ? 'g' : 'e');
        // Cœur de séance : un exercice par thème demandé (tour à tour), puis les mieux adaptés.
        $corps = [];
        for ($tour = 0; \count($corps) < $nbCorps && $tour < $nbCorps * 2; ++$tour) {
            $theme = $themes[$tour % \count($themes)];
            // Thème « gardien » : un atelier du gardien (rôle g), à faire à côté du groupe.
            if ($cle = $prendre('gardien' === $theme ? 'g' : 'c', $theme)) {
                $corps[] = $cle;
            }
        }
        while (\count($corps) < $nbCorps && ($cle = $prendre($gardienSeul ? 'g' : 'c'))) {
            $corps[] = $cle;
        }
        $jeu = $gardienSeul ? null : $prendre('j');

        $libelles = array_map(fn ($t) => self::THEMES[$t], $themes);
        $seance = (new Seance())->setDate($date)->setCategorie($categorie)
            ->setTheme(mb_substr(implode(', ', $libelles), 0, 120))
            ->setObjectifs(trim(($objectif ? $objectif . "\n\n" : '') . \sprintf('Séance préparée automatiquement (%d min%s) : %s. Adaptez les exercices, les durées et les consignes à votre groupe.',
                $duree, $joueurs ? ', ' . $joueurs . ' joueurs' : '', mb_strtolower(implode(', ', $libelles)))));

        if ($echauffement) {
            $seance->addExercice($this->exercice($echauffement, 'Échauffement – ', $echauffementMin));
        } else {
            $corpsMin += $echauffementMin;
        }
        if ($surMesure) {
            $seance->addExercice($surMesure);
            if (!$corps && $corpsMin) {
                $surMesure->setDuree($surMesure->getDuree() + $corpsMin);
            }
        }
        $parExercice = $this->repartir($corpsMin, max(1, \count($corps)));
        foreach ($corps as $i => $cle) {
            $seance->addExercice($this->exercice($cle, '', $parExercice[$i]));
        }
        if (!$gardienSeul) {
            $seance->addExercice($jeu ? $this->exercice($jeu, 'Jeu final – ', $jeuMin) : $this->matchATheme($libelles, $jeuMin));
        }
        if ($joueurs) {
            $this->noterEffectif($seance, $joueurs);
        }

        return $seance;
    }

    /**
     * Adapte une séance au nombre de joueurs présents (absents de dernière minute, renforts) : même thème, mêmes
     * durées ; un exercice de la bibliothèque trop gros pour l'effectif est remplacé par un autre du même rôle et
     * des mêmes thèmes ; la répartition des joueurs est réécrite dans chaque exercice.
     *
     * @return list<array{avant: string, apres: string}> exercices remplacés
     */
    public function adapter(Seance $seance, int $joueurs): array
    {
        $tous = $this->bibliotheque->tous();
        $themes = $this->themesDeLaSeance($seance);
        $dansLaSeance = array_filter(array_map(fn (Exercice $e) => $this->cleDe($e), $seance->getExercices()->toArray()));
        $remplaces = [];
        foreach ($seance->getExercices() as $e) {
            $cle = $this->cleDe($e);
            if (!$cle || $this->taille($cle) <= $joueurs) {
                continue;
            }
            $themesExercice = array_values(array_intersect($this->themesDe($cle), $themes)) ?: $this->themesDe($cle);
            $nouvelle = $this->choisir($seance->getCategorie(), $this->role($cle), $themesExercice ?: $themes, null, $dansLaSeance, [], $joueurs);
            if (!$nouvelle && 'j' === $this->role($cle)) {
                // Aucun jeu de la bibliothèque à ce nombre : match à thème, sans nombre imposé.
                $match = $this->matchATheme(array_map(fn ($t) => self::THEMES[$t], $themes ?: ['passes']), (int) $e->getDuree());
                $remplaces[] = ['avant' => (string) $e->getTitre(), 'apres' => (string) $match->getTitre()];
                $e->setTitre($match->getTitre())->setConsignes($match->getConsignes())->setSchema($match->getSchema());
                continue;
            }
            if (!$nouvelle) {
                continue;
            }
            $dansLaSeance[] = $nouvelle;
            $prefixe = preg_match('/^(Échauffement|Jeu final) – /u', (string) $e->getTitre(), $m) ? $m[0] : '';
            $remplaces[] = ['avant' => (string) $e->getTitre(), 'apres' => $prefixe . $tous[$nouvelle]['titre']];
            $e->setTitre(mb_substr($prefixe . $tous[$nouvelle]['titre'], 0, 120))
                ->setConsignes($tous[$nouvelle]['consignes'])->setSchema($tous[$nouvelle]['schema']);
        }
        $this->noterEffectif($seance, $joueurs);

        return $remplaces;
    }

    /** Écrit (ou réécrit) dans chaque exercice la répartition des joueurs présents. */
    private function noterEffectif(Seance $seance, int $joueurs): void
    {
        foreach ($seance->getExercices() as $e) {
            $consignes = preg_replace('/\n*' . preg_quote(self::LIGNE_EFFECTIF, '/') . '.*$/us', '', (string) $e->getConsignes());
            $cle = $this->cleDe($e);
            $jeu = str_starts_with((string) $e->getTitre(), 'Jeu final – ') || ($cle && 'j' === $this->role($cle));
            if (!$cle && !$jeu) {
                // Exercice sur mesure (assistant) ou écrit par l'éducateur : sa répartition est déjà dans ses consignes.
                continue;
            }
            $e->setConsignes(trim($consignes . "\n\n" . self::LIGNE_EFFECTIF . $this->repartition($jeu ? null : ($cle ? $this->taille($cle) : null), $joueurs)));
        }
    }

    /**
     * Répartition lisible : ateliers de la taille de l'exercice (joueurs en plus en rotation), ou deux équipes pour un jeu.
     *
     * @param int|null $taille joueurs par atelier ; null : jeu (deux équipes)
     */
    public function repartition(?int $taille, int $joueurs): string
    {
        if (null === $taille) {
            // Grand groupe : deux matchs en même temps plutôt que des joueurs qui attendent sur le bord.
            if ($joueurs >= 20) {
                $a = intdiv($joueurs, 2);

                return \sprintf('%d joueurs : 2 matchs en même temps sur 2 terrains réduits (%d et %d joueurs), chacun en 2 équipes ; on mélange les équipes à la mi-temps.', $joueurs, $a, $joueurs - $a);
            }
            $gardiens = $joueurs >= 12 ? 2 : 0;
            $champ = $joueurs - $gardiens;
            $equipe = intdiv($champ, 2);

            return \sprintf('%d joueurs : %s2 équipes de %d%s%s.', $joueurs, $gardiens ? '2 gardiens et ' : '', $equipe,
                $champ % 2 ? ' et un joker qui joue avec l\'équipe qui a le ballon' : '',
                $joueurs < 10 ? ' ; terrain réduit (environ 30 × 20 m), mini-buts ou buts sans gardien' : '');
        }
        if ($joueurs < $taille) {
            return \sprintf('%d joueurs pour un exercice prévu à %d : un seul groupe, enlever un défenseur ou un appui, ou faire jouer l\'éducateur.', $joueurs, $taille);
        }
        // Exercice en colonnes (peu de joueurs à la fois) : ateliers identiques de 4 à 6, pour ne pas attendre son tour.
        if ($taille < 4) {
            $ateliers = max(1, (int) ceil($joueurs / 6));
            $min = intdiv($joueurs, $ateliers);

            return \sprintf('%d joueurs : %d atelier%s identique%s de %s joueurs (le même exercice installé %d fois), pour que personne n\'attende plus d\'un ou deux passages.',
                $joueurs, $ateliers, $ateliers > 1 ? 's' : '', $ateliers > 1 ? 's' : '', $joueurs % $ateliers ? $min . ' ou ' . ($min + 1) : (string) $min, $ateliers);
        }
        $ateliers = intdiv($joueurs, $taille);
        $reste = $joueurs % $taille;

        return \sprintf('%d joueurs : %d atelier%s de %d%s.', $joueurs, $ateliers, $ateliers > 1 ? 's' : '', $taille,
            $reste ? \sprintf(' ; %d joueur%s en plus : %s', $reste, $reste > 1 ? 's' : '',
                $reste >= $taille / 2 ? 'un atelier de plus en jouant à moins (enlever un défenseur ou un appui)' : 'en appui ou joker, rotation toutes les 2 minutes') : '');
    }

    /**
     * Tire un exercice de la bibliothèque : rôle voulu, niveau de l'équipe ou voisin, thème (si donné), pas déjà pris,
     * de préférence pas fait récemment, et assez petit pour l'effectif (sauf le jeu final, qui s'adapte).
     *
     * @param list<string> $themes  thèmes de la séance (favorisés)
     * @param list<string> $exclus  clés déjà prises
     * @param list<string> $recents titres à éviter
     */
    private function choisir(Categorie $categorie, string $role, array $themes, ?string $theme, array $exclus, array $recents, ?int $joueurs): ?string
    {
        $tous = $this->bibliotheque->tous();
        $position = array_search($this->groupeDe($categorie), self::ORDRE_GROUPES, true);
        $rang = fn (string $cle) => abs(array_search($tous[$cle]['secteur'], self::ORDRE_GROUPES, true) - $position);
        $score = fn (string $cle) => \count(array_intersect($this->themesDe($cle), $themes));
        $candidats = array_values(array_filter(array_keys($tous), fn ($cle) => !\in_array($cle, $exclus, true) && $rang($cle) <= 1
            && $role === $this->role($cle) && (null === $theme || \in_array($theme, $this->themesDe($cle), true))));
        if ($joueurs) {
            $candidats = array_values(array_filter($candidats, fn ($cle) => $this->taille($cle) <= $joueurs));
        }
        // Pas un exercice des dernières séances de l'équipe, s'il y a d'autres choix.
        $recents = array_map(fn ($t) => mb_strtolower(trim($t)), $recents);
        $candidats = array_values(array_filter($candidats, fn ($cle) => !\in_array(mb_strtolower($tous[$cle]['titre']), $recents, true))) ?: $candidats;
        if (!$candidats) {
            return null;
        }
        // Tirage pondéré : plus de thèmes demandés et niveau de l'équipe favorisés, mais le niveau voisin et
        // les exercices proches ont leur chance (séance différente à chaque demande).
        $poids = array_map(fn ($cle) => (1 + 2 * $score($cle)) * (0 === $rang($cle) ? 3 : 1), $candidats);
        $tirage = mt_rand(1, array_sum($poids));
        foreach ($candidats as $i => $cle) {
            if (($tirage -= $poids[$i]) <= 0) {
                return $cle;
            }
        }

        return null;
    }

    private function role(string $cle): string
    {
        return $this->bibliotheque->tous()[$cle]['role'] ?? self::CLASSEMENT[$cle][0] ?? 'c';
    }

    /** @return list<string> */
    private function themesDe(string $cle): array
    {
        return array_values(array_unique([...($this->bibliotheque->tous()[$cle]['themes'] ?? self::CLASSEMENT[$cle][1] ?? []), ...(self::THEMES_AJOUTES[$cle] ?? [])]));
    }

    /**
     * Exercices de la bibliothèque rangés par famille de thèmes (Attaque, Défense…), selon leur thème principal
     * (le premier) ; dans l'ordre des familles, « Autres » à la fin s'il le faut.
     *
     * @param array<string, array<string, mixed>> $exercices clé => exercice
     *
     * @return array<string, array<string, array<string, mixed>>> famille => (clé => exercice)
     */
    public function parFamille(array $exercices): array
    {
        $familleDe = [];
        foreach (self::FAMILLES as $famille => $themes) {
            foreach ($themes as $theme) {
                $familleDe[$theme] = $famille;
            }
        }
        $rangees = array_fill_keys(array_keys(self::FAMILLES), []);
        foreach ($exercices as $cle => $e) {
            $rangees[$familleDe[$this->themesDe($cle)[0] ?? ''] ?? 'Autres'][$cle] = $e;
        }

        return array_filter($rangees);
    }

    /**
     * Joueurs nécessaires pour un atelier ou un jeu (hors gardiens et éducateur) : lu dans le titre (« 5 contre 2 »,
     * « 6 contre 6 + 3 », « 4+4 contre 2 »), puis dans l'organisation (« 6 contre 6 »), sinon compté sur le schéma.
     */
    public function taille(string $cle): int
    {
        $e = $this->bibliotheque->tous()[$cle];
        $organisation = strtok((string) $e['consignes'], "\n");
        foreach ([$e['titre'], $organisation] as $texte) {
            if (preg_match('/(\d+)\s*\+\s*(\d+) contre (\d+)/u', $texte, $m)) {
                return (int) $m[1] + (int) $m[2] + (int) $m[3];
            }
            if (preg_match('/(\d+) contre (\d+)(?: \+ (\d+))?/u', $texte, $m)) {
                return (int) $m[1] + (int) $m[2] + (int) ($m[3] ?? 0);
            }
        }

        return max(2, \count(array_filter($e['schema']['objets'] ?? [], fn ($o) => 'joueur' === $o['t'] && !\in_array($o['n'] ?? '', ['G', 'E'], true))));
    }

    /** Clé de bibliothèque d'un exercice de séance (par son titre, sans « Échauffement – » ni « Jeu final – »). */
    private function cleDe(Exercice $e): ?string
    {
        $titre = mb_strtolower(preg_replace('/^(Échauffement|Jeu final) – /u', '', (string) $e->getTitre()));
        foreach ($this->bibliotheque->tous() as $cle => $type) {
            if (mb_strtolower($type['titre']) === $titre) {
                return $cle;
            }
        }

        return null;
    }

    /** @return list<string> clés de THEMES retrouvées dans le thème de la séance */
    public function themesDeLaSeance(Seance $seance): array
    {
        $theme = mb_strtolower((string) $seance->getTheme());

        return array_values(array_filter(array_keys(self::THEMES), fn ($cle) => str_contains($theme, mb_strtolower(self::THEMES[$cle]))));
    }

    private function exercice(string $cle, string $prefixe, int $minutes): Exercice
    {
        $e = $this->bibliotheque->creer($cle);

        return $e->setTitre(mb_substr($prefixe . $e->getTitre(), 0, 120))->setDuree($minutes);
    }

    /** Jeu final quand la bibliothèque n'en a pas pour ce niveau : match à thème. */
    private function matchATheme(array $libelles, int $minutes): Exercice
    {
        return (new Exercice())->setTitre('Jeu final – Match à thème')->setDuree($minutes)
            ->setConsignes(implode("\n", [
                'Organisation : match sur demi-terrain ou terrain réduit, équipes égales, gardiens si possible.',
                'Déroulement : jeu libre avec une consigne liée au thème du jour (' . mb_strtolower(implode(', ', $libelles)) . ').',
                'Variantes : but qui compte double quand il vient du thème travaillé ; touches de balle limitées.',
                'Points clés : retrouver dans le match ce qui a été travaillé pendant la séance.',
            ]))
            ->setSchema(['terrain' => 'demi', 'objets' => []]);
    }

    /** Groupe de la bibliothèque correspondant au secteur de la catégorie (préformation par défaut). */
    private function groupeDe(Categorie $categorie): string
    {
        foreach (BibliothequeExercices::GROUPES as $cle => $g) {
            if (\in_array($categorie->getSecteur(), $g['secteurs'], true)) {
                return $cle;
            }
        }

        return 'preformation';
    }

    private function arrondi(float $minutes, int $minimum): int
    {
        return max($minimum, (int) (round($minutes / 5) * 5));
    }

    /** @return list<int> minutes par exercice, multiples de 5, dont la somme fait le total */
    private function repartir(int $total, int $nombre): array
    {
        $base = (int) (floor($total / $nombre / 5) * 5);
        $parts = array_fill(0, $nombre, $base);
        for ($reste = $total - $base * $nombre, $i = 0; $reste > 0; $reste -= min(5, $reste), ++$i) {
            $parts[$i % $nombre] += min(5, $reste);
        }

        return $parts;
    }
}
