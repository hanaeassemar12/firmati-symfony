<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/fermee')]
final class FermeeController extends AbstractController
{
    /**
     * Liste des fermes en SQL pur
     */
    #[Route('/', name: 'app_fermee_index', methods: ['GET'])]
    public function index(Connection $connection): Response
    {
        $sid = 3; // ID de votre société
        $fermes = $connection->fetchAllAssociative(
            "SELECT * FROM fermee WHERE societe_id = ? ORDER BY nom ASC", 
            [$sid]
        );

        return $this->render('fermee/index.html.twig', [
            'fermes' => $fermes,
        ]);
    }

    /**
     * Création d'une ferme en SQL pur
     */
    #[Route('/new', name: 'app_fermee_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $connection): Response
    {
        if ($request->isMethod('POST')) {
            $connection->insert('fermee', [
                'nom'        => $request->request->get('nom'),
                'emplacement'=> $request->request->get('emplacement'),
                'societe_id' => 3 // Valeur fixe demandée
            ]);

            $this->addFlash('success', 'Ferme créée avec succès.');
            return $this->redirectToRoute('app_fermee_index');
        }

        return $this->render('fermee/new.html.twig');
    }

    /**
     * Édition d'une ferme en SQL pur
     */
    #[Route('/{id}/edit', name: 'app_fermee_edit', methods: ['GET', 'POST'])]
    public function edit($id, Request $request, Connection $connection): Response
    {
        $ferme = $connection->fetchAssociative("SELECT * FROM fermee WHERE id = ?", [$id]);

        if (!$ferme) {
            throw $this->createNotFoundException('Ferme non trouvée');
        }

        if ($request->isMethod('POST')) {
            $connection->update('fermee', [
                'nom'         => $request->request->get('nom'),
                'emplacement' => $request->request->get('emplacement'),
            ], ['id' => $id]);

            $this->addFlash('success', 'Ferme mise à jour.');
            return $this->redirectToRoute('app_fermee_index');
        }

        return $this->render('fermee/edit.html.twig', [
            'fermee' => $ferme,
        ]);
    }

    /**
     * Suppression en SQL pur
     */
    #[Route('/delete/{id}', name: 'app_fermee_delete', methods: ['POST', 'GET'])]
    public function delete($id, Connection $connection): Response
    {
        $connection->delete('fermee', ['id' => $id]);
        $this->addFlash('success', 'Ferme supprimée.');

        return $this->redirectToRoute('app_fermee_index');
    }
}