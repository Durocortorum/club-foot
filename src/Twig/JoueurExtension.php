<?php

namespace App\Twig;

use App\Entity\Categorie;
use App\Security\JoueurVoter;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Droits sur les joueurs et les secteurs utiles aux gabarits (boutons de modification, onglets). */
class JoueurExtension extends AbstractExtension
{
    public function __construct(private readonly JoueurVoter $voter)
    {
    }

    public function getFunctions(): array
    {
        return [
            // Peut gérer des joueurs dans au moins un secteur : création, accès des familles.
            new TwigFunction('gere_des_joueurs', fn () => [] !== $this->voter->secteursModifiables()),
            // Droit « modifier » sur le secteur de cette équipe (sinon : consultation seule, boutons cachés).
            new TwigFunction('modifie_equipe', fn (?Categorie $c) => null !== $c && \in_array($c->getSecteur(), $this->voter->secteursModifiables(), true)),
        ];
    }
}
