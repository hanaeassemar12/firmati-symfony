<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/eclosion')]
class EclosionController extends AbstractController
{
    #[Route('/', name: 'app_eclosion_index', methods: ['GET'])]
    public function index(Connection $connection): Response
    {
        $sid = 3; 
            $sql = "
                SELECT 
                    e.*, 
                    l.quantite_mise, 
                    f.nom as nom_ferme 
                FROM eclosion e
                JOIN lot_incubation l ON e.lot_incubation_id = l.id
                JOIN fermee f ON l.fermee_id = f.id
                WHERE f.societe_id = 3
            ";
        $eclosions = $connection->fetchAllAssociative($sql, [$sid]);

        return $this->render('eclosion/index.html.twig', [
            'eclosions' => $eclosions,
        ]);
    }
    #[Route('/new', name: 'app_eclosion_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $connection): Response
    {
        $lots = $connection->fetchAllAssociative("SELECT id, code_lot FROM lot_incubation");

        if ($request->isMethod('POST')) {
            $data = $request->request->all();
            
            $connection->insert('eclosion', [
                'lot_incubation_id' => $data['lot_id'],
                'date_eclosion'     => $data['date'],
                'poussins_reussis'  => $data['reussis'],
                'oeufs_clairs'      => $data['clairs'],
                'morts_embryonnaire'=> $data['morts'],
                'note'              => $data['note'] ?? null,
            ]);
            $this->addFlash('success', 'Éclosion enregistrée avec succès.');
            return $this->redirectToRoute('app_eclosion_index');
        }
        return $this->render('eclosion/new.html.twig', [
            'lots' => $lots,
        ]);
    }
    #[Route('/delete/{id}', name: 'app_eclosion_delete')]
    public function delete($id, Connection $connection): Response
    {
        $connection->delete('eclosion', ['id' => $id]);
        $this->addFlash('success', 'Éclosion supprimée.');
        
        return $this->redirectToRoute('app_eclosion_index');
    }
}