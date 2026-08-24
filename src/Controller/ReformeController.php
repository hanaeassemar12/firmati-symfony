<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReformeController extends AbstractController
{
    #[Route('/reforme', name: 'app_reforme_index')]
    public function index(Connection $connection): Response
    {
        $sql = "SELECT v.*, cl.rs AS client_nom, a.reference AS affaire_nom, t.name AS type_reg_nom 
                FROM vente_reforme v
                LEFT JOIN client cl ON v.client_id = cl.id
                LEFT JOIN affaire a ON v.affaire_id = a.id
                LEFT JOIN type_operation t ON v.type_reg = t.id
                ORDER BY v.date_vente DESC";
        
        $reformes = $connection->fetchAllAssociative($sql);

        return $this->render('reforme/index.html.twig', [
            'reformes' => $reformes,
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
        ]);
    }

    #[Route('/reforme/new', name: 'app_reforme_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $connection): Response
    {
        if ($request->isMethod('POST')) {
            $nombreSujets = (int)$request->request->get('nombre_sujets');
            $prixUnitaire = (float)$request->request->get('prix_unitaire');
            $total = $nombreSujets * $prixUnitaire;

            $connection->insert('vente_reforme', [
                'date_vente'     => $request->request->get('date_vente'),
                'client_id'      => (int)$request->request->get('client_id'),
                'affaire_id'     => (int)$request->request->get('affaire_id'),
                'nombre_sujets'  => $nombreSujets,
                'poids_kg'       => (float)$request->request->get('poids_kg'),
                'prix_unitaire'  => $prixUnitaire,
                'montant_total'  => $total,
                'montant_paye'   => (float)$request->request->get('montant_paye'),
                'type_reg'       => (int)$request->request->get('type_reg'),
                'societe_id'     => 2
            ]);

            return $this->redirectToRoute('app_reforme_index');
        }

        $clients = $connection->fetchAllAssociative("
            SELECT id, rs 
            FROM client 
            WHERE societe_id = 2 AND type_client = 'repro' 
            ORDER BY rs ASC
        ");

        $affaires = $connection->fetchAllAssociative("
            SELECT a.id, a.reference 
            FROM affaire a
            JOIN ferme f ON a.ferme_id = f.id
            WHERE a.societe_id = 2 
              AND f.type_ferme = 2 
              AND a.date_close IS NULL
            ORDER BY a.reference ASC
        ");

        $typesOperation = $connection->fetchAllAssociative("
            SELECT id, name 
            FROM type_operation 
            ORDER BY id ASC
        ");

        return $this->render('reforme/new.html.twig', [
            'clients' => $clients,
            'affaires' => $affaires,
            'types_operation' => $typesOperation,
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
        ]);
    }
}