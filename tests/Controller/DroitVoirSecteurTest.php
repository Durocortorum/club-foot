<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\Joueur;
use App\Entity\Rencontre;
use App\Entity\Seance;
use App\Entity\Utilisateur;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Droit « voir » d'un secteur : le compte consulte joueurs, effectifs, matchs, séances et statistiques du secteur,
 * sans bouton pour modifier, et toute modification lui est refusée. Le droit « modifier » reste complet.
 * Club créé pour le test, supprimé à la fin.
 */
class DroitVoirSecteurTest extends WebTestCase
{
    private KernelBrowser $client;
    private ?int $clubId = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        if ($this->clubId) {
            $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
            $connexion->executeStatement('DELETE FROM seance WHERE categorie_id IN (SELECT id FROM categorie WHERE club_id = ?)', [$this->clubId]);
            foreach (['rencontre', 'joueur', 'club'] as $table) {
                $connexion->executeStatement("DELETE FROM $table WHERE " . ('club' === $table ? 'id' : 'club_id') . ' = ?', [$this->clubId]);
            }
        }
        parent::tearDown();
    }

    public function testVoirSansModifier(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(4));
        $admin = (new Utilisateur())->setEmail("admin-$id@exemple.test")->setNom('Test')->setPrenom('Admin');
        $club = (new Club())->setNom("Club Test $id");
        static::getContainer()->get(CreationClub::class)->creer($club, $admin, 'motdepasse-admin');
        $this->clubId = $club->getId();
        $u15 = $em->getRepository(Categorie::class)->findOneBy(['club' => $club, 'nom' => 'U15']);
        $joueur = (new Joueur())->setClub($club)->setCategorie($u15)->setNom('Martin')->setPrenom('Léa');
        $match = (new Rencontre())->setClub($club)->setCategorie($u15)->setDate(new \DateTimeImmutable('+3 days'))->setHeure('15h00')
            ->setDomicile("CLUB TEST $id")->setExterieur('Adversaire FC');
        $seance = (new Seance())->setClub($club)->setCategorie($u15)->setDate(new \DateTimeImmutable('+1 day'))->setTheme('Passes');
        $lecteur = (new Utilisateur())->setClub($club)->setEmail("lecteur-$id@exemple.test")->setNom('Lecteur')->setPrenom('Paul')
            ->setRolesAttribues(['ROLE_PREFORMATION_LECTURE'])->setPassword('x');
        foreach ([$joueur, $match, $seance, $lecteur] as $o) {
            $em->persist($o);
        }
        $em->flush();

        // Tableau des droits : la colonne Préformation passe par « voir » puis « modifier ».
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/utilisateurs/droits');
        self::assertResponseIsSuccessful();
        self::assertSame(1, $em->getRepository(Utilisateur::class)->find($lecteur->getId())->getNiveau('preformation'));
        $jeton = $crawler->filter('input[name="_token"]')->first()->attr('value');
        foreach ([2 => ['ROLE_PREFORMATION'], 0 => [], 1 => ['ROLE_PREFORMATION_LECTURE']] as $niveau => $roles) {
            $this->client->request('POST', '/utilisateurs/' . $lecteur->getId() . '/droit', ['droit' => 'preformation', 'niveau' => $niveau, '_token' => $jeton]);
            $em->clear();
            self::assertSame($roles, $em->getRepository(Utilisateur::class)->find($lecteur->getId())->getRolesAttribues(), "niveau $niveau");
        }

        // Le lecteur voit les pages du secteur…
        $this->client->loginUser($em->getRepository(Utilisateur::class)->find($lecteur->getId()));
        $pages = ['/joueurs', '/joueurs/' . $joueur->getId(), '/joueurs/effectifs', '/matchs', '/matchs/' . $match->getId(), '/matchs/' . $match->getId() . '/direct/bilan', '/statistiques',
            '/entrainements', '/entrainements/' . $seance->getId(), '/calendrier', '/championnat?categorie=' . $u15->getId(), '/', '/archives', '/equipes'];
        $ecriture = '#/(modifier|nouveau|nouvelle|supprimer|convocation|composition|direct(?!/bilan)|import|ajouter|dupliquer|adapter|feuille|automatique)(\b|/|\?|$)#';
        $trouves = [];
        foreach ($pages as $page) {
            $crawler = $this->client->request('GET', $page);
            self::assertResponseIsSuccessful($page);
            // … sans lien ni formulaire qui modifie (hors déconnexion, recherche et filtres).
            foreach ($crawler->filter('main a[href], main form[method="post"]') as $n) {
                $cible = $n->getAttribute('href') ?: $n->getAttribute('action');
                if (preg_match($ecriture, $cible) || ('form' === $n->nodeName)) {
                    $trouves[] = "$page → $cible";
                }
            }
        }
        self::assertSame([], $trouves, "Liens ou formulaires de modification visibles :\n" . implode("\n", $trouves));
        // Page Équipes : la carte U15 se consulte, sans Présences ni Planning (réservés au droit « modifier »).
        $crawler = $this->client->request('GET', '/equipes');
        self::assertCount(1, $crawler->filter('.equipe-carte h2:contains("U15")'));
        self::assertCount(0, $crawler->filter('.equipe-carte a[href^="/presences"], .equipe-carte a[href*="planning"]'));
        // Depuis une carte (ici « Séances ») : la page d'arrivée propose « ← Équipes » ; sans passer par Équipes, non.
        $crawler = $this->client->click($crawler->filter('.equipe-carte')->selectLink('Séances')->link());
        self::assertSelectorTextContains('main .lien-retour a[href="/equipes"]', '← Équipes');
        $this->client->request('GET', '/entrainements');
        self::assertSelectorNotExists('main .lien-retour a[href="/equipes"]');
        $crawler = $this->client->request('GET', '/equipes');

        // Compte mixte : « modifier » en Élite, « voir » en Préformation. Sur l'équipe U15 (Préformation),
        // aucun bouton pour créer, importer ou modifier ; sur les Seniors (Élite), les boutons sont là.
        $mixte = $em->getRepository(Utilisateur::class)->find($lecteur->getId())->setRolesAttribues(['ROLE_ELITE', 'ROLE_PREFORMATION_LECTURE']);
        $em->flush();
        $this->client->loginUser($mixte);
        $u = '?categorie=' . $u15->getId();
        foreach (['/joueurs' . $u, '/joueurs/effectifs' . $u, '/matchs' . $u, '/statistiques' . $u, '/entrainements' . $u, '/calendrier' . $u,
            '/championnat' . $u, '/etat-forme' . $u, '/ressentis' . $u, '/joueurs/' . $joueur->getId(), '/matchs/' . $match->getId(),
            '/entrainements/' . $seance->getId(), '/archives', '/matchs/' . $match->getId() . '/direct/bilan'] as $page) {
            $crawler = $this->client->request('GET', $page);
            self::assertResponseIsSuccessful($page);
            foreach ($crawler->filter('main a[href], main form[method="post"]') as $n) {
                $cible = $n->getAttribute('href') ?: $n->getAttribute('action');
                if (preg_match($ecriture, $cible) || 'form' === $n->nodeName) {
                    $trouves[] = "$page → $cible";
                }
            }
        }
        self::assertSame([], $trouves, "Compte mixte, équipe en « voir » : liens ou formulaires de modification visibles :\n" . implode("\n", $trouves));
        $seniors = $em->getRepository(Categorie::class)->findOneBy(['club' => $club, 'secteur' => Categorie::SECTEUR_ELITE]);
        $this->client->request('GET', '/joueurs?categorie=' . $seniors->getId());
        self::assertSelectorExists('a[href="/joueurs/nouveau"]');
        $this->client->request('GET', '/matchs?categorie=' . $seniors->getId());
        self::assertSelectorExists('a[href^="/matchs/nouveau"]');

        // Le compte « voir » seul : toute modification lui est refusée.
        $em->clear();
        $this->client->loginUser($em->getRepository(Utilisateur::class)->find($lecteur->getId())->setRolesAttribues(['ROLE_PREFORMATION_LECTURE']));
        $em->flush();
        foreach (['/joueurs/' . $joueur->getId() . '/modifier', '/matchs/' . $match->getId() . '/modifier', '/matchs/' . $match->getId() . '/convocation',
            '/entrainements/' . $seance->getId() . '/modifier', '/joueurs/nouveau', '/entrainements/nouvelle', '/entrainements/automatique'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseStatusCodeSame(403, $page);
        }
    }
}
