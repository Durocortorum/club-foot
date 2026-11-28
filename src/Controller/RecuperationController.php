<?php

namespace App\Controller;

use App\Entity\DemandeRecuperation;
use App\Entity\Utilisateur;
use App\Service\ClubCourant;
use App\Service\RecuperationJoueur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Récupération de l'historique d'un joueur venant d'un autre club : réponse de la famille (lien reçu par e-mail,
 * sans compte), ou de l'ancien club quand la famille n'a pas d'adresse (administrateur, accord de la famille confirmé).
 */
class RecuperationController extends AbstractController
{
    public function __construct(private readonly RecuperationJoueur $recuperation)
    {
    }

    #[Route('/recuperation/{jeton}', name: 'app_recuperation', requirements: ['jeton' => '[0-9a-f]{48}'], methods: ['GET', 'POST'])]
    public function famille(string $jeton, Request $request, ClubCourant $clubCourant): Response
    {
        $demande = $this->recuperation->parJeton($jeton);
        if (!$demande || !$demande->isEnAttente()) {
            return $this->render('recuperation/lien_invalide.html.twig', [], new Response('', Response::HTTP_GONE));
        }
        // Logo et couleurs du club qui demande, bien que personne ne soit connecté.
        $clubCourant->activer($demande->getClub());
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('recuperation-famille', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $accord = 'accepter' === $request->getPayload()->getString('reponse');
            $this->recuperation->repondre($demande, $accord, 'Famille (' . implode(', ', $demande->getEmails()) . ')', $request->getPayload()->getBoolean('coordonnees'));

            return $this->render('recuperation/merci.html.twig', ['demande' => $demande, 'accord' => $accord]);
        }

        return $this->render('recuperation/famille.html.twig', ['demande' => $demande]);
    }

    /** Ancien club : demandes à valider (familles sans adresse e-mail). */
    #[Route('/recuperations', name: 'app_recuperations', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function liste(): Response
    {
        return $this->render('recuperation/liste.html.twig', ['demandes' => $this->recuperation->aValiderPar($this->monClub())]);
    }

    #[Route('/recuperations/{id}', name: 'app_recuperation_valider', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function valider(int $id, Request $request): Response
    {
        $p = $request->getPayload();
        if (!$this->isCsrfTokenValid('recuperation-club' . $id, $p->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $ligne = current(array_filter($this->recuperation->aValiderPar($this->monClub()), fn (array $l) => $l['demande']->getId() === $id)) ?: null;
        if (!$ligne) {
            throw $this->createNotFoundException();
        }
        $accord = 'accepter' === $p->getString('reponse');
        if ($accord && !$p->getBoolean('accord_famille')) {
            $this->addFlash('erreur', 'Cochez « J\'ai l\'accord de la famille » pour transmettre l\'historique.');

            return $this->redirectToRoute('app_recuperations');
        }
        /** @var Utilisateur $moi */
        $moi = $this->getUser();
        $this->recuperation->repondre($ligne['demande'], $accord, \sprintf('Club : %s (%s %s, accord de la famille confirmé)', $this->monClub()->getNom(), $moi->getPrenom(), $moi->getNom()));
        $this->addFlash('succes', $accord
            ? \sprintf('Historique de %s transmis à %s. Le joueur passe dans vos anciens joueurs.', $ligne['joueur']->getPrenom(), $ligne['club_demandeur'])
            : 'Demande refusée : rien n\'est transmis.');

        return $this->redirectToRoute('app_recuperations');
    }

    private function monClub(): \App\Entity\Club
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        return $moi->getClub();
    }
}
