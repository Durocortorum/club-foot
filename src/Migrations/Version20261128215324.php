<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128215324 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Récupération de l\'historique d\'un joueur venant d\'un autre club (demande avec accord de la famille, saisons récupérées)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE demande_recuperation (id INT AUTO_INCREMENT NOT NULL, joueur_source_id INT NOT NULL, club_source_id INT NOT NULL, statut VARCHAR(20) NOT NULL, jeton VARCHAR(64) DEFAULT NULL, emails JSON NOT NULL, demande_le DATETIME NOT NULL, repondu_le DATETIME DEFAULT NULL, repondu_par VARCHAR(180) DEFAULT NULL, coordonnees TINYINT(1) NOT NULL, joueur_id INT NOT NULL, demande_par_id INT DEFAULT NULL, club_id INT NOT NULL, UNIQUE INDEX UNIQ_3958B45B2CF647B (jeton), INDEX IDX_3958B45BA9E2D76C (joueur_id), INDEX IDX_3958B45B4C0C045 (demande_par_id), INDEX IDX_3958B45B61190A32 (club_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE historique_externe (id INT AUTO_INCREMENT NOT NULL, club_origine VARCHAR(120) NOT NULL, saison VARCHAR(9) NOT NULL, categorie VARCHAR(40) DEFAULT NULL, matchs INT NOT NULL, titularisations INT NOT NULL, minutes INT NOT NULL, buts INT NOT NULL, passes INT NOT NULL, jaunes INT NOT NULL, rouges INT NOT NULL, recupere_le DATETIME NOT NULL, joueur_id INT NOT NULL, club_id INT NOT NULL, INDEX IDX_50FE4211A9E2D76C (joueur_id), INDEX IDX_50FE421161190A32 (club_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE demande_recuperation ADD CONSTRAINT FK_3958B45BA9E2D76C FOREIGN KEY (joueur_id) REFERENCES joueur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE demande_recuperation ADD CONSTRAINT FK_3958B45B4C0C045 FOREIGN KEY (demande_par_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE demande_recuperation ADD CONSTRAINT FK_3958B45B61190A32 FOREIGN KEY (club_id) REFERENCES club (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE historique_externe ADD CONSTRAINT FK_50FE4211A9E2D76C FOREIGN KEY (joueur_id) REFERENCES joueur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE historique_externe ADD CONSTRAINT FK_50FE421161190A32 FOREIGN KEY (club_id) REFERENCES club (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE demande_recuperation DROP FOREIGN KEY FK_3958B45BA9E2D76C');
        $this->addSql('ALTER TABLE demande_recuperation DROP FOREIGN KEY FK_3958B45B4C0C045');
        $this->addSql('ALTER TABLE demande_recuperation DROP FOREIGN KEY FK_3958B45B61190A32');
        $this->addSql('ALTER TABLE historique_externe DROP FOREIGN KEY FK_50FE4211A9E2D76C');
        $this->addSql('ALTER TABLE historique_externe DROP FOREIGN KEY FK_50FE421161190A32');
        $this->addSql('DROP TABLE demande_recuperation');
        $this->addSql('DROP TABLE historique_externe');
    }
}
