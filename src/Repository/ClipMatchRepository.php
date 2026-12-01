<?php

namespace App\Repository;

use App\Entity\ClipMatch;
use App\Entity\Joueur;
use App\Entity\Rencontre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ClipMatch>
 */
class ClipMatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ClipMatch::class);
    }

    /** @return list<ClipMatch> clips d'un match, ceux de toute l'équipe d'abord */
    public function duMatch(Rencontre $rencontre): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.rencontre = :r')->setParameter('r', $rencontre)
            ->leftJoin('c.joueur', 'j')->addSelect('j')
            ->orderBy('c.joueur')->addOrderBy('c.creeLe')
            ->getQuery()->getResult();
    }

    /** @return list<ClipMatch> clips d'un match pour ce joueur, et ceux de toute l'équipe */
    public function pourJoueur(Rencontre $rencontre, Joueur $joueur): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.rencontre = :r')->setParameter('r', $rencontre)
            ->andWhere('c.joueur = :j OR c.joueur IS NULL')->setParameter('j', $joueur)
            ->orderBy('c.joueur', 'DESC')->addOrderBy('c.creeLe')
            ->getQuery()->getResult();
    }
}
