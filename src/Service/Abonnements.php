<?php

namespace App\Service;

use App\Entity\Categorie;
use App\Entity\Club;
use App\Entity\CodeEssai;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Abonnement d'un club : taille (licenciés, équipes), prix de chaque formule et options, essai gratuit et codes d'essai.
 * Les formules et les prix sont dans config/packages/abonnements.yaml.
 */
class Abonnements
{
    /** @param array{paliers: list<int>, mois_saison: int, formules: array<string, array<string, mixed>>, options: array<string, array<string, mixed>>, editeurs: ?string} $config */
    public function __construct(
        #[Autowire('%abonnements%')] private readonly array $config,
        #[Autowire('%legal%')] private readonly array $legal,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function config(): array
    {
        return $this->config;
    }

    /** Nouveau club : essai gratuit (durée des conditions de vente). */
    public function demarrerEssai(Club $club): void
    {
        $club->setEssaiJusquAu(new \DateTimeImmutable('today +' . (int) ($this->legal['essai_jours'] ?? 30) . ' days'));
    }

    /**
     * Taille du club : joueurs actifs, équipes qui ont des joueurs, et si toutes sont de l'école de foot.
     *
     * @return array{licencies: int, equipes: int, ecole_seule: bool, palier: int}
     */
    public function taille(Club $club): array
    {
        $db = $this->em->getConnection();
        $licencies = (int) $db->fetchOne('SELECT COUNT(*) FROM joueur WHERE club_id = ? AND ancien = 0', [$club->getId()]);
        $secteurs = $db->fetchFirstColumn('SELECT c.secteur FROM categorie c WHERE c.club_id = ? AND EXISTS (SELECT 1 FROM joueur j WHERE j.categorie_id = c.id AND j.ancien = 0)', [$club->getId()]);
        $palier = 0;
        foreach ($this->config['paliers'] as $i => $seuil) {
            if ($licencies > $seuil) {
                $palier = $i + 1;
            }
        }

        return [
            'licencies' => $licencies,
            'equipes' => \count($secteurs),
            'ecole_seule' => [] !== $secteurs && [] === array_diff($secteurs, [Categorie::SECTEUR_ECOLE_FOOT]),
            'palier' => $palier,
        ];
    }

    /**
     * Formules proposées à ce club, avec leur prix par mois (null : pas possible pour sa taille, avec la raison).
     *
     * @return array<string, array{nom: string, resume: string, prix: ?int, raison: ?string}>
     */
    public function formules(Club $club): array
    {
        $t = $this->taille($club);
        $liste = [];
        foreach ($this->config['formules'] as $cle => $f) {
            $prix = isset($f['par_equipe']) ? $f['par_equipe'] * max(1, $t['equipes']) : ($f['prix'][$t['palier']] ?? null);
            $raison = null;
            if (isset($f['max_equipes']) && $t['equipes'] > $f['max_equipes']) {
                $raison = \sprintf('jusqu\'à %d équipe%s', $f['max_equipes'], $f['max_equipes'] > 1 ? 's' : '');
            } elseif (isset($f['max_joueurs']) && $t['licencies'] > $f['max_joueurs']) {
                $raison = \sprintf('jusqu\'à %d joueurs', $f['max_joueurs']);
            } elseif (!empty($f['ecole_seule']) && !$t['ecole_seule']) {
                $raison = 'seulement pour une école de foot (U6 à U11)';
            } elseif (null === $prix) {
                $raison = 'pas proposée à cette taille de club';
            }
            $liste[$cle] = ['nom' => $f['nom'], 'resume' => $f['resume'], 'prix' => $raison ? null : (int) $prix, 'raison' => $raison];
        }

        return $liste;
    }

    /**
     * Prix par mois d'une formule et de ses options (les options déjà comprises dans la formule sont gratuites).
     *
     * @param list<string> $options
     */
    public function prix(Club $club, string $formule, array $options): ?int
    {
        $base = $this->formules($club)[$formule]['prix'] ?? null;
        if (null === $base) {
            return null;
        }
        foreach (array_unique($options) as $o) {
            $opt = $this->config['options'][$o] ?? null;
            if ($opt && !\in_array($formule, $opt['inclus_dans'] ?? [], true)) {
                $base += (int) $opt['prix'];
            }
        }

        return $base;
    }

    /** Code d'essai tapé par un club : jours ajoutés à son essai. Renvoie un message d'erreur, ou null si c'est bon. */
    public function appliquerCode(Club $club, string $saisie): ?string
    {
        $code = $this->em->getRepository(CodeEssai::class)->findOneBy(['code' => CodeEssai::normaliser($saisie)]);
        if (!$code) {
            return 'Code inconnu : vérifiez l\'orthographe.';
        }
        if ($club->getCodeEssai() === $code->getCode()) {
            return 'Ce code a déjà été utilisé par votre club.';
        }
        if ($refus = $code->refus()) {
            return $refus;
        }
        $depart = max(new \DateTimeImmutable('today'), $club->getEssaiJusquAu() ?? new \DateTimeImmutable('today'));
        $club->setEssaiJusquAu($depart->modify('+' . $code->getJours() . ' days'))->setCodeEssai($code->getCode());
        $code->utiliser();

        return null;
    }

    /** Inscription réservée aux clubs qui ont un code d'essai valable (phase pilote, INSCRIPTION_SUR_CODE=1). */
    public function inscriptionSurCode(): bool
    {
        return (bool) ($this->config['inscription_sur_code'] ?? false);
    }

    /** Raison pour laquelle un code ne peut pas servir à une inscription, ou null s'il est valable. */
    public function refusCode(string $saisie): ?string
    {
        $code = '' !== trim($saisie) ? $this->em->getRepository(CodeEssai::class)->findOneBy(['code' => CodeEssai::normaliser($saisie)]) : null;
        if (!$code) {
            return '' === trim($saisie) ? 'Un code d\'invitation est nécessaire pour créer un club.' : 'Code inconnu : vérifiez l\'orthographe.';
        }

        return $code->refus();
    }

    /** Ce compte est-il l'éditeur de l'application (adresses dans EDITEUR_EMAILS) ? */
    public function estEditeur(?Utilisateur $u): bool
    {
        $emails = array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), explode(',', (string) ($this->config['editeurs'] ?? ''))));

        return $u && \in_array(mb_strtolower((string) $u->getEmail()), $emails, true);
    }
}
