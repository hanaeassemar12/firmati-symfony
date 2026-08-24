<?php
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
//use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Attribute\Route;
//$connection = $this->get('database_connection');
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
////////////////

class FournisseurController extends AbstractController
{
    #[Route('/fournisseur/situation', name: 'app_fournisseur_situation')]
    public function situation(Request $request, Connection $connection, LoggerInterface $logger): Response
    {
        $fournisseur_id = $request->query->get('fournisseur_id');
        $ferme_id       = $request->query->get('ferme_id');
        $toutes_fermes  = $request->query->has('toutes_fermes');
        $nbJours        = $request->query->get('nb_jours', 60);
        $dateDebut      = $request->query->get('date_debut', date('Y-01-01'));
        $dateFin        = $request->query->get('date_fin', date('Y-m-d'));

        $fournisseurs = $connection->fetchAllAssociative("SELECT * FROM fournisseur ORDER BY rs");
        $fermes       = $connection->fetchAllAssociative("SELECT * FROM ferme ORDER BY nom");

        $investissements = [];
        $investissementsDetails = [];
        $depenses = [];
        $reglementFrs = [];
        $resumeFermes = [];

        if ($fournisseur_id ) {
            // 1. INVESTISSEMENTS
            $sqlInv = "SELECT r.fournisseur, r.ferme, r.statusinv, SUM(r.montant) AS montant_total_invest, 
                       SUM(r.total_regle_par_depense) AS total_regleinv, SUM(r.reste_a_regler_par_depense) AS reste_a_reglerinv
                       FROM (
                           SELECT fs.rs AS fournisseur, f.nom AS ferme, d.id, d.montant, 
                           COALESCE(SUM(fr.montant),0) AS total_regle_par_depense, 
                           (d.montant - COALESCE(SUM(fr.montant),0)) AS reste_a_regler_par_depense,
                           CASE WHEN DATEDIFF(CURRENT_DATE, d.date) >= ? THEN 'overdue' ELSE 'notoverdue' END AS statusinv
                           FROM invest d
                           LEFT JOIN freglement fr ON fr.depense_id = d.id
                           LEFT JOIN ferme f ON f.id = d.ferme_id
                           LEFT JOIN fournisseur fs ON fs.id = d.fournisseur_id
                           WHERE d.date BETWEEN ? AND ? AND (? IS NULL OR d.fournisseur_id = ?) AND (? IS NULL OR d.ferme_id = ?)
                           
                           GROUP BY d.id
                           HAVING ABS(reste_a_regler_par_depense) > 1
                       ) r GROUP BY r.fournisseur, r.ferme ORDER BY reste_a_reglerinv DESC";
            $investissements = $connection->fetchAllAssociative($sqlInv, [$nbJours, $dateDebut, $dateFin, $fournisseur_id, $fournisseur_id, $ferme_id, $ferme_id]);

            // 2. DÉTAILS INVESTISSEMENTS
            $sqlInvDet = "SELECT fs.rs AS fournisseur, d.date AS date_invest, f.nom AS ferme, d.montant AS total, 
                          COALESCE(SUM(fr.montant),0) AS regle, (d.montant-COALESCE(SUM(fr.montant),0)) AS reste
                          FROM invest d
                          LEFT JOIN freglement fr ON fr.depense_id=d.id
                          LEFT JOIN ferme f ON f.id=d.ferme_id
                          LEFT JOIN fournisseur fs ON fs.id=d.fournisseur_id
                          WHERE d.date BETWEEN ? AND ? AND (? IS NULL OR d.fournisseur_id = ?) AND (? IS NULL OR d.ferme_id = ?)
                          GROUP BY d.id HAVING ABS(reste)>1";
            $investissementsDetails = $connection->fetchAllAssociative($sqlInvDet, [$dateDebut, $dateFin, $fournisseur_id, $fournisseur_id, $ferme_id, $ferme_id]);

            // 3. DÉPENSES
            // $sqlDep = "SELECT d.id, d.date AS datedep, a.reference AS affaire, f.nom AS ferme, d.quantite, d.description, d.prixunitaire, 
            //            (d.quantite * d.prixunitaire) AS total, COALESCE(SUM(fr.montant), 0) AS total_regle, 
            //            ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste
            //            FROM depense d
            //            LEFT JOIN freglement fr ON fr.depense_id = d.id
            //            LEFT JOIN affaire a ON a.id = d.affaire_id
            //            LEFT JOIN ferme f ON f.id = d.ferme_id
                     
            //            WHERE ( d.fournisseur_id = ?) AND a.date_deb BETWEEN ? AND ?
            //            GROUP BY d.id HAVING ABS(reste) > 1 ORDER BY datedep DESC";
                     
                 $sqlDep = "SELECT d.id, d.date AS datedep, a.reference AS affaire, f.nom AS ferme, d.quantite, d.description, d.prixunitaire, 
           (d.quantite * d.prixunitaire) AS total, COALESCE(SUM(fr.montant), 0) AS total_regle, 
           ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste
           FROM depense d
           LEFT JOIN freglement fr ON fr.depense_id = d.id
           LEFT JOIN affaire a ON a.id = d.affaire_id
           LEFT JOIN ferme f ON f.id = d.ferme_id
           WHERE d.fournisseur_id = ? AND d.date BETWEEN ? AND ? 
           GROUP BY d.id HAVING ABS(reste) > 1 ORDER BY datedep DESC";
            $depenses = $connection->fetchAllAssociative($sqlDep, [$fournisseur_id, $dateDebut, $dateFin]);

            // 4.  RÈGLEMENTS
            $sqlReg = "SELECT dr.id, dr.date_reg, dr.date_ech, dr.montant, dr.montant_dispatche, dr.type_reg
                       FROM depense_reglement dr WHERE dr.fournisseur_id = ? AND date_reg BETWEEN ? AND ? ORDER BY dr.date_reg DESC";
            $reglementFrs = $connection->fetchAllAssociative($sqlReg, [$fournisseur_id, $dateDebut, $dateFin]);

            // 5.  RÉSUMÉ PAR FERME
            $conditionFerme = !$toutes_fermes ? "AND d.ferme_id=?" : "";
            // $sqlRes = "SELECT r.date_deb, r.nom, r.reference, r.status, SUM(r.quantite) AS quantite, 
            //            SUM(r.montant_total) AS montant_total_depenses, SUM(r.total_regle_par_depense) AS total_regle, 
            //            SUM(r.reste_a_regler_par_depense) AS reste_a_regler
            //            FROM (
            //                SELECT a.date_deb, f.nom, a.reference, d.id, d.quantite, (d.quantite * d.prixunitaire) AS montant_total, 
            //                COALESCE(SUM(fr.montant), 0) AS total_regle_par_depense, 
            //                ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste_a_regler_par_depense, 
            //                CASE WHEN DATEDIFF(CURRENT_DATE, a.date_deb) >= ? THEN 'overdue' ELSE 'notoverdue' END AS status
            //                FROM depense d 
            //                LEFT JOIN freglement fr ON fr.depense_id = d.id 
            //                LEFT JOIN ferme f ON f.id = d.ferme_id 
            //                LEFT JOIN affaire a ON a.id = d.affaire_id
            //                WHERE   (? = 'TOUS' OR d.fournisseur_id = ?) $conditionFerme 
            //                AND a.date_deb BETWEEN ? AND ? GROUP BY d.id HAVING ABS(reste_a_regler_par_depense) > 1
            //            ) r GROUP BY r.nom, r.reference ORDER BY r.date_deb ASC";
          
            $sqlRes = "SELECT 
                MIN(r.date_depense) AS date_deb, 
                r.nom, 
                r.reference, 
                r.status, 
                SUM(r.quantite) AS quantite, 
                SUM(r.montant_total) AS montant_total_depenses, 
                SUM(r.total_regle_par_depense) AS total_regle, 
                SUM(r.reste_a_regler_par_depense) AS reste_a_regler
            FROM (
                SELECT 
                    d.date AS date_depense,
                    f.nom, 
                    a.reference, 
                    d.id, 
                    d.quantite, 
                    (d.quantite * d.prixunitaire) AS montant_total, 
                    COALESCE(SUM(fr.montant), 0) AS total_regle_par_depense, 
                    ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste_a_regler_par_depense, 
                    CASE WHEN DATEDIFF(CURRENT_DATE, d.date) >= ? THEN 'overdue' ELSE 'notoverdue' END AS status
                FROM depense d 
                LEFT JOIN freglement fr ON fr.depense_id = d.id 
                LEFT JOIN ferme f ON f.id = d.ferme_id 
                LEFT JOIN affaire a ON a.id = d.affaire_id
                WHERE d.fournisseur_id = ? $conditionFerme 
                AND d.date BETWEEN ? AND ? 
                GROUP BY d.id 
                HAVING ABS(reste_a_regler_par_depense) > 1
            ) r 
            GROUP BY r.nom, r.reference, r.status 
            ORDER BY date_deb ASC";

           // $paramsRes = !$toutes_fermes ? [$nbJours, $fournisseur_id,$fournisseur_id, $ferme_id, $dateDebut, $dateFin] : [$nbJours, $fournisseur_id, $fournisseur_id,$dateDebut, $dateFin];
            $paramsRes = !$toutes_fermes ? [$nbJours, $fournisseur_id, $ferme_id, $dateDebut, $dateFin] : [$nbJours, $fournisseur_id, $dateDebut, $dateFin];
            $resumeFermes = $connection->fetchAllAssociative($sqlRes, $paramsRes);
        }

        return $this->render('fournisseur/index.html.twig', [
            'fournisseurs' => $fournisseurs,
            'fermes'       => $fermes,
            'fournisseur_id' => $fournisseur_id,
            'ferme_id'     => $ferme_id,
            'toutes_fermes'=> $toutes_fermes,
            'nbJours'      => $nbJours,
            'dateDebut'    => $dateDebut,
            'dateFin'      => $dateFin,
            'investissements' => $investissements,
            'investissementsDetails' => $investissementsDetails,
            'depenses' => $depenses,
            'reglementFrs' => $reglementFrs,
            'resumeFermes' => $resumeFermes,
        ]);
    }
}



