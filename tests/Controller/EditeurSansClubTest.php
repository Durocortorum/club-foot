<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Compte de l'éditeur sans club (app:compte-editeur) : mot de passe par « Mot de passe oublié », connexion vers la
 * page Éditeur, aucune page de club, invisible dans les listes d'utilisateurs des clubs.
 */
class EditeurSansClubTest extends WebTestCase
{
    protected function tearDown(): void
    {
        static::getContainer()->get('doctrine')->getConnection()->executeStatement("DELETE FROM utilisateur WHERE email = 'editeur@exemple.test'");
        parent::tearDown();
    }

    public function testParcours(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->persist((new Utilisateur())->setEmail('editeur@exemple.test')->setPrenom('Éditeur')->setNom('Club Foot')->setRolesAttribues([]));
        $em->flush();

        // Lien par e-mail, puis choix du mot de passe.
        $crawler = $client->request('GET', '/mot-de-passe-oublie');
        $client->enableProfiler();
        $client->submit($crawler->selectButton('Recevoir le lien')->form(['email' => 'editeur@exemple.test']));
        $mails = $client->getProfile()->getCollector('mailer')->getEvents()->getMessages();
        self::assertCount(1, $mails);
        preg_match('#/mot-de-passe/[^"\s<]+#', $mails[0]->getHtmlBody(), $m);
        $crawler = $client->request('GET', $m[0]);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form')->form();
        $champs = array_values(array_filter(array_keys($form->all()), fn ($n) => str_contains($n, 'motDePasse')));
        $client->submit($form, [$champs[0] => 'editeur-solide-2026', $champs[1] => 'editeur-solide-2026']);

        // Connecté : l'accueil mène à la page Éditeur ; les pages de club sont refusées.
        $client->request('GET', '/');
        self::assertResponseRedirects('/editeur');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Éditeur');
        foreach (['/joueurs', '/espace', '/abonnement'] as $page) {
            $client->request('GET', $page);
            self::assertTrue($client->getResponse()->isForbidden() || $client->getResponse()->isRedirect(), $page);
        }
        $client->request('GET', '/joueurs');
        self::assertResponseStatusCodeSame(403);

        // Codes d'essai : création, modification, suppression.
        $crawler = $client->request('GET', '/editeur');
        $client->submit($crawler->selectButton('Créer le code')->form(['code' => 'test-modif', 'jours' => '20']));
        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Enregistrer')->form(['jours' => '45', 'max' => '3', 'note' => 'salon']));
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'TEST-MODIF');
        self::assertSelectorTextContains('.code-essai', '45 jours');
        self::assertSelectorTextContains('.code-essai', '0 / 3');
        $client->submit($crawler->selectButton('Supprimer ce code')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'supprimé');
        self::assertSelectorNotExists('.code-essai');
    }
}
