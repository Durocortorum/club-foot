<?php

namespace App\Repository;

use App\Entity\Categorie;
use App\Entity\Joueur;
use App\Entity\JoueurEquipeSaison;
use App\Entity\Rencontre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<JoueurEquipeSaison>
 */
class JoueurEquipeSaisonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JoueurEquipeSaison::class);
    }

    public static function saisonCourante(): string
    {
        return Rencontre::saisonDe(new \DateTimeImmutable('today'));
    }

    /**
     * Joueurs d'autres équipes rattachés à celle-ci pour la saison en cours.
     *
     * @return list<JoueurEquipeSaison>
     */
    public function deLEquipe(Categorie $categorie): array
    {
        return $this->createQueryBuilder('s')->join('s.joueur', 'j')->addSelect('j')
            ->andWhere('s.categorie = :c')->andWhere('s.saison = :saison')->andWhere('j.ancien = false')
            ->setParameter('c', $categorie)->setParameter('saison', self::saisonCourante())
            ->orderBy('j.nom')->addOrderBy('j.prenom')
            ->getQuery()->getResult();
    }
}
