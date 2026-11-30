<?php

namespace App\Tests\Controller;

use App\Entity\CodeEssai;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Phase pilote (INSCRIPTION_SUR_CODE=1) : un club ne se crée qu'avec un code d'invitation valable.
 */
class InscriptionSurCodeTest extends WebTestCase
{
    private string $code = '';

    protected function setUp(): void
    {
        $_SERVER['INSCRIPTION_SUR_CODE'] = $_ENV['INSCRIPTION_SUR_CODE'] = '1';
    }

    protected function tearDown(): void
    {
        $db = static::getContainer()->get('doctrine')->getConnection();
        $db->executeStatement("DELETE FROM utilisateur WHERE email = 'pilote@exemple.test'");
        $db->executeStatement("DELETE FROM club WHERE nom = 'FC Pilote Test'");
        $db->executeStatement('DELETE FROM code_essai WHERE code = ?', [$this->code]);
        $_SERVER['INSCRIPTION_SUR_CODE'] = $_ENV['INSCRIPTION_SUR_CODE'] = '0';
        parent::tearDown();
    }

    private function inscrire($client, string $code): void
    {
        $crawler = $client->request('GET', '/inscription');
        $client->submit($crawler->selectButton('Créer mon club')->form([
            'inscription[club]' => 'FC Pilote Test', 'inscription[prenom]' => 'Paul', 'inscription[nom]' => 'Pilote', 'inscription[email]' => 'pilote@exemple.test',
            'inscription[motDePasse][first]' => 'motdepasse-solide', 'inscription[motDePasse][second]' => 'motdepasse-solide',
            'inscription[codeEssai]' => $code, 'inscription[conditions]' => true,
        ]));
    }

    public function testCodeObligatoire(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get('doctrine')->getManager();
        $this->code = 'PILOTE-' . strtoupper(bin2hex(random_bytes(3)));
        $em->persist((new CodeEssai($this->code, 90))->setUtilisationsMax(1));
        $em->flush();

        $client->request('GET', '/inscription');
        self::assertSelectorTextContains('.inscription-infos', 'Sur invitation');
        self::assertSelectorTextContains('form', 'Code d\'invitation');

        // Sans code, puis avec un code inconnu : rien n'est créé.
        $this->inscrire($client, '');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'code d\'invitation est nécessaire');
        $this->inscrire($client, 'FAUX-CODE');
        self::assertSelectorTextContains('form', 'Code inconnu');
        self::assertSame(0, (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM club WHERE nom = 'FC Pilote Test'"));

        // Avec le bon code : club créé, essai de 30 + 90 jours.
        $this->inscrire($client, strtolower($this->code));
        self::assertResponseRedirects();
        $fin = $em->getConnection()->fetchOne("SELECT essai_jusqu_au FROM club WHERE nom = 'FC Pilote Test'");
        self::assertSame((new \DateTimeImmutable('today +120 days'))->format('Y-m-d'), $fin);
    }
}
