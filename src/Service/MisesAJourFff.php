<?php

namespace App\Service;

use App\Entity\Categorie;
use App\Entity\Classement;
use App\Entity\Rencontre;
use App\Repository\CategorieRepository;
use App\Security\ActiviteVoter;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Rappel sur l'accueil : équipes dont les résultats ou le classement de championnat sont à mettre à jour
 * (matchs passés sans score ; classement enregistré avant le dernier match joué), avec les pages FFF retenues
 * par le bouton « ➜ Club Foot » pour les ouvrir directement. Seulement pour les équipes que ce compte peut modifier.
 */
class MisesAJourFff
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CategorieRepository $categories,
        private readonly ActiviteVoter $activite,
    ) {
    }

    /**
     * @return list<array{categorie: Categorie, sans_score: int, classement: bool, page_calendrier: ?string, page_classement: ?string, page_poule: ?string}>
     */
    public function aFaire(): array
    {
        $secteurs = $this->activite->secteursMatchsModifiables();
        if ([] === $secteurs) {
            return [];
        }
        $equipes = null === $secteurs ? $this->categories->findBy([], ['ordre' => 'ASC']) : $this->categories->findBy(['secteur' => $secteurs], ['ordre' => 'ASC']);
        $aujourdhui = new \DateTimeImmutable('today');
        $saison = Rencontre::saisonDe($aujourdhui);
        [$debut] = Rencontre::bornesSaison($saison);
        $liste = [];
        foreach ($equipes as $c) {
            if ($c->isPlateaux()) {
                continue; // pas de classement en école de foot
            }
            $passes = $this->em->getRepository(Rencontre::class)->createQueryBuilder('r')
                ->andWhere('r.categorie = :c')->setParameter('c', $c)
                ->andWhere('r.competition = :ch')->setParameter('ch', 'Championnat')
                ->andWhere('r.date >= :debut AND r.date < :auj')->setParameter('debut', $debut->format('Y-m-d'))->setParameter('auj', $aujourdhui->format('Y-m-d'))
                ->orderBy('r.date', 'DESC')
                ->getQuery()->getResult();
            if (!$passes) {
                continue;
            }
            $sansScore = \count(array_filter($passes, fn (Rencontre $r) => null === $r->getButsDomicile()));
            // Classement : seulement si l'équipe en tient un (enregistré, ou page FFF connue).
            $classement = $this->em->getRepository(Classement::class)->findOneBy(['categorie' => $c, 'saison' => $saison]);
            $dernier = $passes[0]->getDate()->format('Y-m-d');
            $enRetard = ($classement?->getMisAJourLe() && $classement->getMisAJourLe()->format('Y-m-d') < $dernier)
                || (!$classement && $c->getPageFffClassement());
            if ($sansScore || $enRetard) {
                $liste[] = ['categorie' => $c, 'sans_score' => $sansScore, 'classement' => $enRetard,
                    'page_calendrier' => $c->getPageFffCalendrier(), 'page_classement' => $c->getPageFffClassement(), 'page_poule' => $c->getPageFffPoule()];
            }
        }

        return $liste;
    }
}
