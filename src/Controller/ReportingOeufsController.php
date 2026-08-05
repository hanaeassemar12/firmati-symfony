<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ReportingOeufsController extends AbstractController
{
    /*
<li>
    <a href="{{ path('app_reporting_oeufs') }}">
        <i class="fa fa-chart-line"></i>
        <span class="nav-label">Reporting Œufs</span>
    </a>
</li>
    */
    #[Route('/reporting/oeufs', name: 'app_reporting_oeufs')]
    public function reporting(Connection $connection): Response
    {
        // KPI Production
        $stats = $connection->fetchAssociative("
            SELECT
            COALESCE(SUM(CASE WHEN pod.categorie_id = 5 THEN pod.quantite ELSE 0 END),0) total_oac,
            COALESCE(SUM(CASE WHEN pod.categorie_id = 1 THEN pod.quantite ELSE 0 END),0) oeufs_sales,
            COALESCE(SUM(CASE WHEN pod.categorie_id = 2 THEN pod.quantite ELSE 0 END),0) oeufs_casses,
            COALESCE(SUM(CASE WHEN pod.categorie_id = 3 THEN pod.quantite ELSE 0 END),0) double_jaune,
            COALESCE(SUM(CASE WHEN pod.categorie_id = 6 THEN pod.quantite ELSE 0 END),0) oeufs_blancs,
            COALESCE(SUM(CASE WHEN pod.categorie_id = 7 THEN pod.quantite ELSE 0 END),0) dechets,
            COALESCE(SUM(CASE WHEN pod.categorie_id = 8 THEN pod.quantite ELSE 0 END),0) consommes,
            COALESCE(SUM(pod.quantite),0) total_production

            FROM prod_oeufs_details pod
        ");
        // KPI Incubation
        $incubation = $connection->fetchAssociative("
            SELECT
                COALESCE(SUM(poussins),0) poussins,
                COALESCE(SUM(dechet),0) dechet_incub,
                COALESCE(SUM(oeufs_clairs),0) oeufs_clairs
            FROM incub
        ");
        // CA Global
        $ca = $connection->fetchAssociative("
            SELECT
                COALESCE(SUM(total_ligne),0) ca
            FROM incub_vente
        ");
        // Paiements
        $paye = $connection->fetchAssociative("
            SELECT
                COALESCE(SUM(montant),0) paye
            FROM incub_reglement
        ");
        // Production par ferme
        $fermes = $connection->fetchAllAssociative("
            SELECT
                f.nom AS ferme,
                COALESCE(
                    SUM(
                        CASE
                            WHEN pod.categorie_id = 5
                            THEN pod.quantite
                            ELSE 0
                        END
                    ),
                0) AS oac,
                COALESCE(SUM(i.poussins),0) AS poussins
            FROM ferme f
            LEFT JOIN affaire a
                ON a.ferme_id = f.id
            LEFT JOIN prod_oeufs po
                ON po.affaire_id = a.id
            LEFT JOIN prod_oeufs_details pod
                ON pod.prod_oeufs_id = po.id
            LEFT JOIN incub i
                ON i.affaire_id = a.id
            GROUP BY f.id,f.nom
            ORDER BY f.nom
        ");
        // Rentabilité des lots
        $rentabilite = $connection->fetchAllAssociative("
            SELECT
                i.id AS lot,
                COALESCE(SUM(v.total_ligne),0) AS ca,
                (
                    SELECT COALESCE(SUM(r.montant),0)
                    FROM incub_reglement r
                    WHERE r.incub_id = i.id
                ) AS paye
            FROM incub i
            LEFT JOIN incub_vente v
                ON v.incub_id = i.id
            GROUP BY i.id
            ORDER BY i.id DESC
        ");
        foreach ($rentabilite as &$r) {
            $r['reste'] = $r['ca'] - $r['paye'];
        }
        unset($r);
        return $this->render('reporting/oeufs.html.twig', [
            'stats'       => $stats,
            'incubation'  => $incubation,
            'ca'          => $ca,
            'paye'        => $paye,
            'fermes'      => $fermes,
            'rentabilite' => $rentabilite

        ]);
    }
}