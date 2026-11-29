<?php

namespace App\Tests\Command;

use App\Entity\Club;
use App\Entity\Utilisateur;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Mime\Email;

/**
 * Rappels de fin d'essai : 7 jours avant, la veille, après la fin ; une seule fois chacun ; rien pour un club abonné ;
 * un nouveau code (nouvelle date de fin) relance les rappels.
 */
class RappelsEssaiTest extends KernelTestCase
{
    private ?int $club = null;

    protected function tearDown(): void
    {
        if ($this->club) {
            $db = static::getContainer()->get('doctrine')->getConnection();
            $db->executeStatement('DELETE FROM utilisateur WHERE club_id = ?', [$this->club]);
            $db->executeStatement('DELETE FROM club WHERE id = ?', [$this->club]);
        }
        parent::tearDown();
    }

    /** @return list<Email> e-mails envoyés au président du club de test pendant l'exécution */
    private function lancer(): array
    {
        $logger = static::getContainer()->get('mailer.message_logger_listener');
        \assert($logger instanceof MessageLoggerListener);
        $logger->reset();
        $tester = new CommandTester((new Application(self::$kernel))->find('app:rappels-essai'));
        $tester->execute([]);
        self::assertSame(0, $tester->getStatusCode());

        return array_values(array_filter($logger->getEvents()->getMessages(), fn ($m) => $m instanceof Email && 'rappel@exemple.test' === $m->getTo()[0]->getAddress()));
    }

    public function testRappels(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get('doctrine')->getManager();
        $club = (new Club())->setNom('FC Rappel ' . uniqid())->setEssaiJusquAu(new \DateTimeImmutable('today +7 days'));
        $em->persist($club);
        $em->persist((new Utilisateur())->setClub($club)->setEmail('rappel@exemple.test')->setPrenom('Paul')->setNom('Président')->setRolesAttribues(['ROLE_ADMIN'])->setPassword('x'));
        $em->persist((new Utilisateur())->setClub($club)->setEmail('educ-rappel@exemple.test')->setPrenom('Éduc')->setNom('Teur')->setRolesAttribues([])->setPassword('x'));
        $em->flush();
        $this->club = $club->getId();
        $relire = function () use ($em): Club { $em->clear(); return $em->find(Club::class, $this->club); };

        // 7 jours avant : un rappel, au président seulement (pas à l'éducateur), avec le lien vers la page Abonnement.
        $mails = $this->lancer();
        self::assertCount(1, $mails);
        self::assertStringContainsString('dans 7 jours', $mails[0]->getSubject());
        self::assertStringContainsString('/abonnement', $mails[0]->getHtmlBody() ?? '');
        self::assertSame('j7', $relire()->getRappelEssai());
        self::assertCount(0, $this->lancer(), 'Pas deux fois le même rappel.');

        // La veille.
        $em->flush($relire()->setEssaiJusquAu(new \DateTimeImmutable('today +1 day'))->setRappelEssai('j7'));
        $mails = $this->lancer();
        self::assertCount(1, $mails);
        self::assertStringContainsString('demain', $mails[0]->getSubject());

        // Essai terminé.
        $em->flush($relire()->setEssaiJusquAu(new \DateTimeImmutable('yesterday'))->setRappelEssai('j1'));
        $mails = $this->lancer();
        self::assertCount(1, $mails);
        self::assertStringContainsString('terminé', $mails[0]->getSubject());
        self::assertCount(0, $this->lancer());

        // Nouveau code : nouvelle fin d'essai, les rappels repartent.
        $c = $relire();
        $c->setEssaiJusquAu(new \DateTimeImmutable('today +5 days'));
        self::assertNull($c->getRappelEssai());
        $em->flush();
        self::assertCount(1, $this->lancer());

        // Club abonné : plus rien.
        $em->flush($relire()->abonner('club', [], 'mois', 30)->setEssaiJusquAu(new \DateTimeImmutable('today +1 day')));
        self::assertCount(0, $this->lancer());
    }
}
