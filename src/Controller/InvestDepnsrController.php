<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
//use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Attribute\Route;


class InvestDepnsrController extends AbstractController
{
    #[Route('/invest/depnsr', name: 'app_invest_depnsr')]
    public function index(Request $request, Connection $connection): Response
    {
       
        $dateDebut = $request->query->get('date_debut', date('Y-01-01'));
        $dateFin   = $request->query->get('date_fin', date('Y-m-d'));
        $nbJours   = $request->query->getInt('nb_jours', 60);

        // 1. Depense echue par fournisseur
        $sqldepnsparfrs = "
            SELECT r.fournisseur, r.ferme, 
            SUM(r.montant) AS montant_total_depenses, 
            SUM(r.total_regle_par_depense) AS total_regle, 
            SUM(r.reste_a_regler_par_depense) AS reste_a_regler,
            SUM(CASE WHEN r.status = 'overdue' THEN r.reste_a_regler_par_depense ELSE 0 END) AS montant_overdue,
            SUM(CASE WHEN r.status = 'notoverdue' THEN r.reste_a_regler_par_depense ELSE 0 END) AS montant_not_overdue
            FROM (
                SELECT fs.rs AS fournisseur, f.nom AS ferme, d.id, (d.quantite * d.prixunitaire) AS montant, 
                COALESCE(SUM(fr.montant), 0) AS total_regle_par_depense, 
                ((d.quantite * d.prixunitaire) - COALESCE(SUM(fr.montant), 0)) AS reste_a_regler_par_depense, 
                CASE WHEN DATEDIFF(CURRENT_DATE, a.date_deb) >= :nbJours THEN 'overdue' ELSE 'notoverdue' END AS status
                FROM depense d
                LEFT JOIN affaire a ON a.id = d.affaire_id 
                LEFT JOIN freglement fr ON fr.depense_id = d.id 
                LEFT JOIN ferme f ON f.id = d.ferme_id 
                LEFT JOIN fournisseur fs ON fs.id = d.fournisseur_id
                WHERE a.date_deb BETWEEN :debut AND :fin AND DATEDIFF(CURRENT_DATE, a.date_deb) >= 60
                GROUP BY d.id HAVING ABS(reste_a_regler_par_depense) > 1 
            ) r GROUP BY r.fournisseur ORDER BY reste_a_regler DESC";

        $depenses = $connection->fetchAllAssociative($sqldepnsparfrs, ['nbJours' => $nbJours, 'debut' => $dateDebut, 'fin' => $dateFin]);

        // 2. Investissement echue par fournisseur
        $sqlinvparfrs = "
            SELECT r.fournisseur, r.ferme, r.statusinv,
            SUM(r.montant) AS montant_total_invest,
            SUM(r.total_regle_par_depense) AS total_regleinv,
            SUM(r.reste_a_regler_par_depense) AS reste_a_reglerinv,
            SUM(CASE WHEN r.statusinv = 'overdue' THEN r.reste_a_regler_par_depense ELSE 0 END) AS montant_overdueinv,
            SUM(CASE WHEN r.statusinv = 'notoverdue' THEN r.reste_a_regler_par_depense ELSE 0 END) AS montant_not_overdueinv
            FROM (
                SELECT fs.rs AS fournisseur, f.nom AS ferme, d.id, d.montant,
                COALESCE(SUM(fr.montant),0) AS total_regle_par_depense,
                ((d.montant) - COALESCE(SUM(fr.montant),0)) AS reste_a_regler_par_depense,
                CASE WHEN DATEDIFF(CURRENT_DATE, d.date) >= :nbJours THEN 'overdue' ELSE 'notoverdue' END AS statusinv
                FROM invest d
                LEFT JOIN freglement fr ON fr.invest_id = d.id
                LEFT JOIN ferme f ON f.id = d.ferme_id
                LEFT JOIN fournisseur fs ON fs.id = d.fournisseur_id
                WHERE d.date BETWEEN :debut AND :fin GROUP BY d.id 
            ) r GROUP BY r.fournisseur ORDER BY reste_a_reglerinv DESC";

        $investissements = $connection->fetchAllAssociative($sqlinvparfrs, ['nbJours' => $nbJours, 'debut' => $dateDebut, 'fin' => $dateFin]);

        // 3. DETAILS DEPENSES
        $sqlDepDetails = "
            SELECT 
            fs.rs AS fournisseur, 
            d.date, 
            f.nom AS ferme, 
            d.quantite, 
            d.prixunitaire, 
            (d.quantite*d.prixunitaire) AS total,
            COALESCE(SUM(fr.montant),0) AS regle, ((d.quantite*d.prixunitaire)-COALESCE(SUM(fr.montant),0)) AS reste
            FROM depense d 
            LEFT JOIN freglement fr ON fr.depense_id=d.id 
            LEFT JOIN ferme f ON f.id=d.ferme_id
            LEFT JOIN fournisseur fs ON fs.id=d.fournisseur_id 
            WHERE d.date BETWEEN :debut AND :fin
            GROUP BY d.id 
            HAVING ABS(reste)>1";

        $depensesDetails = $connection->fetchAllAssociative($sqlDepDetails, ['debut' => $dateDebut, 'fin' => $dateFin]);

        // 4. DETAILS INVEST
        $sqlInvDetails = "
            SELECT fs.rs AS fournisseur, d.date, f.nom AS ferme, d.montant AS total,
            COALESCE(SUM(fr.montant),0) AS regle, (d.montant-COALESCE(SUM(fr.montant),0)) AS reste
            FROM invest d LEFT JOIN freglement fr ON fr.depense_id=d.id LEFT JOIN ferme f ON f.id=d.ferme_id
            LEFT JOIN fournisseur fs ON fs.id=d.fournisseur_id WHERE d.date BETWEEN :debut AND :fin
            GROUP BY d.id HAVING ABS(reste)>1";
/*
meme  ancien synthaxe:
DETAILS INVEST
SELECT fs.rs AS fournisseur, d.date, f.nom AS ferme, d.montant AS total,
            COALESCE(SUM(fr.montant),0) AS regle, (d.montant-COALESCE(SUM(fr.montant),0)) AS reste
            FROM invest d 
            LEFT JOIN freglement fr ON fr.invest_id=d.id 
            LEFT JOIN ferme f ON f.id=d.ferme_id
            LEFT JOIN fournisseur fs ON fs.id=d.id 
            WHERE  d.fournisseur_id=291
            GROUP BY d.id 
             ORDER BY d.id ASC
             ////////////////////////////
   SELECT fs.rs AS fournisseur, d.date, f.nom AS ferme, d.montant AS total,
            COALESCE(SUM(fr.montant),0) AS regle, (d.montant-COALESCE(SUM(fr.montant),0)) AS reste
            FROM invest d LEFT JOIN freglement fr ON fr.depense_id=d.id LEFT JOIN ferme f ON f.id=d.ferme_id
            LEFT JOIN fournisseur fs ON fs.id=d.fournisseur_id WHERE d.date BETWEEN :debut AND :fin
            GROUP BY d.id HAVING ABS(reste)>1
             ///////////////////////////
             SELECT fs.rs AS fournisseur, d.date, f.nom AS ferme, d.montant AS total,
            COALESCE(SUM(fr.montant),0) AS regle, (d.montant-COALESCE(SUM(fr.montant),0)) AS reste
            FROM invest d LEFT JOIN freglement fr ON fr.invest_id=d.id LEFT JOIN ferme f ON f.id=d.ferme_id
            LEFT JOIN fournisseur fs ON fs.id=d.id WHERE  d.fournisseur_id=291
            GROUP BY d.id 
            ORDER BY d.id ASC
//////////////////////////////
            SELECT i.id, i.fournisseur_id, i.date,  i.montant AS total
            FROM invest i 
            LEFT JOIN freglement reg on reg.invest_id=i.id 
        
            WHERE i.fournisseur_id=291
            ORDER BY i.id ASC;*/

        $investDetails = $connection->fetchAllAssociative($sqlInvDetails, ['debut' => $dateDebut, 'fin' => $dateFin]);

        return $this->render('invest_depnsr/index.html.twig', [
            'dateDebut' => $dateDebut,
            'dateFin' => $dateFin,
            'nbJours' => $nbJours,
            'depenses' => $depenses,
            'investissements' => $investissements,
            'depensesDetails' => $depensesDetails,
            'investDetails' => $investDetails,
        ]);
    }
}