<?php

namespace App\Form;

use App\Entity\Mortalite;
use App\Entity\Fermee;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MortaliteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('date', DateType::class, [
                'widget' => 'single_text',
                'data' => new \DateTime(),
                'label' => 'Date du constat'
            ])
            ->add('fermee', EntityType::class, [
                'class' => 'App\Entity\Fermee',
                'choice_label' => 'nom',
                'label' => 'Site (Jemaa 1, 2 ou 3)'
            ])
            ->add('nb_morts_femelles', IntegerType::class, [
                'label' => 'Mortalité Femelles',
                'attr' => ['min' => 0]
            ])
            ->add('nb_morts_males', IntegerType::class, [
                'label' => 'Mortalité Mâles',
                'attr' => ['min' => 0]
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Mortalite::class,
        ]);
    }
}