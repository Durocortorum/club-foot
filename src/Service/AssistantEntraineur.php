<?php

namespace App\Service;

use App\Entity\Categorie;
use App\Entity\Exercice;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Assistant entraîneur (IA Google Gemini, gratuite, ou Mistral, payante à l'usage : réglage IA_FOURNISSEUR) : l'éducateur décrit en une phrase ce qu'il veut travailler ; l'IA en déduit les
 * thèmes du générateur, la durée, le nombre de joueurs et l'objectif, et invente un exercice sur mesure (consignes et
 * schéma). Le reste de la séance vient de la bibliothèque (GenerateurSeance).
 * Seule la phrase de l'éducateur et le niveau de l'équipe sont envoyés : aucun nom de joueur, aucune donnée personnelle.
 */
class AssistantEntraineur
{
    /** Demandes par club et par jour (coût et abus). */
    public const LIMITE_JOUR = 30;

    /** Services d'IA possibles (appelés de la même façon) : adresse, modèles par défaut (le suivant si le premier est saturé), nom affiché. */
    public const FOURNISSEURS = [
        'gemini' => ['https://generativelanguage.googleapis.com/v1beta/openai/chat/completions', 'gemini-flash-latest, gemini-flash-lite-latest', 'Google Gemini'],
        'mistral' => ['https://api.mistral.ai/v1/chat/completions', 'mistral-small-latest', 'Mistral'],
    ];

    private const TERRAIN = ['largeur' => 60, 'hauteur' => 40];
    private const OBJETS = ['joueur', 'ballon', 'cone', 'plot', 'minibut', 'but', 'fleche', 'mannequin'];
    private const COULEURS = ['rouge', 'bleu', 'jaune', 'orange', 'noir', 'blanc'];

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(IA_CLE)%')] private readonly string $cle,
        #[Autowire('%env(IA_FOURNISSEUR)%')] private readonly string $fournisseur,
        #[Autowire('%env(IA_MODELE)%')] private readonly string $modele = '',
    ) {
    }

    public function disponible(): bool
    {
        return '' !== trim($this->cle) && isset(self::FOURNISSEURS[$this->fournisseur]);
    }

    /** Nom du service d'IA, affiché à l'éducateur. */
    public function nom(): string
    {
        return self::FOURNISSEURS[$this->fournisseur][2] ?? 'IA';
    }

    /** Demandes encore possibles aujourd'hui pour ce club. */
    public function restantes(int $clubId): int
    {
        return max(0, self::LIMITE_JOUR - $this->compteur($clubId));
    }

    /**
     * @return array{themes: list<string>, duree: int|null, joueurs: int|null, objectif: string, exercice: Exercice|null}
     *
     * @throws \RuntimeException message à montrer à l'éducateur
     */
    public function interpreter(string $demande, Categorie $categorie, int $clubId): array
    {
        if (!$this->disponible()) {
            throw new \RuntimeException('L\'assistant n\'est pas encore activé (clé d\'IA à ajouter dans les réglages du serveur).');
        }
        if ($this->restantes($clubId) <= 0) {
            throw new \RuntimeException(\sprintf('Les %d demandes à l\'assistant du jour sont utilisées : réessayez demain, ou cochez les thèmes vous-même.', self::LIMITE_JOUR));
        }
        $this->compter($clubId);

        // Modèles essayés dans l'ordre : si le premier est saturé ou indisponible (fréquent en formule gratuite), le suivant.
        $modeles = array_values(array_filter(array_map('trim', explode(',', '' !== trim($this->modele) ? $this->modele : self::FOURNISSEURS[$this->fournisseur][1]))));
        // Le dernier modèle est essayé une deuxième fois, 2 s plus tard : la saturation passe souvent vite.
        $modeles[] = end($modeles);
        $donnees = null;
        // L'IA gratuite met parfois plus de 30 s : on laisse le temps à PHP (sinon la page plante sans message),
        // et on n'essaie pas un autre modèle s'il reste moins de 25 s sur les 90 prévues.
        if (($limite = (int) \ini_get('max_execution_time')) > 0 && $limite < 120) {
            @set_time_limit(120); // jamais une limite là où il n'y en a pas (ligne de commande, tests)
        }
        $debut = microtime(true);
        foreach ($modeles as $i => $modele) {
            $dernier = $i === \count($modeles) - 1 || microtime(true) - $debut > 65;
            if ($i > 0 && $modele === $modeles[$i - 1]) {
                sleep(2);
            }
            try {
                $reponse = $this->http->request('POST', self::FOURNISSEURS[$this->fournisseur][0], [
                    'headers' => ['Authorization' => 'Bearer ' . trim($this->cle)],
                    'timeout' => 20,
                    // 20 s pour un modèle qui a un remplaçant (il arrive que le premier ne réponde plus du tout), le reste pour le dernier.
                    'max_duration' => $dernier ? max(10, (int) (90 - (microtime(true) - $debut))) : 20,
                    'json' => [
                        'model' => $modele,
                        'temperature' => 0.4,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => [
                            ['role' => 'system', 'content' => $this->consigne()],
                            ['role' => 'user', 'content' => \sprintf("Équipe : %s (catégorie d'âge %s).\nDemande de l'éducateur : %s", $categorie->getNom(), $categorie->getSecteur(), $demande)],
                        ],
                    ],
                ]);
                $code = $reponse->getStatusCode();
                if (\in_array($code, [404, 429, 500, 502, 503, 504], true) && !$dernier) {
                    $this->logger->notice('Assistant entraîneur : {modele} répond {code}, modèle suivant', ['modele' => $modele, 'code' => $code]);
                    continue;
                }
                $probleme = match (true) {
                    401 === $code, 403 === $code => 'La clé de l\'IA est refusée : vérifiez-la dans les réglages du serveur.',
                    402 === $code => 'Le compte d\'IA n\'a pas de crédits : passez à Google Gemini (gratuit) dans les réglages du serveur.',
                    429 === $code => 'Trop de demandes à l\'IA pour le moment (limite de la formule gratuite) : réessayez dans une minute.',
                    503 === $code => 'L\'IA est très demandée en ce moment : réessayez dans une minute.',
                    default => null,
                };
                if ($probleme) {
                    $this->logger->warning('Assistant entraîneur : réponse {code} de l\'IA', ['code' => $code]);
                    throw new \RuntimeException($probleme, 1);
                }
                $donnees = $reponse->toArray();
                break;
            } catch (\Throwable $e) {
                if ($e instanceof \RuntimeException && 1 === $e->getCode() && !$e instanceof \Symfony\Contracts\HttpClient\Exception\ExceptionInterface) {
                    throw $e; // message déjà clair pour l'éducateur
                }
                $this->logger->warning('Assistant entraîneur ({modele}) : {message}', ['modele' => $modele, 'message' => $e->getMessage()]);
                if ($dernier) {
                    throw new \RuntimeException('L\'assistant ne répond pas pour le moment : réessayez dans un instant, ou cochez les thèmes vous-même.');
                }
            }
        }
        $json = json_decode((string) ($donnees['choices'][0]['message']['content'] ?? ''), true);
        if (!\is_array($json)) {
            throw new \RuntimeException('L\'assistant n\'a pas compris la demande : reformulez-la (ce que vous voulez travailler, nombre de joueurs, durée).');
        }

        return $this->lire($json);
    }

    /** Mots de la demande qui désignent un thème (texte en minuscules, sans accents). */
    private const MOTS_THEMES = [
        'dribble' => '/conduite|conduire|dribbl|balle au pied|ballon au pied|crochet|feinte|elimin/',
        'passes' => '/\bpasses?\b|conservation|possession|garder le ballon|jeu court/',
        'finition' => '/finition|frappe|\btirs?\b|\btirer\b|marquer|buteur/',
        'duels' => '/duel|1 ?contre ?1|1c1|un contre un/',
        'defense' => '/defens|placement|marquage/',
        'transition' => '/transition|contre[- ]attaque|contre[- ]attaquer/',
        'pressing' => '/pressing|presser|recuper|gegen/',
        'cpa' => '/corner|coups? francs?|coups? de pied arrete|cpa\b|penalt|rentree de touche/',
        'physique' => '/physique|endurance|sprint|vitesse|puissance|cardio|intermittent|foncier/',
        'defendre_bloc' => '/\bbloc\b|bloc bas|bloc median/',
        'defendre_avancant' => '/defendre en avancant|defense haute|aller chercher/',
        'profondeur' => '/profondeur|dans le dos/',
        'ressortie' => '/ressortie|relance|sortie de balle|construction/',
        'ailes' => '/\bailes?\b|ailier|couloir|debord/',
        'changement_aile' => '/renvers|changement d.aile|changer d.aile|jeu long|passe longue/',
        'fixation' => '/fixation|fixer/',
        'deplacements' => '/deplacement|demarqu|appels?\b|contre[- ]appel/',
        'centres' => '/\bcentr(e|es|er|eur)\b/',
        'technique' => '/technique|controle|jongl|premiere touche|geste/',
        'devant_but' => '/devant le but|surface|realisme/',
        'vivacite' => '/vivacite|coordination|appuis|reactivite|agilite|explosiv|vif|rapidite/',
        'gardien' => '/gardien|\bgoals?\b|portier/',
    ];

    /**
     * Comprend la demande sans IA, par les mots (thèmes, « 14 joueurs », « 1 h 30 » ou « 90 minutes ») : instantané,
     * et utilisé quand l'IA ne répond pas. Même format que lire(), sans exercice sur mesure.
     *
     * @return array{themes: list<string>, duree: int|null, joueurs: int|null, objectif: string, exercice: null}
     */
    public function comprendre(string $demande): array
    {
        $t = self::normaliser($demande);
        $themes = array_keys(array_filter(self::MOTS_THEMES, fn (string $motif) => preg_match($motif, $t)));
        $duree = null;
        if (preg_match('/(?<!\d)([12])\s*h\s*(\d{2})?/', $t, $m)) {
            $duree = 60 * (int) $m[1] + (int) ($m[2] ?? 0);
        } elseif (preg_match('/(\d{2,3})\s*(min|mn)/', $t, $m) && (int) $m[1] >= 50) {
            $duree = (int) $m[1]; // en dessous, c'est la durée d'un exercice, pas de la séance
        }
        $joueurs = preg_match('/(\d{1,2})\s*(joueurs|enfants|gamins|jeunes|personnes)/', $t, $m) ? (int) $m[1] : 0;

        return $this->lire(['themes' => $themes, 'duree_seance' => $duree, 'joueurs' => $joueurs, 'objectif' => trim($demande)]);
    }

    /** Minuscules sans accents. */
    public static function normaliser(string $texte): string
    {
        return strtr(mb_strtolower($texte), ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe', '’' => "'"]);
    }

    /** Vérifie et nettoie la réponse de l'IA (rien n'est pris tel quel). */
    public function lire(array $json): array
    {
        $themes = array_values(array_intersect(array_keys(GenerateurSeance::THEMES), array_map('strval', (array) ($json['themes'] ?? []))));
        $duree = (int) ($json['duree_seance'] ?? 0);
        $duree = $duree > 0 ? array_reduce(GenerateurSeance::DUREES, fn ($p, $d) => null === $p || abs($d - $duree) < abs($p - $duree) ? $d : $p) : null;
        $joueurs = (int) ($json['joueurs'] ?? 0);
        $texte = fn ($v, $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) (\is_scalar($v) ? $v : ''))), 0, $max);

        $exercice = null;
        $ex = \is_array($json['exercice'] ?? null) ? $json['exercice'] : [];
        if ('' !== $texte($ex['titre'] ?? '', 120)) {
            $lignes = [];
            foreach (['organisation' => 'Organisation', 'deroulement' => 'Déroulement', 'variantes' => 'Variantes', 'points_cles' => 'Points clés'] as $cle => $libelle) {
                if ('' !== ($v = $texte($ex[$cle] ?? '', 900))) {
                    $lignes[] = "$libelle : $v";
                }
            }
            $minutes = (int) ($ex['duree'] ?? 0);
            $exercice = (new Exercice())->setTitre($texte($ex['titre'], 110))
                ->setDuree($minutes > 0 ? max(5, min(45, (int) (round($minutes / 5) * 5))) : null)
                ->setConsignes(implode("\n", $lignes))
                ->setSchema(['terrain' => 'libre', 'objets' => $this->schema($ex['schema'] ?? [])]);
        }

        return [
            'themes' => \array_slice($themes, 0, 3),
            'duree' => $duree,
            'joueurs' => $joueurs >= 2 && $joueurs <= 40 ? $joueurs : null,
            'objectif' => $texte($json['objectif'] ?? '', 300),
            'exercice' => $exercice,
        ];
    }

    /** Objets du schéma, limités aux types connus et ramenés sur le terrain (60 × 40 m). */
    private function schema(mixed $objets): array
    {
        $propres = [];
        $x = fn ($v) => round(max(1, min(self::TERRAIN['largeur'] - 1, (float) $v)), 1);
        $y = fn ($v) => round(max(1, min(self::TERRAIN['hauteur'] - 1, (float) $v)), 1);
        $couleur = fn ($c, $defaut) => \in_array($c, self::COULEURS, true) ? $c : $defaut;
        foreach (\is_array($objets) ? \array_slice($objets, 0, 40) : [] as $o) {
            $t = \is_array($o) ? ($o['t'] ?? '') : '';
            if (!\in_array($t, self::OBJETS, true)) {
                continue;
            }
            if ('fleche' === $t) {
                $propres[] = ['t' => 'fleche', 'x1' => $x($o['x1'] ?? 0), 'y1' => $y($o['y1'] ?? 0), 'x2' => $x($o['x2'] ?? 0), 'y2' => $y($o['y2'] ?? 0),
                    's' => \in_array($o['s'] ?? '', ['passe', 'course', 'conduite'], true) ? $o['s'] : 'passe', 'c' => 'noir'];
                continue;
            }
            $objet = ['t' => $t, 'x' => $x($o['x'] ?? 0), 'y' => $y($o['y'] ?? 0)];
            if ('joueur' === $t) {
                $objet['c'] = $couleur($o['c'] ?? '', 'rouge');
                $objet['n'] = mb_substr((string) ($o['n'] ?? ''), 0, 3);
            } elseif ('cone' === $t || 'plot' === $t) {
                $objet['c'] = $couleur($o['c'] ?? '', 'orange');
            }
            $propres[] = $objet;
        }

        return $propres;
    }

    private function consigne(): string
    {
        $themes = implode("\n", array_map(fn ($k, $v) => "- $k : $v", array_keys(GenerateurSeance::THEMES), GenerateurSeance::THEMES));

        return <<<TXT
            Tu es un éducateur de football diplômé qui aide un entraîneur de club amateur français. Réponds uniquement en JSON, en français simple.
            À partir de sa demande, renvoie exactement cet objet :
            {
              "themes": [1 à 3 clés parmi la liste ci-dessous, les plus proches de la demande],
              "duree_seance": durée totale de la séance en minutes si elle est indiquée (sinon 75),
              "joueurs": nombre de joueurs présents si indiqué (gardiens compris), sinon null,
              "objectif": l'objectif de la séance en une phrase,
              "exercice": {
                "titre": titre court de l'exercice principal (ex. "Fixer et donner côté gauche, 3 contre 2"),
                "duree": durée de cet exercice en minutes (celle demandée, sinon 20),
                "organisation": espace en mètres, matériel, répartition des joueurs,
                "deroulement": comment se joue l'exercice, étape par étape,
                "variantes": 2 ou 3 variantes pour simplifier ou compliquer,
                "points_cles": les consignes de coaching essentielles,
                "schema": liste d'objets placés sur un terrain de 60 m (x, de gauche à droite) sur 40 m (y, de haut en bas) :
                  {"t":"joueur","x":..,"y":..,"c":"rouge" (attaquants) ou "bleu" (défenseurs) ou "jaune" (appuis),"n":"1"},
                  {"t":"ballon","x":..,"y":..}, {"t":"cone","x":..,"y":..}, {"t":"minibut","x":..,"y":..}, {"t":"but","x":..,"y":..},
                  {"t":"fleche","x1":..,"y1":..,"x2":..,"y2":..,"s":"passe" ou "course" ou "conduite"} ; 25 objets au plus.
              }
            }
            L'exercice doit être adapté à l'âge de l'équipe, réaliste pour un club amateur et réellement lié à la demande.
            Thèmes possibles (clé : libellé) :
            $themes
            TXT;
    }

    private function compteur(int $clubId): int
    {
        return $this->cache->get($this->cleCompteur($clubId), function (ItemInterface $item) {
            $item->expiresAfter(86400);

            return 0;
        });
    }

    private function compter(int $clubId): void
    {
        $n = $this->compteur($clubId) + 1;
        $this->cache->delete($this->cleCompteur($clubId));
        $this->cache->get($this->cleCompteur($clubId), function (ItemInterface $item) use ($n) {
            $item->expiresAfter(86400);

            return $n;
        });
    }

    private function cleCompteur(int $clubId): string
    {
        return 'assistant_' . $clubId . '_' . date('Ymd');
    }
}
