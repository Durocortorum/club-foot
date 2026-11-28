<?php

namespace App\Controller;

use App\Entity\Categorie;
use App\Entity\Rencontre;
use App\Entity\Utilisateur;
use App\Repository\CategorieRepository;
use App\Repository\JoueurRepository;
use App\Repository\RencontreRepository;
use App\Security\ActiviteVoter;
use App\Security\JoueurVoter;
use App\Service\ClassementEquipe;
use App\Service\MesEquipes;
use App\Service\ResponsablesMatchs;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page « Équipes » (menu du haut) : une carte par équipe visible (éducateurs, effectif, classement, bilan,
 * prochain match) et des raccourcis vers ses pages ; l'équipe choisie reste retenue d'une page à l'autre.
 */
class EquipeController extends AbstractController
{
    #[Route('/equipes', name: 'app_equipes', methods: ['GET'])]
    public function index(
        CategorieRepository $categories,
        JoueurRepository $joueurs,
        RencontreRepository $rencontres,
        ActiviteVoter $activite,
        JoueurVoter $voter,
        ResponsablesMatchs $responsables,
        ClassementEquipe $classementEquipe,
        MesEquipes $mesEquipes,
    ): Response {
        $secteurs = $activite->secteursMatchs();
        $visibles = null === $secteurs ? $categories->findBy([], ['ordre' => 'ASC', 'nom' => 'ASC'])
            : $categories->findBy(['secteur' => $secteurs ?: ['-']], ['ordre' => 'ASC', 'nom' => 'ASC']);
        /** @var Utilisateur $moi */
        $moi = $this->getUser();
        $miennes = [];
        foreach ($mesEquipes->de($moi) as $e) {
            $miennes[$e['categorie']->getId()] = $e['roles'];
        }
        $saison = Rencontre::saisonDe(new \DateTimeImmutable('today'));
        $modifiables = $voter->secteursModifiables();

        $equipes = [];
        foreach ($visibles as $c) {
            $equipes[] = [
                'categorie' => $c,
                'mes_roles' => $miennes[$c->getId()] ?? [],
                'educateurs' => $responsables->educateursDe($c),
                'effectif' => $joueurs->count(['categorie' => $c, 'ancien' => false]),
                'bilan' => $rencontres->bilan(null, $saison, $c->getId()),
                'classement' => $c->isPlateaux() ? null : $classementEquipe->pourEquipe($c, $saison),
                'prochain' => $this->prochain($rencontres, $c),
                'modifie' => \in_array($c->getSecteur(), $modifiables, true),
            ];
        }
        // Mes équipes d'abord, puis les autres dans l'ordre des catégories.
        usort($equipes, fn (array $a, array $b) => [!$a['mes_roles'], $a['categorie']->getOrdre()] <=> [!$b['mes_roles'], $b['categorie']->getOrdre()]);

        return $this->render('equipe/index.html.twig', ['equipes' => $equipes, 'saison' => $saison]);
    }

    private function prochain(RencontreRepository $rencontres, Categorie $c): ?Rencontre
    {
        return $rencontres->createQueryBuilder('r')
            ->andWhere('r.categorie = :c')->setParameter('c', $c)
            ->andWhere('r.date >= :jour')->setParameter('jour', new \DateTimeImmutable('today'))
            ->orderBy('r.date', 'ASC')->addOrderBy('r.heure', 'ASC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }
}
