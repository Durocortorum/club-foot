<?php

namespace App\Controller;

use App\Entity\ClipMatch;
use App\Entity\Joueur;
use App\Entity\Rencontre;
use App\Security\ActiviteVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Vidéo d'un match (page du match, ceux qui tiennent les matchs de l'équipe) : lien de la vidéo complète (VEO,
 * YouTube…) et clips choisis par l'éducateur, pour un joueur ou pour toute l'équipe. Joueurs et familles les voient
 * dans leur espace (« Vidéo du match »). L'application ne garde que les liens, pas les vidéos.
 */
class VideoMatchController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Adresse web valable (http ou https), ou null. */
    public static function lien(string $saisie): ?string
    {
        $url = trim($saisie);

        return '' !== $url && \strlen($url) <= 500 && preg_match('#^https?://[^\s<>"]+$#i', $url) ? $url : null;
    }

    #[Route('/matchs/{id}/video', name: 'app_match_video', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ActiviteVoter::MODIFIER_MATCH, 'rencontre')]
    public function video(Request $request, Rencontre $rencontre): Response
    {
        $this->jeton($request, 'video-match' . $rencontre->getId());
        $saisie = trim($request->getPayload()->getString('video'));
        if ('' === $saisie) {
            $rencontre->setVideoUrl(null);
            $this->addFlash('succes', 'Lien de la vidéo du match retiré.');
        } elseif ($url = self::lien($saisie)) {
            $rencontre->setVideoUrl($url);
            $this->addFlash('succes', 'Vidéo du match enregistrée : les joueurs et leurs familles la voient dans leur espace.');
        } else {
            $this->addFlash('erreur', 'Lien non reconnu : copiez l\'adresse complète de la vidéo, qui commence par https://');
        }
        $this->em->flush();

        return $this->redirectToRoute('app_rencontre_voir', ['id' => $rencontre->getId(), '_fragment' => 'video']);
    }

    #[Route('/matchs/{id}/clips', name: 'app_match_clip_ajouter', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ActiviteVoter::MODIFIER_MATCH, 'rencontre')]
    public function ajouterClip(Request $request, Rencontre $rencontre): Response
    {
        $this->jeton($request, 'video-match' . $rencontre->getId());
        $p = $request->getPayload();
        $url = self::lien($p->getString('url'));
        $titre = mb_substr(trim($p->getString('titre')), 0, 120);
        $joueur = $p->getInt('joueur') ? $this->em->find(Joueur::class, $p->getInt('joueur')) : null;
        if ($joueur && $joueur->getCategorie() !== $rencontre->getCategorie() && !$rencontre->getParticipations()->exists(fn ($k, $pa) => $pa->getJoueur() === $joueur)) {
            $joueur = null; // joueur d'une autre équipe : refusé
        }
        $duree = trim($p->getString('duree'));
        if (!$url) {
            $this->addFlash('erreur', 'Clip non ajouté : copiez l\'adresse complète de l\'extrait, qui commence par https://');
        } else {
            $clip = (new ClipMatch($rencontre, '' !== $titre ? $titre : ($joueur ? 'Actions de ' . $joueur->getPrenom() : 'Temps forts du match'), $url))
                ->setJoueur($joueur)
                ->setDuree(preg_match('/^\d{1,2}:\d{2}$/', $duree) ? $duree : null);
            $this->em->persist($clip);
            $this->em->flush();
            $this->addFlash('succes', $joueur ? \sprintf('Clip ajouté pour %s : il le voit dans son espace.', $joueur->getPrenom()) : 'Clip ajouté pour toute l\'équipe.');
        }

        return $this->redirectToRoute('app_rencontre_voir', ['id' => $rencontre->getId(), '_fragment' => 'video']);
    }

    #[Route('/clips/{id}/supprimer', name: 'app_match_clip_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimerClip(Request $request, ClipMatch $clip): Response
    {
        $rencontre = $clip->getRencontre();
        $this->denyAccessUnlessGranted(ActiviteVoter::MODIFIER_MATCH, $rencontre);
        $this->jeton($request, 'video-match' . $rencontre->getId());
        $this->em->remove($clip);
        $this->em->flush();
        $this->addFlash('succes', 'Clip retiré.');

        return $this->redirectToRoute('app_rencontre_voir', ['id' => $rencontre->getId(), '_fragment' => 'video']);
    }

    private function jeton(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
