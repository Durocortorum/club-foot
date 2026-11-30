<?php

namespace App\Tests\Controller;

use App\Entity\Club;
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
        self::assertSelectorNotExists('li.code-essai:not(.club-editeur)');

        // Clubs : modifier (essai, formule et prix à la main), supprimer en retapant le nom.
        $em = static::getContainer()->get('doctrine')->getManager();
        $club = (new Club())->setNom('FC Éditeur Test')->setEssaiJusquAu(new \DateTimeImmutable('today +10 days'));
        $em->persist($club);
        $em->persist((new Utilisateur())->setClub($club)->setEmail('admin-editeur@exemple.test')->setPrenom('A')->setNom('B')->setRolesAttribues(['ROLE_ADMIN'])->setPassword('x'));
        $em->flush();
        $id = $club->getId();
        $crawler = $client->request('GET', '/editeur');
        $form = $crawler->filter('form[action="/editeur/club/' . $id . '/modifier"]')->form();
        $client->submit($form, ['essai' => (new \DateTimeImmutable('today +40 days'))->format('Y-m-d'), 'formule' => 'club', 'prix' => '25', 'periodicite' => 'saison']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'FC Éditeur Test');
        $em->clear();
        $c = $em->find(Club::class, $id);
        self::assertSame('club', $c->getFormule());
        self::assertSame(25, $c->getPrixMensuel());
        self::assertSame('saison', $c->getPeriodicite());
        self::assertSame((new \DateTimeImmutable('today +40 days'))->format('Y-m-d'), $c->getEssaiJusquAu()->format('Y-m-d'));

        // « Aucune » : l'abonnement est retiré.
        $crawler = $client->request('GET', '/editeur');
        $client->submit($crawler->filter('form[action="/editeur/club/' . $id . '/modifier"]')->form(), ['formule' => '']);
        $em->clear();
        self::assertNull($em->find(Club::class, $id)->getFormule());

        // Suppression : refusée sans le bon nom, faite avec.
        $crawler = $client->request('GET', '/editeur');
        $client->submit($crawler->filter('form[action="/editeur/club/' . $id . '/supprimer"]')->form(), ['confirmation' => 'autre']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-erreur', 'non supprimé');
        $crawler = $client->request('GET', '/editeur');
        $client->submit($crawler->filter('form[action="/editeur/club/' . $id . '/supprimer"]')->form(), ['confirmation' => 'fc éditeur test']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'supprimé');
        $em->clear();
        self::assertNull($em->find(Club::class, $id));
        self::assertNull($em->getRepository(Utilisateur::class)->findOneBy(['email' => 'admin-editeur@exemple.test']));
    }
}
