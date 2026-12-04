<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\Seance;
use App\Entity\Utilisateur;
use App\Service\AssistantEntraineur;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Assistant entraîneur : la phrase de l'éducateur part à l'IA (ici une réponse simulée, aucun appel réel) ; la séance
 * reprend ses thèmes, sa durée et son nombre de joueurs, avec l'exercice sur mesure (consignes, schéma nettoyé).
 */
class AssistantEntraineurTest extends WebTestCase
{
    private ?int $clubId = null;

    protected function tearDown(): void
    {
        if ($this->clubId) {
            $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
            $connexion->executeStatement('DELETE FROM seance WHERE categorie_id IN (SELECT id FROM categorie WHERE club_id = ?)', [$this->clubId]);
            $connexion->executeStatement('DELETE FROM club WHERE id = ?', [$this->clubId]);
        }
        parent::tearDown();
    }

    public function testExerciceSurMesure(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $envois = [];
        $reponseIa = [
            'themes' => ['fixation', 'ailes', 'inconnu'],
            'duree_seance' => 80,
            'joueurs' => 14,
            'objectif' => 'Fixer pour libérer le côté gauche',
            'exercice' => [
                'titre' => 'Fixer et donner côté gauche, 3 contre 2',
                'duree' => 20,
                'organisation' => 'Couloir gauche de 30 × 20 m, 3 attaquants contre 2 défenseurs, un mini-but.',
                'deroulement' => 'Le porteur attire un défenseur puis donne au partenaire libre.',
                'variantes' => 'Ajouter un défenseur qui revient.',
                'points_cles' => 'Conduire droit sur le défenseur ; passer au bon moment.',
                'schema' => [
                    ['t' => 'joueur', 'x' => 10, 'y' => 20, 'c' => 'rouge', 'n' => '1'],
                    ['t' => 'joueur', 'x' => 500, 'y' => -3, 'c' => 'violet'],
                    ['t' => 'fleche', 'x1' => 10, 'y1' => 20, 'x2' => 25, 'y2' => 12, 's' => 'passe'],
                    ['t' => 'pirate', 'x' => 1, 'y' => 1],
                ],
            ],
        ];
        $panne = false;
        $mock = new MockHttpClient(function (string $methode, string $url, array $options) use (&$envois, &$panne, $reponseIa) {
            $envois[] = ['url' => $url, 'corps' => $options['body'] ?? ''];
            if ($panne) {
                return new MockResponse('', ['http_code' => 503]);
            }

            return new MockResponse(json_encode(['choices' => [['message' => ['content' => json_encode($reponseIa)]]]]));
        });
        static::getContainer()->set(AssistantEntraineur::class, new AssistantEntraineur($mock, new ArrayAdapter(), new NullLogger(), 'cle-de-test', 'gemini'));

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(4));
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Test')->setPrenom('Coach');
        $club = (new Club())->setNom("Club Test $id");
        static::getContainer()->get(CreationClub::class)->creer($club, $admin, 'motdepasse-admin');
        $this->clubId = $club->getId();
        $u15 = $em->getRepository(Categorie::class)->findOneBy(['club' => $club, 'nom' => 'U15']);
        $client->loginUser($admin);

        // Phrase vide : on la demande, sans appeler l'IA.
        $crawler = $client->request('GET', '/entrainements/automatique');
        self::assertSelectorTextContains('.gen-assistant', 'Assistant entraîneur');
        $client->submit($crawler->selectButton('Générer avec l\'assistant')->form(), ['categorie' => $u15->getId(), 'date' => '2026-12-04']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.gen-assistant', 'Décrivez ce que vous voulez travailler');
        self::assertCount(0, $envois);

        // La demande : thèmes, durée (80 → 75), joueurs et exercice sur mesure repris ; aucun thème coché à la main.
        $form = $client->getCrawler()->selectButton('Générer avec l\'assistant')->form();
        $client->submit($form, ['categorie' => $u15->getId(), 'date' => '2026-12-04',
            'demande' => 'Je veux un exercice pour travailler la fixation côté gauche avec 14 joueurs et une durée de 20 minutes.']);
        self::assertResponseRedirects();
        self::assertCount(1, $envois);
        self::assertStringContainsString('generativelanguage.googleapis.com', $envois[0]['url']);
        self::assertSame('gemini-flash-latest', json_decode($envois[0]['corps'], true)['model']);
        $messages = json_decode($envois[0]['corps'], true)['messages'];
        self::assertStringContainsString('fixation côté gauche', $messages[1]['content']);
        self::assertStringNotContainsString('Coach', $envois[0]['corps']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Fixer et donner côté gauche');

        $em->clear();
        $seance = $em->getRepository(Seance::class)->findOneBy(['categorie' => $u15->getId()]);
        self::assertSame('Jeu sur les ailes, Travail de fixation', $seance->getTheme());
        self::assertSame(75, array_sum(array_map(fn ($e) => $e->getDuree(), $seance->getExercices()->toArray())));
        $surMesure = current(array_filter($seance->getExercices()->toArray(), fn ($e) => str_starts_with($e->getTitre(), 'Fixer et donner')));
        self::assertSame(20, $surMesure->getDuree());
        self::assertStringContainsString('Points clés : Conduire droit sur le défenseur', $surMesure->getConsignes());
        // Schéma nettoyé : objet inconnu retiré, position ramenée sur le terrain, couleur inconnue remplacée.
        $objets = $surMesure->getSchema()['objets'];
        self::assertCount(3, $objets);
        self::assertEquals(['t' => 'joueur', 'x' => 59, 'y' => 1, 'c' => 'rouge', 'n' => ''], $objets[1]);
        self::assertStringContainsString('14 joueurs', (string) $seance->getObjectifs());

        // Phrase courte, sans équipe choisie : l'équipe est lue dans la phrase, la séance est faite sans IA.
        $connexion = $em->getConnection();
        $connexion->executeStatement('DELETE FROM seance WHERE categorie_id = ?', [$u15->getId()]);
        $u13 = $em->getRepository(Categorie::class)->findOneBy(['club' => $club->getId(), 'nom' => 'U13']);
        $crawler = $client->request('GET', '/entrainements/automatique');
        $client->submit($crawler->selectButton('Générer avec l\'assistant')->form(), ['categorie' => '', 'date' => '2026-12-05', 'demande' => 'Conduite de balle U13']);
        self::assertResponseRedirects();
        self::assertCount(1, $envois, 'pas d\'appel à l\'IA');
        $em->clear();
        $seance = $em->getRepository(Seance::class)->findOneBy(['categorie' => $u13->getId()]);
        self::assertSame('Conduite et dribble', $seance->getTheme());

        // Sur téléphone (écran étroit), on arrive directement sur la séance créée.
        $crawler = $client->request('GET', '/entrainements/automatique');
        $client->submit($crawler->selectButton('Générer avec l\'assistant')->form(), ['categorie' => '', 'date' => '2026-12-07', 'demande' => 'Conduite de balle U13', 'ecran' => 'etroit']);
        $em->clear();
        $seance = $em->getRepository(Seance::class)->findOneBy(['categorie' => $u13->getId(), 'date' => new \DateTimeImmutable('2026-12-07')]);
        self::assertResponseRedirects('/entrainements/' . $seance->getId() . '?arrivee=1');
        $client->followRedirect();
        self::assertSelectorExists('.exercice[data-controller=arrivee]');
        self::assertSelectorTextNotContains('.flash-succes', 'Ouvrez-la');

        // L'IA ne répond pas : les mots de la phrase servent quand même, avec un message.
        $panne = true;
        $crawler = $client->request('GET', '/entrainements/automatique');
        $client->submit($crawler->selectButton('Générer avec l\'assistant')->form(), ['categorie' => $u15->getId(), 'date' => '2026-12-06',
            'demande' => 'Je voudrais travailler la vivacité et les appuis avec 12 joueurs pendant 1h30']);
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-info', 'L\'IA ne répond pas');
        $em->clear();
        $seance = $em->getRepository(Seance::class)->findOneBy(['categorie' => $u15->getId(), 'date' => new \DateTimeImmutable('2026-12-06')]);
        self::assertSame('Vivacité et coordination', $seance->getTheme());
        self::assertSame(90, array_sum(array_map(fn ($e) => $e->getDuree(), $seance->getExercices()->toArray())));

        // Ni équipe choisie ni équipe dans la phrase : message à côté du bouton.
        $client->getRequest()->getSession()->remove('equipe_choisie');
        $crawler = $client->request('GET', '/entrainements/automatique');
        $client->submit($crawler->selectButton('Générer avec l\'assistant')->form(), ['categorie' => '', 'demande' => 'passes']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.gen-assistant', 'écrivez-la dans la phrase');
    }
}
