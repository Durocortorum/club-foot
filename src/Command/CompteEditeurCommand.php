<?php

namespace App\Command;

use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Crée le compte de l'éditeur de l'application, rattaché à aucun club : il ne voit que la page Éditeur.
 * L'adresse doit aussi figurer dans EDITEUR_EMAILS. Le mot de passe se choisit ensuite avec « Mot de passe oublié ».
 *
 *   php bin/console app:compte-editeur contact@exemple.fr --prenom=Michel --nom=Descotes
 */
#[AsCommand(name: 'app:compte-editeur', description: 'Crée le compte de l\'éditeur, sans club')]
class CompteEditeurCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du compte éditeur')
            ->addOption('prenom', null, InputOption::VALUE_REQUIRED, 'Prénom affiché', 'Michel')
            ->addOption('nom', null, InputOption::VALUE_REQUIRED, 'Nom affiché', 'Descotes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse e-mail invalide.');

            return Command::INVALID;
        }
        $existant = $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);
        if ($existant) {
            $io->error(\sprintf('Un compte existe déjà avec cette adresse%s.', $existant->getClub() ? ' (club « ' . $existant->getClub()->getNom() . ' »)' : ', sans club'));

            return Command::FAILURE;
        }
        $compte = (new Utilisateur())->setEmail($email)->setPrenom((string) $input->getOption('prenom'))->setNom((string) $input->getOption('nom'))->setRolesAttribues([]);
        $this->em->persist($compte);
        $this->em->flush();
        $io->success(\sprintf('Compte éditeur créé (sans club) : %s. Mot de passe à choisir avec « Mot de passe oublié ».', $email));

        return Command::SUCCESS;
    }
}
