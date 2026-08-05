<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard')]
    public function index(Connection $connection): Response 
    {
        $sid = 3; 
        // 1. Total œufs ramassés 
        $totalRamassage = $connection->fetchOne("
            SELECT SUM(r.quantite) 
            FROM ramassage r
            JOIN fermee f ON r.fermee_id = f.id
            WHERE f.societe_id = ?", [$sid]) ?? 0;

        $totalLots = $connection->fetchOne("
            SELECT COUNT(l.id) 
            FROM lot_incubation l
            JOIN fermee f ON l.fermee_id = f.id
            WHERE f.societe_id = ?", [$sid]) ?? 0;

        $moyenneTaux = $connection->fetchOne("
            SELECT AVG((e.poussins_reussis / l.quantite_mise) * 100)
            FROM eclosion e
            JOIN lot_incubation l ON e.lot_incubation_id = l.id
            JOIN fermee f ON l.fermee_id = f.id
            WHERE f.societe_id = ? AND l.quantite_mise > 0", [$sid]) ?? 0;

        return $this->render('dashboard/index.html.twig', [
            'totalRamassage' => $totalRamassage,
            'totalLots'      => $totalLots,
            'moyenneTaux'    => round($moyenneTaux, 2), 
        ]);
    }
}