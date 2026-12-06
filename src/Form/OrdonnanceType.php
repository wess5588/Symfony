<?php

namespace App\Form;

use App\Entity\Ordonnance;
use App\Entity\Praticien;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class OrdonnanceType extends AbstractType
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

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
                'placeholder' => 'Sélectionner un patient',
                'query_builder' => static function (UserRepository $userRepository) {
                    return $userRepository->createQueryBuilder('u')
                        ->where('u.roles NOT LIKE :praticien')
                        ->andWhere('u.roles NOT LIKE :admin')
                        ->setParameter('praticien', '%"ROLE_PRATICIEN"%')
                        ->setParameter('admin', '%"ROLE_ADMIN"%')
                        ->orderBy('u.email', 'ASC');
                },
            ])
        ;

        if ($this->security->isGranted('ROLE_ADMIN')) {
            $builder->add('praticien', EntityType::class, [
                'class' => Praticien::class,
                'choice_label' => static fn (Praticien $praticien): string => trim(($praticien->getNom() ?? '').' '.($praticien->getPrenom() ?? '')),
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Ordonnance::class,
        ]);
    }
}