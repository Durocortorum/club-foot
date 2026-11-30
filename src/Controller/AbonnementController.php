<?php

namespace App\Controller;

use App\Entity\Club;
use App\Entity\CodeEssai;
use App\Entity\Utilisateur;
use App\Service\Abonnements;
use App\Service\AccesFamille;
use App\Service\CourrielClub;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Abonnement du club (administrateur) : essai gratuit, code d'essai, choix de la formule et des options avec le prix,
 * validation (e-mail à l'éditeur et au club). Page Éditeur : codes d'essai et clubs (comptes listés dans EDITEUR_EMAILS).
 */
class AbonnementController extends AbstractController
{
    public function __construct(private readonly Abonnements $abonnements, private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/abonnement', name: 'app_abonnement', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function abonnement(Request $request, MailerInterface $mailer, CourrielClub $courriel, AccesFamille $acces, LoggerInterface $logger): Response
    {
        $club = $this->club();
        $formules = $this->abonnements->formules($club);
        $config = $this->abonnements->config();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('abonnement', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $p = $request->getPayload();
            $formule = $p->getString('formule');
            $options = array_values(array_intersect(array_keys($config['options']), $p->all('options')));
            $periodicite = 'saison' === $p->getString('periodicite') ? 'saison' : 'mois';
            $prix = isset($formules[$formule]) ? $this->abonnements->prix($club, $formule, $options) : null;
            if (null === $prix) {
                $this->addFlash('erreur', 'Choisissez une formule possible pour votre club.');
            } elseif (!$p->getBoolean('accord')) {
                $this->addFlash('erreur', 'Cochez l\'acceptation des conditions générales de vente pour valider.');
            } else {
                // Options déjà comprises dans la formule : pas retenues.
                $options = array_values(array_filter($options, fn ($o) => !\in_array($formule, $config['options'][$o]['inclus_dans'] ?? [], true)));
                $club->abonner($formule, $options, $periodicite, $prix);
                $this->em->flush();
                $this->prevenir($club, $mailer, $courriel, $acces, $logger);
                $this->addFlash('succes', \sprintf('Abonnement validé : %s, %d € par mois%s. Vous recevez un récapitulatif par e-mail ; la facture suit.',
                    $config['formules'][$formule]['nom'], $prix, 'saison' === $periodicite ? \sprintf(' (%d € la saison)', $prix * $config['mois_saison']) : ''));

                return $this->redirectToRoute('app_abonnement');
            }
        }

        return $this->render('abonnement/index.html.twig', [
            'club' => $club,
            'taille' => $this->abonnements->taille($club),
            'formules' => $formules,
            'options' => $config['options'],
            'mois_saison' => $config['mois_saison'],
            'paliers' => $config['paliers'],
        ]);
    }

    #[Route('/abonnement/code', name: 'app_abonnement_code', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function code(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('code-essai', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $club = $this->club();
        $erreur = $this->abonnements->appliquerCode($club, $request->getPayload()->getString('code'));
        $this->em->flush();
        $this->addFlash($erreur ? 'erreur' : 'succes', $erreur ?? \sprintf('Code appliqué : essai gratuit jusqu\'au %s, avec toutes les fonctions.', $club->getEssaiJusquAu()->format('d/m/Y')));

        return $this->redirectToRoute('app_abonnement');
    }

    /** Page de l'éditeur : codes d'essai (création, utilisations) et tous les clubs avec leur formule ou leur essai. */
    #[Route('/editeur', name: 'app_editeur', methods: ['GET', 'POST'])]
    public function editeur(Request $request, \App\Service\ClubCourant $clubCourant): Response
    {
        /** @var Utilisateur|null $moi */
        $moi = $this->getUser();
        if (!$this->abonnements->estEditeur($moi)) {
            throw $this->createAccessDeniedException('Page réservée à l\'éditeur de l\'application.');
        }
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('editeur-code', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $p = $request->getPayload();
            $saisie = CodeEssai::normaliser($p->getString('code')) ?: 'ESSAI-' . strtoupper(bin2hex(random_bytes(3)));
            $jours = max(1, min(365, $p->getInt('jours') ?: 30));
            if (!preg_match('/^[A-Z0-9-]{3,40}$/', $saisie)) {
                $this->addFlash('erreur', 'Code : lettres, chiffres et tirets seulement (3 à 40 caractères).');
            } elseif ($this->em->getRepository(CodeEssai::class)->findOneBy(['code' => $saisie])) {
                $this->addFlash('erreur', 'Ce code existe déjà.');
            } else {
                $code = (new CodeEssai($saisie, $jours))->setUtilisationsMax($p->getInt('max') ?: null)->setNote(trim($p->getString('note')) ?: null)
                    ->setValableJusquAu(\DateTimeImmutable::createFromFormat('!Y-m-d', $p->getString('jusquau')) ?: null);
                $this->em->persist($code);
                $this->em->flush();
                $this->addFlash('succes', \sprintf('Code « %s » créé : %d jours d\'essai gratuit.', $code->getCode(), $jours));
            }

            return $this->redirectToRoute('app_editeur');
        }
        // Tous les clubs (lecture hors club : l'éditeur voit l'ensemble).
        $courant = $clubCourant->club();
        $clubCourant->desactiver();
        $clubs = $this->em->getRepository(Club::class)->findBy([], ['nom' => 'ASC']);
        $tailles = [];
        $comptes = [];
        foreach ($clubs as $c) {
            $tailles[$c->getId()] = $this->abonnements->taille($c);
            // Comptes du club : qui l'a inscrit (premier administrateur créé), les administrateurs, le nombre de comptes.
            $lignes = $this->em->getConnection()->fetchAllAssociative('SELECT id, prenom, nom, email, roles, famille FROM utilisateur WHERE club_id = ? ORDER BY id', [$c->getId()]);
            $admins = array_values(array_filter($lignes, fn ($u) => !$u['famille'] && \in_array('ROLE_ADMIN', json_decode((string) $u['roles'], true) ?: [], true)));
            $comptes[$c->getId()] = [
                'inscrit_par' => $admins[0] ?? null,
                'autres_admins' => \array_slice($admins, 1),
                'encadrement' => \count(array_filter($lignes, fn ($u) => !$u['famille'])),
                'familles' => \count(array_filter($lignes, fn ($u) => (bool) $u['famille'])),
            ];
        }
        if ($courant) {
            $clubCourant->activer($courant);
        }

        return $this->render('abonnement/editeur.html.twig', [
            'codes' => $this->em->getRepository(CodeEssai::class)->findBy([], ['creeLe' => 'DESC']),
            'clubs' => $clubs,
            'tailles' => $tailles,
            'comptes' => $comptes,
            'formules' => $this->abonnements->config()['formules'],
        ]);
    }

    /** Modifier un code : jours, nombre de clubs, date limite, note (le code lui-même ne change pas : les clubs le gardent). */
    #[Route('/editeur/code/{id}/modifier', name: 'app_editeur_code_modifier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function modifierCode(Request $request, CodeEssai $code): Response
    {
        $this->verifierEditeur($request, 'editeur-code-' . $code->getId());
        $p = $request->getPayload();
        $code->setJours(max(1, min(365, $p->getInt('jours') ?: $code->getJours())))
            ->setUtilisationsMax(max(0, $p->getInt('max')) ?: null)
            ->setValableJusquAu(\DateTimeImmutable::createFromFormat('!Y-m-d', $p->getString('jusquau')) ?: null)
            ->setNote(trim($p->getString('note')) ?: null);
        $this->em->flush();
        $this->addFlash('succes', \sprintf('Code « %s » modifié.', $code->getCode()));

        return $this->redirectToRoute('app_editeur');
    }

    /** Supprimer un code : il ne peut plus être tapé ; les clubs qui l'ont déjà utilisé gardent leurs jours d'essai. */
    #[Route('/editeur/code/{id}/supprimer', name: 'app_editeur_code_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimerCode(Request $request, CodeEssai $code): Response
    {
        $this->verifierEditeur($request, 'editeur-code-' . $code->getId());
        $this->em->remove($code);
        $this->em->flush();
        $this->addFlash('succes', \sprintf('Code « %s » supprimé. Les clubs qui l\'avaient utilisé gardent leurs jours d\'essai.', $code->getCode()));

        return $this->redirectToRoute('app_editeur');
    }

    /**
     * Modifier un club : fin de l'essai (prolonger, raccourcir), formule et prix posés à la main (geste commercial,
     * club qui paie autrement) ou retirés.
     */
    #[Route('/editeur/club/{id}/modifier', name: 'app_editeur_club_modifier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function modifierClub(Request $request, Club $club): Response
    {
        $this->verifierEditeur($request, 'editeur-club-' . $club->getId());
        $p = $request->getPayload();
        $club->setEssaiJusquAu(\DateTimeImmutable::createFromFormat('!Y-m-d', $p->getString('essai')) ?: null);
        $formules = $this->abonnements->config()['formules'];
        $formule = $p->getString('formule');
        if ('' === $formule) {
            $club->resilier();
        } elseif (isset($formules[$formule])) {
            $options = $formule === $club->getFormule() ? $club->getOptionsAbonnement() : [];
            $prix = '' !== $p->getString('prix') ? max(0, $p->getInt('prix')) : ($this->abonnements->prix($club, $formule, $options) ?? 0);
            $periodicite = 'saison' === $p->getString('periodicite') ? 'saison' : 'mois';
            if ($formule !== $club->getFormule() || $prix !== $club->getPrixMensuel() || $periodicite !== $club->getPeriodicite()) {
                $club->abonner($formule, $options, $periodicite, $prix);
            }
        }
        $this->em->flush();
        $this->addFlash('succes', \sprintf('Club « %s » modifié.', $club->getNom()));

        return $this->redirectToRoute('app_editeur');
    }

    /** Supprimer un club et toutes ses données : il faut retaper son nom ; jamais le club de démonstration. */
    #[Route('/editeur/club/{id}/supprimer', name: 'app_editeur_club_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimerClub(Request $request, Club $club, \App\Service\SuppressionClub $suppression): Response
    {
        $this->verifierEditeur($request, 'editeur-club-' . $club->getId());
        $nom = (string) $club->getNom();
        if (\App\Command\ClubDemoCommand::NOM === $nom) {
            $this->addFlash('erreur', 'Le club de démonstration ne se supprime pas : il revient à l\'origine chaque nuit.');
        } elseif (mb_strtolower(trim($request->getPayload()->getString('confirmation'))) !== mb_strtolower($nom)) {
            $this->addFlash('erreur', \sprintf('Club « %s » non supprimé : tapez exactement son nom pour confirmer.', $nom));
        } else {
            $suppression->supprimer((int) $club->getId());
            $this->addFlash('succes', \sprintf('Club « %s » supprimé, avec toutes ses données et ses comptes.', $nom));
        }

        return $this->redirectToRoute('app_editeur');
    }

    private function verifierEditeur(Request $request, string $jeton): void
    {
        /** @var Utilisateur|null $moi */
        $moi = $this->getUser();
        if (!$this->abonnements->estEditeur($moi)) {
            throw $this->createAccessDeniedException('Page réservée à l\'éditeur de l\'application.');
        }
        if (!$this->isCsrfTokenValid($jeton, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    /** Récapitulatif par e-mail : à l'éditeur (pour la facture) et à l'administrateur du club. */
    private function prevenir(Club $club, MailerInterface $mailer, CourrielClub $courriel, AccesFamille $acces, LoggerInterface $logger): void
    {
        if (!$acces->emailActif()) {
            return;
        }
        $config = $this->abonnements->config();
        /** @var Utilisateur $moi */
        $moi = $this->getUser();
        $t = $this->abonnements->taille($club);
        $details = [
            'Club' => $club->getNom(),
            'Formule' => $config['formules'][$club->getFormule()]['nom'],
            'Options' => implode(', ', array_map(fn ($o) => $config['options'][$o]['nom'], $club->getOptionsAbonnement())) ?: 'aucune',
            'Taille' => \sprintf('%d licenciés, %d équipes', $t['licencies'], $t['equipes']),
            'Prix' => \sprintf('%d € par mois', $club->getPrixMensuel()),
            'Paiement' => 'saison' === $club->getPeriodicite() ? \sprintf('à la saison : %d €', $club->getPrixMensuel() * $config['mois_saison']) : 'au mois',
            'Validé par' => \sprintf('%s %s (%s)', $moi->getPrenom(), $moi->getNom(), $moi->getEmail()),
        ];
        $editeur = (string) ($this->getParameter('legal')['email'] ?? '');
        foreach (array_filter([$editeur => 'Nouvel abonnement : ' . $club->getNom(), (string) $moi->getEmail() => 'Votre abonnement est validé']) as $a => $sujet) {
            try {
                $mailer->send($courriel->message($club, $a, $sujet, ['titre' => $sujet, 'paragraphes' => [$a === $editeur ? 'Un club vient de valider son abonnement : facture à envoyer.' : 'Merci ! Voici le récapitulatif de votre abonnement. La facture vous sera envoyée.'], 'details' => $details]));
            } catch (TransportExceptionInterface $e) {
                $logger->error('Récapitulatif d\'abonnement non envoyé à {email} : {erreur}', ['email' => $a, 'erreur' => $e->getMessage()]);
            }
        }
    }

    private function club(): Club
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        return $moi->getClub();
    }
}
