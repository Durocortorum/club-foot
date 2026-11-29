<?php

namespace App\Form;

use App\Entity\Arbitre;
use App\Entity\Categorie;
use App\Entity\Dirigeant;
use App\Entity\Educateur;
use App\Entity\Intervenant;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Fiche de l'encadrement (éducateur, dirigeant, administratif, bénévole, arbitre) : mêmes données, mais les champs « Club »
 * s'adaptent au poste (voir poste()).
 */
class IntervenantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $poste = self::poste($options['data_class']);
        $builder
            ->add('nom')
            ->add('prenom', null, ['label' => 'Prénom'])
            ->add('dateNaissance', DateType::class, ['label' => 'Date de naissance', 'widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false])
            ->add('photo', PhotoType::class)
            ->add('fonction', null, ['label' => $poste['fonction'][0], 'required' => false, 'attr' => ['placeholder' => $poste['fonction'][1]]]);
        if ($poste['fonction2']) {
            $builder->add('fonction2', null, ['label' => $poste['fonction2'], 'required' => false]);
        }
        if ($poste['diplome']) {
            $builder
                ->add('diplome', null, ['label' => $poste['diplome'][0], 'required' => false, 'attr' => ['placeholder' => $poste['diplome'][1]]])
                ->add('dateDiplome', DateType::class, ['label' => 'Obtenu le', 'widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false]);
        }
        $builder
            ->add('permis', null, ['label' => 'Permis de conduire', 'required' => false, 'attr' => ['maxlength' => 30, 'placeholder' => 'ex. : B, ou B et D1'], 'help' => 'Catégories du permis ; vide si pas de permis. Le contrôle du permis se fait dans Transport → Conducteurs.'])
            ->add('licence', null, ['label' => $poste['licence'], 'required' => false])
            ->add('ancien', CheckboxType::class, ['label' => 'A quitté le club', 'required' => false])
            ->add('adresse', null, ['required' => false])
            ->add('codePostal', null, ['label' => 'Code postal', 'required' => false])
            ->add('ville', null, ['required' => false])
            ->add('telFixe', TelType::class, ['label' => 'Tél. fixe', 'required' => false])
            ->add('telPortable1', TelType::class, ['label' => 'Portable', 'required' => false])
            ->add('telPortable2', TelType::class, ['label' => 'Portable 2', 'required' => false])
            ->add('telProfessionnel', TelType::class, ['label' => 'Tél. professionnel', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'E-mail', 'required' => false])
            ->add('memo', TextareaType::class, ['label' => 'Mémo', 'required' => false]);

        // Éducateur, dirigeant : équipes dont il s'occupe.
        if (is_a($options['data_class'], Educateur::class, true) || is_a($options['data_class'], Dirigeant::class, true)) {
            $builder->add('equipes', EntityType::class, [
                'class' => Categorie::class,
                'label' => 'Équipes',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'by_reference' => false,
                'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('c')->orderBy('c.ordre')->addOrderBy('c.nom'),
                'help' => $poste['equipes'],
            ]);
        }

        // Arbitre : niveau et équipement fourni par le club.
        if (is_a($options['data_class'], Arbitre::class, true)) {
            $builder
                ->add('niveau', ChoiceType::class, ['label' => 'Niveau', 'required' => false, 'placeholder' => '—', 'choices' => array_combine(Arbitre::NIVEAUX, Arbitre::NIVEAUX)])
                ->add('equipement', TextareaType::class, ['label' => 'Équipement fourni', 'required' => false, 'attr' => ['rows' => 3, 'placeholder' => 'ex. : 2 tenues, sifflet, cartons, drapeaux, montre…']]);
        }
    }

    /**
     * Champs « Club » selon le poste : libellé et exemple de la fonction, seconde fonction, diplôme (éducateur seulement),
     * libellé de la licence, aide des équipes. Aussi utilisé par la fiche (libellés).
     *
     * @return array{fonction: array{string, string}, fonction2: ?string, diplome: ?array{string, string}, licence: string, equipes: string}
     */
    public static function poste(string $classe): array
    {
        return match (true) {
            is_a($classe, Educateur::class, true) => ['fonction' => ['Rôle', 'ex. : principal, adjoint, gardiens'], 'fonction2' => 'Autre rôle',
                'diplome' => ['Diplôme d\'entraîneur', 'ex. : CFF1, CFF3, BMF, BEF'], 'licence' => 'N° de licence', 'equipes' => 'Les équipes qu\'il entraîne cette saison.'],
            is_a($classe, Dirigeant::class, true) => ['fonction' => ['Fonction au club', 'ex. : président, trésorier'], 'fonction2' => 'Autre fonction',
                'diplome' => null, 'licence' => 'N° de licence dirigeant', 'equipes' => 'Les équipes qu\'il accompagne (dirigeant d\'équipe), s\'il y en a.'],
            is_a($classe, Arbitre::class, true) => ['fonction' => ['Rôle', 'ex. : jeune arbitre, officiel'], 'fonction2' => null,
                'diplome' => null, 'licence' => 'N° de licence', 'equipes' => ''],
            is_a($classe, \App\Entity\Benevole::class, true) => ['fonction' => ['Mission', 'ex. : buvette, transport'], 'fonction2' => 'Autre mission',
                'diplome' => null, 'licence' => 'N° de licence (s\'il en a une)', 'equipes' => ''],
            default => ['fonction' => ['Poste', 'ex. : secrétariat, accueil'], 'fonction2' => 'Autre mission',
                'diplome' => null, 'licence' => 'N° de licence (s\'il en a une)', 'equipes' => ''],
        };
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Intervenant::class]);
    }
}
