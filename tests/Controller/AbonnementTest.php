<?php

namespace App\Tests\Controller;

use App\Entity\Club;
use App\Entity\CodeEssai;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Abonnement : essai gratuit à l'inscription, code d'essai (jours en plus, nombre limité), choix de la formule et des
 * options avec le prix, validation (e-mails), page Éditeur réservée. Clubs créés pour le test, supprimés à la fin.
 */
class AbonnementTest extends WebTestCase
{
    /** @var list<string> */
    private array $clubs = [];
    private ?string $code = null;

    protected function tearDown(): void
    {
        $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ($this->clubs as $nom) {
            $id = $connexion->fetchOne('SELECT id FROM club WHERE nom = ?', [$nom]);
            if ($id) {
                foreach (['utilisateur', 'categorie'] as $table) {
                    $connexion->executeStatement("DELETE FROM $table WHERE club_id = ?", [$id]);
                }
                $connexion->executeStatement('DELETE FROM club WHERE id = ?', [$id]);
            }
        }
        if ($this->code) {
            $connexion->executeStatement('DELETE FROM code_essai WHERE code = ?', [$this->code]);
        }
        $connexion->executeStatement("DELETE FROM utilisateur WHERE email LIKE 'editeur@exemple.test'");
        parent::tearDown();
    }

    private function inscrire($client, string $nom, string $email, string $code = ''): void
    {
        $this->clubs[] = $nom;
        $crawler = $client->request('GET', '/inscription');
        $client->submit($crawler->selectButton('Créer mon club')->form([
            'inscription[club]' => $nom, 'inscription[prenom]' => 'Paul', 'inscription[nom]' => 'Président', 'inscription[email]' => $email,
            'inscription[motDePasse][first]' => 'motdepasse-solide', 'inscription[motDePasse][second]' => 'motdepasse-solide',
            'inscription[codeEssai]' => $code, 'inscription[conditions]' => true,
        ]));
    }

    public function testEssaiCodeEtAbonnement(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(3));
        $this->code = strtoupper("TEST-$id");
        $em->persist((new CodeEssai($this->code, 60))->setUtilisationsMax(1));
        $em->flush();

        // Inscription avec le code : 30 jours d'essai + 60 jours du code.
        $this->inscrire($client, "FC Abo $id", "abo-$id@exemple.test", strtolower($this->code));
        self::assertResponseRedirects('/');
        $club = $em->getRepository(Club::class)->findOneBy(['nom' => "FC Abo $id"]);
        self::assertSame((new \DateTimeImmutable('today +90 days'))->format('Y-m-d'), $club->getEssaiJusquAu()->format('Y-m-d'));
        self::assertSame($this->code, $club->getCodeEssai());
        $client->followRedirect();
        $accueil = $client->getCrawler()->filter('main')->text();
        self::assertStringContainsString('Code d\'essai appliqué', $accueil);
        self::assertStringContainsString('Essai gratuit jusqu\'au', $accueil, 'bandeau d\'essai sur l\'accueil');

        // Abonnement : formule Club, options Boutique (déjà comprise, gratuite) et Direct (+ 10 €), à la saison.
        $crawler = $client->request('GET', '/abonnement');
        self::assertSelectorTextContains('.abonnement-etat', 'Essai gratuit');
        $form = $crawler->selectButton('Valider mon abonnement')->form();
        $client->submit($form, ['formule' => 'club', 'options' => ['boutique', 'direct'], 'periodicite' => 'saison']);
        self::assertSelectorTextContains('.flash-erreur', 'conditions générales');
        $form = $client->getCrawler()->selectButton('Valider mon abonnement')->form();
        $form['accord']->tick();
        $client->submit($form, ['formule' => 'club', 'options' => ['boutique', 'direct'], 'periodicite' => 'saison']);
        self::assertEmailCount(2, null, 'à l\'éditeur et au club');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'Club, 40 € par mois (400 € la saison)');
        $em->clear();
        $club = $em->getRepository(Club::class)->findOneBy(['nom' => "FC Abo $id"]);
        self::assertSame(['club', ['direct'], 'saison', 40], [$club->getFormule(), $club->getOptionsAbonnement(), $club->getPeriodicite(), $club->getPrixMensuel()]);
        self::assertFalse($club->isEnEssai(), 'abonné : plus en essai');

        // Formule impossible pour ce club (École de foot sans école de foot) : refusée.
        $crawler = $client->request('GET', '/abonnement');
        self::assertCount(1, $crawler->filter('input[name="formule"][value="ecole"][disabled]'));

        // Le code ne servait qu'une fois : refusé pour un second club, qui garde ses 30 jours.
        $client->restart();
        $this->inscrire($client, "FC Abo2 $id", "abo2-$id@exemple.test", $this->code);
        $em->clear();
        $club2 = $em->getRepository(Club::class)->findOneBy(['nom' => "FC Abo2 $id"]);
        self::assertSame((new \DateTimeImmutable('today +30 days'))->format('Y-m-d'), $club2->getEssaiJusquAu()->format('Y-m-d'));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-erreur', 'nombre de fois prévu');

        // Page Éditeur : refusée à un administrateur de club, ouverte au compte éditeur (EDITEUR_EMAILS), même compte famille.
        $client->request('GET', '/editeur');
        self::assertResponseStatusCodeSame(403);
        $editeur = (new Utilisateur())->setClub($club2)->setEmail('editeur@exemple.test')->setNom('Éditeur')->setPrenom('Michel')->setFamille(true)->setPassword('x'); // compte famille, comme en ligne
        $em->persist($editeur);
        $em->flush();
        $client->loginUser($editeur);
        $crawler = $client->request('GET', '/editeur');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $this->code);
        self::assertSelectorTextContains('main', "FC Abo $id");
        $client->submit($crawler->selectButton('Créer le code')->form(['code' => "nico $id", 'jours' => '45']));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', strtoupper("NICO$id"));
        $em->getConnection()->executeStatement('DELETE FROM code_essai WHERE code = ?', [strtoupper("NICO$id")]);
    }
}
