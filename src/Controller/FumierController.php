<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FumierController extends AbstractController
{
    #[Route('/fumier', name: 'app_fumier_list')]
    public function index(Connection $connection): Response
    {
        $sql = "SELECT 
                    f.id,
                    f.date_vente,
                    c.rs AS client_nom,
                    f.tonnage,
                    f.prix_unitaire,
                    f.montant_total,
                    f.montant_paye,
                    (f.montant_total - f.montant_paye) AS reste_a_payer
                FROM vente_fumier f
                JOIN client c ON f.client_id = c.id
                WHERE f.societe_id = :societeId
                ORDER BY f.date_vente DESC";
        $fumiers = $connection->fetchAllAssociative($sql, ['societeId' => 2]);
        return $this->render('fumier/index.html.twig', [
            'fumiers' => $fumiers,
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
        ]);
    }
    // 2. Ajouter une vente de fumier (Gestion fumier)
    #[Route('/fumier/ajouter', name: 'app_fumier_ajouter')]
    public function ajouter(Request $request, Connection $connection): Response
    {
        if ($request->isMethod('POST')) {
            $clientId = $request->request->get('client_id');
            $dateVente = $request->request->get('date_vente');
            $tonnage = $request->request->get('tonnage');
            $pu = $request->request->get('prix_unitaire');
            $montantPaye = $request->request->get('montant_paye', 0);
            // Calcul automatique de montant total
            $montantTotal = $tonnage * $pu;
            $sql = "INSERT INTO vente_fumier (client_id, societe_id, date_vente, tonnage, prix_unitaire, montant_total, montant_paye) 
                    VALUES (:client_id, :societe_id, :date_vente, :tonnage, :pu, :total, :paye)";   
            $connection->executeStatement($sql, [
                'client_id' => $clientId,
                'societe_id' => 2,
                'date_vente' => $dateVente,
                'tonnage' => $tonnage,
                'pu' => $pu,
                'total' => $montantTotal,
                'paye' => $montantPaye
            ]);
            return $this->redirectToRoute('app_fumier_list');
        }
        $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
        return $this->render('fumier/ajouter.html.twig', [
            'clients' => $clients,
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
        ]);
    }
    // 3. Situation Client (Récapitulatif)
    #[Route('/fumier/situation', name: 'app_fumier_situation')]
    public function situation(Connection $connection): Response
    {
        $sql = "SELECT 
                    c.rs AS client_nom,
                    SUM(f.tonnage) AS total_tonnage,
                    SUM(f.montant_total) AS total_montant,
                    SUM(f.montant_paye) AS total_paye,
                    SUM(f.montant_total - f.montant_paye) AS reste_a_payer
                FROM vente_fumier f
                JOIN client c ON f.client_id = c.id
                WHERE f.societe_id = :societeId
                GROUP BY c.id, c.rs
                ORDER BY c.rs ASC";
        $situations = $connection->fetchAllAssociative($sql, ['societeId' => 2]);
        return $this->render('fumier/situation.html.twig', [
            'situations' => $situations,
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
        ]);
    }
}