<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Code d'essai créé par l'éditeur (page Éditeur) : donne des jours d'essai gratuit, avec toutes les fonctions,
 * à un club qui le tape à l'inscription ou sur sa page Abonnement. Commun à toute l'application (pas lié à un club).
 */
#[ORM\Entity]
class CodeEssai
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40, unique: true)]
    private string $code;

    #[ORM\Column]
    private int $jours;

    /** Nombre de clubs qui peuvent l'utiliser (null : sans limite). */
    #[ORM\Column(nullable: true)]
    private ?int $utilisationsMax = null;

    #[ORM\Column]
    private int $utilisations = 0;

    /** Dernier jour où le code peut être utilisé (null : sans limite). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $valableJusquAu = null;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $note = null;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    public function __construct(string $code, int $jours)
    {
        $this->code = self::normaliser($code);
        $this->jours = $jours;
        $this->creeLe = new \DateTimeImmutable();
    }

    /** Code tapé : majuscules, sans espaces. */
    public static function normaliser(string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', $code));
    }

    /** Raison pour laquelle le code ne peut pas servir, ou null s'il est utilisable. */
    public function refus(): ?string
    {
        if ($this->valableJusquAu && $this->valableJusquAu < new \DateTimeImmutable('today')) {
            return 'Ce code a expiré.';
        }
        if (null !== $this->utilisationsMax && $this->utilisations >= $this->utilisationsMax) {
            return 'Ce code a déjà été utilisé le nombre de fois prévu.';
        }

        return null;
    }

    public function utiliser(): static
    {
        ++$this->utilisations;

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getJours(): int
    {
        return $this->jours;
    }

    /** Ne change que les prochaines utilisations : les clubs qui l'ont déjà pris gardent leurs jours. */
    public function setJours(int $jours): static
    {
        $this->jours = $jours;

        return $this;
    }

    public function getUtilisationsMax(): ?int
    {
        return $this->utilisationsMax;
    }

    public function setUtilisationsMax(?int $max): static
    {
        $this->utilisationsMax = $max;

        return $this;
    }

    public function getUtilisations(): int
    {
        return $this->utilisations;
    }

    public function getValableJusquAu(): ?\DateTimeImmutable
    {
        return $this->valableJusquAu;
    }

    public function setValableJusquAu(?\DateTimeImmutable $date): static
    {
        $this->valableJusquAu = $date;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note ? mb_substr($note, 0, 200) : null;

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }
}
