<?php

namespace App\Service;

use App\Entity\Club;
use App\Entity\DemandeRecuperation;
use App\Entity\HistoriqueExterne;
use App\Entity\Joueur;
use App\Entity\ResultatTest;
use App\Entity\TypeTest;
use App\Entity\Utilisateur;
use App\Repository\ParticipationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Récupérer l'historique d'un nouveau joueur qui jouait dans un autre club de l'application.
 *
 * 1. chercher() : même licence, ou mêmes nom, prénom et date de naissance, dans un autre club. Le club qui demande
 *    apprend seulement qu'un historique existe (ni le club, ni aucune donnée).
 * 2. demander() : lien envoyé à la famille (adresses de la nouvelle fiche) ; sans adresse, l'ancien club valide
 *    à la place, en confirmant avoir l'accord de la famille.
 * 3. copier(), après accord : identité manquante (date et lieu de naissance, nationalité, licence, poste, pied,
 *    photo), résumé de chaque saison (matchs, buts, passes, temps de jeu, cartons) et tests physiques ;
 *    les coordonnées seulement si la famille l'a coché. Jamais : médical, discipline, notes ou appréciations.
 *    Dans l'ancien club, rien n'est supprimé : le joueur passe en « ancien joueur », avec une note.
 */
class RecuperationJoueur
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClubCourant $clubCourant,
        private readonly ParticipationRepository $participations,
        private readonly BilanJoueur $bilan,
        private readonly Photos $photos,
        private readonly MailerInterface $mailer,
        private readonly CourrielClub $courriel,
        private readonly AccesFamille $acces,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Même joueur dans un autre club ? (requête directe en base : rien n'est chargé ni montré au club qui demande)
     *
     * @return array{joueur: int, club: int}|null
     */
    public function chercher(Joueur $joueur): ?array
    {
        if (!$joueur->getId() || !$joueur->getClub()) {
            return null;
        }
        $licence = trim((string) $joueur->getLicence());
        $naissance = $joueur->getDateNaissance()?->format('Y-m-d');
        if ('' === $licence && !$naissance) {
            return null;
        }
        $ligne = $this->em->getConnection()->fetchAssociative(
            // Le club de démonstration (joueurs inventés) n'est jamais proposé, et ne cherche pas chez les vrais clubs.
            'SELECT j.id, j.club_id FROM joueur j JOIN club c ON c.id = j.club_id WHERE j.club_id <> :club AND c.nom <> :demo AND :monClub <> :demo
                AND ((:licence <> \'\' AND j.licence = :licence)
                OR (:naissance IS NOT NULL AND j.date_naissance = :naissance AND LOWER(j.nom) = LOWER(:nom) AND LOWER(j.prenom) = LOWER(:prenom)))
             ORDER BY j.id DESC LIMIT 1',
            ['club' => $joueur->getClub()->getId(), 'demo' => \App\Command\ClubDemoCommand::NOM, 'monClub' => (string) $joueur->getClub()->getNom(),
                'licence' => $licence, 'naissance' => $naissance, 'nom' => trim((string) $joueur->getNom()), 'prenom' => trim((string) $joueur->getPrenom())],
        );

        return $ligne ? ['joueur' => (int) $ligne['id'], 'club' => (int) $ligne['club_id']] : null;
    }

    /** Dernière demande pour ce joueur (du club qui demande). */
    public function derniere(Joueur $joueur): ?DemandeRecuperation
    {
        return $this->em->getRepository(DemandeRecuperation::class)->findOneBy(['joueur' => $joueur], ['id' => 'DESC']);
    }

    /** Adresses de la famille sur la fiche du nouveau club : le joueur s'il est majeur, sinon les parents. */
    public function emailsFamille(Joueur $joueur): array
    {
        $emails = $joueur->isMineur() ? [$joueur->getEmailParent1(), $joueur->getEmailParent2()] : [$joueur->getEmailJoueur(), $joueur->getEmailParent1()];

        return array_values(array_unique(array_filter(array_map(fn ($e) => mb_strtolower(trim((string) $e)), $emails))));
    }

    public function demander(Joueur $joueur, array $source, ?Utilisateur $par): DemandeRecuperation
    {
        $demande = (new DemandeRecuperation($joueur, $source['joueur'], $source['club']))->setDemandePar($par);
        $emails = $this->emailsFamille($joueur);
        if ($emails) {
            $jeton = $demande->nouveauJeton();
            $demande->attendreFamille($emails);
            $this->em->persist($demande);
            $this->em->flush();
            $this->ecrireAFamille($demande, $jeton);
        } else {
            $demande->attendreClub();
            $this->em->persist($demande);
            $this->em->flush();
        }

        return $demande;
    }

    private function ecrireAFamille(DemandeRecuperation $demande, string $jeton): void
    {
        if (!$this->acces->emailActif()) {
            return;
        }
        $club = $demande->getClub();
        $joueur = $demande->getJoueur();
        $lien = $this->urls->generate('app_recuperation', ['jeton' => $jeton], UrlGeneratorInterface::ABSOLUTE_URL);
        foreach ($demande->getEmails() as $email) {
            try {
                $this->mailer->send($this->courriel->message($club, $email, \sprintf('%s : récupérer l\'historique de %s ?', $club->getNom(), $joueur->getPrenom()), [
                    'titre' => 'Votre accord est demandé',
                    'paragraphes' => [
                        \sprintf('%s a joué dans un autre club qui utilise la même application que %s.', $joueur->getPrenom(), $club->getNom()),
                        \sprintf('%s aimerait récupérer son historique : saisons jouées (matchs, buts, passes, temps de jeu), tests physiques, et les informations de la fiche (date de naissance, licence, poste, photo).', $club->getNom()),
                        'Rien n\'est copié sans votre accord. Le médical, la discipline et les appréciations des éducateurs ne sont jamais transmis.',
                    ],
                    'bouton' => ['libelle' => 'Voir et répondre', 'url' => $lien],
                    'note' => \sprintf('Sans réponse, la demande est annulée au bout de %d jours.', DemandeRecuperation::DUREE_JOURS),
                ]));
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Demande de récupération non envoyée à {email} : {erreur}', ['email' => $email, 'erreur' => $e->getMessage()]);
            }
        }
    }

    /** Demande par le lien de la famille (lien valable et demande en attente de la famille). */
    public function parJeton(string $jeton): ?DemandeRecuperation
    {
        $filtre = $this->em->getFilters()->isEnabled('club');
        if ($filtre) {
            $this->em->getFilters()->disable('club');
        }
        try {
            $demande = $this->em->getRepository(DemandeRecuperation::class)->findOneBy(['jeton' => DemandeRecuperation::empreinte($jeton)]);
        } finally {
            if ($filtre) {
                $this->em->getFilters()->enable('club');
            }
        }

        return $demande && DemandeRecuperation::ATTENTE_FAMILLE === $demande->getStatut() ? $demande : null;
    }

    /**
     * Demandes qui attendent la validation d'un club (ses anciens joueurs, familles sans adresse e-mail).
     *
     * @return list<array{demande: DemandeRecuperation, joueur: Joueur, club_demandeur: string}>
     */
    public function aValiderPar(Club $club): array
    {
        $liste = [];
        $this->horsClub(function () use ($club, &$liste) {
            foreach ($this->em->getRepository(DemandeRecuperation::class)->findBy(['clubSourceId' => $club->getId(), 'statut' => DemandeRecuperation::ATTENTE_CLUB], ['id' => 'DESC']) as $d) {
                $joueur = $this->em->find(Joueur::class, $d->getJoueurSourceId());
                if ($joueur && !$d->isExpiree()) {
                    $liste[] = ['demande' => $d, 'joueur' => $joueur, 'club_demandeur' => (string) $d->getClub()->getNom()];
                }
            }
        });

        return $liste;
    }

    /** Réponse de la famille, ou de l'ancien club ; en cas d'accord, copie. */
    public function repondre(DemandeRecuperation $demande, bool $accord, string $par, bool $coordonnees = false): void
    {
        $this->horsClub(function () use ($demande, $accord, $par, $coordonnees) {
            $demande->repondre($accord, $par, $coordonnees);
            if ($accord) {
                $this->copier($demande);
            }
            $this->em->flush();
        });
    }

    private function copier(DemandeRecuperation $demande): void
    {
        $nouveau = $demande->getJoueur();
        $source = $this->em->find(Joueur::class, $demande->getJoueurSourceId());
        $clubSource = $this->em->find(Club::class, $demande->getClubSourceId());
        if (!$source || !$clubSource || !$nouveau) {
            return;
        }
        $nomClub = (string) $clubSource->getNom();

        // Identité : seulement ce qui manque sur la nouvelle fiche.
        foreach (['DateNaissance', 'LieuNaissance', 'Nationalite', 'Licence', 'Poste', 'Pied'] as $champ) {
            if (null === $nouveau->{'get' . $champ}() || '' === $nouveau->{'get' . $champ}()) {
                $nouveau->{'set' . $champ}($source->{'get' . $champ}());
            }
        }
        if (!$nouveau->getAncienClub()) {
            $nouveau->setAncienClub(mb_substr($nomClub, 0, 100));
        }
        if (!$nouveau->getPhoto() && $source->getPhoto() && ($chemin = $this->photos->chemin($source->getPhoto()))) {
            $nouveau->setPhoto($this->photos->copier($chemin, 'joueur'));
        }
        if ($demande->isCoordonnees()) {
            foreach (['Adresse', 'CodePostal', 'Ville', 'TelJoueur', 'TelPortable1', 'TelPortable2', 'EmailJoueur', 'EmailParent1', 'EmailParent2', 'NomParent1', 'NomParent2'] as $champ) {
                if (!$nouveau->{'get' . $champ}()) {
                    $nouveau->{'set' . $champ}($source->{'get' . $champ}());
                }
            }
        }

        // Saisons : résumé des matchs (sans les notes), avec la catégorie la plus jouée de la saison.
        $participations = $this->participations->parJoueur($source);
        $categories = [];
        foreach ($participations as $p) {
            $s = $p->getRencontre()->getSaison();
            $c = $p->getRencontre()->getCategorie()?->getNom();
            if ($s && $c) {
                $categories[$s][$c] = ($categories[$s][$c] ?? 0) + 1;
            }
        }
        foreach ($this->bilan->parSaison($source, $participations) as $saison => $b) {
            if ('Total' === $saison || '?' === $saison) {
                continue;
            }
            $cat = isset($categories[$saison]) ? array_search(max($categories[$saison]), $categories[$saison], true) : null;
            $this->em->persist(new HistoriqueExterne($nouveau, $nomClub, (string) $saison, $cat ?: null, $b));
        }

        // Tests physiques : même test dans le catalogue du nouveau club (par son code), créé s'il n'y est pas.
        $types = [];
        foreach ($this->em->getRepository(ResultatTest::class)->findBy(['joueur' => $source]) as $r) {
            $t = $r->getTest();
            $cle = $t->getCode() ?: $t->getNom();
            $types[$cle] ??= $this->em->getRepository(TypeTest::class)->findOneBy(['club' => $nouveau->getClub(), 'code' => $t->getCode()])
                ?? $this->em->getRepository(TypeTest::class)->findOneBy(['club' => $nouveau->getClub(), 'nom' => $t->getNom()])
                ?? $this->copierType($t, $nouveau->getClub());
            $this->em->persist((new ResultatTest($nouveau, $types[$cle], $r->getDate(), $r->getValeur()))->setClub($nouveau->getClub()));
        }

        // Ancien club : rien n'est supprimé ; le joueur devient « ancien joueur », avec une trace.
        $source->setAncien(true);
        $source->setMemo(trim($source->getMemo() . "\n" . \sprintf('Parti à %s : historique transmis le %s (%s).', $demande->getClub()->getNom(), date('d/m/Y'), $demande->getReponduPar())));
    }

    private function copierType(TypeTest $t, Club $club): TypeTest
    {
        $copie = (new TypeTest())->setCode($t->getCode())->setNom($t->getNom())->setFamille($t->getFamille())->setUnite($t->getUnite())
            ->setPlusBasMieux($t->isPlusBasMieux())->setObjectif($t->getObjectif())->setProtocole($t->getProtocole())->setMateriel($t->getMateriel())
            ->setAgeMin($t->getAgeMin())->setAgeMax($t->getAgeMax())->setClub($club);
        $this->em->persist($copie);

        return $copie;
    }

    /** Lectures et écritures sur deux clubs : le club courant est suspendu le temps de l'opération, puis rétabli. */
    private function horsClub(callable $operation): void
    {
        $club = $this->clubCourant->club();
        $this->clubCourant->desactiver();
        try {
            $operation();
        } finally {
            if ($club) {
                $this->clubCourant->activer($club);
            }
        }
    }
}
