<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202154256 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Thème sombre : touche de couleur et fond des pages du club (jaune et bleu nuit par défaut)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE club ADD couleur_accent VARCHAR(7) DEFAULT \'#f5c518\' NOT NULL, ADD couleur_fond VARCHAR(7) DEFAULT \'#0b1730\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE club DROP couleur_accent, DROP couleur_fond');
    }
}
