<?php

namespace App\Form;

use App\Entity\Fermee;
use App\Entity\LotIncubation;
use App\Repository\FermeeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class LotIncubationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('quantite_mise', null, [
                'label' => 'Nombre d\'œufs mis en couveuse',
                'attr' => ['placeholder' => 'Ex: 5000']
            ])
            ->add('date_placement', null, [
                'widget' => 'single_text',
                'label' => 'Date de mise en couveuse'
            ])
            ->add('fermee', EntityType::class, [
                'class' => Fermee::class,
                'choice_label' => 'nom',
                'label' => 'Ferme d\'origine',
                'query_builder' => function (FermeeRepository $er) {
                    return $er->createQueryBuilder('f')
                        ->where('f.societe_id = :sid')
                        ->setParameter('sid', 3);
                },
            ])
        ;
    }
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LotIncubation::class,
        ]);
    }
}