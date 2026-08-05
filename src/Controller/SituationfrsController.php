<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
// On utilise l'annotation compatible avec la version du site (Symfony 4/5)
use Symfony\Component\Routing\Annotation\Route; 
use Doctrine\DBAL\Connection;
use App\Repository\FournisseurRepository;
use App\Repository\FermeRepository;

// LE NOM DE LA CLASSE DOIT ÊTRE IDENTIQUE AU NOM DU FICHIER
class SituationfrsController extends AbstractController
{
    /**
     * @Route("/rapports/situation", name="app_rapport_situation")
     */
    public function situation(
        Request $request, 
        Connection $connection,
        FournisseurRepository $fourRepository,
        FermeRepository $fermeRepository
    ): Response {
        $fournisseur_id = $request->query->get('fournisseur_id');
        $ferme_id       = $request->query->get('ferme_id');
        $toutes_fermes  = $request->query->has('toutes_fermes');
        $nbJours        = $request->query->get('nb_jours', 60);
        $dateDebut      = $request->query->get('date_debut', date('Y-01-01'));
        $dateFin        = $request->query->get('date_fin', date('Y-m-d'));

        // Adaptation RapportController : Filtrage par la société de l'utilisateur connecté
        $societe = $this->getUser()->getSociete();
     
        // Utilisation des Repositories pour les listes initiales
        $fournisseurs = $fourRepository->findBy(['societe' => $societe], ['rs' => 'ASC']);
        $fermes       = $fermeRepository->findBy(['societe' => $societe], ['nom' => 'ASC']);

        $investissements = [];
        $resumeFermes = [];

        if ($fournisseur_id) {
            // Requête SQL adaptée avec le filtre société pour la sécurité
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
                           WHERE d.date BETWEEN ? AND ? 
                           AND (? IS NULL OR d.fournisseur_id = ?) 
                           AND (? IS NULL OR d.ferme_id = ?)
                           AND fs.societe_id = ?
                           GROUP BY d.id
                           HAVING ABS(reste_a_regler_par_depense) > 1
                       ) r GROUP BY r.fournisseur, r.ferme ORDER BY reste_a_reglerinv DESC";
            
            $investissements = $connection->fetchAllAssociative($sqlInv, [
                $nbJours, $dateDebut, $dateFin, 
                $fournisseur_id, $fournisseur_id, 
                $ferme_id, $ferme_id,
                $societe->getId()
            ]);
            
             // 3. DÉPENSES
            $sqlDep = "SELECT d.id, d.date AS datedep, a.reference AS affaire, f.nom AS ferme, d.quantite, d.description, d.prixunitaire, 
                       (d.quantite * d.prixunitaire) AS total, COALESCE(SUM(fr.montant), 0) AS total_regle, 
                       ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste
                       FROM depense d
                       LEFT JOIN freglement fr ON fr.depense_id = d.id
                       LEFT JOIN affaire a ON a.id = d.affaire_id
                       LEFT JOIN ferme f ON f.id = d.ferme_id
                       WHERE d.fournisseur_id = ? AND a.date_deb BETWEEN ? AND ?
                       GROUP BY d.id HAVING ABS(reste) > 1 ORDER BY datedep DESC";
            $depenses = $connection->fetchAllAssociative($sqlDep, [$fournisseur_id, $dateDebut, $dateFin]);

             // 4.  RÈGLEMENTS
            $sqlReg = "SELECT dr.id, dr.date_reg, dr.date_ech, dr.montant, dr.montant_dispatche, dr.type_reg
                       FROM depense_reglement dr WHERE dr.fournisseur_id = ? AND date_reg BETWEEN ? AND ? ORDER BY dr.date_reg DESC Limit 20";
            $reglementFrs = $connection->fetchAllAssociative($sqlReg, [$fournisseur_id, $dateDebut, $dateFin]);
            
            
            // 5.  RÉSUMÉ PAR FERME
            $conditionFerme = !$toutes_fermes ? "AND d.ferme_id=?" : "";
            
            $sqlRes = "SELECT r.date_deb, r.nom, r.reference, r.status, SUM(r.quantite) AS quantite, 
                       SUM(r.montant_total) AS montant_total_depenses, SUM(r.total_regle_par_depense) AS total_regle, 
                       SUM(r.reste_a_regler_par_depense) AS reste_a_regler
                       FROM (
                           SELECT a.date_deb, f.nom, a.reference, d.id, d.quantite, (d.quantite * d.prixunitaire) AS montant_total, 
                           COALESCE(SUM(fr.montant), 0) AS total_regle_par_depense, 
                           ((d.prixunitaire * d.quantite) - COALESCE(SUM(fr.montant), 0)) AS reste_a_regler_par_depense, 
                           CASE WHEN DATEDIFF(CURRENT_DATE, a.date_deb) >= ? THEN 'overdue' ELSE 'notoverdue' END AS status
                           FROM depense d 
                           LEFT JOIN freglement fr ON fr.depense_id = d.id 
                           LEFT JOIN ferme f ON f.id = d.ferme_id 
                           LEFT JOIN affaire a ON a.id = d.affaire_id
                           WHERE d.fournisseur_id = ? $conditionFerme 
                           AND a.date_deb BETWEEN ? AND ? GROUP BY d.id HAVING ABS(reste_a_regler_par_depense) > 1
                       ) r GROUP BY r.nom, r.reference ORDER BY r.date_deb ASC";
            
            $paramsRes = !$toutes_fermes ? [$nbJours, $fournisseur_id, $ferme_id, $dateDebut, $dateFin] : [$nbJours, $fournisseur_id, $dateDebut, $dateFin];
            $resumeFermes = $connection->fetchAllAssociative($sqlRes, $paramsRes);
            
        }
 
        return $this->render('rapports/situationfrs.html.twig', [ 
            'menuindex'      => 26, 
            'fournisseurs'   => $fournisseurs,
            'fermes'         => $fermes,
            'fournisseur_id' => $fournisseur_id,
            'ferme_id'       => $ferme_id,
            'toutes_fermes'  => $toutes_fermes,
            'nbJours'        => $nbJours,
            'dateDebut'      => $dateDebut,
            'dateFin'        => $dateFin,
            'investissements'=> $investissements,
          
            'investissementsDetails' => $investissementsDetails ?? [],
            'resumeFermes'   => $resumeFermes ?? [],
            'reglementFrs'   => $reglementFrs ?? [],
            'depenses'       => $depenses ?? [],
            'notifFlag'      => false,
            'notifTitre'     => '',
            'notifMsg'       => '',
            'notifType'      => 's'
        ]);
        
 
    }
}