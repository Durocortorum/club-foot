<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\Joueur;
use App\Entity\Utilisateur;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Changer les droits d'une personne connectée ne la déconnecte pas : ses nouveaux droits s'appliquent dès la page
 * suivante. Un nouveau mot de passe, lui, ferme la session. Club créé pour le test, supprimé à la fin.
 */
class DroitsSansDeconnexionTest extends WebTestCase
{
    private ?int $clubId = null;

    protected function tearDown(): void
    {
        if ($this->clubId) {
            $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
            foreach (['joueur', 'club'] as $table) {
                $connexion->executeStatement("DELETE FROM $table WHERE " . ('club' === $table ? 'id' : 'club_id') . ' = ?', [$this->clubId]);
            }
        }
        parent::tearDown();
    }

    public function testNouveauxDroitsSansReconnexion(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $id = bin2hex(random_bytes(4));
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Test')->setPrenom('Admin');
        $club = (new Club())->setNom("Club Test $id");
        static::getContainer()->get(CreationClub::class)->creer($club, $admin, 'motdepasse-admin');
        $this->clubId = $club->getId();
        $u15 = $em->getRepository(Categorie::class)->findOneBy(['club' => $club, 'nom' => 'U15']);
        $joueur = (new Joueur())->setClub($club)->setCategorie($u15)->setNom('Martin')->setPrenom('Léa');
        $coach = (new Utilisateur())->setClub($club)->setEmail("coach-$id@exemple.test")->setNom('Coach')->setPrenom('Paul')->setRolesAttribues(['ROLE_ELITE']);
        $coach->setPassword($hasher->hashPassword($coach, 'secret-coach'));
        $em->persist($joueur);
        $em->persist($coach);
        $em->flush();

        // Connexion par le formulaire (vraie session).
        $crawler = $client->request('GET', '/connexion');
        $client->submit($crawler->selectButton('Se connecter')->form(), ['email' => "coach-$id@exemple.test", 'mot_de_passe' => 'secret-coach']);
        $client->request('GET', '/joueurs/' . $joueur->getId());
        self::assertResponseStatusCodeSame(403, 'pas encore le droit sur la Préformation');

        // L'administrateur lui donne « voir » la Préformation : il reste connecté et voit la fiche aussitôt.
        $em->getRepository(Utilisateur::class)->find($coach->getId())->setRolesAttribues(['ROLE_ELITE', 'ROLE_PREFORMATION_LECTURE']);
        $em->flush();
        $client->request('GET', '/joueurs/' . $joueur->getId());
        self::assertResponseIsSuccessful();
        $client->request('GET', '/joueurs/' . $joueur->getId() . '/modifier');
        self::assertResponseStatusCodeSame(403, 'voir seulement');

        // Droit retiré : toujours connecté, la fiche est de nouveau refusée.
        $em->getRepository(Utilisateur::class)->find($coach->getId())->setRolesAttribues(['ROLE_ELITE']);
        $em->flush();
        $client->request('GET', '/joueurs/' . $joueur->getId());
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/');
        self::assertResponseIsSuccessful('toujours connecté');

        // Nouveau mot de passe (changé ailleurs) : la session est fermée.
        $compte = $em->getRepository(Utilisateur::class)->find($coach->getId());
        $compte->setPassword($hasher->hashPassword($compte, 'autre-secret'));
        $em->flush();
        $client->request('GET', '/');
        self::assertResponseRedirects();
        self::assertStringContainsString('/connexion', $client->getResponse()->headers->get('Location'));
    }
}
