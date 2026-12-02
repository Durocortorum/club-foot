<?php

namespace App\Tests\Controller;

use App\Entity\Club;
use App\Entity\Utilisateur;
use App\Service\CreationClub;
use App\Service\ImportClassement;
use App\Service\ImportMatchs;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Import depuis la FFF : la page du bouton « ➜ Club Foot », et la lecture par les imports existants
 * du texte que produit ce bouton (calendrier : un bloc par match ; classement : une ligne par équipe).
 */
class ImportFffTest extends WebTestCase
{
    private ?int $clubId = null;

    protected function tearDown(): void
    {
        if ($this->clubId) {
            $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
            $connexion->executeStatement('DELETE FROM utilisateur WHERE club_id = ?', [$this->clubId]);
            $connexion->executeStatement('DELETE FROM rencontre WHERE club_id = ?', [$this->clubId]);
            $connexion->executeStatement('DELETE FROM categorie WHERE club_id = ?', [$this->clubId]);
            $connexion->executeStatement('DELETE FROM club WHERE id = ?', [$this->clubId]);
        }
        parent::tearDown();
    }

    public function testPageDuBouton(): void
    {
        $client = static::createClient();
        $id = bin2hex(random_bytes(4));
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Test')->setPrenom('Admin');
        $club = (new Club())->setNom("Club Test $id");
        static::getContainer()->get(CreationClub::class)->creer($club, $admin, 'motdepasse-admin');
        $this->clubId = $club->getId();

        $client->loginUser($admin);
        $crawler = $client->request('GET', '/matchs/importer');
        $crawler = $client->click($crawler->selectLink('➜ Importer en un clic depuis la FFF')->link());
        self::assertResponseIsSuccessful();
        $lien = $crawler->filter('a.bouton-favori')->attr('href');
        self::assertStringStartsWith('javascript:', $lien);
        $code = rawurldecode(substr($lien, \strlen('javascript:')));
        self::assertStringContainsString('innerText', $code, 'lit toute la page');
        self::assertStringContainsString('scrollTo', $code, 'fait défiler la page jusqu\x27en bas');
        self::assertStringContainsString('/import-fff', $code, 'le bouton ouvre cette page');
        self::assertStringNotContainsString("\n", $code, 'sur une seule ligne');
        // Formulaire prêt pour les deux imports (jetons des deux formulaires).
        self::assertNotEmpty($crawler->filter('input[data-calendrier]')->attr('data-calendrier'));
        self::assertNotEmpty($crawler->filter('input[data-classement]')->attr('data-classement'));
        self::assertNotEmpty($crawler->filter('input[data-page]')->attr('data-page'), 'jeton de l\x27import unique');
        self::assertSelectorNotExists('.equipes-fff', 'aucune équipe encore importée');
        // Sur téléphone : bouton pour copier le code, à coller comme adresse d'un favori.
        self::assertSelectorExists('.fff-telephone button[data-action="import-fff#copierCode"]');
        self::assertSelectorExists('a.bouton-favori[data-import-fff-target="favori"]');

        // Équipe déjà importée une fois : un bouton à son nom ouvre sa page Saison sur la FFF (sur les deux pages d'import).
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $equipe = $em->getRepository(\App\Entity\Categorie::class)->findOneBy(['club' => $club]);
        $page = 'https://epreuves.fff.fr/competition/club/1/equipe/2/saison';
        $equipe->setPageFffCalendrier($page);
        $em->flush();
        foreach (['/import-fff', '/matchs/importer'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertSame($page, $crawler->filter('.equipes-fff a')->selectLink($equipe->getNom())->attr('href'), $url);
        }
    }

    /**
     * Réimport depuis la FFF : les scores arrivés depuis sont ajoutés aux matchs déjà enregistrés ; la page FFF de
     * l'équipe est retenue, et l'accueil rappelle les scores manquants avec un lien vers elle.
     */
    public function testScoresAjoutesEtRappel(): void
    {
        $client = static::createClient();
        $id = bin2hex(random_bytes(4));
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Test')->setPrenom('Admin');
        $club = (new Club())->setNom("Club Test $id");
        static::getContainer()->get(CreationClub::class)->creer($club, $admin, 'motdepasse-admin');
        $this->clubId = $club->getId();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $categorie = $em->getRepository(\App\Entity\Categorie::class)->findOneBy(['club' => $club, 'nom' => 'U17']);
        $page = 'https://epreuves.fff.fr/competition/club/1-test/equipe/2026_1_U17_1/saison';
        $j1 = (new \DateTimeImmutable('today -10 days'))->format('d/m/Y');
        $j2 = (new \DateTimeImmutable('today -3 days'))->format('d/m/Y');
        $calendrier = fn (string $milieu) => implode("\n\n", [
            "$j1 - 15h00\nCHAMPIONNAT U17 D1 Journée 1\nFC ALPHA\n1 - 2\nREIMS U17",
            "$j2 - 15h00\nCHAMPIONNAT U17 D1 Journée 2\nREIMS U17\n$milieu\nFC BETA",
        ]);
        $client->loginUser($admin);
        $envoyer = function (string $texte, string $action, array $plus = []) use ($client, $categorie, $page) {
            $crawler = $client->request('GET', '/matchs/importer');
            $client->request('POST', '/matchs/importer', [
                '_token' => $crawler->filter('form input[name="_token"]')->first()->attr('value'),
                'texte' => $texte, 'action' => $action, 'categorie' => $categorie->getId(), 'competition' => 'Championnat',
                'scores' => '1', 'saison' => '', 'fff_src' => $page,
            ] + $plus);
        };

        // Premier import : le 2e match n'a pas encore de score.
        $envoyer($calendrier('15:00'), 'importer', ['lignes' => ['0', '1']]);
        $em->clear();
        $categorie = $em->find(\App\Entity\Categorie::class, $categorie->getId());
        self::assertSame($page, $categorie->getPageFffCalendrier());
        self::assertNotNull($categorie->getResultatsMisAJourLe());
        $matchs = $em->getRepository(\App\Entity\Rencontre::class)->findBy(['categorie' => $categorie], ['date' => 'ASC']);
        self::assertCount(2, $matchs);
        self::assertNull($matchs[1]->getButsDomicile());

        // Accueil : rappel du score manquant, avec la page FFF.
        $crawler = $client->request('GET', '/');
        self::assertSelectorTextContains('.maj-fff', 'U17');
        self::assertSelectorTextContains('.maj-fff', '1 score manquant');
        self::assertSame($page, $crawler->filter('.maj-fff a[target="_blank"]')->attr('href'));
        self::assertStringContainsString('/championnat?categorie=' . $categorie->getId(), $crawler->filter('.maj-fff a.principal')->attr('href'));

        // Réimport : le score arrivé depuis est proposé, puis ajouté.
        $envoyer($calendrier('2 - 1'), 'analyser');
        self::assertSelectorTextContains('#apercu', 'score à ajouter');
        $envoyer($calendrier('2 - 1'), 'importer', ['scores_maj' => ['1']]);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', '1 score ajouté');
        $em->clear();
        $match = $em->find(\App\Entity\Rencontre::class, $matchs[1]->getId());
        self::assertSame([2, 1], [$match->getButsDomicile(), $match->getButsExterieur()]);
        $client->request('GET', '/');
        self::assertSelectorNotExists('.maj-fff');

        // Adresses des pages FFF enregistrées une fois dans la page Championnat : boutons « Ouvrir la page… ».
        $poule = 'https://epreuves.fff.fr/competition/engagement/123-u17-d1/phase/1/1/resultats-et-calendrier';
        $crawler = $client->request('GET', '/championnat?categorie=' . $categorie->getId());
        $client->submit($crawler->selectButton('Enregistrer les adresses')->form(['page_saison' => $page, 'page_poule' => 'https://exemple.test/autre']));
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.flash-erreur', 'page poule');
        $client->submit($crawler->selectButton('Enregistrer les adresses')->form(['page_saison' => $page, 'page_poule' => $poule]));
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'Adresses FFF');
        self::assertSame($page, $crawler->filter('.pages-fff-liens a')->eq(0)->attr('href'));
        self::assertSame($poule, $crawler->filter('.pages-fff-liens a')->eq(1)->attr('href'));
        self::assertNotNull($crawler->filter('#importer details[open]')->getNode(0), 'case d\'import ouverte');

        // Page lue par le bouton : envoyée à l'import unique avec son adresse, retenue (page de la poule ici).
        $autrePoule = 'https://epreuves.fff.fr/competition/engagement/999-u17/phase/1/2/resultats-et-calendrier';
        $client->request('POST', '/championnat/importer', [
            '_token' => $crawler->filter('form[action="/championnat/importer"] input[name="_token"]')->attr('value'),
            'categorie' => $categorie->getId(), 'saison' => \App\Entity\Rencontre::saisonDe(new \DateTimeImmutable('today')), 'texte' => $calendrier('2 - 1'), 'fff_src' => $autrePoule,
        ]);
        $em->clear();
        self::assertSame($autrePoule, $em->find(\App\Entity\Categorie::class, $categorie->getId())->getPageFffPoule());
        $crawler = $client->request('GET', '/import-fff');
        // Envoi combiné du bouton : page Saison et page Classement séparées, lues chacune à part.
        $classementTexte = "CLASSEMENT\n1\t\t\nFC ALPHA\n\t6\t2\t2\t0\t0\t0\t0\t4\t1\t3\t\n\n2\t\t\nREIMS U17\n\t3\t2\t1\t0\t1\t0\t0\t3\t3\t0\t\n\n3\t\t\nFC BETA\n\t0\t2\t0\t0\t2\t0\t0\t1\t4\t-3\t\n";
        $crawler = $client->request('GET', '/championnat?categorie=' . $categorie->getId());
        $client->request('POST', '/championnat/importer', [
            '_token' => $crawler->filter('form[action="/championnat/importer"] input[name="_token"]')->attr('value'),
            'categorie' => $categorie->getId(), 'saison' => \App\Entity\Rencontre::saisonDe(new \DateTimeImmutable('today')),
            'texte' => $calendrier('2 - 1') . "\n===== CLUB FOOT PAGE =====\n" . $classementTexte, 'fff_src' => $autrePoule,
        ]);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'Classement enregistré (3 équipes)');
        $crawler = $client->request('GET', '/import-fff');
        $pages = json_decode($crawler->filter('[data-import-fff-pages-value]')->attr('data-import-fff-pages-value'), true);
        self::assertContains($autrePoule, $pages[(string) $categorie->getId()], 'la page d\'arrivée connaît la page de la poule');
    }

    public function testTexteDuBoutonLuParLesImports(): void
    {
        // Calendrier tel que l'envoie le bouton (page « Résultats et calendrier » de la FFF).
        $calendrier = implode("\n\n", [
            "dim 08 nov 2026 - 14h30\nCHAMPIONNAT NATIONAL U19 - U19 - U18 Journée 10\nMONTFERMEIL FC\n3 - 0\nSTADE DE REIMS",
            "dim 15 nov 2026 - 11h00\nCHAMPIONNAT NATIONAL U19 - U19 - U18 Journée 11\nSTADE DE REIMS\n11:00\nCLERMONT FOOT 63",
            "sam 15 aoû 2026 - 11h30\nMATCHES AMICAUX U19/U18 LFHF - U19 - U18 Journée 33\nVALENCIENNES FC\n1 - 0\nSTADE DE REIMS",
        ]);
        $r = (new ImportMatchs())->analyser($calendrier);
        self::assertSame('STADE DE REIMS', $r['nous']);
        self::assertCount(3, $r['matchs']);
        [$amical, $montfermeil, $clermont] = $r['matchs'];
        self::assertSame('Amical', $amical['competition']);
        self::assertSame(['MONTFERMEIL FC', 3, 0, false], [$montfermeil['adversaire'], $montfermeil['butsDomicile'], $montfermeil['butsExterieur'], $montfermeil['aDomicile']]);
        self::assertSame(['CLERMONT FOOT 63', '11h00', null, true], [$clermont['adversaire'], $clermont['heure'], $clermont['butsDomicile'], $clermont['aDomicile']]);

        // Classement tel que l'envoie le bouton : cellules séparées par des tabulations (progression vide ou « 2 »).
        $classement = implode("\n", [
            "1\t\tESTAC TROYES\t24\t10\t7\t3\t0\t0\t0\t25\t11\t14\t",
            "2\t\tFC D'ANNECY\t20\t10\t6\t2\t2\t0\t0\t19\t11\t8\t",
            "3\t\tCLERMONT FOOT 63\t17\t10\t5\t2\t3\t0\t0\t18\t9\t9\t",
            "4\t2\tMONTFERMEIL FC\t17\t10\t5\t2\t3\t0\t0\t13\t8\t5\t",
        ]);
        $lignes = (new ImportClassement())->analyser($classement);
        self::assertCount(4, $lignes);
        self::assertSame(['rang' => 4, 'equipe' => 'MONTFERMEIL FC', 'points' => 17, 'joues' => 10], array_intersect_key($lignes[3], array_flip(['rang', 'equipe', 'points', 'joues'])));
        self::assertSame([5, 2, 3, 13, 8], [$lignes[3]['gagnes'], $lignes[3]['nuls'], $lignes[3]['perdus'], $lignes[3]['pour'], $lignes[3]['contre']]);
    }

    /**
     * Page « Classement détaillé » lue par le nouveau bouton (texte de toute la page) : nom de l'équipe sur sa propre
     * ligne, progression éventuelle avant lui, et une ligne « FG » pleine de zéros sous le tableau, à ignorer.
     */
    public function testClassementDeToutePage(): void
    {
        $texte = "U15 RÉGIONAL 2\nCLASSEMENT\nChoisissez une poule\nPOULE A\n\tPr.\tEquipe\tPts\tJ.\tG.\tN.\tP.\tF.\tP/Bo.\tBp.\tBc.\tDiff.\tSérie en cours\n"
            . "1\t\t\nEPERNAY CHAMPAGNE RC\n\t26\t10\t8\t2\t0\t0\t0\t34\t4\t30\t\n\n"
            . "2\t\t\nCHAMPAGNE ARC\n\t21\t9\t7\t0\t2\t0\t0\t28\t14\t14\t\n\n"
            . "3\t\n1\n\t\nCHARTREUX AS\n\t18\t9\t5\t3\t1\t0\t0\t28\t12\t16\t\n\n"
            . "FG\n0\n0\n0\n0\n0\n0\n0\n0\n0\nNOS RÉSEAUX SOCIAUX";
        $lignes = (new ImportClassement())->analyser($texte);
        self::assertSame(['EPERNAY CHAMPAGNE RC', 'CHAMPAGNE ARC', 'CHARTREUX AS'], array_column($lignes, 'equipe'));
        self::assertSame([1, 2, 3], array_column($lignes, 'rang'));
        self::assertSame([26, 21, 18], array_column($lignes, 'points'));
    }
}
