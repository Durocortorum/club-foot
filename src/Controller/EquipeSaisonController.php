<?php

namespace App\Controller;

use App\Entity\Categorie;
use App\Entity\Joueur;
use App\Security\JoueurVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Joueur d'une autre équipe rattaché à celle-ci pour toute la saison (surclassé, ou en renfort dans une équipe plus
 * jeune) : il reste dans son équipe et fait aussi partie de ce groupe (convocations, présences, messages, effectif).
 * L'éducateur l'ajoute et le retire quand il veut, depuis la liste des joueurs de son équipe.
 */
#[Route('/joueurs/equipe/{categorie}', requirements: ['categorie' => '\d+'])]
class EquipeSaisonController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly JoueurVoter $voter,
    ) {
    }

    #[Route('/rattacher', name: 'app_equipe_saison_ajouter', methods: ['POST'])]
    public function ajouter(Request $request, Categorie $categorie): Response
    {
        $this->verifier($request, $categorie);
        $joueur = $this->em->getRepository(Joueur::class)->find($request->getPayload()->getInt('joueur'));
        if (!$joueur || $joueur->isAncien()) {
            $this->addFlash('erreur', 'Choisissez un joueur dans la liste.');
        } elseif ($joueur->ajouterEquipeSaison($categorie)) {
            $this->em->flush();
            $this->addFlash('succes', \sprintf('%s %s (%s) fait maintenant partie du groupe %s pour toute la saison : convocations, entraînements, messages. Il reste aussi dans son équipe.',
                $joueur->getPrenom(), $joueur->getNom(), $joueur->getCategorie(), $categorie));
        } else {
            $this->addFlash('info', \sprintf('%s %s fait déjà partie du groupe %s.', $joueur->getPrenom(), $joueur->getNom(), $categorie));
        }

        return $this->retour($categorie);
    }

    #[Route('/retirer/{joueur}', name: 'app_equipe_saison_retirer', requirements: ['joueur' => '\d+'], methods: ['POST'])]
    public function retirer(Request $request, Categorie $categorie, Joueur $joueur): Response
    {
        $this->verifier($request, $categorie);
        if ($joueur->retirerEquipeSaison($categorie)) {
            $this->em->flush();
            $this->addFlash('succes', \sprintf('%s %s ne fait plus partie du groupe %s ; il reste dans son équipe (%s).',
                $joueur->getPrenom(), $joueur->getNom(), $categorie, $joueur->getCategorie()));
        }

        return $this->retour($categorie);
    }

    /** Jeton du formulaire, et équipe d'un secteur que l'on modifie. */
    private function verifier(Request $request, Categorie $categorie): void
    {
        if (!$this->isCsrfTokenValid('equipe-saison' . $categorie->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->voter->modifieEquipe($categorie->getId(), [$categorie])) {
            throw $this->createAccessDeniedException();
        }
    }

    private function retour(Categorie $categorie): Response
    {
        return $this->redirectToRoute('app_joueur_index', ['categorie' => $categorie->getId(), '_fragment' => 'equipe-saison']);
    }
}
