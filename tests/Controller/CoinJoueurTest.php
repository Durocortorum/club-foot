<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\Dirigeant;
use App\Entity\Joueur;
use App\Entity\PosteOrganigramme;
use App\Entity\Rencontre;
use App\Entity\Utilisateur;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Coin Joueur » : l'éducateur ajoute la vidéo du match et un clip pour un joueur (page du match) ; le joueur les
 * voit dans son espace, avec les contacts du club (organigramme en lecture, message déjà adressé au président).
 */
class CoinJoueurTest extends WebTestCase
{
    private ?int $clubId = null;

    protected function tearDown(): void
    {
        if ($this->clubId) {
            $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
            foreach (['clip_match', 'poste_organigramme', 'dirigeant', 'rencontre', 'utilisateur', 'joueur', 'categorie'] as $table) {
                $connexion->executeStatement("DELETE FROM $table WHERE club_id = ?", [$this->clubId]);
            }
            $connexion->executeStatement('DELETE FROM club WHERE id = ?', [$this->clubId]);
        }
        parent::tearDown();
    }

    public function testVideoEtContacts(): void
    {
        $client = static::createClient();
        $id = bin2hex(random_bytes(4));
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Morel')->setPrenom('Jean');
        $club = (new Club())->setNom("Club Test $id");
        static::getContainer()->get(CreationClub::class)->creer($club, $admin, 'motdepasse-admin');
        $this->clubId = $club->getId();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $seniors = $em->getRepository(Categorie::class)->findOneBy(['club' => $club, 'nom' => 'Seniors'])
            ?? $em->getRepository(Categorie::class)->findOneBy(['club' => $club], ['ordre' => 'DESC']);
        $yanis = (new Joueur())->setClub($club)->setCategorie($seniors)->setNom('Moreau')->setPrenom('Yanis')->setDateNaissance(new \DateTimeImmutable('2000-05-01'));
        $em->persist($yanis);
        $compte = (new Utilisateur())->setClub($club)->setFamille(true)->setEmail("yanis-$id@exemple.test")->setNom('Moreau')->setPrenom('Yanis')->setPassword('x')->addJoueur($yanis);
        $em->persist($compte);
        $match = (new Rencontre())->setClub($club)->setCategorie($seniors)->setDate(new \DateTimeImmutable('yesterday'))
            ->setDomicile("CLUB TEST $id")->setExterieur('FC ADVERSE')->setButsDomicile(2)->setButsExterieur(1);
        $em->persist($match);
        // Organigramme : le président a un compte (même adresse e-mail que sa fiche).
        $fiche = (new Dirigeant())->setClub($club)->setNom('Morel')->setPrenom('Jean')->setEmail("admin-$id@exemple.test");
        $em->persist($fiche);
        $em->flush();
        $em->persist((new PosteOrganigramme())->setClub($club)->setTitre('Président')->setPersonne('dirigeants:' . $fiche->getId()));
        $em->flush();

        // L'éducateur (ici l'administrateur) : lien de la vidéo, puis un clip pour Yanis.
        $client->loginUser($admin);
        $crawler = $client->request('GET', '/matchs/' . $match->getId());
        self::assertSelectorTextContains('#video', 'Vidéo du match');
        $client->submit($crawler->filter('form[action$="/video"]')->form(['video' => 'pas un lien']));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-erreur', 'Lien non reconnu');
        $crawler = $client->request('GET', '/matchs/' . $match->getId());
        $client->submit($crawler->filter('form[action$="/video"]')->form(['video' => 'https://app.veo.co/matches/essai']));
        $crawler = $client->followRedirect();
        $client->submit($crawler->filter('form[action$="/clips"]')->form(['joueur' => $yanis->getId(), 'titre' => '', 'url' => 'https://app.veo.co/clips/1', 'duree' => '03:24']));
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'Clip ajouté pour Yanis');
        self::assertSelectorTextContains('.clips-match', 'Actions de Yanis');

        // Le joueur : « Coin Joueur », vidéo complète et clip, contacts.
        $client->loginUser($compte);
        $crawler = $client->request('GET', '/espace');
        self::assertSelectorTextContains('.coin-joueur h1', 'Coin Joueur');
        self::assertSame('https://app.veo.co/matches/essai', $crawler->filter('.cj-video')->eq(0)->attr('href'));
        self::assertSame('https://app.veo.co/clips/1', $crawler->filter('.cj-video')->eq(1)->attr('href'));
        self::assertSelectorTextContains('.cj-video', 'Voir sur VEO');
        self::assertSelectorTextContains('.cj-videos', '03:24');
        $president = $crawler->filter('.cj-contact')->reduce(fn ($n) => str_contains($n->text(), 'Président'));
        self::assertCount(1, $president);
        self::assertSame('/espace/messages/nouveau?a=' . $admin->getId(), $president->attr('href'));

        // Organigramme en lecture, et message déjà adressé au président.
        $client->request('GET', '/espace/organigramme');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.organigramme', 'Jean MOREL');
        $crawler = $client->request('GET', '/espace/messages/nouveau?a=' . $admin->getId());
        self::assertResponseIsSuccessful();
        self::assertNotNull($crawler->filter('input[name="a[]"][value="' . $admin->getId() . '"][checked]')->getNode(0), 'président coché d\'avance');
    }
}
