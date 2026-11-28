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
 * Remet UN club comme il était dans une sauvegarde de la base (mysqldump, .sql ou .sql.gz), sans toucher aux autres clubs.
 *
 *   php bin/console app:club-restaurer --liste                                   sauvegardes disponibles et clubs
 *   php bin/console app:club-restaurer --club=12 --sauvegarde=FICHIER           aperçu : ce qui changerait, table par table
 *   php bin/console app:club-restaurer --club=12 --sauvegarde=FICHIER --confirmer   restaure
 *
 * Fonctionnement : la sauvegarde est chargée dans des tables temporaires « rest_… » ; les lignes actuelles du club
 * (tables avec club_id) sont supprimées puis remplacées par celles de la sauvegarde (mêmes identifiants), ainsi que les
 * lignes des tables de liaison qui les relient ; les tables temporaires sont ensuite effacées. Faire d'abord une
 * sauvegarde de la base actuelle (~/sauve.sh) : la restauration remplace tout ce que le club a saisi depuis.
 */
#[AsCommand(name: 'app:club-restaurer', description: 'Restaure un seul club à partir d\'une sauvegarde de la base')]
class RestaurerClubCommand extends Command
{
    private const PREFIXE = 'rest_';

    public function __construct(private readonly Connection $db)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('club', null, InputOption::VALUE_REQUIRED, 'Identifiant du club à restaurer')
            ->addOption('sauvegarde', null, InputOption::VALUE_REQUIRED, 'Fichier de sauvegarde (.sql ou .sql.gz)')
            ->addOption('confirmer', null, InputOption::VALUE_NONE, 'Restaurer pour de bon (sans cette option : aperçu seulement)')
            ->addOption('liste', null, InputOption::VALUE_NONE, 'Lister les sauvegardes disponibles et les clubs');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($input->getOption('liste')) {
            $maison = getenv('HOME') ?: (getenv('USERPROFILE') ?: '.');
            $fichiers = array_merge(glob($maison . '/sauvegardes-nuit/base-*.sql.gz') ?: [], glob($maison . '/sauvegarde-base-*.sql.gz') ?: []);
            rsort($fichiers);
            $io->section('Sauvegardes');
            $io->listing(\array_slice($fichiers, 0, 40) ?: ['aucune']);
            $io->section('Clubs');
            $io->table(['Id', 'Nom'], $this->db->fetchAllNumeric('SELECT id, nom FROM club ORDER BY nom'));

            return Command::SUCCESS;
        }
        $club = (int) $input->getOption('club');
        $fichier = (string) $input->getOption('sauvegarde');
        if (!$club || !is_file($fichier)) {
            $io->error('Indiquez --club=ID et --sauvegarde=FICHIER (voir --liste).');

            return Command::INVALID;
        }
        $nom = $this->db->fetchOne('SELECT nom FROM club WHERE id = ?', [$club]);

        $io->text('Chargement de la sauvegarde dans des tables temporaires…');
        $chargees = $this->charger($fichier);
        try {
            $nomSauvegarde = \in_array('club', $chargees, true) ? $this->db->fetchOne('SELECT nom FROM ' . self::PREFIXE . 'club WHERE id = ?', [$club]) : null;
            if (!$nomSauvegarde) {
                $io->error("Le club n° $club n'existe pas dans cette sauvegarde.");

                return Command::FAILURE;
            }
            $avecClub = $this->db->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'club_id' AND TABLE_NAME NOT LIKE 'rest\\_%'");
            $lignes = [];
            foreach ($avecClub as $table) {
                $actuel = (int) $this->db->fetchOne("SELECT COUNT(*) FROM `$table` WHERE club_id = ?", [$club]);
                $sauve = \in_array($table, $chargees, true) ? (int) $this->db->fetchOne('SELECT COUNT(*) FROM `' . self::PREFIXE . "$table` WHERE club_id = ?", [$club]) : 0;
                if ($actuel || $sauve) {
                    $lignes[] = [$table, $actuel, $sauve];
                }
            }
            $io->title(\sprintf('Club « %s » (n° %d) : actuellement « %s »', $nomSauvegarde, $club, $nom ?: 'supprimé'));
            $io->table(['Table', 'Lignes aujourd\'hui', 'Lignes dans la sauvegarde'], $lignes);
            if (!$input->getOption('confirmer')) {
                $io->note('Aperçu seulement. Pour restaurer : faites une sauvegarde (~/sauve.sh), puis relancez avec --confirmer.');

                return Command::SUCCESS;
            }
            $this->restaurer($club, $avecClub, $chargees);
            $io->success(\sprintf('Club « %s » restauré depuis %s.', $nomSauvegarde, basename($fichier)));

            return Command::SUCCESS;
        } finally {
            foreach ($chargees as $table) {
                $this->db->executeStatement('DROP TABLE IF EXISTS `' . self::PREFIXE . "$table`");
            }
        }
    }

    /**
     * Charge la sauvegarde en renommant chaque table « rest_table » (sans ses clés étrangères, pour ne rien lier
     * aux vraies tables). Renvoie les noms des tables chargées.
     *
     * @return list<string>
     */
    private function charger(string $fichier): array
    {
        $flux = str_ends_with($fichier, '.gz') ? gzopen($fichier, 'r') : fopen($fichier, 'r');
        $tables = [];
        $instruction = '';
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        while (false !== ($ligne = str_ends_with($fichier, '.gz') ? gzgets($flux) : fgets($flux))) {
            $t = ltrim($ligne);
            if ('' === trim($ligne) || str_starts_with($t, '--') || (str_starts_with($t, '/*') && '' === $instruction)
                || preg_match('/^(LOCK TABLES|UNLOCK TABLES)/', $t)) {
                continue;
            }
            // Clés étrangères et contraintes des tables temporaires : retirées.
            if ('' !== $instruction && preg_match('/^\s*CONSTRAINT .* FOREIGN KEY /', $ligne)) {
                continue;
            }
            $instruction .= $ligne;
            if (!str_ends_with(rtrim($ligne), ';')) {
                continue;
            }
            if (preg_match('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO|ALTER TABLE) `([a-z0-9_]+)`/i', ltrim($instruction), $m)) {
                $instruction = preg_replace('/^(\s*(?:DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO|ALTER TABLE) )`' . $m[2] . '`/i', '$1`' . self::PREFIXE . $m[2] . '`', $instruction, 1);
                // Virgule restée avant la parenthèse finale quand la dernière ligne (contrainte) a été retirée.
                $instruction = preg_replace('/,\s*\n\)/', "\n)", $instruction);
                if (0 === stripos(ltrim($m[1]), 'CREATE')) {
                    $tables[] = $m[2];
                }
                if (0 !== stripos(ltrim($m[1]), 'ALTER')) {
                    $this->db->executeStatement($instruction);
                }
            }
            $instruction = '';
        }
        fclose($flux);
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');

        return array_values(array_unique($tables));
    }

    /**
     * @param list<string> $avecClub tables qui ont une colonne club_id
     * @param list<string> $chargees tables présentes dans la sauvegarde
     */
    private function restaurer(int $club, array $avecClub, array $chargees): void
    {
        $base = $this->db->fetchOne('SELECT DATABASE()');
        $liens = $this->db->fetchAllAssociative('SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME r FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL AND TABLE_NAME NOT LIKE ?', [$base, self::PREFIXE . '%']);
        $colonnes = fn (string $table) => $this->db->fetchFirstColumn('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$base, $table]);

        $this->db->beginTransaction();
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            // 1. Lignes actuelles du club (la ligne du club elle-même comprise), dans toutes les tables qui en ont.
            foreach ($avecClub as $table) {
                $this->db->executeStatement("DELETE FROM `$table` WHERE club_id = ?", [$club]);
            }
            $this->db->executeStatement('DELETE FROM club WHERE id = ?', [$club]);
            // Tables de liaison (sans club_id) : lignes devenues orphelines.
            foreach ($liens as $l) {
                if (!\in_array($l['t'], $avecClub, true) && 'club' !== $l['t']) {
                    $this->db->executeStatement(\sprintf('DELETE x FROM `%s` x LEFT JOIN `%s` p ON p.id = x.`%s` WHERE x.`%s` IS NOT NULL AND p.id IS NULL', $l['t'], $l['r'], $l['c'], $l['c']));
                }
            }
            // 2. Lignes de la sauvegarde : le club, puis ses tables (colonnes communes, si le schéma a changé depuis).
            $copier = function (string $table, string $condition, array $params = []) use ($colonnes, $chargees): void {
                if (!\in_array($table, $chargees, true)) {
                    return;
                }
                $communes = array_values(array_intersect($colonnes($table), $colonnes(self::PREFIXE . $table)));
                $liste = implode(', ', array_map(fn ($c) => "`$c`", $communes));
                $this->db->executeStatement("INSERT IGNORE INTO `$table` ($liste) SELECT $liste FROM `" . self::PREFIXE . "$table` x WHERE $condition", $params);
            };
            $copier('club', 'x.id = ?', [$club]);
            foreach ($avecClub as $table) {
                $copier($table, 'x.club_id = ?', [$club]);
            }
            // Tables de liaison : lignes de la sauvegarde qui relient des lignes du club.
            foreach ($liens as $l) {
                if (!\in_array($l['t'], $avecClub, true) && 'club' !== $l['t'] && \in_array($l['r'], $avecClub, true)) {
                    $copier($l['t'], \sprintf('x.`%s` IN (SELECT id FROM `%s` WHERE club_id = %d)', $l['c'], $l['r'], $club));
                }
            }
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            throw $e;
        }
    }
}
