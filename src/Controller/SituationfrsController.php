<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SituationfrsController extends AbstractController
{
    #[Route('/situationfrs/situation', name: 'app_situationfrs_situation')]
    public function situation(
        Request $request,
        Connection $connection,
    ): Response {
        $fournisseur_id  = $request->query->get('fournisseur_id');
        $ferme_id        = $request->query->get('ferme_id');
        $toutes_fermes   = $request->query->has('toutes_fermes');
        $tout_historique = $request->query->has('tout_historique');
        $nbJours         = $request->query->get('nb_jours', 60);
        $dateDebut       = $request->query->get('date_debut', date('Y-01-01'));
        $dateFin         = $request->query->get('date_fin', date('Y-m-d'));

        $afficherResultats = !empty($fournisseur_id);
        $fournisseurFilter = ($fournisseur_id === 'all' || empty($fournisseur_id)) ? null : $fournisseur_id;

        $fournisseurs = $connection->fetchAllAssociative("SELECT id, rs FROM fournisseur ORDER BY rs ASC");
        $fermes       = $connection->fetchAllAssociative("SELECT id, nom FROM ferme ORDER BY nom ASC");

        $investissements = [];
        $investissementsDetails = [];
        $resumeFermes = [];
        $depenses = [];
        $reglementFrs = [];

        if ($afficherResultats) {
            $conditionDateInv  = !$tout_historique ? "AND d.date BETWEEN ? AND ?" : "";
            $conditionFermeInv = (!$toutes_fermes && !empty($ferme_id)) ? "AND d.ferme_id = ?" : "";

            // 1. INVESTISSEMENTS (déduction directe des avoirs sur le reste et masquage des lignes purement en avoir)
            $sqlInv = "SELECT r.fournisseur, r.ferme, r.statusinv,
                       SUM(r.montant) AS montant_total_invest,
                       SUM(r.total_regle_par_invest) AS total_regleinv,
                       SUM(r.reste_net_par_invest) AS reste_a_reglerinv
                       FROM (
                           SELECT fs.rs AS fournisseur, f.nom AS ferme, d.id, d.montant,
                           COALESCE(SUM(fr.montant), 0) AS total_regle_par_invest,
                           (d.montant - COALESCE(SUM(fr.montant), 0)) AS reste_net_par_invest,
                           CASE WHEN DATEDIFF(CURRENT_DATE, d.date) >= ? THEN 'overdue' ELSE 'notoverdue' END AS statusinv
                           FROM invest d
                           LEFT JOIN freglement fr ON fr.invest_id = d.id
                           LEFT JOIN ferme f ON f.id = d.ferme_id
                           LEFT JOIN fournisseur fs ON fs.id = d.fournisseur_id
                           WHERE (? IS NULL OR d.fournisseur_id = ?)
                           $conditionFermeInv
                           $conditionDateInv
                           GROUP BY d.id
                           HAVING ABS(reste_net_par_invest) > 0.009
                       ) r
                       GROUP BY r.fournisseur, r.ferme
                       HAVING reste_a_reglerinv > 0.009
                       ORDER BY reste_a_reglerinv DESC";

            $paramsInv = [$nbJours, $fournisseurFilter, $fournisseurFilter];
            if (!$toutes_fermes && !empty($ferme_id)) {
                $paramsInv[] = $ferme_id;
            }
            if (!$tout_historique) {
                $paramsInv[] = $dateDebut;
                $paramsInv[] = $dateFin;
            }

            $investissements = $connection->fetchAllAssociative($sqlInv, $paramsInv);

            // 2. DÉTAILS INVESTISSEMENTS (avec description / N° BL demandé par la cliente)
            $sqlInvDet = "SELECT d.date AS date_invest, fs.rs AS fournisseur, f.nom AS ferme,
                          d.description,
                          d.montant AS total,
                          COALESCE(SUM(fr.montant), 0) AS regle,
                          (d.montant - COALESCE(SUM(fr.montant), 0)) AS reste
                          FROM invest d
                          LEFT JOIN freglement fr ON fr.invest_id = d.id
                          LEFT JOIN ferme f ON f.id = d.ferme_id
                          LEFT JOIN fournisseur fs ON fs.id = d.fournisseur_id
                          WHERE (? IS NULL OR d.fournisseur_id = ?)
                          $conditionFermeInv
                          $conditionDateInv
                          GROUP BY d.id
                          HAVING ABS(reste) > 0.009
                          ORDER BY d.date DESC";

            $paramsInvDet = [$fournisseurFilter, $fournisseurFilter];
            if (!$toutes_fermes && !empty($ferme_id)) {
                $paramsInvDet[] = $ferme_id;
            }
            if (!$tout_historique) {
                $paramsInvDet[] = $dateDebut;
                $paramsInvDet[] = $dateFin;
            }

            $investissementsDetails = $connection->fetchAllAssociative($sqlInvDet, $paramsInvDet);

            // 3. DÉPENSES (uniquement les impayées, comme dans la version précédente)
            $conditionFermeDep = (!$toutes_fermes && !empty($ferme_id)) ? "AND d.ferme_id = ?" : "";
            $conditionDateDep  = !$tout_historique ? "AND COALESCE(a.date_deb, d.date) BETWEEN ? AND ?" : "";

            $sqlDep = "SELECT d.id, d.date AS datedep, fs.rs AS fournisseur, COALESCE(a.reference, '-') AS affaire, COALESCE(f.nom, '-') AS ferme,
                       d.quantite, d.description, d.prixunitaire,
                       (d.quantite * d.prixunitaire) AS total,
                       COALESCE(SUM(fr.montant), 0) AS total_regle,
                       ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste
                       FROM depense d
                       LEFT JOIN freglement fr ON fr.depense_id = d.id
                       LEFT JOIN affaire a ON a.id = d.affaire_id
                       LEFT JOIN ferme f ON f.id = d.ferme_id
                       LEFT JOIN fournisseur fs ON fs.id = d.fournisseur_id
                       WHERE (? IS NULL OR d.fournisseur_id = ?)
                       $conditionFermeDep
                       $conditionDateDep
                       GROUP BY d.id
                       HAVING ABS(reste) > 0.009
                       ORDER BY datedep DESC";

            $paramsDep = [$fournisseurFilter, $fournisseurFilter];
            if (!$toutes_fermes && !empty($ferme_id)) {
                $paramsDep[] = $ferme_id;
            }
            if (!$tout_historique) {
                $paramsDep[] = $dateDebut;
                $paramsDep[] = $dateFin;
            }

            $depenses = $connection->fetchAllAssociative($sqlDep, $paramsDep);

            // 4. RÈGLEMENTS
            $conditionDateReg = !$tout_historique ? "AND dr.date_reg BETWEEN ? AND ?" : "";
            $sqlReg = "SELECT dr.id, fs.rs AS fournisseur, dr.date_reg, dr.date_ech, dr.montant, dr.montant_dispatche, dr.type_reg
                       FROM depense_reglement dr
                       JOIN fournisseur fs ON fs.id = dr.fournisseur_id
                       WHERE (? IS NULL OR dr.fournisseur_id = ?)
                       $conditionDateReg
                       ORDER BY dr.date_reg DESC LIMIT 20";

            $paramsReg = [$fournisseurFilter, $fournisseurFilter];
            if (!$tout_historique) {
                $paramsReg[] = $dateDebut;
                $paramsReg[] = $dateFin;
            }

            $reglementFrs = $connection->fetchAllAssociative($sqlReg, $paramsReg);

            // 5. RÉSUMÉ PAR FERME ET AFFAIRE (uniquement les lignes avec reste à régler, comme dans l'ancienne version)
            $conditionFerme   = (!$toutes_fermes && !empty($ferme_id)) ? "AND d.ferme_id = ?" : "";
            $conditionDateRes = !$tout_historique ? "AND COALESCE(a.date_deb, d.date) BETWEEN ? AND ?" : "";
            $groupByOuter     = ($fournisseur_id === 'all') ? "r.fournisseur, r.nom, r.reference" : "r.nom, r.reference";

            $sqlRes = "SELECT MIN(r.date_deb) AS date_deb, r.fournisseur, r.nom, r.reference,
                       MAX(r.status) AS status,
                       SUM(r.quantite) AS quantite,
                       SUM(r.montant_total) AS montant_total_depenses,
                       SUM(r.total_regle_par_depense) AS total_regle,
                       SUM(CASE WHEN r.status = 'notoverdue' AND r.reste_a_regler_par_depense > 0.009 THEN r.reste_a_regler_par_depense ELSE 0 END) AS reste_non_echu,
                       SUM(CASE WHEN r.status = 'overdue' AND r.reste_a_regler_par_depense > 0.009 THEN r.reste_a_regler_par_depense ELSE 0 END) AS reste_echu,
                       SUM(r.reste_a_regler_par_depense) AS reste_a_regler
                       FROM (
                           SELECT COALESCE(a.date_deb, d.date) AS date_deb,
                           fs.rs AS fournisseur,
                           COALESCE(f.nom, '-') AS nom,
                           COALESCE(a.reference, '-') AS reference,
                           d.id, d.quantite,
                           (d.quantite * d.prixunitaire) AS montant_total,
                           COALESCE(SUM(fr.montant), 0) AS total_regle_par_depense,
                           ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste_a_regler_par_depense,
                           CASE WHEN DATEDIFF(CURRENT_DATE, COALESCE(a.date_deb, d.date)) >= ? THEN 'overdue' ELSE 'notoverdue' END AS status
                           FROM depense d
                           LEFT JOIN freglement fr ON fr.depense_id = d.id
                           LEFT JOIN ferme f ON f.id = d.ferme_id
                           LEFT JOIN affaire a ON a.id = d.affaire_id
                           LEFT JOIN fournisseur fs ON fs.id = d.fournisseur_id
                           WHERE (? IS NULL OR d.fournisseur_id = ?)
                           $conditionFerme
                           $conditionDateRes
                           GROUP BY d.id
                           HAVING ABS(reste_a_regler_par_depense) > 0.009
                       ) r
                       GROUP BY $groupByOuter
                       HAVING ABS(reste_a_regler) > 0.009
                       ORDER BY date_deb ASC";

            $paramsRes = [$nbJours, $fournisseurFilter, $fournisseurFilter];
            if (!$toutes_fermes && !empty($ferme_id)) {
                $paramsRes[] = $ferme_id;
            }
            if (!$tout_historique) {
                $paramsRes[] = $dateDebut;
                $paramsRes[] = $dateFin;
            }

            $resumeFermes = $connection->fetchAllAssociative($sqlRes, $paramsRes);
        }

        return $this->render('situationfrs/situationfrs.html.twig', [
            'menuindex'              => 26,
            'fournisseurs'           => $fournisseurs,
            'fermes'                 => $fermes,
            'fournisseur_id'         => $fournisseur_id,
            'afficher_resultats'     => $afficherResultats,
            'ferme_id'               => $ferme_id,
            'toutes_fermes'          => $toutes_fermes,
            'tout_historique'        => $tout_historique,
            'nbJours'                => $nbJours,
            'dateDebut'              => $dateDebut,
            'dateFin'                => $dateFin,
            'investissements'        => $investissements,
            'investissementsDetails' => $investissementsDetails,
            'resumeFermes'           => $resumeFermes,
            'reglementFrs'           => $reglementFrs,
            'depenses'               => $depenses,
            'notifFlag'              => false,
            'notifTitre'             => '',
            'notifMsg'               => '',
            'notifType'              => 's'
        ]);
    }
}