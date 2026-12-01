<?php

namespace App\Service;

use App\Entity\PosteOrganigramme;
use App\Entity\Utilisateur;
use App\Repository\PosteOrganigrammeRepository;
use App\Repository\UtilisateurRepository;

/**
 * Contacts du club pour l'espace des joueurs et des familles : l'organigramme (postes et personnes, sans téléphone),
 * et les postes clés (président, secrétaire…) à contacter d'un clic. Une personne de l'organigramme qui a un compte
 * (même adresse e-mail que sa fiche) reçoit un message par la messagerie du club ; sinon, un e-mail à l'adresse
 * de sa fiche.
 */
class ContactsClub
{
    /** Postes proposés en « Contacter rapidement », dans cet ordre (début du titre du poste). */
    private const RAPIDES = ['secr', 'présid', 'trésor'];

    /** @var array<int, array{titre: string, nom: ?string, compte: ?Utilisateur, email: ?string}>|null */
    private ?array $contacts = null;

    public function __construct(
        private readonly PosteOrganigrammeRepository $postes,
        private readonly Encadrement $encadrement,
        private readonly UtilisateurRepository $utilisateurs,
    ) {
    }

    /** @return list<PosteOrganigramme> postes du haut de l'organigramme (les autres sont dessous) */
    public function racines(): array
    {
        return array_values(array_filter($this->postes->findBy([], ['ordre' => 'ASC', 'id' => 'ASC']), fn (PosteOrganigramme $p) => null === $p->getParent()));
    }

    /**
     * Personne de chaque poste : nom, compte (pour la messagerie) ou adresse e-mail.
     *
     * @return array<int, array{titre: string, nom: ?string, compte: ?Utilisateur, email: ?string}> par id de poste
     */
    public function contacts(): array
    {
        if (null !== $this->contacts) {
            return $this->contacts;
        }
        $tous = $this->postes->findBy([], ['ordre' => 'ASC', 'id' => 'ASC']);
        $fiches = $this->encadrement->trouver(array_filter(array_map(fn (PosteOrganigramme $p) => $p->getPersonne(), $tous)));
        $this->contacts = [];
        foreach ($tous as $p) {
            $fiche = $p->getPersonne() ? $fiches[$p->getPersonne()] ?? null : null;
            $email = $fiche?->getEmail() ? mb_strtolower(trim($fiche->getEmail())) : null;
            $compte = $email ? $this->utilisateurs->findOneBy(['email' => $email, 'famille' => false]) : null;
            $this->contacts[(int) $p->getId()] = [
                'titre' => (string) $p->getTitre(),
                'nom' => $fiche ? trim($fiche->getPrenom() . ' ' . $fiche->getNom()) : $p->getNomLibre(),
                'compte' => $compte,
                'email' => $compte ? null : $email,
            ];
        }

        return $this->contacts;
    }

    /** @return list<array{titre: string, nom: ?string, compte: ?Utilisateur, email: ?string}> président, secrétaire… joignables */
    public function rapides(): array
    {
        $liste = [];
        foreach (self::RAPIDES as $debut) {
            foreach ($this->contacts() as $c) {
                if (str_starts_with(mb_strtolower($c['titre']), $debut) && ($c['compte'] || $c['email'])) {
                    $liste[] = $c;
                    break;
                }
            }
        }

        return \array_slice($liste, 0, 2);
    }

    /** @return array<int, Utilisateur> comptes des personnes de l'organigramme, à qui une famille peut écrire */
    public function comptes(): array
    {
        $comptes = [];
        foreach ($this->contacts() as $c) {
            if ($c['compte']) {
                $comptes[$c['compte']->getId()] = $c['compte'];
            }
        }

        return $comptes;
    }
}
