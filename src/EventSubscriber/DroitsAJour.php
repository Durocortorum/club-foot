<?php

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/**
 * Droits changés pendant que la personne est connectée (tableau des droits, échéance d'un droit médical) :
 * elle reste connectée (Utilisateur::isEqualTo) et ses nouveaux droits s'appliquent dès la page suivante,
 * sans retaper son mot de passe.
 */
class DroitsAJour implements EventSubscriberInterface
{
    public function __construct(private readonly TokenStorageInterface $jetons)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Juste après le pare-feu (priorité 8), qui a relu le compte depuis la base.
        return [KernelEvents::REQUEST => ['mettreAJour', 7]];
    }

    public function mettreAJour(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $jeton = $this->jetons->getToken();
        $compte = $jeton?->getUser();
        if (!$compte instanceof Utilisateur) {
            return;
        }
        $roles = $compte->getRoles();
        $actuels = $jeton->getRoleNames();
        sort($roles);
        sort($actuels);
        if ($roles !== $actuels) {
            $this->jetons->setToken(new PostAuthenticationToken($compte, 'main', $compte->getRoles()));
        }
    }
}
