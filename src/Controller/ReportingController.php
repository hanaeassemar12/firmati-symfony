<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReportingController extends AbstractController
{
    #[Route('/reporting/quotidien', name: 'app_reporting_daily')]
    public function dailyReport(Connection $connection): Response
    {
        $today = date('Y-m-d');
        $societeId = 3; 
        // 1. KPI : Total des œufs incubés ce mois-ci
        $totalIncubeMois = $connection->fetchOne("
            SELECT SUM(quantite) 
            FROM incub 
            WHERE societe_id = ? 
            AND MONTH(incub_date) = MONTH(CURRENT_DATE()) 
            AND YEAR(incub_date) = YEAR(CURRENT_DATE())
        ", [$societeId]) ?: 0;
        // 2. KPI : Taux d'éclosion moyen global sur les 30 derniers jours
        $tauxMoyenEclosion = $connection->fetchOne("
            SELECT AVG((poussins / quantite) * 100) 
            FROM incub 
            WHERE societe_id = ? 
            AND quantite > 0 
            AND incub_date >= DATE_SUB(CURRENT_DATE(), INTERVAL 30 DAY)
        ", [$societeId]) ?: 0;
            $tauxMoyenEclosion = min($tauxMoyenEclosion, 100);
        // 3. ALERTES DU JOUR : Transferts (Mirage) à effectuer aujourd'hui
        $transfertsDuJour = $connection->fetchAllAssociative("
            SELECT i.*, 
                   f.nom as ferme_nom, 
                   a.reference as code_bande 
            FROM incub i
            LEFT JOIN affaire a ON i.affaire_id = a.id
            LEFT JOIN ferme f ON a.ferme_id = f.id
            WHERE i.societe_id = ? AND i.transf_date = ?
            ORDER BY i.id DESC
        ", [$societeId, $today]);
        // 4. ALERTES DU JOUR : Éclosions prévues aujourd'hui
        $eclosionsDuJour = $connection->fetchAllAssociative("
            SELECT i.*, 
                   f.nom as ferme_nom, 
                   a.reference as code_bande 
            FROM incub i
            LEFT JOIN affaire a ON i.affaire_id = a.id
            LEFT JOIN ferme f ON a.ferme_id = f.id
            WHERE i.societe_id = ? 
            AND i.eclos_date = ? 
            AND (i.poussins IS NULL OR i.poussins = 0)
            ORDER BY i.id DESC
        ", [$societeId, $today]);
        // 5. PLANNING : Prévisions d'éclosions pour les 7 prochains jours
        $planningEclosions = $connection->fetchAllAssociative("
        SELECT i.eclos_date, 
               SUM(i.quantite) as total_oeufs, 
               f.nom as ferme_nom, 
               a.reference as code_bande
        FROM incub i
        LEFT JOIN affaire a ON i.affaire_id = a.id
        LEFT JOIN ferme f ON a.ferme_id = f.id
        WHERE i.societe_id = ? 
              AND i.eclos_date > ? 
              AND i.eclos_date <= DATE_ADD(?, INTERVAL 30 DAY)
        GROUP BY i.eclos_date, 
                 f.nom, a.reference
        ORDER BY i.eclos_date ASC
    ", [$societeId, $today, $today]);
        // 6. RÉALISATIONS DU JOUR : Éclosions déjà saisies aujourd'hui
        $eclosionsFaitesDuJour = $connection->fetchAllAssociative("
            SELECT i.*, 
                   f.nom as ferme_nom, 
                   a.reference as code_bande 
            FROM incub i
            LEFT JOIN affaire a ON i.affaire_id = a.id
            LEFT JOIN ferme f ON a.ferme_id = f.id
            WHERE i.societe_id = ? AND i.eclos_date = ? AND i.poussins > 0
            ORDER BY i.id DESC
        ", [$societeId, $today]);
        $repartitionProduction = $connection->fetchAllAssociative("
        SELECT f.nom as ferme_nom, 
               SUM(i.quantite) as total 
        FROM incub i 
        JOIN affaire a ON i.affaire_id = a.id 
        JOIN ferme f ON a.ferme_id = f.id 
        GROUP BY f.nom LIMIT 3
    ");
        $prodParFerme = $connection->fetchAllAssociative("
            SELECT f.nom as label, 
                   SUM(i.quantite) as value 
            FROM incub i 
            JOIN affaire a ON i.affaire_id = a.id 
            JOIN ferme f ON a.ferme_id = f.id 
            GROUP BY f.nom
        ");            
        $eclosionStatus = $connection->fetchAllAssociative("
            SELECT 'Poussins' as label, 
                    SUM(poussins) as value 
            FROM incub 
            WHERE poussins > 0
            UNION
            SELECT 'Non-éclos' as label, 
                    SUM(quantite - poussins) as value 
                    FROM incub 
                    WHERE poussins > 0
        ");
        return $this->render('reporting/daily.html.twig', [
            'menuindex'          => 44,
            'totalIncubeMois'    => $totalIncubeMois,
            'tauxMoyenEclosion'  => $tauxMoyenEclosion,
            'transfertsDuJour'   => $transfertsDuJour,
            'eclosionsDuJour'    => $eclosionsDuJour,
            'planningEclosions'  => $planningEclosions, 
            'eclosionsFaitesDuJour' => $eclosionsFaitesDuJour,
            'repartitionProduction' => $repartitionProduction,
            'today'              => $today,
            'prodParFerme' => $prodParFerme,   
            'eclosionStatus' => $eclosionStatus
        ]);
    }
}