<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/lot/incubation')]
final class LotIncubationController extends AbstractController
{
    #[Route('/', name: 'app_lot_incubation_index', methods: ['GET'])]
    public function index(Connection $connection): Response
    {
        $sid = 3; 
        $sql = "
            SELECT l.*, f.nom as nom_ferme 
            FROM lot_incubation l
            JOIN fermee f ON l.fermee_id = f.id
            WHERE f.societe_id = ?
            ORDER BY l.date_placement DESC
        ";
        $lots = $connection->fetchAllAssociative($sql, [$sid]);

        return $this->render('lot_incubation/index.html.twig', [
            'lot_incubations' => $lots,
        ]);
    }
    #[Route('/new', name: 'app_lot_incubation_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $connection): Response
    {
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM fermee WHERE societe_id = 3");

        if ($request->isMethod('POST')) {
            $connection->insert('lot_incubation', [
                'fermee_id'      => $request->request->get('ferme_id'),
                'code_lot'       => $request->request->get('code_lot'),
                'quantite_mise'  => $request->request->get('quantite_mise'),
                'date_placement' => $request->request->get('date_placement'),
                'note'           => $request->request->get('note'),
            ]);
            $this->addFlash('success', 'Lot d\'incubation créé avec succès.');
            return $this->redirectToRoute('app_lot_incubation_index');
        }
        return $this->render('lot_incubation/new.html.twig', [
            'fermes' => $fermes
        ]);
    }
    #[Route('/{id}', name: 'app_lot_incubation_show', methods: ['GET'])]
    public function show($id, Connection $connection): Response
    {
        $sql = "
            SELECT l.*, f.nom as nom_ferme 
            FROM lot_incubation l
            JOIN fermee f ON l.fermee_id = f.id
            WHERE l.id = ?
        ";
        $lot = $connection->fetchAssociative($sql, [$id]);
        if (!$lot) throw $this->createNotFoundException('Lot introuvable');

        return $this->render('lot_incubation/show.html.twig', [
            'lot_incubation' => $lot,
        ]);
    }
    #[Route('/{id}/edit', name: 'app_lot_incubation_edit', methods: ['GET', 'POST'])]
    public function edit($id, Request $request, Connection $connection): Response
    {
        $lot = $connection->fetchAssociative("SELECT * FROM lot_incubation WHERE id = ?", [$id]);
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM fermee WHERE societe_id = 3");

        if ($request->isMethod('POST')) {
            $connection->update('lot_incubation', [
                'fermee_id'      => $request->request->get('ferme_id'),
                'code_lot'       => $request->request->get('code_lot'),
                'quantite_mise'  => $request->request->get('quantite_mise'),
                'date_placement' => $request->request->get('date_placement'),
                'note'           => $request->request->get('note'),
            ], ['id' => $id]);

            $this->addFlash('success', 'Lot mis à jour.');
            return $this->redirectToRoute('app_lot_incubation_index');
        }
        return $this->render('lot_incubation/edit.html.twig', [
            'lot_incubation' => $lot,
            'fermes'         => $fermes
        ]);
    }
    #[Route('/delete/{id}', name: 'app_lot_incubation_delete', methods: ['POST', 'GET'])]
    public function delete($id, Connection $connection): Response
    {
        $connection->delete('lot_incubation', ['id' => $id]);
        $this->addFlash('success', 'Lot supprimé.');
        return $this->redirectToRoute('app_lot_incubation_index');
    }
}