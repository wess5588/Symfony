<?php

namespace App\Form;

use App\Entity\Ordonnance;
use App\Entity\Praticien;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class OrdonnanceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre')
            ->add('contenu')
            ->add('dateCreation', null, [
                'widget' => 'single_text',
            ])
            ->add('patient', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'email',
            ])
            ->add('praticien', EntityType::class, [
                'class' => Praticien::class,
                'choice_label' => static fn (Praticien $praticien): string => trim(($praticien->getNom() ?? '').' '.($praticien->getPrenom() ?? '')),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Ordonnance::class,
        ]);
    }
}