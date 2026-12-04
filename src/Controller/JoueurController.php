<?php

namespace App\Controller;

use App\Entity\HistoriqueExterne;
use App\Entity\Joueur;
use App\Entity\Utilisateur;
use App\Service\RecuperationJoueur;
use App\Form\JoueurType;
use App\Repository\BlessureRepository;
use App\Repository\BulletinScolaireRepository;
use App\Repository\CategorieRepository;
use App\Repository\CoachSaisonRepository;
use App\Repository\DetectionRepository;
use App\Repository\JoueurRepository;
use App\Repository\MesureRepository;
use App\Repository\ParticipationRepository;
use App\Repository\PresenceRepository;
use App\Repository\RencontreRepository;
use App\Repository\SanctionRepository;
use App\Repository\SemainePresenceRepository;
use App\Repository\ResultatTestRepository;
use App\Security\JoueurVoter;
use App\Service\AccesFamille;
use App\Service\AccesMedical;
use App\Service\ProchesJoueur;
use App\Service\BilanJoueur;
use App\Service\PerformancesPoste;
use App\Service\StatsActions;
use App\Service\CatalogueTests;
use App\Service\Progression;
use App\Service\Photos;
use Symfony\Component\Form\FormInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/joueurs')]
class JoueurController extends AbstractController
{
    public function __construct(
        private readonly JoueurVoter $voter,
        private readonly Photos $photos,
        private readonly AccesMedical $medical,
    ) {
    }

    #[Route('', name: 'app_joueur_index', methods: ['GET'])]
    public function index(
        Request $request,
        JoueurRepository $joueurs,
        CategorieRepository $categories,
        RencontreRepository $rencontres,
        SemainePresenceRepository $semaines,
        CoachSaisonRepository $coachs,
        \App\Repository\JoueurEquipeSaisonRepository $equipesSaison,
    ): Response {
        $secteurs = $this->voter->secteursVisibles();
        $texte = trim($request->query->getString('q')) ?: null;
        $visibles = $categories->findBy(['secteur' => $secteurs], ['ordre' => 'ASC']);
        // La catégorie mémorisée depuis un autre onglet peut ne pas être proposée ici.
        $categorieId = \in_array($request->query->getInt('categorie'), array_map(fn ($c) => $c->getId(), $visibles), true) ? $request->query->getInt('categorie') : null;
        // Saisons où des feuilles de match ou de présence existent, de la plus récente à la plus ancienne.
        $saisons = array_unique(array_merge(
            ...array_values($rencontres->saisonsParCategorie($secteurs)),
            ...array_values($semaines->saisonsParCategorie($secteurs)),
        ));
        rsort($saisons);
        $saison = \in_array($s = $request->query->getString('saison'), $saisons, true) ? $s : null;
        $statut = \in_array($s = $request->query->getString('statut', 'actifs'), ['actifs', 'anciens', 'tous'], true) ? $s : 'actifs';
        $page = max(1, $request->query->getInt('page', 1));

        $resultats = $joueurs->rechercher($secteurs, $texte, $categorieId, $statut, $page, $saison);

        return $this->render('joueur/index.html.twig', [
            'joueurs' => $resultats,
            'total' => \count($resultats),
            'pages' => max(1, (int) ceil(\count($resultats) / JoueurRepository::PAR_PAGE)),
            'page' => $page,
            'categories' => $visibles,
            'saisons' => $saisons,
            // Le coach d'une équipe : pour une saison, celui saisi dans les archives ; sinon l'éducateur
            // indiqué sur les fiches des joueurs (ce champ ne donne que l'éducateur actuel).
            'educateurs' => match (true) {
                !$categorieId => [],
                null !== $saison => array_map(fn ($c) => ['educateur' => $c->getEducateur(), 'joueurs' => null], $coachs->pourEquipe($categorieId, $saison)),
                default => $joueurs->educateurs($secteurs, $texte, $categorieId, $statut),
            },
            'filtres' => ['q' => $texte, 'categorie' => $categorieId, 'statut' => $statut, 'saison' => $saison],
            // Équipe choisie (saison en cours) : joueurs d'autres équipes rattachés pour la saison, et ceux que l'on peut ajouter.
            'equipe_saison' => $categorieId && !$saison ? $this->equipeSaison($categories->find($categorieId), $joueurs, $equipesSaison, $visibles) : null,
            // Équipe choisie en « voir » seulement : ni création, ni import, ni accès des familles.
            'peut_creer' =>[] !== $this->voter->secteursModifiables() && (null === $categorieId || $this->voter->modifieEquipe($categorieId, $visibles)),
        ]);
    }

    #[Route('/nouveau', name: 'app_joueur_nouveau', methods: ['GET', 'POST'])]
    public function nouveau(Request $request, EntityManagerInterface $em): Response
    {
        $secteurs = $this->voter->secteursModifiables();
        if (!$secteurs) {
            throw $this->createAccessDeniedException();
        }

        $joueur = new Joueur();
        $form = $this->createForm(JoueurType::class, $joueur, [
            'secteurs' => $secteurs,
            'avec_medical' => $this->avecMedical(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->enregistrerPhoto($form, $joueur);
            $em->persist($joueur);
            $em->flush();
            $this->addFlash('succes', 'Joueur créé.');

            return $this->redirectToRoute('app_joueur_voir', ['id' => $joueur->getId()]);
        }

        return $this->render('joueur/formulaire.html.twig', [
            'joueur' => $joueur,
            'form' => $form,
            'titre' => 'Nouveau joueur',
        ]);
    }

    #[Route('/{id}', name: 'app_joueur_voir', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(JoueurVoter::VOIR, 'joueur')]
    public function voir(
        Joueur $joueur,
        ParticipationRepository $participations,
        PresenceRepository $presences,
        BlessureRepository $blessures,
        MesureRepository $mesures,
        ResultatTestRepository $resultatsTests,
        CatalogueTests $catalogueTests,
        Progression $progression,
        BulletinScolaireRepository $bulletins,
        SanctionRepository $sanctions,
        DetectionRepository $detections,
        BilanJoueur $bilan,
        AccesFamille $acces,
        ProchesJoueur $proches,
        StatsActions $statsActions,
        RecuperationJoueur $recuperation,
        EntityManagerInterface $em,
    ): Response {
        $matchs = $participations->parJoueur($joueur);
        $scolaire = $this->isGranted('ROLE_SCOLAIRE_LECTURE');
        // Historique dans un autre club de l'application : demande de récupération (droit « modifier »).
        $demande = $recuperation->derniere($joueur);
        $recup = null;
        if ($this->isGranted(JoueurVoter::MODIFIER, $joueur) && (!$demande || \in_array($demande->getStatut(), ['refusee', 'expiree'], true) || $demande->isEnAttente())) {
            $recup = ['demande' => $demande, 'possible' => !$demande?->isEnAttente() && null !== $recuperation->chercher($joueur), 'emails' => $recuperation->emailsFamille($joueur)];
        }

        return $this->render('joueur/voir.html.twig', [
            'joueur' => $joueur,
            // Tous les matchs (le choix de la saison se fait sur la page), avec buts et passes de chacun.
            'matchs' => $matchs,
            'buts_par_match' => $bilan->butsParMatch($joueur),
            'bilan' => $bilan->parSaison($joueur, $matchs),
            // Actions notées en direct (passes, duels…), par saison et match par match.
            'actions' => $statsActions->joueur($joueur, $matchs),
            'minutes_mini' => StatsActions::MINUTES_MINI,
            'presences' => $presences->bilanParSaison($joueur),
            'blessures' => $this->isGranted('ROLE_INFIRMERIE_LECTURE') && $this->medical->estOuvert() ? $blessures->findBy(['joueur' => $joueur], ['date' => 'DESC']) : [],
            // Visite médicale (poids, taille...) : données de santé, droit « Visite médicale ».
            'mesures' => $this->isGranted('ROLE_VISITE_MEDICALE_LECTURE') && $this->medical->estOuvert() ? $mesures->findBy(['joueur' => $joueur], ['date' => 'DESC']) : [],
            // Tests physiques et techniques : dernier résultat de chaque test et évolution (catalogue installé au besoin).
            'tests' => $this->isGranted('ROLE_TESTS_PHYSIQUES_LECTURE') && $catalogueTests->pour($joueur->getClub())
                ? $progression->seriesTests($resultatsTests->findBy(['joueur' => $joueur], ['date' => 'ASC'])) : [],
            'bulletins' => $scolaire ? $bulletins->findBy(['joueur' => $joueur], ['saison' => 'DESC', 'id' => 'DESC']) : [],
            // Les sanctions sont utiles aux éducateurs du joueur (suspensions), pas seulement au suivi scolaire.
            'sanctions' => $this->isGranted('ROLE_DISCIPLINE_LECTURE') || $this->isGranted(JoueurVoter::MODIFIER, $joueur) ? $sanctions->findBy(['joueur' => $joueur], ['date' => 'DESC']) : [],
            'detection' => $detections->findOneBy(['joueur' => $joueur]),
            'famille' => $this->isGranted(JoueurVoter::MODIFIER, $joueur) ? $acces->etat($joueur) : null,
            // Joueur majeur : personnes à contacter (les parents de la fiche y sont repris la première fois).
            'proches' => $joueur->isMineur() ? null : $proches->avecAcces($joueur),
            'proches_modifiables' => $proches->peutGerer($joueur),
            'recuperation' => $recup,
            'historique_externe' => $em->getRepository(HistoriqueExterne::class)->findBy(['joueur' => $joueur], ['saison' => 'DESC']),
        ]);
    }

    /** Demander à récupérer l'historique du joueur dans un autre club de l'application (accord de la famille). */
    #[Route('/{id}/recuperation', name: 'app_joueur_recuperation', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(JoueurVoter::MODIFIER, 'joueur')]
    public function demanderRecuperation(Request $request, Joueur $joueur, RecuperationJoueur $recuperation): Response
    {
        if (!$this->isCsrfTokenValid('recuperation' . $joueur->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $source = $recuperation->chercher($joueur);
        if (!$source || $recuperation->derniere($joueur)?->isEnAttente()) {
            return $this->redirectToRoute('app_joueur_voir', ['id' => $joueur->getId()]);
        }
        /** @var Utilisateur $moi */
        $moi = $this->getUser();
        $demande = $recuperation->demander($joueur, $source, $moi);
        $this->addFlash('succes', $demande->getEmails()
            ? \sprintf('Demande envoyée à la famille (%s) : l\'historique sera copié dès qu\'elle aura donné son accord.', implode(', ', $demande->getEmails()))
            : 'La famille n\'a pas d\'adresse e-mail sur la fiche : la demande est envoyée à l\'ancien club, qui la validera s\'il a l\'accord de la famille.');

        return $this->redirect($this->generateUrl('app_joueur_voir', ['id' => $joueur->getId()]) . '#recuperation');
    }

    /** Performances selon le poste occupé, sur une saison (matchs, minutes, note, victoires, profil, évolution). */
    #[Route('/{id}/performances', name: 'app_joueur_performances', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(JoueurVoter::VOIR, 'joueur')]
    public function performances(Request $request, Joueur $joueur, ParticipationRepository $participations, PerformancesPoste $performances): Response
    {
        return $this->render('joueur/performances.html.twig', [
            'joueur' => $joueur,
            'perf' => $performances->calculer(
                $joueur,
                $participations->parJoueur($joueur),
                $request->query->getString('saison') ?: null,
                $request->query->getString('poste') ?: null,
            ),
        ]);
    }

    /**
     * Assiduité et performance sur une saison : présence aux entraînements, temps de jeu, notes de match, tests, et la
     * tendance entre la présence d'avant match et la note (tendance observée, pas une cause).
     */
    #[Route('/{id}/assiduite', name: 'app_joueur_assiduite', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(JoueurVoter::VOIR, 'joueur')]
    public function assiduite(Request $request, Joueur $joueur, ParticipationRepository $participations, PresenceRepository $presences,
        ResultatTestRepository $resultatsTests, \App\Service\AssiduitePerformance $assiduite): Response
    {
        $tests = $this->isGranted('ROLE_TESTS_PHYSIQUES_LECTURE') ? $resultatsTests->findBy(['joueur' => $joueur], ['date' => 'ASC']) : [];

        return $this->render('joueur/assiduite.html.twig', [
            'joueur' => $joueur,
            'voit_tests' => $this->isGranted('ROLE_TESTS_PHYSIQUES_LECTURE'),
            'a' => $assiduite->calculer($presences->duJoueur($joueur), $participations->parJoueur($joueur), $tests, $request->query->getString('saison') ?: null),
            'largeur' => \App\Service\AssiduitePerformance::LARGEUR,
            'hauteur' => \App\Service\AssiduitePerformance::HAUTEUR,
            'jours_avant' => \App\Service\AssiduitePerformance::JOURS_AVANT_MATCH,
            'matchs_mini' => \App\Service\AssiduitePerformance::MATCHS_MINI,
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_joueur_modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(JoueurVoter::MODIFIER, 'joueur')]
    public function modifier(Request $request, Joueur $joueur, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(JoueurType::class, $joueur, [
            'secteurs' => $this->voter->secteursModifiables(),
            'avec_medical' => $this->avecMedical(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->enregistrerPhoto($form, $joueur);
            $em->flush();
            $this->addFlash('succes', 'Fiche enregistrée.');

            return $this->redirectToRoute('app_joueur_voir', ['id' => $joueur->getId()]);
        }

        return $this->render('joueur/formulaire.html.twig', [
            'joueur' => $joueur,
            'form' => $form,
            'titre' => 'Modifier ' . $joueur->getNomComplet(),
        ]);
    }

    #[Route('/{id}/supprimer', name: 'app_joueur_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function supprimer(Request $request, Joueur $joueur, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('supprimer' . $joueur->getId(), $request->getPayload()->getString('_token'))) {
            $photo = $joueur->getPhoto();
            $em->remove($joueur);
            $em->flush();
            $this->photos->supprimer($photo);
            $this->addFlash('succes', 'Joueur supprimé.');
        }

        return $this->redirectToRoute('app_joueur_index');
    }

    private function enregistrerPhoto(FormInterface $form, Joueur $joueur): void
    {
        if ($fichier = $form->get('photo')->getData()) {
            $joueur->setPhoto($this->photos->enregistrer($fichier, 'joueur', $joueur->getPhoto()));
        }
    }

    /** Champs médicaux du formulaire : droit Infirmerie (modifier) et accès ouvert par code e-mail. */
    private function avecMedical(): bool
    {
        return $this->isGranted('ROLE_INFIRMERIE') && $this->medical->estOuvert();
    }

    /**
     * Bloc « toute la saison » d'une équipe : ses joueurs venus d'autres équipes, et (si on modifie l'équipe)
     * les joueurs actifs des autres équipes du club que l'on peut y ajouter, rangés par équipe.
     *
     * @param list<\App\Entity\Categorie> $visibles
     *
     * @return array{equipe: \App\Entity\Categorie, rattaches: list<\App\Entity\JoueurEquipeSaison>, candidats: array<string, list<Joueur>>, peut_modifier: bool}|null
     */
    private function equipeSaison(?\App\Entity\Categorie $equipe, JoueurRepository $joueurs, \App\Repository\JoueurEquipeSaisonRepository $equipesSaison, array $visibles): ?array
    {
        if (!$equipe) {
            return null;
        }
        $peutModifier = $this->voter->modifieEquipe($equipe->getId(), $visibles);
        $candidats = [];
        if ($peutModifier) {
            $qb = $joueurs->createQueryBuilder('j')->join('j.categorie', 'c')->addSelect('c')
                ->andWhere('j.ancien = false')->andWhere('NOT ' . JoueurRepository::dansEquipe('e'))
                ->setParameter('e', $equipe)->setParameter('saisonEquipe', \App\Repository\JoueurEquipeSaisonRepository::saisonCourante())
                ->orderBy('c.ordre')->addOrderBy('j.nom')->addOrderBy('j.prenom');
            foreach ($qb->getQuery()->getResult() as $j) {
                $candidats[(string) $j->getCategorie()][] = $j;
            }
        }

        return [
            'equipe' => $equipe,
            'rattaches' => $equipesSaison->deLEquipe($equipe),
            'candidats' => $candidats,
            'peut_modifier' => $peutModifier,
        ];
    }
}
