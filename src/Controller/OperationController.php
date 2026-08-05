<?php
namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\DateType; 
use Symfony\Component\Form\Extension\Core\Type\TextType; 

class OperationController extends AbstractController
{
    #[Route('/operationList', name: 'divers_operation_list')]
    public function operationList(Request $request, Connection $connection): Response
    {
        $session = $request->getSession();
        $ms = $session->get('opms', (int)date('m'));
        $an = $session->get('opan', (int)date('Y'));
    
        $comptes = $connection->fetchAllAssociative("SELECT * FROM compte_banquaire");

        $compteId = $request->query->get('compte_id') ?? $session->get('active_compte_id');

        if (!$compteId && !empty($comptes)) {
            $compte = $comptes[0];
            $compteId = $compte['id'];
        } else {
            $compte = $connection->fetchAssociative("SELECT * FROM compte_banquaire WHERE id = ?", [$compteId]);
        }
        if (!$compte) {
            return new Response("Veuillez créer un compte bancaire avant de consulter les opérations.");
        }
        $session->set('active_compte_id', $compteId);
        //  Formulaire de filtrage
        $moisForm = $this->createFormBuilder()
            ->add('mois', ChoiceType::class, [
                'choices' => ['Janvier' => 1, 'Février' => 2, 'Mars' => 3, 'Avril' => 4, 'Mai' => 5, 'Juin' => 6, 'Juillet' => 7, 'Août' => 8, 'Septembre' => 9, 'Octobre' => 10, 'Novembre' => 11, 'Décembre' => 12],
                'data' => (int)$ms, 'attr' => ['class' => 'form-control']
            ])
            ->add('an', NumberType::class, ['data' => $an, 'attr' => ['class' => 'form-control']])
            ->add('submit', SubmitType::class, ['label' => 'Charger', 'attr' => ['class' => 'btn btn-primary']])
            ->getForm();
        $moisForm->handleRequest($request);
        if ($moisForm->isSubmitted()) {
            $session->set('opms', $moisForm->get('mois')->getData());
            $session->set('opan', $moisForm->get('an')->getData());
            return $this->redirectToRoute('divers_operation_list');
        }
        $sql = "SELECT o.*, 
                       b1.banque as banque_source, 
                       b2.banque as banque_dest
                FROM operation o 
                LEFT JOIN banque b1 ON o.sbanque_id = b1.id
                LEFT JOIN banque b2 ON o.dbanque_id = b2.id
                WHERE o.compte_id = :compteId 
                AND MONTH(o.dateop) = :ms 
                AND YEAR(o.dateop) = :an
                ORDER BY o.dateop DESC";
        $ops = $connection->fetchAllAssociative($sql, [
            'compteId' => $compteId, 
            'ms' => $ms, 
            'an' => $an
        ]);
        return $this->render('operation/operationList.html.twig', [
            'ops' => $ops,
            'compte' => $compte,
            'comptes' => $comptes, 
            'moisForm' => $moisForm->createView(),
            'menuindex' => 9
        ]);
    }
    /////
    #[Route('/divers/operationAdd', name: 'divers_operation_add')]
    public function operationAdd(Request $request, Connection $connection): Response
    {
        $comptes = $connection->fetchAllAssociative("SELECT id, rib, solde FROM compte_banquaire");
        $addForm = $this->createFormBuilder()
            ->add('compte_id', ChoiceType::class, [
                'choices' => array_combine(array_column($comptes, 'rib'), array_column($comptes, 'id')), 
                'attr' => ['class' => 'form-control']
            ])
            ->add('date', DateType::class, ['widget' => 'single_text', 'data' => new \DateTime(), 'attr' => ['class' => 'form-control']])
            ->add('mode', ChoiceType::class, ['choices' => ['Débit (Entrée)' => 1, 'Crédit (Sortie)' => 2], 'attr' => ['class' => 'form-control']])
            ->add('montant', NumberType::class, ['scale' => 2, 'attr' => ['class' => 'form-control']])
            ->add('note', TextType::class, ['required' => false, 'attr' => ['class' => 'form-control']])
            ->add('submit', SubmitType::class, ['label' => 'Enregistrer', 'attr' => ['class' => 'btn btn-success']])
            ->getForm();
        $addForm->handleRequest($request);
        if ($addForm->isSubmitted() && $addForm->isValid()) {
            $data = $addForm->getData();
            $montant = (float)$data['montant'];
            // Mode 1 = Entrée (+), Mode 2 = Sortie (-)
            $adj = ($data['mode'] == 1) ? $montant : -$montant;
            $connection->insert('operation', [
                'compte_id' => $data['compte_id'],
                'dateop' => $data['date']->format('Y-m-d'),
                'montant' => $montant,
                'modeop' => $data['mode'],
                'note' => $data['note'],
                'typeop' => 1 
            ]);
            $connection->executeStatement("UPDATE compte_banquaire SET solde = solde + :adj WHERE id = :id", [
                'adj' => $adj, 'id' => $data['compte_id']
            ]);
            return $this->redirectToRoute('divers_operation_list');
        }
        return $this->render('operation/operationAdd.html.twig',
         ['addForm' => $addForm->createView()]);
    }
    #[Route('/divers/operationEdit/{id}', name: 'divers_operation_edit')]
    public function operationEdit($id, Request $request, Connection $connection): Response
    {
        $op = $connection->fetchAssociative("SELECT * FROM operation WHERE id = ?", [$id]);
        $editForm = $this->createFormBuilder()
            ->add('dateop', DateType::class, ['widget' => 'single_text', 'data' => new \DateTime($op['dateop']), 'attr' => ['class' => 'form-control']])
            ->add('montant', NumberType::class, ['data' => (float)$op['montant'], 'scale' => 2, 'attr' => ['class' => 'form-control']])
            ->add('note', TextType::class, ['data' => $op['note'], 'attr' => ['class' => 'form-control']])
            ->add('submit', SubmitType::class, ['label' => 'Modifier', 'attr' => ['class' => 'btn btn-warning']])
            ->getForm();
        $editForm->handleRequest($request);
        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $newData = $editForm->getData();

            $oldAmount = (float)$op['montant'];
            $newAmount = (float)$newData['montant'];
            
            $oldAdj = ($op['modeop'] == 1) ? -$oldAmount : $oldAmount;
            $newAdj = ($op['modeop'] == 1) ? $newAmount : -$newAmount;
            $totalAdj = $oldAdj + $newAdj;

            $connection->update('operation', [
                'dateop' => $newData['dateop']->format('Y-m-d'),
                'montant' => $newAmount,
                'note' => $newData['note']
            ], ['id' => $id]);
            $connection->executeStatement("UPDATE compte_banquaire SET solde = solde + :adj WHERE id = :id", [
                'adj' => $totalAdj, 'id' => $op['compte_id']
            ]);
            return $this->redirectToRoute('divers_operation_list');
        }
        return $this->render('operation/operationEdit.html.twig', 
        ['editForm' => $editForm->createView()]);
    }
#[Route('/divers/operationDelete/{id}', name: 'divers_operation_delete')]
public function operationDelete($id, Connection $connection): Response
{
    $op = $connection->fetchAssociative("SELECT * FROM operation WHERE id = ?", [$id]);

    if ($op) {
        $montant = (float)$op['montant'];
        // 2. Inverser l'ajustement du solde
        // Si c'était un débit (1), on retire (-). Si c'était un crédit (2), on rajoute (+).
        $adj = ($op['modeop'] == 1) ? -$montant : $montant;
        $connection->executeStatement("UPDATE compte_banquaire SET solde = solde + :adj WHERE id = :id", [
            'adj' => $adj, 
            'id' => $op['compte_id']
        ]);
        $connection->delete('operation', ['id' => $id]);
        
        $this->addFlash('success', 'Opération supprimée et solde mis à jour.');
    }
    return $this->redirectToRoute('divers_operation_list');
}
}