<?php

namespace App\Entity;

use App\Repository\ClubRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Apparence de l'application : nom, logo et couleurs du club (une seule ligne, modifiée par l'administration).
 */
#[ORM\Entity(repositoryClass: ClubRepository::class)]
class Club
{
    /** Nom de l'application, affiché avant la connexion (provisoire, à changer ici). */
    public const NOM = 'Club Foot';
    public const COULEUR = '#1d6fd8';
    public const COULEUR_TEXTE = '#ffffff';
    /** Thème sombre : touche de couleur (boutons, icônes, éléments actifs) et fond des pages, par défaut jaune et bleu nuit. */
    public const COULEUR_ACCENT = '#f5c518';
    public const COULEUR_FOND = '#0b1730';
    public const COULEUR_CARTE = '#1f2a41';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Nom affiché : en-tête, page de connexion, onglet du navigateur, légendes des statistiques. */
    #[ORM\Column(length: 80, options: ['default' => self::NOM])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $nom = self::NOM;

    /** Couleur principale : en-tête, boutons, liens. */
    #[ORM\Column(length: 7)]
    #[Assert\Regex('/^#[0-9a-f]{6}$/i', message: 'Couleur invalide.')]
    private string $couleur = self::COULEUR;

    /** Couleur du texte posé sur la couleur principale (en-tête, boutons). */
    #[ORM\Column(length: 7)]
    #[Assert\Regex('/^#[0-9a-f]{6}$/i', message: 'Couleur invalide.')]
    private string $couleurTexte = self::COULEUR_TEXTE;

    /** Touche de couleur du thème sombre (boutons, icônes, éléments actifs). */
    #[ORM\Column(length: 7, options: ['default' => self::COULEUR_ACCENT])]
    #[Assert\Regex('/^#[0-9a-f]{6}$/i', message: 'Couleur invalide.')]
    private string $couleurAccent = self::COULEUR_ACCENT;

    /** Fond des pages : une couleur foncée, pour que les textes clairs restent lisibles. */
    #[ORM\Column(length: 7, options: ['default' => self::COULEUR_FOND])]
    #[Assert\Regex('/^#[0-9a-f]{6}$/i', message: 'Couleur invalide.')]
    private string $couleurFond = self::COULEUR_FOND;

    /** Cartes (blocs, tableaux, formulaires) du thème sombre. */
    #[ORM\Column(length: 7, options: ['default' => self::COULEUR_CARTE])]
    #[Assert\Regex('/^#[0-9a-f]{6}$/i', message: 'Couleur invalide.')]
    private string $couleurCarte = self::COULEUR_CARTE;

    /** Noms des joueurs sur les stories du Match Live : complet (« Yanis Moreau »), court (« Yanis M. ») ou aucun (numéro). */
    #[ORM\Column(length: 10, options: ['default' => 'court'])]
    #[Assert\Choice(['complet', 'court', 'aucun'])]
    private string $storyNoms = 'court';

    /** Fichier du logo dans var/club, ou null pour le logo d'origine. */
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $logo = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $modifieLe;

    /** Coordonnées du club, affichées en bas des e-mails envoyés aux familles et à l'encadrement. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $adresse = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $telephone = null;

    /** Adresse de contact : aussi adresse de réponse des e-mails (les envois partent d'une adresse technique). */
    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Adresse e-mail invalide.')]
    #[Assert\Length(max: 180)]
    private ?string $emailContact = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(message: 'Adresse de site invalide (commencez par https://).')]
    #[Assert\Length(max: 255)]
    private ?string $siteWeb = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $paiementEnLigne = false;

    /** Conditions générales de vente (et accord de traitement des données) acceptées à l'inscription : date et version. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $conditionsAccepteesLe = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $conditionsVersion = null;

    // ——— Abonnement (voir App\Service\Abonnements et config/packages/abonnements.yaml) ———

    /** Fin de l'essai gratuit (inclus) : 30 jours après l'inscription, prolongée par un code d'essai. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $essaiJusquAu = null;

    /** Code d'essai utilisé par le club (le dernier). */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $codeEssai = null;

    /** Formule choisie et validée par le club (clé de abonnements.formules), ou null. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $formule = null;

    /** @var list<string>|null options choisies (clés de abonnements.options) */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $optionsAbonnement = null;

    /** « mois » ou « saison ». */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $periodicite = null;

    /** Prix par mois calculé à la validation (en euros). */
    #[ORM\Column(nullable: true)]
    private ?int $prixMensuel = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $abonnementValideLe = null;

    /** Dernier rappel de fin d'essai envoyé (« j7 », « j1 », « fin ») ; remis à zéro quand l'essai change de date. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $rappelEssai = null;

    public function getEssaiJusquAu(): ?\DateTimeImmutable
    {
        return $this->essaiJusquAu;
    }

    public function setEssaiJusquAu(?\DateTimeImmutable $date): static
    {
        if ($date != $this->essaiJusquAu) {
            $this->rappelEssai = null; // nouvelle fin d'essai : les rappels repartent
        }
        $this->essaiJusquAu = $date;

        return $this;
    }

    public function getRappelEssai(): ?string
    {
        return $this->rappelEssai;
    }

    public function setRappelEssai(?string $rappel): static
    {
        $this->rappelEssai = $rappel;

        return $this;
    }

    /** En essai gratuit aujourd'hui (et pas encore abonné). */
    public function isEnEssai(): bool
    {
        return null === $this->formule && null !== $this->essaiJusquAu && $this->essaiJusquAu >= new \DateTimeImmutable('today');
    }

    public function isEssaiTermine(): bool
    {
        return null === $this->formule && null !== $this->essaiJusquAu && $this->essaiJusquAu < new \DateTimeImmutable('today');
    }

    public function getCodeEssai(): ?string
    {
        return $this->codeEssai;
    }

    public function setCodeEssai(?string $code): static
    {
        $this->codeEssai = $code;

        return $this;
    }

    public function getFormule(): ?string
    {
        return $this->formule;
    }

    /** @return list<string> */
    public function getOptionsAbonnement(): array
    {
        return $this->optionsAbonnement ?? [];
    }

    public function getPeriodicite(): ?string
    {
        return $this->periodicite;
    }

    public function getPrixMensuel(): ?int
    {
        return $this->prixMensuel;
    }

    public function getAbonnementValideLe(): ?\DateTimeImmutable
    {
        return $this->abonnementValideLe;
    }

    /** @param list<string> $options */
    public function abonner(string $formule, array $options, string $periodicite, int $prixMensuel): static
    {
        $this->formule = $formule;
        $this->optionsAbonnement = array_values($options);
        $this->periodicite = $periodicite;
        $this->prixMensuel = $prixMensuel;
        $this->abonnementValideLe = new \DateTimeImmutable();

        return $this;
    }

    /** Plus de formule (retiré par l'éditeur) : le club revient à son essai, ou à « essai terminé ». */
    public function resilier(): static
    {
        $this->formule = null;
        $this->optionsAbonnement = null;
        $this->periodicite = null;
        $this->prixMensuel = null;
        $this->abonnementValideLe = null;

        return $this;
    }

    public function getConditionsAccepteesLe(): ?\DateTimeImmutable
    {
        return $this->conditionsAccepteesLe;
    }

    public function getConditionsVersion(): ?string
    {
        return $this->conditionsVersion;
    }

    public function accepterConditions(string $version): static
    {
        $this->conditionsAccepteesLe = new \DateTimeImmutable();
        $this->conditionsVersion = $version;

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = $adresse ? trim($adresse) : null;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone ? trim($telephone) : null;

        return $this;
    }

    public function getEmailContact(): ?string
    {
        return $this->emailContact;
    }

    public function setEmailContact(?string $email): static
    {
        $this->emailContact = $email ? mb_strtolower(trim($email)) : null;

        return $this;
    }

    public function getSiteWeb(): ?string
    {
        return $this->siteWeb;
    }

    /** Option « paiement en ligne » du forfait : cotisations, stages et boutique payés depuis l'espace famille (HelloAsso). */
    public function isPaiementEnLigne(): bool
    {
        return $this->paiementEnLigne;
    }

    public function setPaiementEnLigne(bool $actif): static
    {
        $this->paiementEnLigne = $actif;

        return $this;
    }

    public function setSiteWeb(?string $site): static
    {
        $this->siteWeb = $site ? trim($site) : null;

        return $this;
    }

    public function __construct()
    {
        $this->modifieLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = trim((string) $nom);

        return $this;
    }

    public function getCouleur(): string
    {
        return $this->couleur;
    }

    public function setCouleur(?string $couleur): static
    {
        $this->couleur = strtolower((string) $couleur);

        return $this;
    }

    public function getCouleurTexte(): string
    {
        return $this->couleurTexte;
    }

    public function setCouleurTexte(?string $couleurTexte): static
    {
        $this->couleurTexte = strtolower((string) $couleurTexte);

        return $this;
    }

    public function getLogo(): ?string
    {
        return $this->logo;
    }

    public function setLogo(?string $logo): static
    {
        $this->logo = $logo;

        return $this;
    }

    public function getModifieLe(): \DateTimeImmutable
    {
        return $this->modifieLe;
    }

    public function marquerModifie(): static
    {
        $this->modifieLe = new \DateTimeImmutable();

        return $this;
    }

    /** Version de l'apparence, pour que les navigateurs rechargent le logo après un changement. */
    public function getVersion(): string
    {
        return $this->modifieLe->format('YmdHis');
    }

    /** Couleur principale assombrie (survol des boutons, textes sur fond clair). */
    public function getCouleurAccent(): string
    {
        return $this->couleurAccent;
    }

    public function setCouleurAccent(?string $couleur): static
    {
        $this->couleurAccent = $couleur ?: self::COULEUR_ACCENT;

        return $this;
    }

    public function getCouleurFond(): string
    {
        return $this->couleurFond;
    }

    public function setCouleurFond(?string $couleur): static
    {
        $this->couleurFond = $couleur ?: self::COULEUR_FOND;

        return $this;
    }

    public function getStoryNoms(): string
    {
        return $this->storyNoms;
    }

    public function setStoryNoms(?string $noms): static
    {
        $this->storyNoms = $noms ?: 'court';

        return $this;
    }

    public function getCouleurCarte(): string
    {
        return $this->couleurCarte;
    }

    public function setCouleurCarte(?string $couleur): static
    {
        $this->couleurCarte = $couleur ?: self::COULEUR_CARTE;

        return $this;
    }

    /** Texte posé sur la touche de couleur : foncé si elle est claire (jaune…), blanc sinon. */
    public function getSurAccent(): string
    {
        return self::luminance($this->couleurAccent) > .45 ? '#1a1a1a' : '#ffffff';
    }

    /** Clarté d'une couleur (0 : noir, 1 : blanc). */
    public static function luminance(string $couleur): float
    {
        [$r, $v, $b] = sscanf($couleur, '#%02x%02x%02x');

        return (.2126 * $r + .7152 * $v + .0722 * $b) / 255;
    }

    /** Rapport de contraste WCAG entre deux couleurs (1 à 21), comme dans apparence_controller.js. */
    public static function contraste(string $a, string $b): float
    {
        $lum = function (string $hex): float {
            $c = array_map(function (int $x): float {
                $s = $x / 255;

                return $s <= .03928 ? $s / 12.92 : (($s + .055) / 1.055) ** 2.4;
            }, sscanf($hex, '#%02x%02x%02x'));

            return .2126 * $c[0] + .7152 * $c[1] + .0722 * $c[2];
        };
        [$l1, $l2] = [max($lum($a), $lum($b)), min($lum($a), $lum($b))];

        return ($l1 + .05) / ($l2 + .05);
    }

    #[Assert\Callback]
    public function verifierFond(\Symfony\Component\Validator\Context\ExecutionContextInterface $contexte): void
    {
        // Lisibilité réelle : les textes gris clair (#a8b3c7, les plus pâles du thème) doivent garder un contraste d'au moins 3.
        foreach (['couleurFond' => 'du fond', 'couleurCarte' => 'des cartes'] as $champ => $nom) {
            $couleur = $this->$champ;
            if (preg_match('/^#[0-9a-f]{6}$/i', $couleur) && self::contraste($couleur, '#a8b3c7') < 3) {
                $contexte->buildViolation("Couleur $nom trop claire : les textes clairs ne se liraient plus. Prenez la même teinte un peu plus foncée.")->atPath($champ)->addViolation();
            }
        }
    }

    public function getCouleurFoncee(): string
    {
        [$r, $v, $b] = sscanf($this->couleur, '#%02x%02x%02x');

        return \sprintf('#%02x%02x%02x', $r * .78, $v * .78, $b * .78);
    }

    /**
     * Pastilles « à traiter » du menu : jaune et chiffre noir, qui ressortent sur la plupart des couleurs ;
     * noire et chiffre blanc si le menu du club est lui-même clair (jaune, blanc, orange vif…).
     *
     * @return array{fond: string, texte: string}
     */
    public function getCouleursNotification(): array
    {
        [$r, $v, $b] = array_map(function (int $c): float {
            $c /= 255;

            return $c <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4;
        }, sscanf($this->couleur, '#%02x%02x%02x'));
        $luminance = .2126 * $r + .7152 * $v + .0722 * $b;

        return $luminance > .4 ? ['fond' => '#1d1d1f', 'texte' => '#ffffff'] : ['fond' => '#ffd60a', 'texte' => '#1d1d1f'];
    }
}
