<?php

namespace App\Form;

use App\Entity\Fermee;
use App\Entity\Ramassage;
use App\Entity\TypeOeuf;
use App\Repository\FermeeRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RamassageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('quantite', null, ['label' => 'Quantité d\'oeufs'])
            ->add('date_ramassage', null, [
                'widget' => 'single_text',
                'label' => 'Date de collecte'
            ])
            ->add('fermee', EntityType::class, [
                'class' => Fermee::class,
                'choice_label' => 'nom',
                'label' => 'Provenance (Ferme)',
                'query_builder' => function (FermeeRepository $er) {
                    return $er->createQueryBuilder('f')
                        ->where('f.societe_id = :sid')
                        ->setParameter('sid', 3);
                },
            ])
            ->add('type_oeuf', EntityType::class, [
                'class' => TypeOeuf::class,
                'choice_label' => 'libelle',
                'label' => 'Type d\'oeuf',
            ])
            ->add('lot_incubation');
        ;
    }
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Ramassage::class,
        ]);
    }
}