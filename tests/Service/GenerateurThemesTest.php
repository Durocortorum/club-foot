<?php

namespace App\Tests\Service;

use App\Entity\Categorie;
use App\Service\BibliothequeExercices;
use App\Service\GenerateurSeance;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Thèmes tactiques (défendre en bloc, profondeur, ressortie, ailes, fixation…) : à chaque niveau, une séance sur un
 * de ces thèmes contient au moins un exercice qui le travaille, et la durée totale est respectée.
 */
class GenerateurThemesTest extends KernelTestCase
{
    public function testChaqueThemeEstDansUneSeuleFamille(): void
    {
        $ranges = array_merge(...array_values(GenerateurSeance::FAMILLES));
        sort($ranges);
        $themes = array_keys(GenerateurSeance::THEMES);
        sort($themes);
        self::assertSame($themes, $ranges);
    }

    /** « Spécifique gardien » seul : que des ateliers du gardien, sans jeu final ; avec un autre thème : un atelier du gardien en plus. */
    public function testSeanceSpecifiqueGardien(): void
    {
        self::bootKernel();
        $generateur = static::getContainer()->get(GenerateurSeance::class);
        $tous = static::getContainer()->get(BibliothequeExercices::class)->tous();
        $role = fn ($e) => current(array_filter($tous, fn ($t) => $t['titre'] === preg_replace('/^(Échauffement|Jeu final) – /u', '', (string) $e->getTitre())))['role'] ?? null;
        foreach (['U9' => Categorie::SECTEUR_ECOLE_FOOT, 'U13' => Categorie::SECTEUR_PREFORMATION, 'U17' => Categorie::SECTEUR_FORMATION, 'Seniors' => Categorie::SECTEUR_ELITE] as $nom => $secteur) {
            $categorie = (new Categorie())->setNom($nom)->setSecteur($secteur);
            $seance = $generateur->composer($categorie, new \DateTimeImmutable('2026-12-04'), 60, ['gardien'], null);
            $exercices = $seance->getExercices()->toArray();
            self::assertSame(60, array_sum(array_map(fn ($e) => $e->getDuree(), $exercices)), "$nom : durée respectée");
            self::assertSame(['g'], array_values(array_unique(array_map($role, $exercices))), "$nom : que des ateliers du gardien");
            self::assertSame('Spécifique gardien', $seance->getTheme());

            $mixte = $generateur->composer($categorie, new \DateTimeImmutable('2026-12-04'), 75, ['finition', 'gardien'], null);
            self::assertContains('g', array_map($role, $mixte->getExercices()->toArray()), "$nom : un atelier du gardien dans la séance");
        }
    }

    public function testChaqueThemeAUnExerciceAChaqueNiveau(): void
    {
        self::bootKernel();
        $generateur = static::getContainer()->get(GenerateurSeance::class);
        $bibliotheque = static::getContainer()->get(BibliothequeExercices::class);
        $titres = [];
        foreach ($bibliotheque->tous() as $cle => $e) {
            $titres[$e['titre']] = $cle;
        }
        $themesDe = new \ReflectionMethod($generateur, 'themesDe');
        $nouveaux = ['defendre_bloc', 'defendre_avancant', 'profondeur', 'ressortie', 'ailes', 'changement_aile', 'fixation', 'deplacements', 'centres', 'technique', 'devant_but', 'vivacite'];
        $niveaux = ['U9' => Categorie::SECTEUR_ECOLE_FOOT, 'U13' => Categorie::SECTEUR_PREFORMATION, 'U17' => Categorie::SECTEUR_FORMATION, 'Seniors' => Categorie::SECTEUR_ELITE];
        foreach ($niveaux as $nom => $secteur) {
            $categorie = (new Categorie())->setNom($nom)->setSecteur($secteur);
            foreach ($nouveaux as $theme) {
                $seance = $generateur->composer($categorie, new \DateTimeImmutable('2026-12-02'), 75, [$theme], null);
                $exercices = $seance->getExercices()->toArray();
                self::assertSame(75, array_sum(array_map(fn ($e) => $e->getDuree(), $exercices)), "$nom, $theme : durée respectée");
                $travaille = array_filter($exercices, function ($e) use ($titres, $themesDe, $generateur, $theme) {
                    $titre = preg_replace('/^(Échauffement|Jeu final) – /u', '', (string) $e->getTitre());

                    return isset($titres[$titre]) && \in_array($theme, $themesDe->invoke($generateur, $titres[$titre]), true);
                });
                self::assertNotEmpty($travaille, "$nom : un exercice sur le thème « " . GenerateurSeance::THEMES[$theme] . ' »');
            }
        }
    }
}
