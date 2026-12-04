<?php

namespace App\Tests\Controller;

use App\Command\ClubDemoCommand;
use App\Entity\Club;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Club de démonstration (app:club-demo) : créé sans erreur, ses pages principales s'affichent pour ses trois comptes
 * (président, éducateur, parent), puis il est supprimé sans toucher aux autres clubs.
 */
class ClubDemoTest extends WebTestCase
{
    public function testPagesDuClubDemo(): void
    {
        $client = static::createClient();
        $commande = (new Application(static::$kernel))->find('app:club-demo');
        $testeur = new CommandTester($commande);
        $testeur->execute(['--reinitialiser' => true, '--mot-de-passe' => 'Demo-essai-2026']);
        if (str_contains($testeur->getDisplay(), 'existe déjà')) {
            $testeur->execute(['--reinitialiser' => true, '--mot-de-passe' => 'Demo-essai-2026']);
        }
        self::assertStringContainsString('créé', $testeur->getDisplay());
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $compte = fn (string $e) => $em->getRepository(Utilisateur::class)->findOneBy(['email' => "$e@demo.org"]);

        $erreurs = [];
        $client->loginUser($compte('president'));
        foreach (['/', '/joueurs', '/joueurs/effectifs', '/joueurs/listing?qui=tous', '/encadrement/educateurs', '/organigramme', '/numeros-utiles',
            '/calendrier', '/matchs', '/statistiques', '/planning', '/messages', '/taches', '/stages', '/tournois', '/evenements', '/finances', '/finances/cotisations',
            '/boutique', '/boutique/articles', '/transport', '/sponsors', '/discipline', '/infirmerie', '/tests', '/ressentis', '/club/paiement-en-ligne', '/utilisateurs/droits'] as $url) {
            $client->request('GET', $url);
            $code = $client->getResponse()->getStatusCode();
            if (200 !== $code && !($code >= 300 && $code < 400 && str_contains((string) $client->getResponse()->headers->get('Location'), '/medical/code'))) {
                $erreurs[] = "président $url → $code";
            }
        }
        // Responsables de secteur de la démo : pastille sur leur carte Encadrement.
        $crawler = $client->request('GET', '/encadrement/educateurs');
        self::assertStringContainsString('Responsable secteur Préformation', $crawler->filter('a.personne:contains("Karim")')->text());
        self::assertStringContainsString('Responsable secteur Élite', $crawler->filter('a.personne:contains("Patrick")')->text());

        $client->loginUser($compte('educateur'));
        foreach (['/', '/joueurs', '/calendrier', '/matchs'] as $url) {
            $client->request('GET', $url);
            if (200 !== $client->getResponse()->getStatusCode()) {
                $erreurs[] = "éducateur $url → " . $client->getResponse()->getStatusCode();
            }
        }
        $this->joueurToutLaSaison($client, $em, $compte('educateur'));
        $client->loginUser($compte('parent'));
        foreach (['/espace', '/espace/calendrier', '/espace/boutique', '/espace/messages'] as $url) {
            $client->request('GET', $url);
            if (200 !== $client->getResponse()->getStatusCode()) {
                $erreurs[] = "parent $url → " . $client->getResponse()->getStatusCode();
            }
        }
        // Compte joueur (senior majeur) : son espace, sa convocation au prochain match et son amende à régler.
        $client->loginUser($compte('joueur'));
        foreach (['/espace', '/espace/calendrier', '/espace/messages'] as $url) {
            $client->request('GET', $url);
            if (200 !== $client->getResponse()->getStatusCode()) {
                $erreurs[] = "joueur $url → " . $client->getResponse()->getStatusCode();
            }
        }
        $client->request('GET', '/espace');
        self::assertStringContainsString('Arrivé en retard', $client->getResponse()->getContent());
        self::assertStringContainsString('Vestiaires du stade', $client->getResponse()->getContent());
        self::assertSame([], $erreurs);

        // Bouton « Remettre la démo à zéro » : une tâche supprimée revient, on reste connecté, le mot de passe est conservé.
        $db = $em->getConnection();
        $clubId = (int) $db->fetchOne('SELECT id FROM club WHERE nom = ?', [ClubDemoCommand::NOM]);
        $taches = (int) $db->fetchOne('SELECT COUNT(*) FROM tache WHERE club_id = ?', [$clubId]);
        $db->executeStatement('DELETE FROM tache WHERE club_id = ? LIMIT 1', [$clubId]);
        $hache = $db->fetchOne("SELECT password FROM utilisateur WHERE email = 'president@demo.org'");
        $client->loginUser($compte('president'));
        $crawler = $client->request('GET', '/');
        self::assertSelectorTextContains('.bandeau-demo', 'démonstration');
        $client->submit($crawler->filter('.bandeau-demo form')->form());
        self::assertResponseRedirects('/');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'remise à zéro');
        $clubId = (int) $db->fetchOne('SELECT id FROM club WHERE nom = ?', [ClubDemoCommand::NOM]);
        self::assertSame($taches, (int) $db->fetchOne('SELECT COUNT(*) FROM tache WHERE club_id = ?', [$clubId]));
        self::assertSame($hache, $db->fetchOne("SELECT password FROM utilisateur WHERE email = 'president@demo.org'"));
        $em->clear();

        // Suppression : le club de démonstration disparaît, les autres clubs restent.
        $autres = $em->getConnection()->fetchOne('SELECT COUNT(*) FROM club') - 1;
        $testeur->execute(['--supprimer' => true]);
        $em->clear();
        self::assertNull($em->getRepository(Club::class)->findOneBy(['nom' => ClubDemoCommand::NOM]));
        self::assertSame($autres, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM club'));
        self::assertSame(0, (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM utilisateur WHERE email LIKE '%@demo.org'"));
    }

    /**
     * Karim (préformation) met un U11 (école de foot, secteur qu'il ne voit pas) dans le groupe U15 pour la saison :
     * le joueur est dans la liste et l'effectif U15, sa fiche s'ouvre, il est proposé avec l'équipe dans la convocation,
     * puis Karim le retire. Un parent ne peut pas le faire.
     */
    private function joueurToutLaSaison(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, EntityManagerInterface $em, Utilisateur $educateur): void
    {
        $em->clear();
        $categories = $em->getRepository(\App\Entity\Categorie::class);
        $u15 = $categories->findOneBy(['nom' => 'U15', 'club' => $educateur->getClub()]);
        $u11 = $categories->findOneBy(['nom' => 'U11', 'club' => $educateur->getClub()]);
        $joueur = $em->getRepository(\App\Entity\Joueur::class)->findOneBy(['categorie' => $u11, 'ancien' => false]);
        $repo = $em->getRepository(\App\Entity\Joueur::class);
        $avant = $repo->compterEffectif($u15);

        $client->loginUser($educateur);
        $crawler = $client->request('GET', '/joueurs?categorie=' . $u15->getId());
        self::assertSelectorTextContains('#equipe-saison h2', 'toute la saison');
        $client->submit($crawler->selectButton('+ Ajouter au groupe U15')->form(), ['joueur' => $joueur->getId()]);
        self::assertResponseRedirects();
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'fait maintenant partie du groupe U15');
        self::assertStringContainsString($joueur->getNom(), $crawler->filter('table.liste-fiches')->text());
        self::assertStringContainsString('toute la saison en U15', $crawler->filter('table.liste-fiches')->text());
        self::assertSame($avant + 1, $repo->compterEffectif($u15));

        // Sa fiche s'ouvre (secteur École de foot non visible pour Karim) et dit qu'il est surclassé.
        $client->request('GET', '/joueurs/' . $joueur->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.identite', 'Surclassé toute la saison en U15');

        // Convocation d'un match U15 : proposé dans le groupe de l'équipe, avec son équipe entre parenthèses.
        $match = $em->getRepository(\App\Entity\Rencontre::class)->findOneBy(['categorie' => $u15], ['date' => 'DESC']);
        $crawler = $client->request('GET', '/matchs/' . $match->getId() . '/convocation');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($joueur->getNom() . ' ' . $joueur->getPrenom() . ' (U11)', $crawler->filter('details.groupe-joueurs')->first()->text());

        // Un parent ne peut pas l'ajouter ni le retirer.
        $em->clear();
        $parent = $em->getRepository(Utilisateur::class)->findOneBy(['email' => 'parent@demo.org']);
        $client->loginUser($parent);
        $client->request('POST', '/joueurs/equipe/' . $u15->getId() . '/retirer/' . $joueur->getId(), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);

        // Karim le retire : il ne reste que dans son équipe.
        $client->loginUser($educateur);
        $crawler = $client->request('GET', '/joueurs?categorie=' . $u15->getId());
        $client->submit($crawler->filter('#equipe-saison form.en-ligne')->first()->form());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash-succes', 'ne fait plus partie du groupe U15');
        $em->clear();
        self::assertSame($avant, $repo->compterEffectif($u15));
    }
}
