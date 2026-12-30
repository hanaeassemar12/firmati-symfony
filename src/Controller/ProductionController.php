<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class ProductionController extends AbstractController
{
    #[Route('/production', name: 'app_production_list')]
    public function list(Request $request, Connection $connection): Response
    {
    $fermeId   = (int)$request->query->get('ferme_id');
    $dateDebut = $request->query->get('date_debut');
    $dateFin   = $request->query->get('date_fin');
    $where = ["f.type_ferme = 2", "p.societe_id = 2"];
    $params = [];
    if ($fermeId > 0) { 
        $where[] = "p.ferme_dest_id = :fermeId";
        $params['fermeId'] = $fermeId;
    }
        if ($dateDebut) {
            $where[] = "p.date >= :dateDebut";
            $params['dateDebut'] = $dateDebut;
        }
        if ($dateFin) {
            $where[] = "p.date <= :dateFin";
            $params['dateFin'] = $dateFin;
        }
        $whereSql = implode(' AND ', $where);
        $fermes = $connection->fetchAllAssociative("
        SELECT id, 
                nom 
        FROM ferme 
        WHERE societe_id = 2 AND type_ferme = 2 
        ORDER BY nom ASC");
        // Récupération des bandes 
       $bandesActives = $connection->fetchAllAssociative("
            SELECT
                a.id,
                a.ferme_id,
                a.reference AS code_bande,
                a.nb_femelles_initial,
                TIMESTAMPDIFF(WEEK, a.date_deb, CURRENT_DATE) AS age_actuel
            FROM affaire a
            JOIN ferme f ON a.ferme_id = f.id
            WHERE a.societe_id = 2
            AND f.type_ferme = 2
            AND a.date_close IS NULL
        ");
           $sql = "SELECT p.*, f.nom AS ferme_nom, a.reference AS code_bande, 
                       a.nb_femelles_initial, a.nb_males_initial,
                       TIMESTAMPDIFF(WEEK, a.date_deb, p.date) AS age_semaines,
                       COALESCE((SELECT SUM(p2.morts_femelles) FROM prod_oeufs p2 WHERE p2.affaire_id = p.affaire_id AND p2.date <= p.date),0) AS total_morts_f,
                       COALESCE((SELECT SUM(p2.morts_males) FROM prod_oeufs p2 WHERE p2.affaire_id = p.affaire_id AND p2.date <= p.date),0) AS total_morts_m,
                       COALESCE(SUM(CASE WHEN d.categorie_id = 5 THEN d.quantite ELSE 0 END),0) AS oac_jour,
                       COALESCE(SUM(CASE WHEN d.categorie_id = 1 THEN d.quantite ELSE 0 END),0) AS oeufs_sales,
                       COALESCE(SUM(CASE WHEN d.categorie_id = 2 THEN d.quantite ELSE 0 END),0) AS oeufs_casses,
                       COALESCE(SUM(CASE WHEN d.categorie_id = 3 THEN d.quantite ELSE 0 END),0) AS double_jaune,
                       COALESCE(SUM(CASE WHEN d.categorie_id = 6 THEN d.quantite ELSE 0 END),0) AS blanche
                FROM prod_oeufs p
                LEFT JOIN ferme f ON p.ferme_dest_id = f.id
                LEFT JOIN affaire a ON p.affaire_id = a.id
                LEFT JOIN prod_oeufs_details d ON p.id = d.prod_oeufs_id
                WHERE $whereSql
                GROUP BY p.id, f.nom, a.reference, a.nb_femelles_initial, a.nb_males_initial, a.date_deb
                ORDER BY p.date DESC";
        $productions = $connection->fetchAllAssociative($sql, $params);
        $totaux = ['oac' => 0, 'sales' => 0, 'casses' => 0, 'double' => 0, 'blanche' => 0];
        foreach ($productions as $p) {
            $totaux['oac']    += $p['oac_jour'] ?? 0;
            $totaux['sales']  += $p['oeufs_sales'] ?? 0;
            $totaux['casses'] += $p['oeufs_casses'] ?? 0;
            $totaux['double'] += $p['double_jaune'] ?? 0;
            $totaux['blanche']+= $p['blanche'] ?? 0;
        }
        $currentMois = date('m');
        $currentAn = date('Y');
        return $this->render('production/list.html.twig', [
            'productions'   => $productions,
            'fermes'        => $fermes,
            'bandesActives' => $bandesActives,
            'totaux'        => $totaux, 
            'current_mois'  => $currentMois,
            'current_an'    => $currentAn,
            'menuindex'     => 33,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
  #[Route('/production/save', name: 'app_production_save', methods: ['POST'])]
public function save(Request $request, Connection $connection): Response
{
    $affaireId = $request->request->get('affaire_id');
    $batimentText = $request->request->get('batiment_text');

    if (empty($affaireId)) {
        $this->addFlash('danger', 'Veuillez sélectionner une ferme et une bande active avant d\'enregistrer.');
        return $this->redirectToRoute('app_production_list');
    }

    $nbFemelles = (int)$request->request->get('nb_femelles_initial', 0);
    $nbMales = (int)$request->request->get('nb_males_initial', 0);
    $current = $connection->fetchAssociative(
        "SELECT nb_femelles_initial, nb_males_initial FROM affaire WHERE id = ?",
        [(int)$affaireId]
    );

    if ($current) {
        $update = [];
        if (empty($current['nb_femelles_initial']) && $nbFemelles > 0) {
            $update['nb_femelles_initial'] = $nbFemelles;
        }
        if (empty($current['nb_males_initial']) && $nbMales > 0) {
            $update['nb_males_initial'] = $nbMales;
        }
        if (!empty($update)) {
            $connection->update('affaire', $update, ['id' => (int)$affaireId]);
        }
    }

    $connection->insert('prod_oeufs', [
        'affaire_id'       => (int)$affaireId,
        'n_bande_manuelle' => (int)$batimentText,
        'ferme_dest_id'    => !empty($request->request->get('ferme_id')) ? (int)$request->request->get('ferme_id') : null,
        'date'             => $request->request->get('date'),
        'morts_femelles'   => (int)$request->request->get('morts_femelles', 0),
        'morts_males'      => (int)$request->request->get('morts_males', 0),
        'effectif_jour'    => (int)$request->request->get('effectif_jour', 0),
        'pourcentage_oac'  => (float)$request->request->get('pourcentage_oac', 0),
        'societe_id'       => 2,
    ]);

    $prodId = $connection->lastInsertId();
    $quantites = $request->request->all('quantites');
    if ($quantites && $prodId) {
        foreach ($quantites as $categorieId => $qte) {
            if ((float)$qte > 0) {
                $connection->insert('prod_oeufs_details', [
                    'prod_oeufs_id' => $prodId,
                    'categorie_id'  => (int)$categorieId,
                    'quantite'      => (float)$qte,
                ]);
            }
        }
    }

    $this->addFlash('success', 'Production enregistrée avec succès !');
    return $this->redirectToRoute('app_production_list');
}
    #[Route('/production/details/{id}', name: 'app_production_details')]
    public function details(int $id, Connection $connection): Response{
        $production = $connection->fetchAssociative("
            SELECT p.*, 
                f.nom as ferme_nom, 
                a.reference as code_bande
            FROM prod_oeufs p
            LEFT JOIN ferme f ON p.ferme_dest_id = f.id
            LEFT JOIN affaire a ON p.affaire_id = a.id
            WHERE p.id = ?", [$id]);   
        if (!$production) {
            throw $this->createNotFoundException('Production introuvable');
        }
        $details = $connection->fetchAllAssociative("
            SELECT d.quantite, c.categorie as cat_nom
            FROM prod_oeufs_details d
            JOIN cat_oeuf c ON d.categorie_id = c.id
            WHERE d.prod_oeufs_id = ?", [$id]);
        return $this->render('production/details.html.twig', [
            'production' => $production,
            'details' => $details,
            'menuindex'        => 33,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
    #[Route('/production/edit/{id}', name: 'app_production_edit')]
    public function edit(int $id, Connection $connection): Response{  
        $production = $connection->fetchAssociative("
            SELECT p.*, 
                a.reference as code_bande,
                a.nb_femelles_initial,
                a.nb_males_initial
            FROM prod_oeufs p
            LEFT JOIN affaire a ON p.affaire_id = a.id
            WHERE p.id = ?", [$id]);
        if (!$production) {
            throw $this->createNotFoundException('Production introuvable');
        }
        $details = $connection->fetchAllAssociative("
            SELECT categorie_id, quantite 
            FROM prod_oeufs_details 
            WHERE prod_oeufs_id = ?", [$id]);
        $qtys = [];
        foreach ($details as $d) { 
            $qtys[$d['categorie_id']] = $d['quantite']; 
        }
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2");
        $bandesActives = $connection->fetchAllAssociative(
            "SELECT a.id, a.ferme_id, a.reference as code_bande, a.nb_femelles_initial 
             FROM affaire a
             JOIN ferme f ON a.ferme_id = f.id
             WHERE a.societe_id = 2 AND f.type_ferme = 2 AND a.date_close IS NULL"
        );
        return $this->render('production/edit.html.twig', [
            'production' => $production,
            'qtys' => $qtys,
            'fermes' => $fermes,
            'bandesActives' => $bandesActives,
            'menuindex'        => 33,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
   #[Route('/production/update/{id}', name: 'app_production_update', methods: ['POST'])]
public function update(int $id, Request $request, Connection $connection): RedirectResponse
{
    $affaireId = $request->request->get('affaire_id');
    $batimentText = $request->request->get('batiment_text');

    try {
        $connection->update('prod_oeufs', [
            'ferme_dest_id'    => !empty($request->request->get('ferme_id')) ? (int)$request->request->get('ferme_id') : null,
            'affaire_id'       => !empty($affaireId) ? (int)$affaireId : null,
            'n_bande_manuelle' => (int)$batimentText,
            'date'             => $request->request->get('date'),
            'morts_femelles'   => (int)$request->request->get('morts_femelles', 0),
            'morts_males'      => (int)$request->request->get('morts_males', 0),
            'pourcentage_oac'  => (float)$request->request->get('pourcentage_oac', 0),
        ], ['id' => $id]);

        if (!empty($affaireId)) {
            $femellesUpdate = (int)$request->request->get('nb_femelles_initial', 0);
            $malesUpdate = (int)$request->request->get('nb_males_initial', 0);

            $updateData = [];
            if ($femellesUpdate > 0) {
                $updateData['nb_femelles_initial'] = $femellesUpdate;
            }
            if ($malesUpdate > 0) {
                $updateData['nb_males_initial'] = $malesUpdate;
            }

            if (!empty($updateData)) {
                $connection->update('affaire', $updateData, ['id' => (int)$affaireId]);
            }
        }
        $connection->delete('prod_oeufs_details', ['prod_oeufs_id' => $id]);
        $quantites = $request->request->all('quantites') ?? [];
        foreach ($quantites as $catId => $qty) {
            if ((float)$qty > 0) {
                $connection->insert('prod_oeufs_details', [
                    'prod_oeufs_id' => $id,
                    'categorie_id'  => (int)$catId,
                    'quantite'      => (float)$qty,
                ]);
            }
        }
        $this->addFlash('success', 'Production mise à jour avec succès !');
    } catch (\Exception $e) {
        $this->addFlash('danger', 'Erreur lors de la mise à jour.');
    }
    return $this->redirectToRoute('app_production_list');
}
   #[Route('/production/delete/{id}', name: 'app_production_delete', methods: ['POST'])]
    public function delete(int $id, Connection $connection): RedirectResponse{
    try {
        $connection->delete('prod_oeufs_details', ['prod_oeufs_id' => $id]);
        $connection->delete('prod_oeufs_tri', ['prod_oeufs_id' => $id]); 
        $connection->delete('prod_oeufs', ['id' => $id]);   
        $this->addFlash('success', 'Production supprimée avec succès !');
    } catch (\Exception $e) {
        $this->addFlash('danger', 'Erreur lors de la suppression.');
    }
    return $this->redirectToRoute('app_production_list');
}
   #[Route('/production/sorties', name: 'app_production_sorties')]
public function sorties(Connection $connection): Response{
    $sql = "SELECT s.*, c.categorie as cat_nom, cl.rs as client_nom, f.nom as ferme_nom 
            FROM sortie_oeufs s 
            LEFT JOIN cat_oeuf c ON s.categorie_id = c.id
            LEFT JOIN client cl ON s.client_id = cl.id
            LEFT JOIN ferme f ON s.ferme_id = f.id
            WHERE s.societe_id = 2 
            AND (cl.type_client = 'repro' OR s.client_id IS NULL)
            ORDER BY s.date_sortie DESC";
    $sorties = $connection->fetchAllAssociative($sql);
    $categories = $connection->fetchAllAssociative("SELECT id, categorie FROM cat_oeuf WHERE id != 5");    
    $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
    $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2 ORDER BY nom ASC");
    return $this->render('production/sorties.html.twig', [
        'sorties' => $sorties,
        'categories' => $categories,
        'clients' => $clients,
        'fermes' => $fermes,
        'menuindex' => 33,
    ]);
}
   #[Route('/production/sorties/save', name: 'app_production_sorties_save', methods: ['POST'])]
    public function saveSortie(Request $request, Connection $connection): Response{
        $type = $request->request->get('type_sortie');
        $quantite = $request->request->get('quantite');
        $prix = $request->request->get('prix_unitaire', 0);
        $fermeId = $request->request->get('ferme_id');
        $connection->insert('sortie_oeufs', [
            'societe_id' => 2,
            'ferme_id' => !empty($fermeId) ? (int)$fermeId : null,
            'categorie_id' => $request->request->get('categorie_id'),
            'date_sortie' => $request->request->get('date_sortie'),
            'type_sortie' => $type,
            'quantite' => $quantite,
            'client_id' => $type === 'Vente' ? $request->request->get('client_id') : null,
            'consommateur' => $type === 'Consommation' ? $request->request->get('consommateur') : null,
            'prix_unitaire' => $type === 'Vente' ? $prix : 0,
            'total' => $type === 'Vente' ? ($quantite * $prix) : 0,
        ]);     
        $this->addFlash('success', 'La sortie des œufs a été enregistrée avec succès !');
        return $this->redirectToRoute('app_production_sorties');
    }
#[Route('/production/triage', name: 'app_production_triage')]
    public function triage(Request $request, Connection $connection): Response
    {
        $fermeId   = $request->query->get('ferme_id');
        $dateDebut = $request->query->get('date_debut');
        $dateFin   = $request->query->get('date_fin');

        $where = ["p.societe_id = 2", "(f.type_ferme = 2 OR f.type_ferme IS NULL)"];
        $params = [];
        if (!empty($fermeId)) {
            $where[] = "p.ferme_dest_id = :fermeId";
            $params['fermeId'] = $fermeId;
        }
        if (!empty($dateDebut)) {
            $where[] = "p.date >= :dateDebut";
            $params['dateDebut'] = $dateDebut;
        }
        if (!empty($dateFin)) {
            $where[] = "p.date <= :dateFin";
            $params['dateFin'] = $dateFin;
        }
        $whereSql = implode(' AND ', $where);
        $fermes = $connection->fetchAllAssociative("
            SELECT id, nom 
            FROM ferme 
            WHERE societe_id = 2 AND type_ferme = 2 
            ORDER BY nom ASC
        ");
        // ON CHANGE LE GROUP BY ET LA LIAISON POUR QUE CHAQUE LIGNE DE PRODUCTION SOIT UNIQUE (VIA p.id)
        $sql = "SELECT
                    p.id as prod_id,
                    p.date,
                    COALESCE(f.nom, 'Ferme Inconnue') as ferme_nom,
                    COALESCE(a.reference, 'N/A') as code_bande,
                    SUM(CASE WHEN pd.categorie_id = 5 THEN pd.quantite ELSE 0 END) as avant_oac,
                    SUM(CASE WHEN pd.categorie_id = 2 THEN pd.quantite ELSE 0 END) as avant_oc,
                    SUM(CASE WHEN pd.categorie_id = 1 THEN pd.quantite ELSE 0 END) as avant_os,
                    SUM(CASE WHEN pd.categorie_id = 3 THEN pd.quantite ELSE 0 END) as avant_dj,
                    SUM(CASE WHEN pd.categorie_id = 6 THEN pd.quantite ELSE 0 END) as avant_blanc,               
                    
                    -- Conso liée précisément à cette production / ferme / date si besoin
                    COALESCE((SELECT SUM(quantite) FROM sortie_oeufs WHERE DATE(date_sortie) = DATE(p.date) AND ferme_id = p.ferme_dest_id AND type_sortie = 'Consommation' AND societe_id = 2 AND categorie_id = 5), 0) as conso_oac,
                    COALESCE((SELECT SUM(quantite) FROM sortie_oeufs WHERE DATE(date_sortie) = DATE(p.date) AND ferme_id = p.ferme_dest_id AND type_sortie = 'Consommation' AND societe_id = 2 AND categorie_id = 2), 0) as conso_oc,
                    COALESCE((SELECT SUM(quantite) FROM sortie_oeufs WHERE DATE(date_sortie) = DATE(p.date) AND ferme_id = p.ferme_dest_id AND type_sortie = 'Consommation' AND societe_id = 2 AND categorie_id = 1), 0) as conso_os,
                    COALESCE((SELECT SUM(quantite) FROM sortie_oeufs WHERE DATE(date_sortie) = DATE(p.date) AND ferme_id = p.ferme_dest_id AND type_sortie = 'Consommation' AND societe_id = 2 AND categorie_id = 3), 0) as conso_dj,
                    COALESCE((SELECT SUM(quantite) FROM sortie_oeufs WHERE DATE(date_sortie) = DATE(p.date) AND ferme_id = p.ferme_dest_id AND type_sortie = 'Consommation' AND societe_id = 2 AND categorie_id = 6), 0) as conso_blanc,

                    COALESCE(pt.oac, 0) as apres_oac,
                    COALESCE(pt.oc, 0) as apres_oc,
                    COALESCE(pt.os, 0) as apres_os,
                    COALESCE(pt.dj, 0) as apres_dj,
                    COALESCE(pt.blanc, 0) as apres_blanc,       
                    COALESCE(pt.dechets, 0) as dechets,
                    COALESCE(pt.poubelle, 0) as poubelle,
                    pt.remarques
                FROM prod_oeufs p
                LEFT JOIN prod_oeufs_details pd ON pd.prod_oeufs_id = p.id
                LEFT JOIN ferme f ON p.ferme_dest_id = f.id
                LEFT JOIN affaire a ON p.affaire_id = a.id
                LEFT JOIN prod_oeufs_tri pt ON pt.prod_oeufs_id = p.id
                WHERE $whereSql
                GROUP BY p.id, p.date, f.nom, a.reference, pt.oac, pt.oc, pt.os, pt.dj, pt.blanc, pt.dechets, pt.poubelle, pt.remarques
                ORDER BY p.date DESC";
        $triageData = $connection->fetchAllAssociative($sql, $params);
        $totaux = [
            'avant_oac' => 0, 'avant_oc' => 0, 'avant_os' => 0, 'avant_dj' => 0, 'avant_blanc' => 0,
            'conso' => 0,
            'apres_oac' => 0, 'apres_oc' => 0, 'apres_os' => 0, 'apres_dj' => 0, 'apres_blanc' => 0,
            'dechets' => 0, 'poubelle' => 0,
            'diff_oac' => 0, 'diff_oc' => 0, 'diff_os' => 0, 'diff_dj' => 0, 'diff_blanc' => 0,
        ];
        foreach ($triageData as $key => $row) {
            $triageData[$key]['diff_oac']   = $row['apres_oac'] - ($row['avant_oac'] - $row['conso_oac']);
            $triageData[$key]['diff_oc']    = $row['apres_oc'] - ($row['avant_oc'] - $row['conso_oc']);
            $triageData[$key]['diff_os']    = $row['apres_os'] - ($row['avant_os'] - $row['conso_os']);
            $triageData[$key]['diff_dj']    = $row['apres_dj'] - ($row['avant_dj'] - $row['conso_dj']);
            $triageData[$key]['diff_blanc'] = $row['apres_blanc'] - ($row['avant_blanc'] - $row['conso_blanc']);

            $totalConsoRow = $row['conso_oac'] + $row['conso_oc'] + $row['conso_os'] + $row['conso_dj'] + $row['conso_blanc'];
            $triageData[$key]['conso'] = $totalConsoRow;
            // Cumul Totaux
            $totaux['avant_oac']  += $row['avant_oac'];
            $totaux['avant_oc']   += $row['avant_oc'];
            $totaux['avant_os']   += $row['avant_os'];
            $totaux['avant_dj']   += $row['avant_dj'];
            $totaux['avant_blanc']+= $row['avant_blanc'];
            $totaux['conso']      += $totalConsoRow;
            
            $totaux['apres_oac']  += $row['apres_oac'];
            $totaux['apres_oc']   += $row['apres_oc'];
            $totaux['apres_os']   += $row['apres_os'];
            $totaux['apres_dj']   += $row['apres_dj'];
            $totaux['apres_blanc']+= $row['apres_blanc'];
            
            $totaux['dechets']    += $row['dechets'];
            $totaux['poubelle']   += $row['poubelle'];

            $totaux['diff_oac']   += $triageData[$key]['diff_oac'];
            $totaux['diff_oc']    += $triageData[$key]['diff_oc'];
            $totaux['diff_os']    += $triageData[$key]['diff_os'];
            $totaux['diff_dj']    += $triageData[$key]['diff_dj'];
            $totaux['diff_blanc'] += $triageData[$key]['diff_blanc'];
        }
        return $this->render('production/triage.html.twig', [
            'triageData' => $triageData,
            'totaux' => $totaux,
            'fermes' => $fermes,
            'menuindex' => 33
        ]);
    }
  #[Route('/production/triage/save/{prodId}', name: 'app_production_triage_save', methods: ['POST'])]
public function saveTriage(int $prodId, Request $request, Connection $connection): Response{
    $prod = $connection->fetchAssociative(
        "SELECT date, ferme_dest_id FROM prod_oeufs WHERE id = ?",
        [$prodId]
    );
    if (!$prod) {
        $this->addFlash('danger', 'Production introuvable.');
        return $this->redirectToRoute('app_production_triage');
    }
    $totalAvant = (int)$connection->fetchOne(
        "SELECT COALESCE(SUM(quantite), 0) FROM prod_oeufs_details WHERE prod_oeufs_id = ?",
        [$prodId]
    );
    $totalConso = (int)$connection->fetchOne(
        "SELECT COALESCE(SUM(quantite), 0)
         FROM sortie_oeufs
         WHERE DATE(date_sortie) = DATE(?)
           AND ferme_id = ?
           AND type_sortie = 'Consommation'
           AND societe_id = 2",
        [$prod['date'], $prod['ferme_dest_id']]
    );
    $oac       = (int)$request->request->get('oac', 0);
    $oc        = (int)$request->request->get('oc', 0);
    $os        = (int)$request->request->get('os', 0);
    $dj        = (int)$request->request->get('dj', 0);
    $blanc     = (int)$request->request->get('blanc', 0);
    $dechets   = (int)$request->request->get('dechets', 0);
    $remarques = $request->request->get('remarques');

    $totalApresEtDechets = $oac + $oc + $os + $dj + $blanc + $dechets;
    $poubelle = ($totalAvant - $totalConso) - $totalApresEtDechets;
    if ($poubelle < 0) {
        $poubelle = 0;
    }
    $exists = $connection->fetchOne(
        "SELECT id FROM prod_oeufs_tri WHERE prod_oeufs_id = ?",
        [$prodId]
    );
    $data = [
        'oac'       => $oac,
        'oc'        => $oc,
        'os'        => $os,
        'dj'        => $dj,
        'blanc'     => $blanc,
        'dechets'   => $dechets,
        'poubelle'  => $poubelle,
        'remarques' => $remarques,
    ];
    if ($exists) {
        $connection->update('prod_oeufs_tri', $data, ['prod_oeufs_id' => $prodId]);
    } else {
        $data['prod_oeufs_id'] = $prodId;
        $connection->insert('prod_oeufs_tri', $data);
    }
    $this->addFlash('success', 'Triage et Déchets calculés et enregistrés avec succès');
    return $this->redirectToRoute('app_production_triage');
}
   #[Route('/ventes-oeufs', name: 'vente_oeuf_index')]
    public function index(Connection $connection): Response{
        $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2 ORDER BY nom ASC");
        $categories = $connection->fetchAllAssociative("SELECT id, categorie FROM cat_oeuf ORDER BY categorie ASC");
        $sql = "SELECT v.*, cl.rs AS client_nom, f.nom AS ferme_nom, c.categorie AS cat_nom, v.date_vente AS dateVente 
                FROM vente_oeufs v 
                LEFT JOIN client cl ON v.client_id = cl.id 
                LEFT JOIN ferme f ON v.ferme_id = f.id
                LEFT JOIN cat_oeuf c ON v.categorie_id = c.id
                WHERE v.societe_id = 2 
                ORDER BY v.date_vente DESC";
        $ventes = $connection->fetchAllAssociative($sql);
        return $this->render('vente_oeuf/index.html.twig', [
            'clients'    => $clients,
            'fermes'     => $fermes, 
            'categories' => $categories,
            'ventes'     => $ventes,
            'menuindex'  => 33, 
        ]);
    }
    #[Route('/ventes-oeufs/save', name: 'vente_oeuf_add', methods: ['POST'])]
    public function saveVente(Request $request, Connection $connection): Response{
        $quantite    = (int)$request->request->get('quantite');
        $prix        = (float)$request->request->get('prix_unitaire');
        $fermeId     = $request->request->get('ferme_id');
        $categorieId = $request->request->get('categorie_id');
        $connection->insert('vente_oeufs', [
            'societe_id'   => 2,
            'ferme_id'     => !empty($fermeId) ? (int)$fermeId : null,
            'client_id'    => (int)$request->request->get('client_id'),
            'categorie_id' => !empty($categorieId) ? (int)$categorieId : null,
            'date_vente'   => $request->request->get('date_vente'),
            'quantite'     => $quantite,
            'prix_unitaire'=> $prix,
            'montant_total' => $quantite * $prix,
        ]);
        $this->addFlash('success', 'La vente d\'œufs a été enregistrée avec succès !');
        return $this->redirectToRoute('vente_oeuf_index');
    }
    #[Route('/ventes-oeufs/edit/{id}', name: 'vente_oeuf_edit', methods: ['GET', 'POST'])]
    public function editVente(int $id, Request $request, Connection $connection): Response{
        return $this->redirectToRoute('vente_oeuf_index');
    }
    #[Route('/ventes-oeufs/delete/{id}', name: 'vente_oeuf_delete', methods: ['POST'])]
    public function deleteVente(int $id, Connection $connection): Response{
        $connection->delete('vente_oeufs', ['id' => $id]);
        $this->addFlash('success', 'La vente d\'œufs a été supprimée avec succès !');
        return $this->redirectToRoute('vente_oeuf_index');
    }
    #[Route('/ventes-oeufs/recap', name: 'vente_oeuf_recap')]
    public function recap(Request $request, Connection $connection): Response{
        // Récupérer la liste des fermes pour le filtre 
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM ferme ORDER BY nom ASC");
        // Récupérer les paramètres de filtrage depuis la requête GET
        $fermeId = $request->query->get('ferme_id');
        $dateDebut = $request->query->get('date_debut');
        $dateFin = $request->query->get('date_fin');
        // Construction de la requête SQL dynamique selon les filtres
    $sql = "SELECT 
                cl.rs as client_nom,
                v.date_vente,
                v.quantite,
                v.prix_unitaire,
                v.montant_total
            FROM vente_oeufs v
            LEFT JOIN client cl ON v.client_id = cl.id
            WHERE 1=1";
        $params = [];
        // Filtre b la ferme 
        if (!empty($fermeId)) {
            $sql .= " AND v.ferme_id = :ferme_id";
            $params['ferme_id'] = $fermeId;
        }
        // Filtre b la date début
        if (!empty($dateDebut)) {
            $sql .= " AND v.date_vente >= :date_debut";
            $params['date_debut'] = $dateDebut;
        }
        // Filtre b la date fin
        if (!empty($dateFin)) {
            $sql .= " AND v.date_vente <= :date_fin";
            $params['date_fin'] = $dateFin;
        }
        $sql .= " ORDER BY v.date_vente DESC";
        $recapData = $connection->fetchAllAssociative($sql, $params);
        // Calcul des totaux globaux 
        $totalQuantite = array_sum(array_column($recapData, 'quantite'));
        $totalMontant = array_sum(array_column($recapData, 'montant_total'));
        return $this->render('vente_oeuf/recap.html.twig', [
            'fermes' => $fermes,
            'recapData' => $recapData,
            'totalQuantite' => $totalQuantite,
            'totalMontant' => $totalMontant,
            'menuindex' => 34,
        ]);
    }
   #[Route('/production/sorties/edit/{id}', name: 'app_production_sorties_edit')]
    public function editSortie(int $id, Connection $connection): Response{  
        $sortie = $connection->fetchAssociative("SELECT * FROM sortie_oeufs WHERE id = ?", [$id]); 
        if (!$sortie) {
            $this->addFlash('danger', 'Sortie introuvable.');
            return $this->redirectToRoute('app_production_sorties');
        }    
        $categories = $connection->fetchAllAssociative("SELECT id, categorie FROM cat_oeuf WHERE id != 5");    
        $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
        return $this->render('production/sorties_edit.html.twig', [
            'sortie' => $sortie,
            'categories' => $categories,
            'clients' => $clients,
            'menuindex' => 33,
        ]);
    }
    #[Route('/production/sorties/update/{id}', name: 'app_production_sorties_update', methods: ['POST'])]
    public function updateSortie(int $id, Request $request, Connection $connection): Response{
        $type = $request->request->get('type_sortie');
        $quantite = $request->request->get('quantite');
        $prix = $request->request->get('prix_unitaire', 0);  
        try {
            $connection->update('sortie_oeufs', [
                'categorie_id' => $request->request->get('categorie_id'),
                'date_sortie' => $request->request->get('date_sortie'),
                'type_sortie' => $type,
                'quantite' => $quantite,
                'client_id' => $type === 'Vente' ? $request->request->get('client_id') : null,
                'consommateur' => $type === 'Consommation' ? $request->request->get('consommateur') : null,
                'prix_unitaire' => $type === 'Vente' ? $prix : 0,
                'total' => $type === 'Vente' ? ($quantite * $prix) : 0,
            ], ['id' => $id]);                
            $this->addFlash('success', 'La sortie a été modifiée avec succès !');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur lors de la modification.');
        }
        return $this->redirectToRoute('app_production_sorties');
    }
    #[Route('/production/sorties/delete/{id}', name: 'app_production_sorties_delete', methods: ['POST'])]
    public function deleteSortie(int $id, Connection $connection): Response{
        try {
            $connection->delete('sortie_oeufs', ['id' => $id]);
            $this->addFlash('success', 'La sortie a été supprimée avec succès !');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur lors de la suppression.');
        }
        return $this->redirectToRoute('app_production_sorties');
    } 
}