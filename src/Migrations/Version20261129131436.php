<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261129131436 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Abonnement des clubs (essai, code d\'essai, formule, options, périodicité, prix) et codes d\'essai';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE code_essai (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(40) NOT NULL, jours INT NOT NULL, utilisations_max INT DEFAULT NULL, utilisations INT NOT NULL, valable_jusqu_au DATE DEFAULT NULL, note VARCHAR(200) DEFAULT NULL, cree_le DATETIME NOT NULL, UNIQUE INDEX UNIQ_1C104C0D77153098 (code), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE club ADD essai_jusqu_au DATE DEFAULT NULL, ADD code_essai VARCHAR(40) DEFAULT NULL, ADD formule VARCHAR(20) DEFAULT NULL, ADD options_abonnement JSON DEFAULT NULL, ADD periodicite VARCHAR(10) DEFAULT NULL, ADD prix_mensuel INT DEFAULT NULL, ADD abonnement_valide_le DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE code_essai');
        $this->addSql('ALTER TABLE club DROP essai_jusqu_au, DROP code_essai, DROP formule, DROP options_abonnement, DROP periodicite, DROP prix_mensuel, DROP abonnement_valide_le');
    }
}
