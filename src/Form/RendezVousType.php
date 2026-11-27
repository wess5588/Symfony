<?php

namespace App\Form;

use App\Entity\RendezVous;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RendezVousType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('dateHeure', null, [
                'widget' => 'single_text',
            ])
            ->add('motif')
        ;

        if ($options['is_admin']) {
            $builder
                ->add('statut', ChoiceType::class, [
                    'choices' => [
                        'En attente' => 'en_attente',
                        'Confirme' => 'confirme',
                        'Annule' => 'annule',
                    ],
                ])
                ->add('patient', EntityType::class, [
                    'class' => User::class,
                    'choice_label' => 'email',
                ])
            ;
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RendezVous::class,
            'is_admin' => false,
        ]);
    }
}