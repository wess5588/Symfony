<?php

namespace App\Form;

use App\Entity\Praticien;
use App\Entity\RendezVous;
use App\Entity\Service;
use App\Entity\User;
use App\Repository\PraticienRepository;
use App\Repository\ServiceRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

class RendezVousType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('service', EntityType::class, [
                'class' => Service::class,
                'label' => 'Service / Spécialité',
                'choice_label' => static fn (Service $service): string => sprintf(
                    '%s (%s TND - %d min)',
                    $service->getTitre(),
                    $service->getPrix(),
                    $service->getDuree()
                ),
                'placeholder' => 'Choisir un service',
                'query_builder' => static fn (ServiceRepository $repo) => $repo
                    ->createQueryBuilder('s')
                    ->orderBy('s.titre', 'ASC'),
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner un service.'),
                ],
            ])
            ->add('praticien', EntityType::class, [
                'class' => Praticien::class,
                'label' => 'Praticien',
                'choice_label' => static fn (Praticien $praticien): string => sprintf(
                    'Dr. %s %s',
                    $praticien->getNom(),
                    $praticien->getPrenom()
                ),
                'placeholder' => 'Choisir un praticien',
                'query_builder' => static fn (PraticienRepository $repo) => $repo
                    ->createQueryBuilder('p')
                    ->orderBy('p.nom', 'ASC'),
                'constraints' => [
                    new NotBlank(message: 'Veuillez sélectionner un praticien.'),
                ],
            ])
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