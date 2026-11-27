<?php

namespace App\Form;

use App\Entity\Praticien;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Length;

class PraticienType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom')
            ->add('prenom')
            ->add('specialite')
            ->add('telephone')
            ->add('user', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'email',
                'required' => false,
                'placeholder' => 'Aucun compte utilisateur',
            ])
        ;

        if ($options['create_user']) {
            $builder
                ->add('email', EmailType::class, [
                    'mapped' => false,
                    'required' => false,
                    'label' => 'New Practitioner Email',
                ])
                ->add('plainPassword', PasswordType::class, [
                    'mapped' => false,
                    'required' => false,
                    'label' => 'Initial Password',
                    'constraints' => [
                        new Length(
                            min: 6,
                            minMessage: 'Password must be at least {{ limit }} characters.',
                        ),
                    ],
                ])
            ;
        }

        $builder->add('photo', FileType::class, [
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
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Praticien::class,
            'create_user' => false,
        ]);
    }
}