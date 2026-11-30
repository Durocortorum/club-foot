<?php

namespace App\Service;

use Doctrine\DBAL\Connection;

/**
 * Suppression définitive d'un club et de toutes ses données (comptes compris), sans toucher aux autres clubs.
 * Utilisée par la commande app:club-supprimer et par la page Éditeur. Le club peut revenir avec app:club-restaurer
 * à partir d'une sauvegarde de la base (sauvegarde de la nuit, ou ~/sauve.sh juste avant).
 */
class SuppressionClub
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<string> tables qui ont une colonne club_id (hors la table club) */
    private function tablesDuClub(): array
    {
        return $this->db->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'club_id' AND TABLE_NAME <> 'club'");
    }

    /**
     * Ce qui serait effacé : nombre de lignes par table, et les comptes.
     *
     * @return array{lignes: array<string, int>, comptes: list<string>}
     */
    public function apercu(int $club): array
    {
        $lignes = [];
        foreach ($this->tablesDuClub() as $table) {
            if ($n = (int) $this->db->fetchOne("SELECT COUNT(*) FROM `$table` WHERE club_id = ?", [$club])) {
                $lignes[$table] = $n;
            }
        }

        return ['lignes' => $lignes, 'comptes' => $this->db->fetchFirstColumn('SELECT email FROM utilisateur WHERE club_id = ? ORDER BY email', [$club])];
    }

    /**
     * Supprime le club. Les lignes des autres clubs qui pointaient vers ses données (ex. demande de récupération d'un
     * joueur) sont détachées (lien vidé) quand c'est possible, sinon effacées.
     */
    public function supprimer(int $club): void
    {
        $liens = $this->db->fetchAllAssociative("SELECT k.TABLE_NAME t, k.COLUMN_NAME c, k.REFERENCED_TABLE_NAME r, c.IS_NULLABLE n
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.COLUMNS c
              ON c.TABLE_SCHEMA = k.TABLE_SCHEMA AND c.TABLE_NAME = k.TABLE_NAME AND c.COLUMN_NAME = k.COLUMN_NAME
            WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL");
        $tables = $this->tablesDuClub();
        $this->db->beginTransaction();
        $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $this->db->executeStatement("DELETE FROM `$table` WHERE club_id = ?", [$club]);
            }
            $this->db->executeStatement('DELETE FROM club WHERE id = ?', [$club]);
            // Lignes qui pointent encore vers des lignes effacées : lien vidé si possible, sinon ligne effacée ; on recommence
            // tant qu'il en reste (une ligne effacée peut à son tour laisser des orphelins).
            do {
                $change = 0;
                foreach ($liens as $l) {
                    $change += 'YES' === $l['n']
                        ? $this->db->executeStatement(\sprintf('UPDATE `%s` x LEFT JOIN `%s` p ON p.id = x.`%s` SET x.`%s` = NULL WHERE x.`%s` IS NOT NULL AND p.id IS NULL', $l['t'], $l['r'], $l['c'], $l['c'], $l['c']))
                        : $this->db->executeStatement(\sprintf('DELETE x FROM `%s` x LEFT JOIN `%s` p ON p.id = x.`%s` WHERE x.`%s` IS NOT NULL AND p.id IS NULL', $l['t'], $l['r'], $l['c'], $l['c']));
                }
            } while ($change > 0);
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            $this->db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            throw $e;
        }
    }
}
