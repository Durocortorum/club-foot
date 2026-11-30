<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130180705 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Équipe : pages FFF (saison, classement) et date de la dernière mise à jour des résultats';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE categorie ADD page_fff_calendrier VARCHAR(255) DEFAULT NULL, ADD page_fff_classement VARCHAR(255) DEFAULT NULL, ADD resultats_mis_ajour_le DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE categorie DROP page_fff_calendrier, DROP page_fff_classement, DROP resultats_mis_ajour_le');
    }
}
