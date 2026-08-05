<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CreditsClientController extends AbstractController
{
    #[Route('/credit/client', name: 'app_credits_client')]
    public function creditClient(Request $request, Connection $connection): Response
    {
        $client_id   = $request->query->get('client_id');
        $all_clients = $request->query->get('all_clients');
        $date_debut  = $request->query->get('date_debut') ?: null;
        $date_fin    = $request->query->get('date_fin') ?: null;

        $clients = $connection->fetchAllAssociative(
            "SELECT * FROM client ORDER BY rs"
        );
        $detailsCredits = [];
        $detailsGlobaux = [];

       $grandTotalVente =0;
        $grandTotalRegle  = 0;
        $grandTotalCredit = 0;

        $grandTotalDetailVente = 0;
        $grandTotalDetailRegle = 0;
        $grandTotalDetailReste = 0;

        if ($all_clients || $client_id) {
            $conditionsDateVente = "";
            $conditionsDateRegle = "";
            $paramsDate = [];

            if ($date_debut && $date_fin) {
                $conditionsDateVente = " WHERE date BETWEEN :date_debut AND :date_fin ";
                $conditionsDateRegle = " WHERE v.date BETWEEN :date_debut AND :date_fin ";
                $paramsDate = [
                    'date_debut' => $date_debut,
                    'date_fin'   => $date_fin
                ];
            }
            $sqlGlobal = "
                SELECT 
                    c.id AS client_id,
                    c.rs AS Nom,
                    IFNULL(v_total.total_ventes, 0) AS Montant_vente,
                    IFNULL(r_total.total_regle, 0) AS Montant_regle,
                    (IFNULL(v_total.total_ventes, 0) - IFNULL(r_total.total_regle, 0)) AS Credit
                FROM client c
                LEFT JOIN (
                    SELECT client_id, SUM(quantite * prixunitaire) AS total_ventes
                    FROM vente
                    $conditionsDateVente
                    GROUP BY client_id
                ) v_total ON c.id = v_total.client_id
                LEFT JOIN (
                    SELECT v.client_id, SUM(cr.montant) AS total_regle
                    FROM creglement cr
                    JOIN vente v ON cr.vente_id = v.id
                    $conditionsDateRegle
                    GROUP BY v.client_id
                ) r_total ON c.id = r_total.client_id        
            ";
            $paramsGlobal = $paramsDate;
            if (!$all_clients && $client_id) {
                $sqlGlobal .= " WHERE c.id = :clientId ";
                $paramsGlobal['clientId'] = $client_id;      
            }
            $sqlGlobal .= " HAVING Credit <> 0 ";
            $sqlGlobal .= " ORDER BY Credit DESC ";
            $detailsGlobaux = $connection->fetchAllAssociative($sqlGlobal, $paramsGlobal);
            // GRAND TOTAL GLOBAL
            foreach ($detailsGlobaux as $ligne) {
                $grandTotalVente  += (float) $ligne['Montant_vente'];
                $grandTotalRegle  += (float) $ligne['Montant_regle'];
                $grandTotalCredit += (float) $ligne['Credit'];
            }
            // TABLEAU DETAILS
            $sqlDetails = "
                SELECT 
                    c.id AS client_id,
                    c.rs AS nom,
                    f.nom AS ferme,
                    v.quantite AS quantite,
                    v.prixunitaire AS prixunitaire,
                    v.id AS vente_id,
                    v.date AS date_vente,
                    (v.quantite * v.prixunitaire) AS montant_total_vente,
                    COALESCE(r_detail.total_regle, 0) AS montant_regle,
                    ((v.quantite * v.prixunitaire) - COALESCE(r_detail.total_regle, 0)) AS reste_a_payer
                FROM vente v
                JOIN client c ON v.client_id = c.id
                LEFT JOIN ferme f ON v.ferme_id = f.id
                LEFT JOIN (
                    SELECT vente_id, SUM(montant) AS total_regle
                    FROM creglement
                    GROUP BY vente_id
                ) r_detail ON v.id = r_detail.vente_id
                WHERE 1=1 
            ";
            $paramsDetails = [];
            if ($client_id) {
                $sqlDetails .= " AND c.id = :clientId ";
                $paramsDetails['clientId'] = $client_id;
            }
            if ($date_debut && $date_fin) {
                $sqlDetails .= " AND v.date BETWEEN :date_debut AND :date_fin ";
                $paramsDetails['date_debut'] = $date_debut;
                $paramsDetails['date_fin']   = $date_fin;
            }
            $sqlDetails .= "HAVING ABS(reste_a_payer) > 1 ";
            $sqlDetails .= " ORDER BY v.date DESC ";
            $detailsCredits = $connection->fetchAllAssociative($sqlDetails, $paramsDetails);
            // GRAND TOTAL DETAILS
            foreach ($detailsCredits as $detail) {
                $grandTotalDetailVente += (float) $detail['montant_total_vente'];
                $grandTotalDetailRegle += (float) $detail['montant_regle'];
                $grandTotalDetailReste += (float) $detail['reste_a_payer'];
            }
        }
        return $this->render('credits_client/creditClient.html.twig', [
            'detailsCredits'          => $detailsCredits,
            'detailsGlobaux'          => $detailsGlobaux,
            'clients'                 => $clients,
            'client_id'               => $client_id,
            'all_clients'             => $all_clients,
            'date_debut'              => $date_debut,
            'date_fin'                => $date_fin,
            'grandTotalVente'         => $grandTotalVente,
            'grandTotalRegle'         => $grandTotalRegle,
            'grandTotalCredit'        => $grandTotalCredit,
            'grandTotalDetailVente'   => $grandTotalDetailVente,
            'grandTotalDetailRegle'   => $grandTotalDetailRegle,
            'grandTotalDetailReste'   => $grandTotalDetailReste,
            'menuindex'               => 27
        ]);
    }
}
