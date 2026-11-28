<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\Joueur;
use App\Entity\Utilisateur;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Export complet des données d'un club : ZIP de tableaux CSV, sans le médical ni les secrets, sans rien d'un autre club.
 * Deux clubs créés pour le test.
 */
class ExportClubTest extends WebTestCase
{
    /** @var list<int> */
    private array $clubs = [];

    protected function tearDown(): void
    {
        $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ($this->clubs as $id) {
            $connexion->executeStatement('DELETE FROM joueur WHERE club_id = ?', [$id]);
            $connexion->executeStatement('DELETE FROM club WHERE id = ?', [$id]);
        }
        parent::tearDown();
    }

    public function testExportDuClub(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(4));
        $creation = static::getContainer()->get(CreationClub::class);
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Test')->setPrenom('Admin');
        $club = (new Club())->setNom("Club Export $id");
        $creation->creer($club, $admin, 'motdepasse-admin');
        $autreAdmin = (new Utilisateur())->setEmail("autre-$id@exemple.test")->setNom('Autre')->setPrenom('Admin');
        $autre = (new Club())->setNom("Autre Club $id");
        $creation->creer($autre, $autreAdmin, 'motdepasse-autre');
        $this->clubs = [$club->getId(), $autre->getId()];
        $cat = $em->getRepository(Categorie::class)->findOneBy(['club' => $club], ['ordre' => 'ASC']);
        $catAutre = $em->getRepository(Categorie::class)->findOneBy(['club' => $autre], ['ordre' => 'ASC']);
        $em->persist((new Joueur())->setClub($club)->setCategorie($cat)->setNom('Martin')->setPrenom('Léa')->setRenseignementsMedicaux('Asthme')->setNumeroSecu('2120349123456'));
        $em->persist((new Joueur())->setClub($autre)->setCategorie($catAutre)->setNom('Secret')->setPrenom('Paul'));
        $coach = (new Utilisateur())->setClub($club)->setEmail("coach-$id@exemple.test")->setNom('Coach')->setPrenom('Jo')->setRolesAttribues(['ROLE_FORMATION'])->setPassword('x');
        $em->persist($coach);
        $em->flush();

        // Réservé à l'administrateur.
        $client->loginUser($coach);
        $client->request('POST', '/club/export', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($admin);
        $crawler = $client->request('GET', '/club');
        $client->submit($crawler->filter('#donnees form')->form());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('attachment; filename=export-club-export-', $client->getResponse()->headers->get('Content-Disposition'));
        $fichier = tempnam(sys_get_temp_dir(), 'test-export-');
        file_put_contents($fichier, $client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($fichier));
        $joueurs = (string) $zip->getFromName('Joueurs.csv');
        $comptes = (string) $zip->getFromName('Comptes.csv');
        $lisezMoi = (string) $zip->getFromName('LISEZ-MOI.txt');
        $zip->close();
        unlink($fichier);

        self::assertStringContainsString('Léa', $joueurs);
        self::assertStringNotContainsString('Secret', $joueurs, 'rien d\'un autre club');
        self::assertStringNotContainsString('Asthme', $joueurs, 'pas de médical');
        self::assertStringNotContainsString('2120349123456', $joueurs, 'pas de numéro de sécurité sociale');
        self::assertStringContainsString("coach-$id@exemple.test", $comptes);
        self::assertStringNotContainsString('password', $comptes, 'pas de mot de passe chiffré');
        self::assertStringContainsString('données médicales', $lisezMoi);
    }
}
