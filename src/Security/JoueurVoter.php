<?php

namespace App\Security;

use App\Entity\Categorie;
use App\Entity\Joueur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Un utilisateur voit et modifie les joueurs des secteurs auxquels il a accès
 * (ROLE_FORMATION pour la Formation, etc.). Le droit Infirmerie n'élargit pas cette liste :
 * son périmètre propre est donné par secteursMedicaux().
 *
 * @extends Voter<string, Joueur>
 */
class JoueurVoter extends Voter
{
    public const VOIR = 'JOUEUR_VOIR';
    public const MODIFIER = 'JOUEUR_MODIFIER';

    public function __construct(private readonly Security $security)
    {
    }

    /**
     * Secteurs dont l'utilisateur connecté peut consulter les joueurs.
     *
     * @return list<string>
     */
    public function secteursVisibles(): array
    {
        // Droit « voir » du secteur (le droit « modifier » l'inclut, voir la hiérarchie dans security.yaml).
        return array_keys(array_filter(
            Categorie::SECTEURS,
            fn (array $s) => $this->security->isGranted($s['lecture'])
        ));
    }

    /**
     * L'équipe choisie dans un filtre (identifiant, parmi les équipes proposées) est-elle d'un secteur que l'on modifie ?
     *
     * @param iterable<Categorie> $equipes
     */
    public function modifieEquipe(int $categorieId, iterable $equipes): bool
    {
        foreach ($equipes as $c) {
            if ($c->getId() === $categorieId) {
                return \in_array($c->getSecteur(), $this->secteursModifiables(), true);
            }
        }

        return false;
    }

    /** Secteurs que l'on voit sans pouvoir les modifier (droit « voir » seul). */
    public function secteursEnLecture(): array
    {
        return array_values(array_diff($this->secteursVisibles(), $this->secteursModifiables()));
    }

    /**
     * Périmètre médical (Infirmerie, dossiers médicaux, visite médicale) : null pour tout le club
     * (administrateur, médecin du club, compte médical seul), sinon les secteurs de l'éducateur.
     *
     * @return list<string>|null
     */
    public function secteursMedicaux(): ?array
    {
        foreach (['ROLE_ADMIN', 'ROLE_MEDECIN', 'ROLE_MEDICAL_SEUL'] as $role) {
            if ($this->security->isGranted($role)) {
                return null;
            }
        }

        // Le droit « voir » d'un secteur n'ouvre pas son médical : seuls les secteurs que l'on gère.
        return $this->secteursModifiables();
    }

    /** Ce joueur est-il dans le périmètre médical du compte connecté ? */
    public function dansPerimetreMedical(Joueur $joueur): bool
    {
        $secteurs = $this->secteursMedicaux();

        return null === $secteurs || \in_array($joueur->getCategorie()?->getSecteur(), $secteurs, true);
    }

    /**
     * Secteurs dans lesquels l'utilisateur connecté peut créer ou modifier des joueurs.
     *
     * @return list<string>
     */
    public function secteursModifiables(): array
    {
        return array_keys(array_filter(
            Categorie::SECTEURS,
            fn (array $s) => $this->security->isGranted($s['role'])
        ));
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VOIR, self::MODIFIER], true) && $subject instanceof Joueur;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $secteur = $subject->getCategorie()?->getSecteur();
        if (null === $secteur) {
            return $this->security->isGranted('ROLE_ADMIN');
        }

        $secteurs = self::VOIR === $attribute ? $this->secteursVisibles() : $this->secteursModifiables();
        if (\in_array($secteur, $secteurs, true)) {
            return true;
        }

        // Rattaché pour la saison à une équipe d'un secteur visible (surclassé ou en renfort) : sa fiche se consulte.
        return self::VOIR === $attribute && [] !== array_filter(
            $subject->getEquipesSaison(),
            fn ($e) => \in_array($e->getCategorie()->getSecteur(), $secteurs, true),
        );
    }
}
