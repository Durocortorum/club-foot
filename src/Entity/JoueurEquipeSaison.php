<?php

namespace App\Entity;

use App\Repository\JoueurEquipeSaisonRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Joueur rattaché à une autre équipe que la sienne pour toute une saison (surclassé, ou en renfort dans une équipe
 * plus jeune) : il reste dans son équipe et fait aussi partie du groupe de celle-ci (convocations, présences aux
 * entraînements, messages, effectif). L'éducateur le retire quand il veut ; à la saison suivante, plus rien.
 */
#[ORM\Entity(repositoryClass: JoueurEquipeSaisonRepository::class)]
#[ORM\UniqueConstraint(columns: ['joueur_id', 'categorie_id', 'saison'])]
class JoueurEquipeSaison implements AppartientAuClub
{
    use ClubTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'equipesSaison')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Joueur $joueur;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Categorie $categorie;

    /** Saison « 2026/2027 » (voir Rencontre::saisonDe). */
    #[ORM\Column(length: 9)]
    private string $saison;

    public function __construct(Joueur $joueur, Categorie $categorie, string $saison)
    {
        $this->joueur = $joueur;
        $this->categorie = $categorie;
        $this->saison = $saison;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getJoueur(): Joueur
    {
        return $this->joueur;
    }

    public function getCategorie(): Categorie
    {
        return $this->categorie;
    }

    public function getSaison(): string
    {
        return $this->saison;
    }

    /** Surclassé (équipe de niveau au-dessus de la sienne) ou en renfort (au-dessous). */
    public function estSurclassement(): bool
    {
        return $this->categorie->getOrdre() > ($this->joueur->getCategorie()?->getOrdre() ?? 0);
    }
}
