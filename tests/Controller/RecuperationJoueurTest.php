<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\DemandeRecuperation;
use App\Entity\HistoriqueExterne;
use App\Entity\Joueur;
use App\Entity\Participation;
use App\Entity\Rencontre;
use App\Entity\ResultatTest;
use App\Entity\TypeTest;
use App\Entity\Utilisateur;
use App\Service\ClubCourant;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Récupérer l'historique d'un joueur venu d'un autre club de l'application : rien sans l'accord de la famille
 * (lien par e-mail) ou, sans adresse, de l'ancien club ; jamais le médical. Deux clubs créés pour le test.
 */
class RecuperationJoueurTest extends WebTestCase
{
    /** @var list<int> */
    private array $clubs = [];

    protected function tearDown(): void
    {
        $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ($this->clubs as $id) {
            foreach (['rencontre', 'joueur', 'club'] as $table) {
                $connexion->executeStatement("DELETE FROM $table WHERE " . ('club' === $table ? 'id' : 'club_id') . ' = ?', [$id]);
            }
        }
        parent::tearDown();
    }

    public function testAccordDeLaFamillePuisDeLAncienClub(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(4));
        $creation = static::getContainer()->get(CreationClub::class);
        $adminA = (new Utilisateur())->setEmail("a-$id@exemple.test")->setNom('Ancien')->setPrenom('Admin');
        $clubA = (new Club())->setNom("Ancien Club $id");
        $creation->creer($clubA, $adminA, 'motdepasse-a');
        $adminB = (new Utilisateur())->setEmail("b-$id@exemple.test")->setNom('Nouveau')->setPrenom('Admin');
        $clubB = (new Club())->setNom("Nouveau Club $id");
        $creation->creer($clubB, $adminB, 'motdepasse-b');
        $this->clubs = [$clubA->getId(), $clubB->getId()];
        $catA = $em->getRepository(Categorie::class)->findOneBy(['club' => $clubA, 'nom' => 'U15']);
        $catB = $em->getRepository(Categorie::class)->findOneBy(['club' => $clubB, 'nom' => 'U15']);

        // Ancien club : Léa, sa licence, un match joué, un test, des renseignements médicaux.
        $leaA = (new Joueur())->setClub($clubA)->setCategorie($catA)->setNom('Martin')->setPrenom('Léa')->setLicence("L$id")
            ->setDateNaissance(new \DateTimeImmutable('2012-03-04'))->setPoste('Milieu')->setVille('Ancienne-Ville')->setRenseignementsMedicaux('Asthme');
        $match = (new Rencontre())->setClub($clubA)->setCategorie($catA)->setDate(new \DateTimeImmutable('-20 days'))->setHeure('15h00')
            ->setDomicile("ANCIEN CLUB $id")->setExterieur('Adversaire FC')->setButsDomicile(2)->setButsExterieur(1);
        $match->addParticipation((new Participation())->setClub($clubA)->setJoueur($leaA)->setTempsJeu(70)->setNote(7.5));
        $type = (new TypeTest())->setClub($clubA)->setCode("vma$id")->setNom('VMA')->setFamille('Endurance')->setUnite('km/h');
        foreach ([$leaA, $match, $type, (new ResultatTest($leaA, $type, new \DateTimeImmutable('-10 days'), 14.5))->setClub($clubA)] as $o) {
            $em->persist($o);
        }
        // Nouveau club : Léa arrive, même licence, l'adresse de sa mère.
        $leaB = (new Joueur())->setClub($clubB)->setCategorie($catB)->setNom('Martin')->setPrenom('Léa')->setLicence("L$id")->setEmailParent1("maman-$id@exemple.test");
        $em->persist($leaB);
        // Tom : même nom, prénom et date de naissance (sans licence), et pas d'adresse e-mail dans le nouveau club.
        $tomA = (new Joueur())->setClub($clubA)->setCategorie($catA)->setNom('Durand')->setPrenom('Tom')->setDateNaissance(new \DateTimeImmutable('2011-01-02'));
        $tomB = (new Joueur())->setClub($clubB)->setCategorie($catB)->setNom('DURAND')->setPrenom('tom')->setDateNaissance(new \DateTimeImmutable('2011-01-02'));
        $em->persist($tomA);
        $em->persist($tomB);
        $em->flush();

        // Le nouveau club voit qu'un historique existe, sans savoir où ni quoi.
        $client->loginUser($adminB);
        $crawler = $client->request('GET', '/joueurs/' . $leaB->getId());
        self::assertSelectorExists('#recuperation form[action$="/recuperation"]');
        self::assertStringNotContainsString("Ancien Club $id", $client->getResponse()->getContent());
        $client->submit($crawler->filter('#recuperation form')->form());
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'to', "maman-$id@exemple.test");
        preg_match('#/recuperation/[0-9a-f]{48}#', $email->getHtmlBody(), $m);
        $lien = $m[0];
        $client->followRedirect();
        self::assertSelectorTextContains('#recuperation', 'en attente de l\'accord de la famille');

        // La famille ouvre le lien, sans compte, et accepte (avec les coordonnées).
        $client->restart();
        $crawler = $client->request('GET', $lien);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Léa');
        $form = $crawler->selectButton('✓ J\'accepte')->form();
        $form['coordonnees']->tick();
        $client->submit($form);
        self::assertSelectorTextContains('h1', 'Merci');
        $client->request('GET', $lien);
        self::assertResponseStatusCodeSame(410, 'le lien ne sert qu\'une fois');

        // Copié : saison, test, naissance, poste, coordonnées ; jamais le médical, ni la note du match.
        $em->clear();
        $leaB = $em->find(Joueur::class, $leaB->getId());
        self::assertSame('2012-03-04', $leaB->getDateNaissance()?->format('Y-m-d'));
        self::assertSame('Milieu', $leaB->getPoste());
        self::assertSame('Ancienne-Ville', $leaB->getVille());
        self::assertNull($leaB->getRenseignementsMedicaux());
        $historique = $em->getRepository(HistoriqueExterne::class)->findBy(['joueur' => $leaB]);
        self::assertCount(1, $historique);
        self::assertSame([1, 70, "Ancien Club $id", 'U15'], [$historique[0]->getMatchs(), $historique[0]->getMinutes(), $historique[0]->getClubOrigine(), $historique[0]->getCategorie()]);
        $tests = $em->getRepository(ResultatTest::class)->findBy(['joueur' => $leaB]);
        self::assertCount(1, $tests);
        self::assertSame([14.5, $clubB->getId()], [$tests[0]->getValeur(), $tests[0]->getTest()->getClub()->getId()]);
        // Ancien club : rien supprimé, Léa passe en ancienne joueuse avec une note (lecture hors filtre du club).
        $em->getFilters()->isEnabled('club') && $em->getFilters()->disable('club');
        $leaA = $em->find(Joueur::class, $leaA->getId());
        self::assertTrue($leaA->isAncien());
        self::assertStringContainsString("Nouveau Club $id", (string) $leaA->getMemo());
        $client->loginUser($em->find(Utilisateur::class, $adminB->getId()));
        $client->request('GET', '/joueurs/' . $leaB->getId());
        self::assertSelectorTextContains('#historique-externe', "Ancien Club $id");

        // Sans adresse e-mail : l'ancien club valide, en confirmant l'accord de la famille.
        $crawler = $client->request('GET', '/joueurs/' . $tomB->getId());
        $client->submit($crawler->filter('#recuperation form')->form());
        self::assertSame(DemandeRecuperation::ATTENTE_CLUB, $em->getRepository(DemandeRecuperation::class)->findOneBy(['joueur' => $tomB->getId()])->getStatut());

        $client->loginUser($em->find(Utilisateur::class, $adminA->getId()));
        $client->request('GET', '/');
        self::assertSelectorTextContains('.flash-info', 'demande l\'historique');
        $crawler = $client->request('GET', '/recuperations');
        self::assertSelectorTextContains('main', "Nouveau Club $id");
        $client->submit($crawler->selectButton('Transmettre l\'historique')->form());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-erreur', 'accord de la famille');
        $form = $client->getCrawler()->selectButton('Transmettre l\'historique')->form();
        $form['accord_famille']->tick();
        $client->submit($form);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'transmis');
        $em->clear();
        self::assertSame(DemandeRecuperation::ACCEPTEE, $em->getRepository(DemandeRecuperation::class)->findOneBy(['joueur' => $tomB->getId()])->getStatut());
        $em->getFilters()->isEnabled('club') && $em->getFilters()->disable('club');
        self::assertTrue($em->find(Joueur::class, $tomA->getId())->isAncien());

        // Un autre club ne voit pas ces demandes.
        $client->loginUser($em->find(Utilisateur::class, $adminB->getId()));
        $client->request('GET', '/recuperations');
        self::assertSelectorTextContains('main', 'Aucune demande');
    }
}
