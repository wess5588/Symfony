<?php

namespace App\Form;

use App\Entity\Praticien;
use App\Entity\Service;
use App\Repository\ServiceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class PraticienType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isCreate = (bool) $options['create_user'];

        $builder
            ->add('nom')
            ->add('prenom')
            ->add('specialite', EntityType::class, [
                'class' => Service::class,
                'choice_label' => 'titre',
                'placeholder' => 'Choisir une spécialité / un service',
                'query_builder' => static fn (ServiceRepository $serviceRepository) => $serviceRepository
                    ->createQueryBuilder('s')
                    ->orderBy('s.titre', 'ASC'),
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner une spécialité.'),
                ],
            ])
            ->add('telephone')
            ->add('email', EmailType::class, [
                'mapped' => false,
                'label' => $isCreate ? 'New Practitioner Email' : 'Practitioner Email',
                'data' => $options['current_email'],
                'constraints' => [
                    new NotBlank(message: 'Please enter an email address.'),
                    new Email(message: 'Please enter a valid email address.'),
                ],
            ])
            ->add('plainPassword', PasswordType::class, [
                'mapped' => false,
                'required' => $isCreate,
                'label' => $isCreate ? 'Initial Password' : 'New Password (optional)',
                'constraints' => $isCreate
                    ? [
                        new NotBlank(message: 'Please enter an initial password.'),
                        new Length(
                            min: 6,
                            minMessage: 'Password must be at least {{ limit }} characters.',
                        ),
                    ]
                    : [
                        new Length(
                            min: 6,
                            minMessage: 'Password must be at least {{ limit }} characters.',
                        ),
                    ],
            ])
            ->add('photo', FileType::class, [
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File(
                        maxSize: '5M',
                        mimeTypes: [
                            'image/jpeg',
                            'image/png',
                            'image/webp',
                        ],
                        mimeTypesMessage: 'Please upload a valid JPEG, PNG, or WebP image.',
                    ),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Praticien::class,
            'create_user' => false,
            'current_email' => null,
        ]);

        $resolver->setAllowedTypes('create_user', 'bool');
        $resolver->setAllowedTypes('current_email', ['null', 'string']);
    }
}