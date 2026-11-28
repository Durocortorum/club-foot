<?php

namespace App\Tests\Command;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\Joueur;
use App\Entity\Utilisateur;
use App\Service\CreationClub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Restauration d'un seul club depuis une vraie sauvegarde (mysqldump) : le club revient à son état sauvegardé,
 * l'autre club garde ses changements. Ignoré si mysqldump n'est pas disponible sur la machine.
 */
class RestaurerClubCommandTest extends KernelTestCase
{
    private const MYSQLDUMP = ['C:\\wamp64\\bin\\mysql\\mysql5.7.36\\bin\\mysqldump.exe', '/usr/bin/mysqldump'];

    /** @var list<int> */
    private array $clubs = [];
    private ?string $fichier = null;

    protected function tearDown(): void
    {
        $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        foreach ($this->clubs as $id) {
            $connexion->executeStatement('DELETE FROM joueur WHERE club_id = ?', [$id]);
            $connexion->executeStatement('DELETE FROM club WHERE id = ?', [$id]);
        }
        if ($this->fichier) {
            @unlink($this->fichier);
        }
        parent::tearDown();
    }

    public function testRestaurerUnSeulClub(): void
    {
        $mysqldump = current(array_filter(self::MYSQLDUMP, 'is_file'));
        if (!$mysqldump) {
            self::markTestSkipped('mysqldump introuvable.');
        }
        $kernel = self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $id = bin2hex(random_bytes(4));
        $creation = static::getContainer()->get(CreationClub::class);
        $clubA = (new Club())->setNom("Club A $id");
        $creation->creer($clubA, (new Utilisateur())->setEmail("a-$id@exemple.test")->setNom('A')->setPrenom('Admin'), 'motdepasse-a');
        $clubB = (new Club())->setNom("Club B $id");
        $creation->creer($clubB, (new Utilisateur())->setEmail("b-$id@exemple.test")->setNom('B')->setPrenom('Admin'), 'motdepasse-b');
        $this->clubs = [$clubA->getId(), $clubB->getId()];
        $catA = $em->getRepository(Categorie::class)->findOneBy(['club' => $clubA], ['ordre' => 'ASC']);
        $catB = $em->getRepository(Categorie::class)->findOneBy(['club' => $clubB], ['ordre' => 'ASC']);
        $lea = (new Joueur())->setClub($clubA)->setCategorie($catA)->setNom('Martin')->setPrenom('Léa');
        $tom = (new Joueur())->setClub($clubA)->setCategorie($catA)->setNom('Durand')->setPrenom('Tom');
        $paul = (new Joueur())->setClub($clubB)->setCategorie($catB)->setNom('Petit')->setPrenom('Paul');
        foreach ([$lea, $tom, $paul] as $j) {
            $em->persist($j);
        }
        $em->flush();

        // Sauvegarde de la base de test.
        $p = $em->getConnection()->getParams();
        $this->fichier = sys_get_temp_dir() . "/sauvegarde-test-$id.sql";
        exec(\sprintf('"%s" -h %s -P %d -u %s %s --single-transaction --no-tablespaces %s > "%s"', $mysqldump, $p['host'] ?? '127.0.0.1', $p['port'] ?? 3306,
            escapeshellarg($p['user']), ($p['password'] ?? '') !== '' ? '-p' . escapeshellarg($p['password']) : '', escapeshellarg($p['dbname']), $this->fichier), $sortie, $code);
        self::assertSame(0, $code, 'mysqldump');

        // Après la sauvegarde : Tom supprimé, Léa renommée, un nouveau joueur ; Paul (autre club) renommé.
        $em->remove($tom);
        $lea->setPrenom('Lina');
        $em->persist((new Joueur())->setClub($clubA)->setCategorie($catA)->setNom('Nouveau')->setPrenom('Arrivé'));
        $paul->setPrenom('Pierre');
        $em->flush();

        $commande = new CommandTester((new Application($kernel))->find('app:club-restaurer'));
        // Aperçu : rien ne change.
        $commande->execute(['--club' => (string) $clubA->getId(), '--sauvegarde' => $this->fichier]);
        self::assertStringContainsString('Aperçu seulement', $commande->getDisplay());
        self::assertSame(['Arrivé', 'Lina'], $em->getConnection()->fetchFirstColumn('SELECT prenom FROM joueur WHERE club_id = ? ORDER BY prenom', [$clubA->getId()]));

        $commande->execute(['--club' => (string) $clubA->getId(), '--sauvegarde' => $this->fichier, '--confirmer' => true]);
        $commande->assertCommandIsSuccessful();
        $prenoms = fn (int $club) => $em->getConnection()->fetchFirstColumn('SELECT prenom FROM joueur WHERE club_id = ? ORDER BY prenom', [$club]);
        self::assertSame(['Léa', 'Tom'], $prenoms($clubA->getId()), 'club A comme dans la sauvegarde');
        self::assertSame(['Pierre'], $prenoms($clubB->getId()), 'club B inchangé');
        self::assertSame(0, (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'rest\\_%'"), 'tables temporaires effacées');
        self::assertGreaterThan(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM categorie WHERE club_id = ?', [$clubA->getId()]), 'équipes du club A toujours là');
    }
}
