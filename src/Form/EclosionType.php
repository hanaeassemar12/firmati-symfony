<?php

namespace App\Form;

use App\Entity\Eclosion;
use App\Entity\LotIncubation;
use App\Repository\LotIncubationRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EclosionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('lot_incubation', EntityType::class, [
                'class' => LotIncubation::class,
                'label' => 'Choisir le Lot',
                'query_builder' => function (LotIncubationRepository $er) {
                    return $er->createQueryBuilder('l')
                        ->join('l.fermee', 'f')
                        ->where('f.societe_id = :sid')
                        ->setParameter('sid', 3);
                },
            ])
            ->add('date_eclosion', null, [
                'widget' => 'single_text',
                'label' => 'Date d\'éclosion'
            ])
            ->add('poussins_reussis', null, ['label' => 'Nombre de poussins (Réussis)'])
            ->add('oeufs_clairs', null, ['label' => 'Œufs clairs'])
            ->add('morts_embryonnaires', null, ['label' => 'Morts embryonnaires'])
        ;
    }
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Eclosion::class,
        ]);
    }
}