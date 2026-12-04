<?php

namespace App\Controller;

use App\Entity\Exercice;
use App\Entity\Seance;
use App\Form\ExerciceType;
use App\Form\SeanceType;
use App\Repository\CategorieRepository;
use App\Repository\EntrainementRepository;
use App\Repository\JoueurRepository;
use App\Repository\SeanceRepository;
use App\Security\ActiviteVoter;
use App\Security\JoueurVoter;
use App\Service\AssistantEntraineur;
use App\Service\BibliothequeExercices;
use App\Service\ClubCourant;
use App\Service\GenerateurSeance;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Séances d'entraînement et leurs exercices, avec un schéma par exercice.
 */
#[Route('/entrainements')]
class SeanceController extends AbstractController
{
    public function __construct(private readonly JoueurVoter $voter)
    {
    }

    #[Route('', name: 'app_seance_index', methods: ['GET'])]
    public function index(Request $request, SeanceRepository $seances, CategorieRepository $categories): Response
    {
        $secteurs = $this->voter->secteursVisibles();
        $saisons = $seances->saisons();
        $visibles = $categories->findBy(['secteur' => $secteurs], ['ordre' => 'ASC']);
        $saison = $request->query->getString('saison');
        $filtres = [
            'saison' => \in_array($saison, $saisons, true) ? $saison : null,
            // La catégorie mémorisée depuis un autre onglet peut ne pas être proposée ici.
            'categorie' => \in_array($request->query->getInt('categorie'), array_map(fn ($c) => $c->getId(), $visibles), true) ? $request->query->getInt('categorie') : null,
            'q' => trim($request->query->getString('q')) ?: null,
        ];
        $page = max(1, $request->query->getInt('page', 1));
        $resultats = $seances->rechercher($secteurs, $filtres['saison'], $filtres['categorie'], $filtres['q'], $page);

        return $this->render('seance/index.html.twig', [
            'seances' => $resultats,
            'total' => \count($resultats),
            'pages' => max(1, (int) ceil(\count($resultats) / SeanceRepository::PAR_PAGE)),
            'page' => $page,
            'saisons' => $saisons,
            'categories' => $visibles,
            'filtres' => $filtres,
            // Depuis le planning (« Préparer la séance ») : la date de l'entraînement suit vers la séance automatique ou la création.
            'date_seance' => \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('date')) ?: null,
            'peut_creer' => [] !== $this->voter->secteursModifiables() && (null === $filtres['categorie'] || $this->voter->modifieEquipe($filtres['categorie'], $visibles)),
        ]);
    }

    #[Route('/nouvelle', name: 'app_seance_nouvelle', methods: ['GET', 'POST'])]
    public function nouvelle(Request $request, EntityManagerInterface $em, CategorieRepository $categories): Response
    {
        $secteurs = $this->voter->secteursModifiables();
        if (!$secteurs) {
            throw $this->createAccessDeniedException();
        }
        // Depuis le planning des entraînements : date et catégorie de l'entraînement préremplies.
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('date')) ?: new \DateTimeImmutable('today');
        $seance = (new Seance())->setDate($date);
        $categorie = $categories->find($request->query->getInt('categorie'));
        if ($categorie && \in_array($categorie->getSecteur(), $secteurs, true)) {
            $seance->setCategorie($categorie);
        }
        $form = $this->createForm(SeanceType::class, $seance, ['secteurs' => $secteurs]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($seance);
            $em->flush();
            $this->addFlash('succes', 'Séance créée. Ajoutez maintenant ses exercices.');

            return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId()]);
        }

        return $this->render('commun/formulaire.html.twig', [
            'form' => $form,
            'titre' => 'Création d\'une séance',
            'retour' => $this->generateUrl('app_seance_index'),
        ]);
    }

    /** Séance automatique : on choisit l'équipe, la date, la durée et ce qu'on veut travailler ; la séance est composée et enregistrée. */
    #[Route('/automatique', name: 'app_seance_automatique', methods: ['GET', 'POST'])]
    public function automatique(Request $request, EntityManagerInterface $em, CategorieRepository $categories, GenerateurSeance $generateur, JoueurRepository $joueurs, EntrainementRepository $entrainements, AssistantEntraineur $assistant, ClubCourant $clubCourant): Response
    {
        $secteurs = $this->voter->secteursModifiables();
        if (!$secteurs) {
            throw $this->createAccessDeniedException();
        }
        $equipes = $categories->findBy(['secteur' => $secteurs], ['ordre' => 'ASC']);
        $saisie = [
            'categorie' => $request->query->getInt('categorie') ?: $request->getSession()->get('equipe_choisie'),
            'date' => $request->query->getString('date') ?: (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'duree' => 75,
            'themes' => [],
            'objectif' => '',
            'joueurs' => null,
            'demande' => '',
        ];
        // Après une génération : mêmes réglages (pour recommencer), séance affichée dans le panneau « Séance générée ».
        $generee = null;
        if ($id = $request->query->getInt('seance')) {
            $generee = $em->getRepository(Seance::class)->find($id);
            if ($generee && !\in_array($generee->getCategorie()?->getSecteur(), $secteurs, true)) {
                $generee = null;
            }
        }
        if ($generee && \is_array($memo = $request->getSession()->get('seance_auto'))) {
            $saisie = $memo + $saisie;
        }
        // Joueurs attendus (effectif moins les absences signalées) quand l'équipe est déjà connue.
        $connue = current(array_filter($equipes, fn ($c) => $c->getId() === (int) $saisie['categorie'])) ?: null;
        $saisie['joueurs'] = $saisie['joueurs'] ?: $this->joueursAttendus($connue, \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie['date']) ?: null, $joueurs, $entrainements);
        $erreurs = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('seance-automatique', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $p = $request->getPayload();
            $saisie = [
                'categorie' => $p->getInt('categorie'),
                'date' => $p->getString('date'),
                'duree' => \in_array($p->getInt('duree'), GenerateurSeance::DUREES, true) ? $p->getInt('duree') : 75,
                'themes' => array_values(array_intersect(array_keys(GenerateurSeance::THEMES), $p->all('themes'))),
                'objectif' => mb_substr(trim($p->getString('objectif')), 0, 500),
                'joueurs' => $p->getInt('joueurs') >= 2 ? min(40, $p->getInt('joueurs')) : null,
                // Texte mal codé (accents envoyés en Windows-1252) : remis en UTF-8, sinon l'envoi à l'IA échoue.
                'demande' => mb_substr(trim(mb_check_encoding($d = $p->getString('demande'), 'UTF-8') ? $d : mb_convert_encoding($d, 'UTF-8', 'Windows-1252')), 0, 500),
            ];
            $parAssistant = $p->has('assistant');
            $surMesure = null;
            $categorie = current(array_filter($equipes, fn ($c) => $c->getId() === $saisie['categorie'])) ?: null;
            // Assistant sans équipe choisie : l'équipe écrite dans la phrase (« U13 », « seniors »), sinon la dernière
            // choisie, sinon la seule équipe.
            if ($parAssistant && !$categorie) {
                $phrase = AssistantEntraineur::normaliser($saisie['demande']);
                $categorie = current(array_filter($equipes, fn ($c) => preg_match('/(?<![a-z0-9])' . preg_quote(AssistantEntraineur::normaliser((string) $c->getNom()), '/') . '(?![a-z0-9])/', $phrase)))
                    ?: current(array_filter($equipes, fn ($c) => $c->getId() === (int) $request->getSession()->get('equipe_choisie')))
                    ?: (1 === \count($equipes) ? $equipes[0] : null);
                $saisie['categorie'] = $categorie?->getId();
                if (!$categorie) {
                    $erreurs['assistant'] = 'Choisissez l\'équipe plus haut, ou écrivez-la dans la phrase (ex. « conduite de balle U13 »).';
                }
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie['date']) ?: null;
            if (!$categorie) {
                $erreurs['categorie'] = 'Choisissez l\'équipe.';
            }
            if (!$date) {
                $erreurs['date'] = 'Indiquez la date de la séance.';
            }
            // Assistant entraîneur : la phrase de l'éducateur donne les thèmes, la durée, les joueurs et un exercice sur mesure.
            if ($parAssistant && !$erreurs) {
                if ('' === $saisie['demande']) {
                    $erreurs['assistant'] = 'Décrivez ce que vous voulez travailler.';
                } else {
                    // Phrase courte et comprise par ses mots (« conduite de balle ») : séance tout de suite, sans IA.
                    // Sinon l'IA (exercice sur mesure) ; si elle ne répond pas, les mots de la phrase servent quand même.
                    $mots = $assistant->comprendre($saisie['demande']);
                    $courte = \count(preg_split('/\s+/u', $saisie['demande'])) <= 6;
                    $idee = null;
                    if ($mots['themes'] && ($courte || !$assistant->disponible())) {
                        $idee = $mots;
                    } else {
                        try {
                            $idee = $assistant->interpreter($saisie['demande'], $categorie, (int) $clubCourant->club()?->getId());
                        } catch (\RuntimeException $e) {
                            if ($mots['themes']) {
                                $idee = $mots;
                                $this->addFlash('info', 'L\'IA ne répond pas en ce moment : séance composée avec les mots de votre demande, sans exercice sur mesure.');
                            } else {
                                $erreurs['assistant'] = $e->getMessage();
                            }
                        }
                    }
                    if ($idee) {
                        $saisie['themes'] = $idee['themes'] ?: $saisie['themes'] ?: ['passes'];
                        $saisie['duree'] = $idee['duree'] ?? $saisie['duree'];
                        $saisie['joueurs'] = $idee['joueurs'] ?? $saisie['joueurs'];
                        $saisie['objectif'] = $idee['objectif'] ?: $saisie['objectif'];
                        $surMesure = $idee['exercice'];
                    }
                }
            }
            if (!$saisie['themes'] && !$parAssistant) {
                $erreurs['themes'] = 'Cochez au moins une chose à travailler.';
            }
            if (!$erreurs) {
                // Exercices des 4 dernières séances de l'équipe : évités pour varier.
                $recents = [];
                foreach ($em->getRepository(Seance::class)->findBy(['categorie' => $categorie], ['date' => 'DESC', 'id' => 'DESC'], 4) as $s) {
                    foreach ($s->getExercices() as $e) {
                        $recents[] = preg_replace('/^(Échauffement|Jeu final) – /u', '', (string) $e->getTitre());
                    }
                }
                $seance = $generateur->composer($categorie, $date, $saisie['duree'], $saisie['themes'], $saisie['objectif'] ?: null, $recents, $saisie['joueurs'], $surMesure);
                $em->persist($seance);
                $em->flush();
                // Sur téléphone, après l'assistant, on ouvre directement la séance (la carte du résultat serait tout en bas).
                $directe = $parAssistant && 'etroit' === $p->get('ecran');
                $this->addFlash('succes', \sprintf(($surMesure ? 'Assistant : exercice « ' . str_replace('%', '%%', (string) $surMesure->getTitre()) . ' » créé pour vous. ' : '') . 'Séance de %d minutes préparée et enregistrée : %d exercices.' . ($directe ? '' : ' Ouvrez-la pour la modifier ou la télécharger en PDF.'), $saisie['duree'], $seance->getExercices()->count()));
                $request->getSession()->set('seance_auto', $saisie);

                if ($directe) {
                    return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId(), 'arrivee' => 1]);
                }

                return $this->redirectToRoute('app_seance_automatique', ['seance' => $seance->getId(), '_fragment' => 'seance-generee']);
            }
        }

        return $this->render('seance/automatique.html.twig', [
            'equipes' => $equipes,
            'saisie' => $saisie,
            'erreurs' => $erreurs,
            'themes' => GenerateurSeance::THEMES,
            'durees' => GenerateurSeance::DUREES,
            'generee' => $generee,
            'assistant' => $assistant->disponible(),
            'assistant_nom' => $assistant->nom(),
        ], new Response(null, $erreurs ? 422 : 200));
    }

    #[Route('/bibliotheque', name: 'app_bibliotheque', methods: ['GET'])]
    public function bibliothequeGenerale(Request $request, BibliothequeExercices $bibliotheque, SeanceRepository $seances, GenerateurSeance $generateur): Response
    {
        $secteurs = $this->voter->secteursModifiables();
        if (!$secteurs) {
            throw $this->createAccessDeniedException();
        }
        $groupe = $request->query->getString('groupe');
        $filtres = [
            'q' => trim($request->query->getString('q')) ?: null,
            'groupe' => isset(BibliothequeExercices::GROUPES[$groupe]) ? $groupe : null,
        ];

        // Pastilles : tous les groupes (avec la recherche) ; un groupe choisi n'affiche que lui.
        $pastilles = $bibliotheque->filtrer($bibliotheque->parGroupe(null), $filtres['q'], null);

        return $this->render('seance/bibliotheque.html.twig', [
            'seance' => null,
            'groupes' => $filtres['groupe'] ? [$filtres['groupe'] => $pastilles[$filtres['groupe']]] : $pastilles,
            'pastilles' => $pastilles,
            // Groupe choisi : ses exercices rangés par famille de thèmes (Attaque, Défense…).
            'familles' => $filtres['groupe'] ? $generateur->parFamille($pastilles[$filtres['groupe']]['exercices']) : null,
            'tous_groupes' => BibliothequeExercices::GROUPES,
            'filtres' => $filtres,
            'destinations' => $seances->destinations($secteurs),
        ]);
    }

    #[Route('/bibliotheque/{cle}', name: 'app_bibliotheque_ajouter', requirements: ['cle' => '[a-z0-9_]+'], methods: ['POST'])]
    public function ajouterDepuisBibliothequeGenerale(Request $request, string $cle, BibliothequeExercices $bibliotheque, SeanceRepository $seances, EntityManagerInterface $em): Response
    {
        $seance = $seances->find($request->getPayload()->getInt('seance'));
        $exercice = $bibliotheque->creer($cle);
        if (!$seance || !$exercice || !$this->isGranted(ActiviteVoter::GERER, $seance)
            || !$this->isCsrfTokenValid('bibliotheque', $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_bibliotheque');
        }
        $seance->addExercice($exercice);
        $em->flush();
        $this->addFlash('succes', '« ' . $exercice->getTitre() . ' » ajouté à la séance du ' . $seance->getDate()->format('d/m/Y') . '. Modifiez-le pour l\'adapter à votre groupe.');

        return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId(), '_fragment' => 'exercice-' . $exercice->getId()]);
    }

    #[Route('/{id}', name: 'app_seance_voir', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ActiviteVoter::VOIR, 'seance')]
    public function voir(Seance $seance, SeanceRepository $seances, JoueurRepository $joueurs, EntrainementRepository $entrainements): Response
    {
        return $this->render('seance/voir.html.twig', [
            'seance' => $seance,
            'destinations' => $seances->destinations($this->voter->secteursModifiables()),
            'joueurs_attendus' => $this->joueursAttendus($seance->getCategorie(), $seance->getDate(), $joueurs, $entrainements),
            // Nombre pour lequel la séance a été préparée ou adaptée (ligne « Effectif du jour » des consignes).
            'joueurs_prevus' => array_reduce($seance->getExercices()->toArray(), fn (?int $n, $e) => $n ?? (preg_match('/' . preg_quote(GenerateurSeance::LIGNE_EFFECTIF, '/') . '(\d+)/u', (string) $e->getConsignes(), $m) ? (int) $m[1] : null), null),
        ]);
    }

    /** Absents de dernière minute (ou renforts) : la séance garde son thème, les exercices trop gros sont remplacés. */
    #[Route('/{id}/adapter', name: 'app_seance_adapter', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ActiviteVoter::GERER, 'seance')]
    public function adapter(Request $request, Seance $seance, GenerateurSeance $generateur, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('adapter-seance' . $seance->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $nombre = $request->getPayload()->getInt('joueurs');
        if ($nombre < 2 || $nombre > 40) {
            $this->addFlash('erreur', 'Indiquez le nombre de joueurs présents (entre 2 et 40).');

            return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId()]);
        }
        $remplaces = $generateur->adapter($seance, $nombre);
        $em->flush();
        $this->addFlash('succes', \sprintf('Séance adaptée à %d joueurs : répartition indiquée dans chaque exercice (« Effectif du jour »)%s',
            $nombre, $remplaces ? ' ; ' . implode(' ; ', array_map(fn ($r) => '« ' . $r['avant'] . ' » remplacé par « ' . $r['apres'] . ' »', $remplaces)) . '.' : '.'));

        return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId()]);
    }

    /** Joueurs attendus à l'entraînement de ce jour : effectif de l'équipe moins les absences signalées. */
    private function joueursAttendus(?\App\Entity\Categorie $categorie, ?\DateTimeImmutable $date, JoueurRepository $joueurs, EntrainementRepository $entrainements): ?int
    {
        if (!$categorie || !$date) {
            return null;
        }
        $effectif = $joueurs->compterEffectif($categorie);
        $absents = 0;
        foreach ($entrainements->entre([$categorie], $date, $date) as $e) {
            $absents = max($absents, \count($e->getAbsences()));
        }

        return $effectif ? max(0, $effectif - $absents) : null;
    }

    #[Route('/{id}/modifier', name: 'app_seance_modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(ActiviteVoter::GERER, 'seance')]
    public function modifier(Request $request, Seance $seance, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(SeanceType::class, $seance, ['secteurs' => $this->voter->secteursModifiables()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('succes', 'Séance enregistrée.');

            return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId()]);
        }

        return $this->render('commun/formulaire.html.twig', [
            'form' => $form,
            'titre' => 'Modifier la séance',
            'retour' => $this->generateUrl('app_seance_voir', ['id' => $seance->getId()]),
            'suppression' => [
                'action' => $this->generateUrl('app_seance_supprimer', ['id' => $seance->getId()]),
                'jeton' => 'supprimer-seance' . $seance->getId(),
                'question' => 'Supprimer cette séance et tous ses exercices ?',
            ],
        ]);
    }

    #[Route('/{id}/supprimer', name: 'app_seance_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ActiviteVoter::GERER, 'seance')]
    public function supprimer(Request $request, Seance $seance, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('supprimer-seance' . $seance->getId(), $request->getPayload()->getString('_token'))) {
            $em->remove($seance);
            $em->flush();
            $this->addFlash('succes', 'Séance supprimée.');
        }

        return $this->redirectToRoute('app_seance_index');
    }

    #[Route('/{id}/dupliquer', name: 'app_seance_dupliquer', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ActiviteVoter::GERER, 'seance')]
    public function dupliquer(Request $request, Seance $seance, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('dupliquer-seance' . $seance->getId(), $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId()]);
        }
        $copie = (new Seance())
            ->setDate(new \DateTimeImmutable('today'))
            ->setCategorie($seance->getCategorie())
            ->setTheme($seance->getTheme())
            ->setObjectifs($seance->getObjectifs());
        foreach ($seance->getExercices() as $exercice) {
            $copie->addExercice($exercice->copier());
        }
        $em->persist($copie);
        $em->flush();
        $this->addFlash('succes', 'Séance copiée à la date du jour : modifiez la date ou l\'équipe si besoin.');

        return $this->redirectToRoute('app_seance_voir', ['id' => $copie->getId()]);
    }

    #[Route('/{id}/exercices/nouveau', name: 'app_exercice_nouveau', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(ActiviteVoter::GERER, 'seance')]
    public function nouvelExercice(Request $request, Seance $seance, EntityManagerInterface $em): Response
    {
        return $this->formulaireExercice($request, $seance, new Exercice(), $em, 'Nouvel exercice');
    }

    #[Route('/{id}/bibliotheque', name: 'app_seance_bibliotheque', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ActiviteVoter::GERER, 'seance')]
    public function bibliotheque(Request $request, Seance $seance, BibliothequeExercices $bibliotheque, GenerateurSeance $generateur): Response
    {
        $pastilles = $bibliotheque->parGroupe($seance->getCategorie());
        $groupe = $request->query->getString('groupe');
        $groupe = isset($pastilles[$groupe]) ? $groupe : null;

        return $this->render('seance/bibliotheque.html.twig', [
            'seance' => $seance,
            'groupes' => $groupe ? [$groupe => $pastilles[$groupe]] : $pastilles,
            'pastilles' => $pastilles,
            'filtres' => ['q' => null, 'groupe' => $groupe],
            'familles' => $groupe ? $generateur->parFamille($pastilles[$groupe]['exercices']) : null,
        ]);
    }

    #[Route('/{id}/bibliotheque/{cle}', name: 'app_seance_bibliotheque_ajouter', requirements: ['id' => '\d+', 'cle' => '[a-z0-9_]+'], methods: ['POST'])]
    #[IsGranted(ActiviteVoter::GERER, 'seance')]
    public function ajouterDepuisBibliotheque(Request $request, Seance $seance, string $cle, BibliothequeExercices $bibliotheque, EntityManagerInterface $em): Response
    {
        $exercice = $bibliotheque->creer($cle);
        if (!$exercice || !$this->isCsrfTokenValid('bibliotheque' . $seance->getId(), $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_seance_bibliotheque', ['id' => $seance->getId()]);
        }
        $seance->addExercice($exercice);
        $em->flush();
        $this->addFlash('succes', '« ' . $exercice->getTitre() . ' » ajouté à la séance. Modifiez-le pour l\'adapter à votre groupe.');

        return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId(), '_fragment' => 'exercice-' . $exercice->getId()]);
    }

    #[Route('/exercices/{id}/modifier', name: 'app_exercice_modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifierExercice(Request $request, Exercice $exercice, EntityManagerInterface $em): Response
    {
        $seance = $this->seanceGeree($exercice);

        return $this->formulaireExercice($request, $seance, $exercice, $em, 'Modifier l\'exercice');
    }

    #[Route('/exercices/{id}/supprimer', name: 'app_exercice_supprimer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function supprimerExercice(Request $request, Exercice $exercice, EntityManagerInterface $em): Response
    {
        $seance = $this->seanceGeree($exercice);
        if ($this->isCsrfTokenValid('supprimer-exercice' . $exercice->getId(), $request->getPayload()->getString('_token'))) {
            $seance->removeExercice($exercice);
            $em->flush();
            $this->addFlash('succes', 'Exercice supprimé.');
        }

        return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId()]);
    }

    #[Route('/exercices/{id}/deplacer/{sens}', name: 'app_exercice_deplacer', requirements: ['id' => '\d+', 'sens' => 'monter|descendre'], methods: ['POST'])]
    public function deplacerExercice(Request $request, Exercice $exercice, string $sens, EntityManagerInterface $em): Response
    {
        $seance = $this->seanceGeree($exercice);
        if ($this->isCsrfTokenValid('deplacer-exercice' . $exercice->getId(), $request->getPayload()->getString('_token'))) {
            $liste = $seance->getExercices()->getValues();
            $i = array_search($exercice, $liste, true);
            $j = 'monter' === $sens ? $i - 1 : $i + 1;
            if (isset($liste[$j])) {
                [$liste[$i], $liste[$j]] = [$liste[$j], $liste[$i]];
                foreach ($liste as $rang => $e) {
                    $e->setOrdre($rang + 1);
                }
                $em->flush();
            }
        }

        return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId(), '_fragment' => 'exercice-' . $exercice->getId()]);
    }

    #[Route('/exercices/{id}/copier', name: 'app_exercice_copier', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function copierExercice(Request $request, Exercice $exercice, SeanceRepository $seances, EntityManagerInterface $em): Response
    {
        $source = $this->seanceGeree($exercice);
        $cible = $seances->find($request->getPayload()->getInt('seance'));
        if ($cible && $this->isGranted(ActiviteVoter::GERER, $cible)
            && $this->isCsrfTokenValid('copier-exercice' . $exercice->getId(), $request->getPayload()->getString('_token'))) {
            $cible->addExercice($exercice->copier());
            $em->flush();
            $this->addFlash('succes', 'Exercice copié dans la séance du ' . $cible->getDate()->format('d/m/Y') . '.');

            return $this->redirectToRoute('app_seance_voir', ['id' => $cible->getId()]);
        }

        return $this->redirectToRoute('app_seance_voir', ['id' => $source->getId()]);
    }

    private function formulaireExercice(Request $request, Seance $seance, Exercice $exercice, EntityManagerInterface $em, string $titre): Response
    {
        $form = $this->createForm(ExerciceType::class, $exercice);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $seance->addExercice($exercice);
            $em->flush();
            $this->addFlash('succes', 'Exercice enregistré.');

            return $this->redirectToRoute('app_seance_voir', ['id' => $seance->getId(), '_fragment' => 'exercice-' . $exercice->getId()]);
        }

        return $this->render('seance/exercice.html.twig', [
            'form' => $form,
            'seance' => $seance,
            'exercice' => $exercice,
            'titre' => $titre,
            'terrains' => Exercice::TERRAINS,
        ]);
    }

    private function seanceGeree(Exercice $exercice): Seance
    {
        $seance = $exercice->getSeance();
        $this->denyAccessUnlessGranted(ActiviteVoter::GERER, $seance);

        return $seance;
    }
}
