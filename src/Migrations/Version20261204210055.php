<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204210055 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Joueurs rattachés à une autre équipe pour la saison (surclassés ou en renfort)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE joueur_equipe_saison (id INT AUTO_INCREMENT NOT NULL, saison VARCHAR(9) NOT NULL, joueur_id INT NOT NULL, categorie_id INT NOT NULL, club_id INT NOT NULL, UNIQUE INDEX UNIQ_4DE70684A9E2D76CBCF5E72DC0D0D586 (joueur_id, categorie_id, saison), INDEX IDX_4DE70684A9E2D76C (joueur_id), INDEX IDX_4DE70684BCF5E72D (categorie_id), INDEX IDX_4DE7068461190A32 (club_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE joueur_equipe_saison ADD CONSTRAINT FK_4DE70684A9E2D76C FOREIGN KEY (joueur_id) REFERENCES joueur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE joueur_equipe_saison ADD CONSTRAINT FK_4DE70684BCF5E72D FOREIGN KEY (categorie_id) REFERENCES categorie (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE joueur_equipe_saison ADD CONSTRAINT FK_4DE7068461190A32 FOREIGN KEY (club_id) REFERENCES club (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE joueur_equipe_saison DROP FOREIGN KEY FK_4DE70684A9E2D76C');
        $this->addSql('ALTER TABLE joueur_equipe_saison DROP FOREIGN KEY FK_4DE70684BCF5E72D');
        $this->addSql('ALTER TABLE joueur_equipe_saison DROP FOREIGN KEY FK_4DE7068461190A32');
        $this->addSql('DROP TABLE joueur_equipe_saison');
    }
}
