<?php

namespace App\Form;

use App\Entity\Service;
use App\Enum\ServiceCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\NotNull;

class ServiceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $imageConstraints = [
            // Image vérifie le VRAI type du fichier (son contenu), pas l'extension
            new Image(
                maxSize: '10M',
                mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                mimeTypesMessage: 'Formats acceptés : JPG, PNG ou WEBP.',
                maxSizeMessage: "L'image ne doit pas dépasser {{ limit }} {{ suffix }}.",
                maxWidth: 5000,
                maxHeight: 5000,
            ),
        ];
        if ($options['require_image']) {
            $imageConstraints[] = new NotNull(message: 'Une image est obligatoire.');
        }

        $builder
            ->add('name', TextType::class, ['label' => 'Nom du service'])
            ->add('category', EnumType::class, [
                'label' => 'Catégorie',
                'class' => ServiceCategory::class,
                'choice_label' => fn (ServiceCategory $c) => $c->label(),
                'placeholder' => 'Choisir une catégorie',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'attr' => ['rows' => 4],
            ])
            ->add('price', MoneyType::class, [
                'label' => 'Prix',
                'currency' => 'EUR',
                'input' => 'string',
            ])
            ->add('duration', IntegerType::class, [
                'label' => 'Durée (minutes)',
                'attr' => ['min' => 5, 'max' => 480, 'step' => 5],
            ])
            ->add('imageFile', FileType::class, [
                'label' => $options['require_image'] ? 'Image' : 'Nouvelle image (laisser vide pour garder l\'actuelle)',
                // champ non lié à l'entité : le fichier est traité par ImageUploader
                'mapped' => false,
                'required' => $options['require_image'],
                'constraints' => $imageConstraints,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
                'help' => 'JPG, PNG ou WEBP, 10 Mo maximum (image réduite automatiquement).',
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Service proposé aux clients',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Service::class,
            'require_image' => true,
        ]);
        $resolver->setAllowedTypes('require_image', 'bool');
    }
}
