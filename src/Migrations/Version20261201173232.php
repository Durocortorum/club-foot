<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201173232 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vidéo du match (lien) et clips choisis par l\'éducateur pour un joueur ou l\'équipe';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE clip_match (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(120) NOT NULL, url VARCHAR(500) NOT NULL, duree VARCHAR(8) DEFAULT NULL, cree_le DATETIME NOT NULL, rencontre_id INT NOT NULL, joueur_id INT DEFAULT NULL, club_id INT NOT NULL, INDEX IDX_16046346CFC0818 (rencontre_id), INDEX IDX_1604634A9E2D76C (joueur_id), INDEX IDX_160463461190A32 (club_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE clip_match ADD CONSTRAINT FK_16046346CFC0818 FOREIGN KEY (rencontre_id) REFERENCES rencontre (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE clip_match ADD CONSTRAINT FK_1604634A9E2D76C FOREIGN KEY (joueur_id) REFERENCES joueur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE clip_match ADD CONSTRAINT FK_160463461190A32 FOREIGN KEY (club_id) REFERENCES club (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE rencontre ADD video_url VARCHAR(500) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE clip_match DROP FOREIGN KEY FK_16046346CFC0818');
        $this->addSql('ALTER TABLE clip_match DROP FOREIGN KEY FK_1604634A9E2D76C');
        $this->addSql('ALTER TABLE clip_match DROP FOREIGN KEY FK_160463461190A32');
        $this->addSql('DROP TABLE clip_match');
        $this->addSql('ALTER TABLE rencontre DROP video_url');
    }
}
