<?php

namespace App\Service;

use App\Entity\Club;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Export complet des données d'un club (droit à la portabilité, restitution en fin d'abonnement) : un fichier ZIP
 * avec un tableau CSV (ouvrable dans Excel) par type de données, et les photos.
 * Ne sont jamais exportés : le médical (réservé au médecin du club) et les secrets techniques (mots de passe chiffrés,
 * jetons, clés de paiement, abonnements aux notifications).
 */
class ExportClub
{
    /** Tables écartées : données de santé, secrets et données purement techniques. */
    private const TABLES_EXCLUES = ['blessure', 'mesure', 'contact_medical', 'demande_acces_medical', 'abonnement_push', 'connexion_hello_asso'];

    /** Colonnes écartées dans toutes les tables (secrets) et colonnes médicales de la fiche joueur. */
    private const COLONNES_EXCLUES = '/password|jeton|secret|token|cle_|_cle$|empreinte|renseignements_medicaux|numero_secu|nom_assure|^medecin$|tel_medecin/i';

    /** Libellés des tableaux (sinon le nom technique). */
    private const NOMS = [
        'joueur' => 'Joueurs', 'categorie' => 'Equipes', 'rencontre' => 'Matchs', 'participation' => 'Feuilles de match', 'but' => 'Buts',
        'presence' => 'Presences', 'entrainement' => 'Entrainements', 'seance' => 'Seances', 'exercice' => 'Exercices', 'educateur' => 'Educateurs',
        'dirigeant' => 'Dirigeants', 'benevole' => 'Benevoles', 'arbitre' => 'Arbitres', 'administratif' => 'Administratifs', 'utilisateur' => 'Comptes',
        'cotisation' => 'Cotisations', 'paiement' => 'Paiements', 'operation' => 'Recettes et depenses', 'sponsor' => 'Sponsors', 'convocation' => 'Convocations',
        'convoque' => 'Convoques', 'message' => 'Messages', 'resultat_test' => 'Resultats des tests', 'type_test' => 'Tests (catalogue)', 'sanction' => 'Discipline',
        'bulletin_scolaire' => 'Bulletins scolaires', 'stage' => 'Stages', 'evenement' => 'Evenements', 'tache' => 'Taches', 'historique_externe' => 'Saisons dans d\'autres clubs',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Photos $photos,
    ) {
    }

    /** Fabrique le ZIP et renvoie le chemin du fichier temporaire (à supprimer après l'envoi). */
    public function zip(Club $club): string
    {
        $db = $this->em->getConnection();
        $tables = $db->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'club_id' ORDER BY TABLE_NAME");
        $chemin = tempnam(sys_get_temp_dir(), 'export-club-');
        $zip = new \ZipArchive();
        $zip->open($chemin, \ZipArchive::OVERWRITE);
        $resume = [];
        $photos = [];
        foreach ($tables as $table) {
            if (\in_array($table, self::TABLES_EXCLUES, true)) {
                continue;
            }
            $lignes = $db->fetchAllAssociative(\sprintf('SELECT * FROM `%s` WHERE club_id = ? ORDER BY id', $table), [$club->getId()]);
            if (!$lignes) {
                continue;
            }
            $colonnes = array_values(array_filter(array_keys($lignes[0]), fn (string $c) => !preg_match(self::COLONNES_EXCLUES, $c)));
            $csv = fopen('php://temp', 'w+');
            fwrite($csv, "\xEF\xBB\xBF"); // Excel reconnaît l'UTF-8 (accents)
            fputcsv($csv, $colonnes, ';');
            foreach ($lignes as $l) {
                fputcsv($csv, array_map(fn (string $c) => $l[$c], $colonnes), ';');
                if (!empty($l['photo']) && ($p = $this->photos->chemin((string) $l['photo']))) {
                    $photos[basename($p)] = $p;
                }
            }
            rewind($csv);
            $nom = (self::NOMS[$table] ?? $table) . '.csv';
            $zip->addFromString($nom, (string) stream_get_contents($csv));
            fclose($csv);
            $resume[] = \sprintf('%s : %d ligne%s', $nom, \count($lignes), \count($lignes) > 1 ? 's' : '');
        }
        foreach ($photos as $nom => $p) {
            $zip->addFile($p, 'photos/' . $nom);
        }
        $zip->addFromString('LISEZ-MOI.txt', implode("\r\n", [
            'Export des données du club ' . $club->getNom() . ' – ' . date('d/m/Y H:i'),
            '',
            'Chaque fichier .csv s\'ouvre dans Excel (séparateur point-virgule). Les colonnes « …_id » relient les tableaux entre eux',
            '(par exemple joueur_id renvoie à la colonne id du fichier Joueurs.csv). Les photos sont dans le dossier « photos ».',
            '',
            'Ne figurent pas dans cet export : les données médicales (blessures, visite médicale, contacts médicaux, renseignements',
            'médicaux et numéro de sécurité sociale des fiches), réservées au médecin du club, et les secrets techniques (mots de passe',
            'chiffrés, liens d\'activation, clés de paiement). Pour les données médicales, adressez votre demande à l\'éditeur.',
            '',
            'Contenu :',
            ...$resume,
            \count($photos) . ' photo' . (\count($photos) > 1 ? 's' : ''),
        ]));
        $zip->close();

        return $chemin;
    }
}
