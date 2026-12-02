<?php

namespace App\Tests\Controller;

use App\Entity\Club;
use App\Entity\Utilisateur;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Thème sombre : jaune et bleu nuit par défaut ; l'administrateur change la touche et le fond dans « Apparence »
 * (fond foncé obligatoire), et toutes les pages les reprennent.
 */
class ThemeSombreTest extends WebTestCase
{
    private ?int $clubId = null;

    protected function tearDown(): void
    {
        if ($this->clubId) {
            $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
            foreach (['utilisateur', 'categorie'] as $table) {
                $connexion->executeStatement("DELETE FROM $table WHERE club_id = ?", [$this->clubId]);
            }
            $connexion->executeStatement('DELETE FROM club WHERE id = ?', [$this->clubId]);
        }
        parent::tearDown();
    }

    public function testToucheEtFond(): void
    {
        $client = static::createClient();
        $id = bin2hex(random_bytes(4));
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Test')->setPrenom('Admin');
        $club = (new Club())->setNom("Club Test $id");
        static::getContainer()->get(CreationClub::class)->creer($club, $admin, 'motdepasse-admin');
        $this->clubId = $club->getId();
        $client->loginUser($admin);

        // Par défaut : jaune, texte foncé dessus, bleu nuit.
        $crawler = $client->request('GET', '/');
        $style = $crawler->filter('body')->attr('style');
        self::assertStringContainsString('--accent: #f5c518', $style);
        self::assertStringContainsString('--sur-accent: #1a1a1a', $style);
        self::assertStringContainsString('--fond: #0b1730', $style);
        self::assertStringContainsString('--carte: #1f2a41', $style);

        // Fond trop clair : refusé.
        $crawler = $client->request('GET', '/club');
        $client->submit($crawler->selectButton('Enregistrer')->form(), ['club[couleurFond]' => '#f0f0f0']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Couleur du fond trop claire');
        self::assertSelectorTextContains('form', "Rien n'a été enregistré");

        // Touche verte foncée (texte blanc dessus), fond et cartes vert moyen (assez foncés pour les textes clairs) : appliqués à toutes les pages.
        $crawler = $client->request('GET', '/club');
        $client->submit($crawler->selectButton('Enregistrer')->form(), ['club[couleurAccent]' => '#1e7b3a', 'club[couleurFond]' => '#2c4a3a', 'club[couleurCarte]' => '#3b5e49', 'club[storyNoms]' => 'aucun']);
        $client->followRedirect();
        $style = $client->request('GET', '/')->filter('body')->attr('style');
        self::assertStringContainsString('--accent: #1e7b3a', $style);
        self::assertStringContainsString('--sur-accent: #ffffff', $style);
        self::assertStringContainsString('--fond: #2c4a3a', $style);
        self::assertStringContainsString('--carte: #3b5e49', $style);
        // Stories du Match Live : aucun nom de joueur (numéro du maillot).
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertSame('aucun', static::getContainer()->get(EntityManagerInterface::class)->find(Club::class, $this->clubId)->getStoryNoms());
    }
}
