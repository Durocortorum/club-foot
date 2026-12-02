<?php

namespace App\Form;

use App\Entity\Club;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Nom, logo et couleurs du club. Les champs pilotent l'aperçu en direct (apparence_controller.js).
 */
class ClubType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', null, [
                'label' => 'Nom du club',
                'help' => 'Affiché dans l\'en-tête, sur la page de connexion et dans les statistiques. Les matchs déjà saisis restent reconnus.',
                'attr' => ['maxlength' => 80, 'data-apparence-target' => 'nom', 'data-action' => 'apparence#nom'],
            ])
            ->add('couleur', ColorType::class, [
                'label' => 'Couleur principale',
                'help' => 'En-tête, boutons, liens et graphiques.',
                'attr' => ['data-apparence-target' => 'couleur', 'data-action' => 'apparence#apercu'],
            ])
            ->add('couleurTexte', ColorType::class, [
                'label' => 'Couleur du texte sur la couleur principale',
                'help' => 'Blanc en général ; noir si la couleur principale est claire (jaune, ciel…).',
                'attr' => ['data-apparence-target' => 'texte', 'data-action' => 'apparence#apercu'],
            ])
            ->add('couleurAccent', ColorType::class, [
                'label' => 'Couleur de la touche',
                'help' => 'Boutons, icônes et éléments actifs sur le fond sombre (jaune par défaut). Le texte posé dessus est choisi tout seul.',
                'attr' => ['data-apparence-target' => 'accent', 'data-action' => 'apparence#apercu'],
            ])
            ->add('couleurFond', ColorType::class, [
                'label' => 'Couleur du fond',
                'help' => 'Fond des pages, bleu nuit par défaut. N\'importe quelle teinte, assez foncée pour que les textes clairs se lisent bien.',
                'attr' => ['data-apparence-target' => 'fond', 'data-action' => 'apparence#apercu'],
            ])
            ->add('couleurCarte', ColorType::class, [
                'label' => 'Couleur des cartes',
                'help' => 'Blocs, tableaux et formulaires posés sur le fond. En général un peu plus claire que le fond (bouton « Assortie au fond »).',
                'attr' => ['data-apparence-target' => 'carte', 'data-action' => 'apparence#apercu'],
            ])
            ->add('storyNoms', ChoiceType::class, [
                'label' => 'Noms des joueurs sur les stories',
                'choices' => ['Prénom et nom (Yanis Moreau)' => 'complet', 'Prénom et initiale (Yanis M.)' => 'court', 'Aucun nom (numéro du maillot)' => 'aucun'],
                'help' => 'Images à partager sur Instagram ou Facebook depuis le Match Live (but, carton, changement…). Pour des mineurs, « Prénom et initiale » ou « Aucun nom » est plus prudent.',
            ])
            ->add('fichierLogo', FileType::class, [
                'label' => 'Nouveau logo',
                'mapped' => false,
                'required' => false,
                'help' => 'PNG (de préférence avec fond transparent), JPEG ou WebP, 4 Mo au plus.',
                'constraints' => [new Image(maxSize: '4M', mimeTypes: ['image/png', 'image/jpeg', 'image/webp'], mimeTypesMessage: 'Envoyez une image PNG, JPEG ou WebP.')],
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp', 'data-apparence-target' => 'fichier', 'data-action' => 'apparence#logo'],
            ])
            ->add('logoOrigine', CheckboxType::class, [
                'label' => 'Revenir au logo d\'origine',
                'mapped' => false,
                'required' => false,
            ])
            // Coordonnées : en bas de chaque e-mail du club (convocations, invitations, codes...).
            ->add('adresse', null, ['label' => 'Adresse', 'required' => false, 'attr' => ['placeholder' => 'Stade, rue, code postal, ville']])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('emailContact', EmailType::class, [
                'label' => 'E-mail de contact',
                'required' => false,
                'help' => 'Quand une famille répond à un e-mail du club, sa réponse arrive à cette adresse.',
            ])
            ->add('siteWeb', UrlType::class, ['label' => 'Site internet', 'required' => false, 'default_protocol' => 'https', 'attr' => ['placeholder' => 'https://…']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Club::class]);
    }
}
