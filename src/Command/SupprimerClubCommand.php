<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Supprime UN club et toutes ses données (comptes compris), sans toucher aux autres clubs. Définitif :
 * faire d'abord une sauvegarde de la base (~/sauve.sh) ; le club peut ensuite revenir avec app:club-restaurer.
 *
 *   php bin/console app:club-supprimer --club=12               aperçu : lignes qui seraient effacées, table par table
 *   php bin/console app:club-supprimer --club=12 --confirmer   supprime
 *
 * Les lignes des autres clubs qui pointaient vers ce club (ex. demande de récupération d'un joueur) sont détachées
 * (lien vidé) quand c'est possible, sinon effacées.
 */
#[AsCommand(name: 'app:club-supprimer', description: 'Supprime un club et toutes ses données')]
class SupprimerClubCommand extends Command
{
    public function __construct(private readonly Connection $db)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('club', null, InputOption::VALUE_REQUIRED, 'Identifiant du club à supprimer')
            ->addOption('confirmer', null, InputOption::VALUE_NONE, 'Supprimer pour de bon (sans cette option : aperçu seulement)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $club = (int) $input->getOption('club');
        $nom = $club ? $this->db->fetchOne('SELECT nom FROM club WHERE id = ?', [$club]) : false;
        if (!$nom) {
            $io->error('Indiquez --club=ID d\'un club existant.');
            $io->table(['Id', 'Nom'], $this->db->fetchAllNumeric('SELECT id, nom FROM club ORDER BY nom'));

            return Command::INVALID;
        }
        $base = $this->db->fetchOne('SELECT DATABASE()');
        $avecClub = $this->db->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND COLUMN_NAME = 'club_id' AND TABLE_NAME <> 'club'", [$base]);
        $lignes = [];
        foreach ($avecClub as $table) {
            if ($n = (int) $this->db->fetchOne("SELECT COUNT(*) FROM `$table` WHERE club_id = ?", [$club])) {
                $lignes[] = [$table, $n];
            }
        }
        $io->title(\sprintf('Club « %s » (n° %d)', $nom, $club));
        $io->table(['Table', 'Lignes effacées'], $lignes);
        $io->listing(array_map(fn ($e) => 'Compte : ' . $e, $this->db->fetchFirstColumn('SELECT email FROM utilisateur WHERE club_id = ? ORDER BY email', [$club])));
        if (!$input->getOption('confirmer')) {
            $io->note('Aperçu seulement. Pour supprimer : faites une sauvegarde (~/sauve.sh), puis relancez avec --confirmer.');

            return Command::SUCCESS;
        }

        // Clés étrangères : table, colonne, table visée, colonne vide possible.
        $liens = $this->db->fetchAllAssociative("SELECT k.TABLE_NAME t, k.COLUMN_NAME c, k.REFERENCED_TABLE_NAME r, c.IS_NULLABLE n
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.COLUMNS c
              ON c.TABLE_SCHEMA = k.TABLE_SCHEMA AND c.TABLE_NAME = k.TABLE_NAME AND c.COLUMN_NAME = k.COLUMN_NAME
            WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL", [$base]);
        $this->db->beginTransaction();
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($avecClub as $table) {
                $this->db->executeStatement("DELETE FROM `$table` WHERE club_id = ?", [$club]);
            }
            $this->db->executeStatement('DELETE FROM club WHERE id = ?', [$club]);
            // Lignes qui pointent encore vers des lignes effacées : lien vidé si possible, sinon ligne effacée ; on recommence
            // tant qu'il en reste (une ligne effacée peut à son tour laisser des orphelins).
            do {
                $change = 0;
                foreach ($liens as $l) {
                    $orphelins = \sprintf('FROM `%s` x LEFT JOIN `%s` p ON p.id = x.`%s` WHERE x.`%s` IS NOT NULL AND p.id IS NULL', $l['t'], $l['r'], $l['c'], $l['c']);
                    $change += 'YES' === $l['n']
                        ? $this->db->executeStatement(\sprintf('UPDATE `%s` x LEFT JOIN `%s` p ON p.id = x.`%s` SET x.`%s` = NULL WHERE x.`%s` IS NOT NULL AND p.id IS NULL', $l['t'], $l['r'], $l['c'], $l['c'], $l['c']))
                        : $this->db->executeStatement('DELETE x ' . $orphelins);
                }
            } while ($change > 0);
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            throw $e;
        }
        $io->success(\sprintf('Club « %s » supprimé.', $nom));

        return Command::SUCCESS;
    }
}
