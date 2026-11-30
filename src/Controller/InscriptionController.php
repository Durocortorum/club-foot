<?php

namespace App\Controller;

use App\Entity\Club;
use App\Entity\Utilisateur;
use App\Form\InscriptionType;
use App\Repository\UtilisateurRepository;
use App\Service\CreationClub;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page publique « Créer mon club » : un nouveau club démarre à zéro, son créateur en est l'administrateur.
 */
class InscriptionController extends AbstractController
{
    #[Route('/inscription', name: 'app_inscription', methods: ['GET', 'POST'])]
    public function inscription(Request $request, UtilisateurRepository $utilisateurs, CreationClub $creation, Security $security, \App\Service\Abonnements $abonnements, \Doctrine\ORM\EntityManagerInterface $em): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_accueil');
        }
        // Phase pilote : création d'un club seulement avec un code d'invitation valable (INSCRIPTION_SUR_CODE=1).
        $surCode = $abonnements->inscriptionSurCode();
        $form = $this->createForm(InscriptionType::class, null, ['code_obligatoire' => $surCode]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = $form->getData();
            $email = mb_strtolower(trim($donnees['email']));
            if ($donnees['site']) {
                // Robot : on fait comme si tout allait bien, sans rien créer.
                return $this->redirectToRoute('app_connexion');
            }
            if ($surCode && ($refus = $abonnements->refusCode((string) $donnees['codeEssai']))) {
                $form->get('codeEssai')->addError(new FormError($refus));
            } elseif ($utilisateurs->tousClubs(['email' => $email])) {
                $form->get('email')->addError(new FormError('Un compte existe déjà avec cette adresse e-mail. Connectez-vous, ou utilisez une autre adresse.'));
            } else {
                $version = $this->getParameter('legal')['version'];
                $club = (new Club())->setNom($donnees['club'])->setPaiementEnLigne((bool) $donnees['paiementEnLigne'])->accepterConditions($version);
                $administrateur = (new Utilisateur())->setEmail($email)->setPrenom(trim($donnees['prenom']))->setNom(trim($donnees['nom']))->accepterConditions($version);
                // Essai gratuit (30 jours), allongé par un code d'essai s'il est valable.
                $abonnements->demarrerEssai($club);
                $creation->creer($club, $administrateur, $donnees['motDePasse']);
                if ($saisie = trim((string) $donnees['codeEssai'])) {
                    $erreur = $abonnements->appliquerCode($club, $saisie);
                    $em->flush();
                    $this->addFlash($erreur ? 'erreur' : 'info', $erreur ? 'Code d\'essai non appliqué : ' . $erreur . ' Vous pourrez le saisir dans « Abonnement ».' : \sprintf('Code d\'essai appliqué : essai gratuit jusqu\'au %s.', $club->getEssaiJusquAu()->format('d/m/Y')));
                }
                $security->login($administrateur, 'form_login', 'main');
                if ($club->isPaiementEnLigne()) {
                    // Option paiement en ligne : dernière étape, la connexion du compte HelloAsso du club.
                    $this->addFlash('succes', 'Bienvenue ! Votre club « ' . $club->getNom() . ' » est créé. Dernière étape : connectez le compte HelloAsso du club pour le paiement en ligne (vous pouvez aussi le faire plus tard).');

                    return $this->redirectToRoute('app_paiement_en_ligne');
                }
                $this->addFlash('succes', 'Bienvenue ! Votre club « ' . $club->getNom() . ' » est créé. Suivez les premiers pas ci-dessous pour démarrer.');

                return $this->redirectToRoute('app_accueil');
            }
        }

        // Cartes d'explication à côté du formulaire : essai, code, démarrage, fin d'essai, formules (prix lus dans abonnements.yaml).
        $config = $abonnements->config();

        return $this->render('security/inscription.html.twig', [
            'form' => $form,
            'formules' => $config['formules'],
            'options' => $config['options'],
            'mois_saison' => $config['mois_saison'],
            'sur_code' => $surCode,
        ]);
    }
}
