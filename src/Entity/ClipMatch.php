<?php

namespace App\Entity;

use App\Repository\ClipMatchRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Clip vidéo d'un match choisi par l'éducateur (« Clip coach ») : un lien vers un extrait (VEO, YouTube…), pour un
 * joueur (« Mes actions du match ») ou pour toute l'équipe. L'application ne garde que le lien, pas la vidéo.
 */
#[ORM\Entity(repositoryClass: ClipMatchRepository::class)]
class ClipMatch implements AppartientAuClub
{
    use ClubTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Rencontre $rencontre;

    /** Joueur concerné ; vide : clip pour toute l'équipe. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Joueur $joueur = null;

    #[ORM\Column(length: 120)]
    private string $titre;

    #[ORM\Column(length: 500)]
    private string $url;

    /** Durée affichée (« 03:24 »), facultative. */
    #[ORM\Column(length: 8, nullable: true)]
    private ?string $duree = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(Rencontre $rencontre, string $titre, string $url)
    {
        $this->rencontre = $rencontre;
        $this->titre = $titre;
        $this->url = $url;
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRencontre(): Rencontre
    {
        return $this->rencontre;
    }

    public function getJoueur(): ?Joueur
    {
        return $this->joueur;
    }

    public function setJoueur(?Joueur $joueur): static
    {
        $this->joueur = $joueur;

        return $this;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getDuree(): ?string
    {
        return $this->duree;
    }

    public function setDuree(?string $duree): static
    {
        $this->duree = $duree;

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
