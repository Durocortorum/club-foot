<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Demande d'un club pour récupérer l'historique d'un nouveau joueur qui jouait dans un autre club de l'application.
 * Rien n'est copié sans accord : celui de la famille (lien envoyé par e-mail), ou, si la famille n'a pas d'adresse,
 * celui de l'ancien club, qui confirme avoir l'accord de la famille. Sans réponse, la demande tombe après 30 jours.
 * Le joueur de l'ancien club n'est désigné que par ses identifiants : le nouveau club n'y a jamais accès.
 */
#[ORM\Entity]
class DemandeRecuperation implements AppartientAuClub
{
    use ClubTrait;

    public const ATTENTE_FAMILLE = 'famille';
    public const ATTENTE_CLUB = 'club';
    public const ACCEPTEE = 'acceptee';
    public const REFUSEE = 'refusee';
    public const DUREE_JOURS = 30;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Fiche du joueur dans le club qui demande. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Joueur $joueur = null;

    /** Joueur et club d'origine (autre club : simples identifiants, jamais chargés pour le club qui demande). */
    #[ORM\Column]
    private int $joueurSourceId = 0;

    #[ORM\Column]
    private int $clubSourceId = 0;

    #[ORM\Column(length: 20)]
    private string $statut = self::ATTENTE_FAMILLE;

    /** Empreinte du lien envoyé à la famille (le lien lui-même n'est pas gardé). */
    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $jeton = null;

    /** @var list<string> adresses de la famille qui ont reçu le lien */
    #[ORM\Column(type: Types::JSON)]
    private array $emails = [];

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Utilisateur $demandePar = null;

    #[ORM\Column]
    private \DateTimeImmutable $demandeLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reponduLe = null;

    /** Qui a répondu : « Famille (adresse) » ou « Club : Nom du club (compte) ». */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $reponduPar = null;

    /** La famille a aussi accepté la copie des coordonnées (adresse, téléphones, e-mails). */
    #[ORM\Column]
    private bool $coordonnees = false;

    public function __construct(Joueur $joueur, int $joueurSourceId, int $clubSourceId)
    {
        $this->joueur = $joueur;
        $this->club = $joueur->getClub();
        $this->joueurSourceId = $joueurSourceId;
        $this->clubSourceId = $clubSourceId;
        $this->demandeLe = new \DateTimeImmutable();
    }

    public static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    /** Nouveau lien pour la famille : renvoie le jeton en clair (à mettre dans le lien), seule son empreinte est gardée. */
    public function nouveauJeton(): string
    {
        $jeton = bin2hex(random_bytes(24));
        $this->jeton = self::empreinte($jeton);

        return $jeton;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getJoueur(): ?Joueur
    {
        return $this->joueur;
    }

    public function getJoueurSourceId(): int
    {
        return $this->joueurSourceId;
    }

    public function getClubSourceId(): int
    {
        return $this->clubSourceId;
    }

    public function getStatut(): string
    {
        return $this->isExpiree() ? 'expiree' : $this->statut;
    }

    public function isEnAttente(): bool
    {
        return \in_array($this->statut, [self::ATTENTE_FAMILLE, self::ATTENTE_CLUB], true) && !$this->isExpiree();
    }

    public function isExpiree(): bool
    {
        return \in_array($this->statut, [self::ATTENTE_FAMILLE, self::ATTENTE_CLUB], true)
            && $this->demandeLe < new \DateTimeImmutable('-' . self::DUREE_JOURS . ' days');
    }

    public function attendreFamille(array $emails): static
    {
        $this->statut = self::ATTENTE_FAMILLE;
        $this->emails = array_values($emails);

        return $this;
    }

    public function attendreClub(): static
    {
        $this->statut = self::ATTENTE_CLUB;
        $this->jeton = null;

        return $this;
    }

    public function repondre(bool $accord, string $par, bool $coordonnees = false): static
    {
        $this->statut = $accord ? self::ACCEPTEE : self::REFUSEE;
        $this->reponduLe = new \DateTimeImmutable();
        $this->reponduPar = mb_substr($par, 0, 180);
        $this->coordonnees = $accord && $coordonnees;
        $this->jeton = null;

        return $this;
    }

    /** @return list<string> */
    public function getEmails(): array
    {
        return $this->emails;
    }

    public function getDemandePar(): ?Utilisateur
    {
        return $this->demandePar;
    }

    public function setDemandePar(?Utilisateur $u): static
    {
        $this->demandePar = $u;

        return $this;
    }

    public function getDemandeLe(): \DateTimeImmutable
    {
        return $this->demandeLe;
    }

    public function getReponduLe(): ?\DateTimeImmutable
    {
        return $this->reponduLe;
    }

    public function getReponduPar(): ?string
    {
        return $this->reponduPar;
    }

    public function isCoordonnees(): bool
    {
        return $this->coordonnees;
    }
}
