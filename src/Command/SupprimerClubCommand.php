<?php

namespace App\Command;

use App\Service\SuppressionClub;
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
 * Aussi possible depuis la page Éditeur (même service SuppressionClub).
 *
 *   php bin/console app:club-supprimer --club=12               aperçu : lignes qui seraient effacées, table par table
 *   php bin/console app:club-supprimer --club=12 --confirmer   supprime
 */
#[AsCommand(name: 'app:club-supprimer', description: 'Supprime un club et toutes ses données')]
class SupprimerClubCommand extends Command
{
    public function __construct(private readonly Connection $db, private readonly SuppressionClub $suppression)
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
        $apercu = $this->suppression->apercu($club);
        $io->title(\sprintf('Club « %s » (n° %d)', $nom, $club));
        $io->table(['Table', 'Lignes effacées'], array_map(null, array_keys($apercu['lignes']), array_values($apercu['lignes'])));
        $io->listing(array_map(fn ($e) => 'Compte : ' . $e, $apercu['comptes']));
        if (!$input->getOption('confirmer')) {
            $io->note('Aperçu seulement. Pour supprimer : faites une sauvegarde (~/sauve.sh), puis relancez avec --confirmer.');

            return Command::SUCCESS;
        }
        $this->suppression->supprimer($club);
        $io->success(\sprintf('Club « %s » supprimé.', $nom));

        return Command::SUCCESS;
    }
}
