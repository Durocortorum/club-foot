<?php

namespace App\Twig;

use App\Entity\Utilisateur;
use App\Service\RecuperationJoueur;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Alertes de la barre du bas : historiques de joueurs demandés par un autre club (administrateur de l'ancien club). */
class AlertesExtension extends AbstractExtension
{
    private ?int $recuperations = null;

    public function __construct(
        private readonly RecuperationJoueur $recuperation,
        private readonly Security $security,
        private readonly \App\Service\Abonnements $abonnements,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('recuperations_a_valider', $this->recuperationsAValider(...)),
            // Compte de l'éditeur de l'application (page Éditeur : codes d'essai, clubs).
            new TwigFunction('est_editeur', fn () => $this->abonnements->estEditeur($this->security->getUser() instanceof Utilisateur ? $this->security->getUser() : null)),
        ];
    }

    public function recuperationsAValider(): int
    {
        if (null === $this->recuperations) {
            $u = $this->security->getUser();
            $this->recuperations = $u instanceof Utilisateur && $this->security->isGranted('ROLE_ADMIN') && $u->getClub()
                ? \count($this->recuperation->aValiderPar($u->getClub())) : 0;
        }

        return $this->recuperations;
    }
}
