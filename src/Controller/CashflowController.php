<?php
namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CashflowController extends AbstractController
{
    #[Route('/cashflow', name: 'app_cashflow')]
   public function cashflow2(Request $request, Connection $connection): Response
    {
        $date_debut = $request->query->get('date_debut') ?: date('Y-m-d');
        $date_fin   = $request->query->get('date_fin') ?: date('Y-m-d');
        $params = [
            'start' => $date_debut, 
            'end' => $date_fin
        ];
        $lines = [];
        $linesop = [];
        $cashflowDetails = [];
        $rapport = [
            'vente' => ['total' => 0, 'quantite' => 0, 'details' => []],
            'recette' => ['total' => 0, 'quantite' => 0,   'details' => []],
            'credit' => ['total' => 0, 'quantite' => 0,   'details' => []],
            'remboursement' => ['total' => 0,'quantite' => 0,   'details' => []],
        ];
        // 1. RAPOORT  VENTES 
        $sqlVenteRapport = "
            SELECT 
                   v.date,
                   v.quantite, 
                   v.prixunitaire, 
                   f.nom as ferme, 
                   c.rs as client 
            FROM vente v 
            JOIN ferme f ON v.ferme_id = f.id 
            JOIN client c ON v.client_id = c.id
            WHERE v.date BETWEEN :start AND :end";
        foreach ($connection->fetchAllAssociative($sqlVenteRapport, $params) as $r) {
            $qte = (float)$r['quantite'];
            $prixunitaire =$r['prixunitaire'];
            $montant = $qte * (float)$r['prixunitaire'];
            $rapport['vente']['total'] += $montant;
            $rapport['vente']['quantite'] += $qte;   
            $rapport['vente']['details'][] = [
                 'date' => $r['date'],
                'nom' => $r['client'], 
                'ferme' => $r['ferme'], 
                'quantite' => $qte,
                'prixunitaire' => $prixunitaire, 
                'montant' => $montant
            ];
        }
        // 2. Rapport RECETTES & REMBOURSEMENTS
        $sqlRecettes = "
            SELECT 
                cr.montant, 
                vr.type_reg,
                v.date as date_v, 
                vr.date_reg, 
                f.nom as ferme, 
                cl.rs as client, 
                v.quantite,
                v.prixunitaire
            FROM vente_reglement vr
            JOIN creglement cr ON cr.ven_reg_id = vr.id
            JOIN vente v ON v.id = cr.vente_id
            JOIN client cl ON cl.id = v.client_id
            JOIN ferme f ON f.id = v.ferme_id
            WHERE vr.date_reg BETWEEN :start AND :end";
        foreach ($connection->fetchAllAssociative($sqlRecettes, $params) as $r) {
            $qte = (float)($r['quantite'] ?? 0);
            $prixunitaire = (float)($r['prixunitaire'] ?? 0);
            $item = [
                'date' => $r['date_reg'],
                'nom' => $r['client'], 
                'ferme' => $r['ferme'], 
                'montant' => (float)$r['montant'],
                'quantite' => $qte ,
                'prixunitaire' => $prixunitaire,
                'type_reg' => $r['type_reg']
            ];
            // Si la vente est du même jour que le règlement = Recette
            if ($r['date_v'] == $r['date_reg']) {
                $rapport['recette']['total'] += (float)$r['montant'];
                $rapport['recette']['quantite'] += $qte;
               
                $rapport['recette']['details'][] = $item;
            } else {
                // Sinon c'est un remboursement de crédit ancien
                $rapport['remboursement']['total'] += (float)$r['montant'];
                $rapport['remboursement']['quantite'] += $qte;
               
                $rapport['remboursement']['details'][] = $item;
            }
        }
        // 3. Total  Rapport CREDIT
        $sqlCredit = " 
               SELECT 
                    c.id AS client_id,
                    c.rs AS nom,
                    f.nom AS ferme,
                    v.quantite AS quantite,
                    v.prixunitaire AS prixunitaire,
                    v.date AS date,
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
                WHERE  v.date BETWEEN :start AND :end;
 ";  
        foreach ($connection->fetchAllAssociative($sqlCredit, $params) as $r) {
            $rapport['credit']['total'] += (float)$r['reste_a_payer'];
            $rapport['credit']['details'][] = [
                'date' => $r['date'],
                'nom' => $r['nom'], 
                'ferme' => $r['ferme'], 
                'type_reg' => '',
                'montant' => (float)$r['reste_a_payer'],
                'quantite' => $r['quantite'],
                'prix Unit' =>$r['prixunitaire']               
            ];
        }
        // Ventes 
       $sqlVente = "
            SELECT 
                v.date, 
                f.nom as ferme_nom, 
                 cl.rs as client, 
                 f.id as groupby_id,
                SUM(v.quantite * v.prixunitaire) as ca_total  
            FROM vente v
            JOIN ferme f ON v.ferme_id = f.id
             JOIN client cl ON cl.id = v.client_id
            WHERE v.date BETWEEN :start AND :end
            GROUP BY v.date, f.id";
        // cash flow recette    
        $sqlRecettes = "
            SELECT 
                vr.id,
                v.date as date_vente,
                vr.date_reg as date_reglement, 
                cl.rs as client_nom,
                SUM(cr.montant)as total_encaisse ,
                f.nom as ferme_nom,
                f.id as groupby_id
            FROM `vente_reglement` vr
            LEFT JOIN creglement cr on cr.ven_reg_id=vr.id
            LEFT JOIN vente v on v.id=cr.vente_id
            LEFT JOIN client cl ON cl.id = v.client_id
            LEFT JOIN affaire a on a.id=v.affaire_id
            LEFT JOIN ferme f on f.id=v.ferme_id
                WHERE (vr.type_reg=1) and vr.date_reg BETWEEN :start AND :end 
            GROUP BY   f.id, vr.date_reg
            ORDER BY v.date DESC";  
        foreach ($connection->fetchAllAssociative($sqlRecettes, $params) as $r) {
            if ((float)$r['total_encaisse'] > 0) 
            {
                if ($r['date_vente'] == $r['date_reglement']) 
                {
                    $description = "Paiement des Ventes : " . $r['ferme_nom'];
                } else {
                    $description = "Remboursement de crédit : " . $r['ferme_nom'];
                }
                $lines[] = [
                    'type'      => "recette",
                    'ferme_id'  => $r['groupby_id'],
                    'groupbyid' => $r['groupby_id'],
                    'date'      => $r['date_reglement'],
                    'categorie' => 'Encaissement Clients',
                    'desc'      => $description,
                    'ca'        => 0,
                    'entree'    => (float)$r['total_encaisse'],
                    'sortie'    => 0,
                ];     
            }
        }
         $sqlFreg = "
            SELECT  f.id as ferme_id, 
                    fr.id as groupby_id, 
                    dr.type_reg,
                    fr.rs  AS fournisseur, 
                    dr.date_reg as date,
                    f.nom as ferme,  
                    sum( dr.montant) as montant 
                FROM depense_reglement dr
                left join fournisseur fr on fr.id=dr.`fournisseur_id`
                Left join freglement r on r.id=dr.id
                Left JOIN depense d on d.id=r.depense_id
                left join ferme f on f.id =d.ferme_id
                WHERE  dr.date_reg BETWEEN :start AND :end AND dr.type_reg=1 
                group by f.id,fr.id  ";    
        foreach ($connection->fetchAllAssociative($sqlFreg, $params) as $r) {
            $lines[] = [
                'type'=>"reg_frs",
                'ferme_id' =>$r['ferme_id'],
                'groupbyid'=>$r['groupby_id'],
                'date' => $r['date'],
                'categorie' => 'Règlement Fournisseur',
               'desc' => "Règlement " . $r['fournisseur'],
                'ca' => 0,
                'entree' => 0,
                'sortie' => (float)$r['montant']
            ];  
        }
        // $sqlFrais = "
        //         SELECT  date, 
        //                 SUM(montant) AS total , 
        //                 note ,
        //                 'all' as groupby_id
        //                 FROM frais_generale 
        //                 WHERE date BETWEEN :start AND :end AND note='espece'" ;
        // $sqlFrais = "
        //     SELECT 
        //         date, 
        //         SUM(montant) AS total, 
        //         note,
        //         'all' as groupby_id
        //     FROM frais_generale 
        //     WHERE date BETWEEN :start AND :end 
        //     AND type_operation_id = 1";
        $sqlFrais = "
            SELECT 
                date, 
                SUM(montant) AS total, 
                MAX(note) as note,
                'all' as groupby_id
            FROM frais_generale 
            WHERE date BETWEEN :start AND :end 
            AND type_operation_id = 1
            GROUP BY date";    
            
                                
        foreach ($connection->fetchAllAssociative($sqlFrais, $params) as $r) {
            $lines[] = [
                'type'=>"frais",
                'ferme_id' =>'-',
                'groupbyid'=>$r['groupby_id'],
                'date' => $r['date'],
                'categorie' => 'Frais Généraux',
                'desc' => "Total des frais Géneraux",
                'ca' => 0,
                'entree' => 0,
                'sortie' => (float)$r['total']
            ];         
        }
    //    $sqlOp = "
    //         SELECT 
    //             o.dateop,
    //             t.name, 
    //             b.rib, 
    //             sum(o.montant) as montant,
    //             o.typeop
    //         FROM `operation` o
    //         INNER JOIN type_operation t ON t.id = o.typeop
    //         INNER JOIN compte_banquaire b ON b.id = o.compte_id
    //         WHERE o.typeop IN (1, 7, 8) AND o.dateop BETWEEN :start AND :end
    //         Group by o.typeop ";
           
            $sqlOp = "
                SELECT 
                    o.dateop,
                    t.name, 
                    b.rib, 
                    sum(o.montant) as montant,
                    o.typeop
                FROM `operation` o
                INNER JOIN type_operation t ON t.id = o.typeop
                INNER JOIN compte_banquaire b ON b.id = o.compte_id
                WHERE o.typeop IN (1,7,8)
                AND o.dateop BETWEEN :start AND :end
                Group by o.typeop";
        $montantVersementBancaire = 0; 
        $name = '';
        $rib = '';
        $totalEntreeOp = 0;
        $totalSortieOp = 0;
        $results = $connection->fetchAllAssociative($sqlOp, $params);
        foreach ($results as $r) {
               if ($r['typeop'] == 8) { 
                    $montantEntree = (float)$r['montant'];
                    $montantSortie = 0;
                    }
        }
        $montant = $montantVersementBancaire;
        ///---------------
         $sqlRecettesDetail = "
               SELECT 
                vr.id,
                vr.note,
                v.date,
                v.quantite,      
                v.prixunitaire,
                vr.date_reg, 
                cl.rs as client_nom,
                (cr.montant)as total_encaisse ,
                f.id as ferme_id,
                f.nom as ferme_nom
            FROM `vente_reglement` vr
            INNER JOIN creglement cr on cr.ven_reg_id=vr.id
            INNER  JOIN vente v on v.id=cr.vente_id
            INNER JOIN client cl ON cl.id = v.client_id
            INNER JOIN affaire a on a.id=v.affaire_id
            INNER JOIN ferme f on f.id=v.ferme_id
                WHERE (vr.type_reg=1) and vr.date_reg BETWEEN :start AND :end 
            ORDER BY v.date, vr.id DESC";
        foreach ($connection->fetchAllAssociative($sqlRecettesDetail, $params) as $r) {
            if ($r['total_encaisse'] <> 0) 
            {
                if($r['date'] == $r['date_reg']) 
                {
                    $description = "Reglement Vente:" . $r['client_nom'] . $r['note'];
                }
                else
                {
                    $description = "Remboursement crédit:" . $r['client_nom'] . $r['note']; 
                } 
                $cashflowDetails[] = [
                    'type'=>"recette",
                    'ferme_id' =>$r['ferme_id'],
                    'groupbyid'=> $r['ferme_id'],
                    'date' => $r['date_reg'],
                    'ferme' => $r['ferme_nom'],
                    'description' => $description,
                    'nom' => $r['client_nom'] ?? '-',
                    'note' => $r['note'],
                    'quantite' => (float)$r['quantite'],       
                    'prixunitaire' => (float)$r['prixunitaire'],
                    'montant' => (float)$r['total_encaisse']
            ];
        }
    }
    $sqlFregDetail = "
            SELECT  f.id as ferme_id,
                    fr.id as fournisseur_id, 
                    dr.date_reg as date,
                    f.nom as ferme,
                    fr.rs AS fournisseur, 
                    dr.montant,
                    dr.type_reg,
                    dr.note 
            FROM depense_reglement dr
                left join fournisseur fr on fr.id=dr.`fournisseur_id`
                left join freglement r on r.id=dr.id
                left JOIN depense d on d.id=r.depense_id
                left join ferme f on f.id =d.ferme_id
                WHERE  dr.date_reg BETWEEN :start AND :end AND dr.type_reg=1 ";
        foreach ($connection->fetchAllAssociative($sqlFregDetail, $params) as $r) {
            $cashflowDetails[] = [
                'type'=>"reg_frs",
                'ferme_id' =>$r['ferme_id'],
                 'groupbyid'=> $r['fournisseur_id'],
                'date' => $r['date'],
                'description' => $r['note'],
                'ferme' => $r['ferme'],
                'type_reg' => $r['type_reg'],
                'nom' => $r['fournisseur'],
                'note' => $r['note'],
                'montant' => (float)$r['montant']
             ];
        }  
    //  $sqlFraisDetail = "
    //    SELECT 
    //         f.date, 
    //         f.montant AS total, 
    //         f.note, 
    //         tr.name as mode_paiement, 
    //         f.id as groupeby_id
    //     FROM frais_generale f
    //     LEFT JOIN type_operation tr ON f.type_operation_id = tr.id
    //     WHERE f.note='Espèce' AND f.date BETWEEN :start AND :end";

        $sqlFraisDetail = "
                    SELECT 
                        f.date, 
                        f.montant AS total, 
                        f.note, 
                        tr.name as mode_paiement, 
                        f.id as groupeby_id
                    FROM frais_generale f
                    LEFT JOIN type_operation tr ON f.type_operation_id = tr.id
                    WHERE f.date BETWEEN :start AND :end 
                    AND f.type_operation_id = 1";
                    
        foreach ($connection->fetchAllAssociative($sqlFraisDetail, $params) as $r) {
               $cashflowDetails[] = [
                    'type'=>"frais",
                    'ferme_id' =>'-',
                    'groupbyid'=> $r['groupeby_id'],
                    'date' => $r['date'],
                   'ferme' => '',
                     'description' => $r['note'],
                    'nom' => '',
                    'note' => $r['note'],
                    'type_reg'    => $r['mode_paiement'] ?? 'Non défini',
                   'montant' => (float)$r['total']
              ];
        }
    // $sqlOpDetail = "
    //     SELECT 
    //         o.id AS op_id,
    //         o.dateop,o.note,
    //         t.name, 
    //         b.rib, 
    //         o.montant,
    //         o.typeop
    //     FROM `operation` o
    //     INNER JOIN type_operation t ON t.id = o.typeop
    //     INNER JOIN compte_banquaire b ON b.id = o.compte_id
    //     WHERE o.typeop IN (1, 7, 8) 
    //     AND o.dateop BETWEEN :start AND :end
    //     ORDER BY o.dateop, o.id"; 
  $sqlOpDetail = "
    SELECT 
        o.id AS op_id, o.dateop, o.note, t.name, b.rib, o.montant, o.typeop
    FROM `operation` o
    INNER JOIN type_operation t ON t.id = o.typeop
    INNER JOIN compte_banquaire b ON b.id = o.compte_id
    WHERE o.typeop IN (1,7, 8)
    AND o.dateop BETWEEN :start AND :end
    ORDER BY o.dateop, o.id";           
    foreach ($connection->fetchAllAssociative($sqlOpDetail, $params) as $r) {
    $cashflowDetails[] = [
        'type' => "operation",
        'ferme_id' => '-',
        'description' => $r['note']. " (compte: " . $r['rib'] . ")",
        'groupbyid' => $r['op_id'], 
        'date' => $r['dateop'],
        'nom' => '',
        'note' => $r['note'],
        'montant' => (float)$r['montant']
    ];
    $linesop[] = [
        'type'=>"operation",
        'ferme_id' =>'-',
        'date' => $r['dateop'],
        'groupbyid' => $r['op_id'], 
        'categorie' => 'Operation de Caisse ou Banque',
        'desc' => $r['name'] . " (compte : " . $r['rib'] . " : ".$r['note'] . ")",
        'ca' => 0,
        'entree' => ($r['typeop']==8) ? (float)$r['montant'] : 0,
        'sortie' => ($r['typeop']!=8) ? (float)$r['montant'] : 0
    ];
}      
    //-------------------------------------------------------------------------------------------------------------------    
        $totalEntree = 0; 
        $totalSortie = 0; 
        $cumul = 0;
        foreach ($lines as &$line) {
            $totalEntree += $line['entree'];
            $totalSortie += $line['sortie'];
            $cumul += ($line['entree'] - $line['sortie']);
            $line['solde_progressif'] = $cumul;
        }
        $soldeFinal1 = $cumul;
        $totalEntreeOp = 0; 
        $totalSortieOp = 0;
        foreach ($linesop as &$line) {
            $totalEntreeOp += $line['entree'];
            $totalSortieOp += $line['sortie'];
            $cumul += ($line['entree'] - $line['sortie']);
            $line['solde_progressif'] = $cumul;
        }
        $soldeFinal2 = $cumul;  
        return $this->render('cashflow/index.html.twig', [
            'rapport' => $rapport,
            'cashflowDetails' => $cashflowDetails,
            'lines' => $lines,
            'linesop' => $linesop,
             'totalEntreeOp' => $totalEntreeOp+$totalEntree,
            'totalSortieOp' => $totalSortieOp+$totalSortie,
            'totalEntree' => $totalEntree,
            'totalSortie' => $totalSortie,
            'soldeFinal1' => $soldeFinal1,
            'soldeFinal2' => $soldeFinal2,
            'name' => $name,
            'rib' => $rib,
            'montant' => $montant,
            'diff' => $cumul - $montant,
            'date_debut' => $date_debut,
            'date_fin' => $date_fin,
            'menuindex'        => 27,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
}