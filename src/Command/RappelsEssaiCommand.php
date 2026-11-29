<?php

namespace App\Command;

use App\Entity\Club;
use App\Entity\Utilisateur;
use App\Service\AccesFamille;
use App\Service\CourrielClub;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Rappels de fin d'essai gratuit, par e-mail aux administrateurs des clubs qui n'ont pas encore choisi de formule :
 * 7 jours avant la fin, la veille (ou le dernier jour), puis une fois l'essai terminé (dans les 7 jours qui suivent).
 * Chaque rappel ne part qu'une fois (Club::rappelEssai) ; un code d'essai qui prolonge l'essai relance les rappels.
 * Lancée chaque nuit par outils/sauvegarde-nuit.sh.
 *
 *   php bin/console app:rappels-essai
 */
#[AsCommand(name: 'app:rappels-essai', description: 'Envoie les rappels de fin d\'essai gratuit aux administrateurs des clubs')]
class RappelsEssaiCommand extends Command
{
    /** Étapes dans l'ordre : un rappel déjà envoyé n'est pas renvoyé, ni un rappel plus ancien. */
    private const ETAPES = ['j7', 'j1', 'fin'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly CourrielClub $courriel,
        private readonly AccesFamille $acces,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->acces->emailActif()) {
            $io->note('Envoi des e-mails désactivé : aucun rappel.');

            return Command::SUCCESS;
        }
        $aujourdhui = new \DateTimeImmutable('today');
        $envoyes = 0;
        foreach ($this->em->getRepository(Club::class)->findBy(['formule' => null]) as $club) {
            if (!$club->getEssaiJusquAu()) {
                continue;
            }
            $jours = (int) $aujourdhui->diff($club->getEssaiJusquAu())->format('%r%a'); // jours restants (négatif : fini)
            $etape = match (true) {
                $jours < -7 || $jours > 7 => null,
                $jours < 0 => 'fin',
                $jours <= 1 => 'j1',
                default => 'j7',
            };
            $deja = array_search($club->getRappelEssai(), self::ETAPES, true);
            if (null === $etape || (false !== $deja && array_search($etape, self::ETAPES, true) <= $deja)) {
                continue;
            }
            $admins = array_filter($this->em->getRepository(Utilisateur::class)->findBy(['club' => $club]),
                fn (Utilisateur $u) => $u->getEmail() && \in_array('ROLE_ADMIN', $u->getRoles(), true) && !str_ends_with((string) $u->getEmail(), '.invalid'));
            foreach ($admins as $admin) {
                $this->envoyer($club, $admin, $etape, $jours);
                ++$envoyes;
            }
            $club->setRappelEssai($etape);
            $this->em->flush();
            $io->text(\sprintf('%s : rappel « %s » à %d administrateur(s).', $club->getNom(), $etape, \count($admins)));
        }
        $io->success(\sprintf('%d rappel(s) envoyé(s).', $envoyes));

        return Command::SUCCESS;
    }

    private function envoyer(Club $club, Utilisateur $admin, string $etape, int $jours): void
    {
        $fin = $club->getEssaiJusquAu()->format('d/m/Y');
        [$sujet, $texte] = match ($etape) {
            'j7' => [\sprintf('Votre essai gratuit se termine dans %d jours', $jours),
                \sprintf('L\'essai gratuit de %s se termine le %s. Pour continuer sans interruption, choisissez dès maintenant la formule qui vous convient : le prix dépend de la taille de votre club et des options voulues.', $club->getNom(), $fin)],
            'j1' => [0 === $jours ? 'Dernier jour de votre essai gratuit' : 'Votre essai gratuit se termine demain',
                \sprintf('L\'essai gratuit de %s se termine le %s. Pensez à choisir votre formule pour continuer à utiliser l\'application avec vos équipes et vos familles.', $club->getNom(), $fin)],
            default => ['Votre essai gratuit est terminé',
                \sprintf('L\'essai gratuit de %s s\'est terminé le %s. Toutes vos données sont conservées : choisissez votre formule pour continuer.', $club->getNom(), $fin)],
        };
        try {
            $this->mailer->send($this->courriel->message($club, (string) $admin->getEmail(), $club->getNom() . ' : ' . mb_strtolower($sujet, 'UTF-8'), [
                'titre' => $sujet,
                'salutation' => 'Bonjour ' . $admin->getPrenom() . ',',
                'paragraphes' => [$texte, 'Vous avez un code d\'essai ? Vous pouvez aussi le taper sur la même page.'],
                'bouton' => ['libelle' => 'Choisir ma formule', 'url' => $this->urls->generate('app_abonnement', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ]));
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Rappel d\'essai non envoyé à {email} : {erreur}', ['email' => $admin->getEmail(), 'erreur' => $e->getMessage()]);
        }
    }
}
