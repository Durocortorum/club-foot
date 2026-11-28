<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Saison jouée dans un autre club de l'application, récupérée avec l'accord de la famille (DemandeRecuperation) :
 * résumé des matchs (pas de notes ni d'appréciations des éducateurs).
 */
#[ORM\Entity]
class HistoriqueExterne implements AppartientAuClub
{
    use ClubTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Joueur $joueur = null;

    #[ORM\Column(length: 120)]
    private string $clubOrigine;

    #[ORM\Column(length: 9)]
    private string $saison;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $categorie = null;

    #[ORM\Column]
    private int $matchs = 0;

    #[ORM\Column]
    private int $titularisations = 0;

    #[ORM\Column]
    private int $minutes = 0;

    #[ORM\Column]
    private int $buts = 0;

    #[ORM\Column]
    private int $passes = 0;

    #[ORM\Column]
    private int $jaunes = 0;

    #[ORM\Column]
    private int $rouges = 0;

    #[ORM\Column]
    private \DateTimeImmutable $recupereLe;

    /** @param array{matchs: int, titularisations: int, minutes: int, buts: int, passes: int, jaunes: int, rouges: int} $bilan */
    public function __construct(Joueur $joueur, string $clubOrigine, string $saison, ?string $categorie, array $bilan)
    {
        $this->joueur = $joueur;
        $this->club = $joueur->getClub();
        $this->clubOrigine = mb_substr($clubOrigine, 0, 120);
        $this->saison = $saison;
        $this->categorie = $categorie ? mb_substr($categorie, 0, 40) : null;
        foreach (['matchs', 'titularisations', 'minutes', 'buts', 'passes', 'jaunes', 'rouges'] as $cle) {
            $this->$cle = (int) ($bilan[$cle] ?? 0);
        }
        $this->recupereLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getJoueur(): ?Joueur
    {
        return $this->joueur;
    }

    public function getClubOrigine(): string
    {
        return $this->clubOrigine;
    }

    public function getSaison(): string
    {
        return $this->saison;
    }

    public function getCategorie(): ?string
    {
        return $this->categorie;
    }

    public function getMatchs(): int
    {
        return $this->matchs;
    }

    public function getTitularisations(): int
    {
        return $this->titularisations;
    }

    public function getMinutes(): int
    {
        return $this->minutes;
    }

    public function getButs(): int
    {
        return $this->buts;
    }

    public function getPasses(): int
    {
        return $this->passes;
    }

    public function getJaunes(): int
    {
        return $this->jaunes;
    }

    public function getRouges(): int
    {
        return $this->rouges;
    }

    public function getRecupereLe(): \DateTimeImmutable
    {
        return $this->recupereLe;
    }
}
