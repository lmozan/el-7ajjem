<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Modification du profil par le client lui-même.
 * L'email et les rôles ne sont volontairement PAS dans ce formulaire :
 * un client ne peut pas se donner ROLE_ADMIN en ajoutant un champ au HTML.
 */
class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'Prénom'])
            ->add('lastName', TextType::class, ['label' => 'Nom'])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('avatarFile', FileType::class, [
                'label' => 'Photo de profil',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    // Vérifie le VRAI contenu du fichier, pas son extension
                    new Image(
                        maxSize: '10M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Formats acceptés : JPG, PNG ou WEBP.',
                        maxSizeMessage: "L'image ne doit pas dépasser {{ limit }} {{ suffix }}.",
                        maxWidth: 5000,
                        maxHeight: 5000,
                    ),
                ],
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'help' => 'JPG, PNG ou WEBP, 10 Mo maximum (image réduite automatiquement). Laisser vide pour garder la photo actuelle.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
