<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SituationClientPoussinController extends AbstractController
{
    #[Route('/situation-clients-poussins', name: 'app_situation_clients_poussins')]
    public function index(Request $request, Connection $connection): Response
    {
        $clientId = $request->query->get('client_id');
        $fermeId = $request->query->get('ferme_id');
        $dateDebut = $request->query->get('date_debut');
        $dateFin = $request->query->get('date_fin');

        $sql = "SELECT 
                    v.id, 
                    v.incub_id, 
                    c.id as client_id,
                    c.rs as client_nom, 
                    i.incub_date as date_vente, 
                    a.ferme_id,
                    v.quantite, 
                    v.prix_unitaire,
                    v.total_ligne as montant_total,
                    COALESCE((
                        SELECT SUM(r.montant) 
                        FROM incub_reglement r 
                        WHERE r.incub_id = v.incub_id AND r.client_id = c.id
                    ), 0) as montant_paye
                FROM incub_vente v
                JOIN client c ON v.client_id = c.id
                JOIN incub i ON v.incub_id = i.id
                LEFT JOIN affaire a ON i.affaire_id = a.id
                WHERE i.societe_id = 2";

        $params = [];

        if (!empty($clientId)) {
            $sql .= " AND c.id = :client_id";
            $params['client_id'] = $clientId;
        }
        if (!empty($fermeId)) {
            $sql .= " AND a.ferme_id = :ferme_id";
            $params['ferme_id'] = $fermeId;
        }
        if (!empty($dateDebut)) {
            $sql .= " AND i.incub_date >= :date_debut";
            $params['date_debut'] = $dateDebut;
        }
        if (!empty($dateFin)) {
            $sql .= " AND i.incub_date <= :date_fin";
            $params['date_fin'] = $dateFin;
        }

        $sql .= " ORDER BY i.incub_date DESC";

        $clientsSituation = $connection->fetchAllAssociative($sql, $params);

        $totalMontantGlobal = 0;
        $totalPayeGlobal = 0;
        $totalResteGlobal = 0;

        foreach ($clientsSituation as &$item) {
            $item['reste_a_payer'] = $item['montant_total'] - $item['montant_paye'];
            $totalMontantGlobal += $item['montant_total'];
            $totalPayeGlobal += $item['montant_paye'];
            $totalResteGlobal += $item['reste_a_payer'];
        }
        $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2 ORDER BY nom ASC");

        return $this->render('situation/clients_poussins.html.twig', [
            'clientsSituation' => $clientsSituation,
            'clients' => $clients,
            'fermes' => $fermes,
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
            'totals' => [
                'montant' => $totalMontantGlobal,
                'paye' => $totalPayeGlobal,
                'reste' => $totalResteGlobal
            ],
            'filters' => [
                'client_id' => $clientId,
                'ferme_id' => $fermeId,
                'date_debut' => $dateDebut,
                'date_fin' => $dateFin,
            ]
        ]);
    }
}