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
            'end'   => $date_fin,
        ];

        $lines = [];
        $linesop = [];
        $cashflowDetails = [];
        $rapport = [
            'vente'         => ['total' => 0, 'quantite' => 0, 'details' => []],
            'recette'       => ['total' => 0, 'quantite' => 0, 'details' => []],
            'credit'        => ['total' => 0, 'quantite' => 0, 'details' => []],
            'remboursement' => ['total' => 0, 'quantite' => 0, 'details' => []],
        ];

        // 1. RAPPORT VENTES
        $sqlVenteRapport = "
            SELECT 
                v.date,
                v.quantite, 
                v.prixunitaire, 
                f.nom AS ferme, 
                c.rs AS client 
            FROM vente v 
            JOIN ferme f ON v.ferme_id = f.id 
            JOIN client c ON v.client_id = c.id
            WHERE v.date BETWEEN :start AND :end";

        foreach ($connection->fetchAllAssociative($sqlVenteRapport, $params) as $r) {
            $qte = (float) $r['quantite'];
            $prixunitaire = (float) $r['prixunitaire'];
            $montant = $qte * $prixunitaire;

            $rapport['vente']['total'] += $montant;
            $rapport['vente']['quantite'] += $qte;
            $rapport['vente']['details'][] = [
                'date'         => $r['date'],
                'nom'          => $r['client'],
                'ferme'        => $r['ferme'],
                'quantite'     => $qte,
                'prixunitaire' => $prixunitaire,
                'montant'      => $montant,
            ];
        }

        // 2. RAPPORT RECETTES & REMBOURSEMENTS
        $sqlRecettesRapport = "
            SELECT 
                cr.montant, 
                vr.type_reg,
                v.date AS date_v, 
                vr.date_reg, 
                f.nom AS ferme, 
                cl.rs AS client, 
                v.quantite,
                v.prixunitaire
            FROM vente_reglement vr
            JOIN creglement cr ON cr.ven_reg_id = vr.id
            JOIN vente v ON v.id = cr.vente_id
            JOIN client cl ON cl.id = v.client_id
            JOIN ferme f ON f.id = v.ferme_id
            WHERE vr.date_reg BETWEEN :start AND :end";

        foreach ($connection->fetchAllAssociative($sqlRecettesRapport, $params) as $r) {
            $qte = (float) ($r['quantite'] ?? 0);
            $prixunitaire = (float) ($r['prixunitaire'] ?? 0);
            $item = [
                'date'         => $r['date_reg'],
                'nom'          => $r['client'],
                'ferme'        => $r['ferme'],
                'montant'      => (float) $r['montant'],
                'quantite'     => $qte,
                'prixunitaire' => $prixunitaire,
                'type_reg'     => $r['type_reg'],
            ];

            if ($r['date_v'] == $r['date_reg']) {
                $rapport['recette']['total'] += (float) $r['montant'];
                $rapport['recette']['quantite'] += $qte;
                $rapport['recette']['details'][] = $item;
            } else {
                $rapport['remboursement']['total'] += (float) $r['montant'];
                $rapport['remboursement']['quantite'] += $qte;
                $rapport['remboursement']['details'][] = $item;
            }
        }

       // 3. RAPPORT CREDIT (uniquement les ventes avec reste à payer > 0)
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
            WHERE v.date BETWEEN :start AND :end
            HAVING reste_a_payer > 0.009";

        foreach ($connection->fetchAllAssociative($sqlCredit, $params) as $r) {
            $reste = (float) $r['reste_a_payer'];
            $rapport['credit']['total'] += $reste;
            $rapport['credit']['details'][] = [
                'date'         => $r['date'],
                'nom'          => $r['nom'],
                'ferme'        => $r['ferme'],
                'type_reg'     => '',
                'montant'      => $reste,
                'quantite'     => (float) $r['quantite'],
                'prixunitaire' => (float) $r['prixunitaire'],
            ];
        }

        // 4. CASH FLOW - ENCAISSEMENT CLIENTS
        $sqlRecettes = "
            SELECT 
                vr.id,
                v.date AS date_vente,
                vr.date_reg AS date_reglement, 
                cl.rs AS client_nom,
                SUM(cr.montant) AS total_encaisse,
                f.nom AS ferme_nom,
                f.id AS groupby_id
            FROM vente_reglement vr
            LEFT JOIN creglement cr ON cr.ven_reg_id = vr.id
            LEFT JOIN vente v ON v.id = cr.vente_id
            LEFT JOIN client cl ON cl.id = v.client_id
            LEFT JOIN affaire a ON a.id = v.affaire_id
            LEFT JOIN ferme f ON f.id = v.ferme_id
            WHERE vr.type_reg = 1 AND vr.date_reg BETWEEN :start AND :end 
            GROUP BY f.id, vr.date_reg
            ORDER BY v.date DESC";

        foreach ($connection->fetchAllAssociative($sqlRecettes, $params) as $r) {
            if ((float) $r['total_encaisse'] > 0) {
                $description = ($r['date_vente'] == $r['date_reglement'])
                    ? "Paiement des Ventes : " . $r['ferme_nom']
                    : "Remboursement de crédit : " . $r['ferme_nom'];

                $lines[] = [
                    'type'      => 'recette',
                    'ferme_id'  => $r['groupby_id'],
                    'groupbyid' => $r['groupby_id'],
                    'date'      => $r['date_reglement'],
                    'categorie' => 'Encaissement Clients',
                    'desc'      => $description,
                    'ca'        => 0,
                    'entree'    => (float) $r['total_encaisse'],
                    'sortie'    => 0,
                ];
            }
        }

        // 4bis. CASH FLOW - EXCEDENT REGLEMENT CLIENTS (montant non dispatché > 0)
        $sqlExcedent = "
            SELECT 
                vr.id,
                vr.date_reg,
                vr.note,
                vr.type_reg,
                vr.montant,
                COALESCE(vr.montant_dispatche, 0) AS montant_dispatche,
                (vr.montant - COALESCE(vr.montant_dispatche, 0)) AS excedent,
                cl.rs AS client_nom
            FROM vente_reglement vr
            LEFT JOIN client cl ON cl.id = vr.client_id
            WHERE vr.date_reg BETWEEN :start AND :end
              AND (vr.montant - COALESCE(vr.montant_dispatche, 0)) > 0.009
            ORDER BY vr.date_reg, vr.id";

        foreach ($connection->fetchAllAssociative($sqlExcedent, $params) as $r) {
            $excedent = (float) $r['excedent'];
            $clientNom = trim((string) ($r['client_nom'] ?? '')) ?: 'Client';
            $noteTxt = trim((string) ($r['note'] ?? ''));

            $desc = "Exédent : " . $clientNom
                . ($noteTxt !== '' ? " - " . $noteTxt : "");

            $lines[] = [
                'type'      => 'excedent_client',
                'ferme_id'  => '-',
                'groupbyid' => $r['id'],
                'date'      => $r['date_reg'],
                'categorie' => 'Règlement Client (Exédent)',
                'desc'      => $desc,
                'ca'        => 0,
                'entree'    => $excedent,
                'sortie'    => 0,
            ];

            $cashflowDetails[] = [
                'type'         => 'excedent_client',
                'ferme_id'     => '-',
                'groupbyid'    => $r['id'],
                'date'         => $r['date_reg'],
                'ferme'        => '-',
                'description'  => $desc,
                'nom'          => $clientNom,
                'note'         => $noteTxt !== '' ? $noteTxt : 'Exédent non dispatché',
                'type_reg'     => $r['type_reg'] ?? 1,
                'quantite'     => 0,
                'prixunitaire' => 0,
                'montant'      => $excedent,
            ];
        }

        // 5. CASH FLOW - DEPENSES FOURNISSEURS & DIVERS (1 ligne par règlement)
        $sqlFreg = "
            SELECT  dr.id AS reg_id,
                    MIN(f.id) AS ferme_id,
                    COALESCE(fr.id, 0) AS groupby_id,
                    dr.type_reg,
                    fr.rs AS fournisseur,
                    dr.date_reg AS date,
                    GROUP_CONCAT(DISTINCT f.nom SEPARATOR ', ') AS ferme,
                    GROUP_CONCAT(DISTINCT d.description SEPARATOR ' / ') AS dep_desc,
                    dr.note AS reg_note,
                    dr.montant AS montant
            FROM depense_reglement dr
            LEFT JOIN fournisseur fr ON fr.id = dr.fournisseur_id
            LEFT JOIN freglement r ON r.dep_reg_id = dr.id
            LEFT JOIN depense d ON d.id = r.depense_id
            LEFT JOIN ferme f ON f.id = d.ferme_id
            WHERE dr.date_reg BETWEEN :start AND :end
              AND dr.type_reg = 1
            GROUP BY dr.id
            ORDER BY dr.date_reg, dr.id";

        foreach ($connection->fetchAllAssociative($sqlFreg, $params) as $r) {
            $fournisseur = trim((string) ($r['fournisseur'] ?? ''));
            $ferme       = trim((string) ($r['ferme'] ?? ''));
            $depDesc     = trim((string) ($r['dep_desc'] ?? ''));
            $regNote     = trim((string) ($r['reg_note'] ?? ''));

            $texteDetail = $regNote !== '' ? $regNote : $depDesc;
            $partieFermeEtDesc = trim(
                ($ferme !== '' ? $ferme : '') .
                ($ferme !== '' && $texteDetail !== '' ? ' - ' : '') .
                ($texteDetail !== '' ? $texteDetail : '')
            );

            $isDivers = ($fournisseur === '') || (mb_strtolower($fournisseur) === 'divers');

            if ($isDivers) {
                $desc = 'Divers' . ($partieFermeEtDesc !== '' ? ' (' . $partieFermeEtDesc . ')' : '');
            } else {
                $desc = $fournisseur . ($texteDetail !== '' ? ' - ' . $texteDetail : '');
            }

            $lines[] = [
                'type'      => 'reg_frs',
                'ferme_id'  => $r['ferme_id'] ?? '-',
                'groupbyid' => $r['groupby_id'] ?: 'all',
                'date'      => $r['date'],
                'categorie' => 'Dépense Fournisseur',
                'desc'      => $desc,
                'ca'        => 0,
                'entree'    => 0,
                'sortie'    => (float) $r['montant'],
            ];
        }

        // 6. CASH FLOW - FRAIS GENERAUX
        $sqlFrais = "
            SELECT date, montant AS total, note, 'all' AS groupby_id
            FROM frais_generale
            WHERE date BETWEEN :start AND :end
              AND type_operation_id = 1
            ORDER BY date, id";

        foreach ($connection->fetchAllAssociative($sqlFrais, $params) as $r) {
            $lines[] = [
                'type'      => 'frais',
                'ferme_id'  => '-',
                'groupbyid' => $r['groupby_id'],
                'date'      => $r['date'],
                'categorie' => 'Frais Généraux',
                'desc'      => trim((string) ($r['note'] ?? '')) ?: 'Frais généraux',
                'ca'        => 0,
                'entree'    => 0,
                'sortie'    => (float) $r['total'],
            ];
        }

        // 7. DETAILS - RECETTES
        $sqlRecettesDetail = "
            SELECT 
                vr.id,
                vr.note,
                v.date,
                v.quantite,      
                v.prixunitaire,
                vr.date_reg, 
                cl.rs AS client_nom,
                cr.montant AS total_encaisse,
                f.id AS ferme_id,
                f.nom AS ferme_nom
            FROM vente_reglement vr
            INNER JOIN creglement cr ON cr.ven_reg_id = vr.id
            INNER JOIN vente v ON v.id = cr.vente_id
            INNER JOIN client cl ON cl.id = v.client_id
            INNER JOIN affaire a ON a.id = v.affaire_id
            INNER JOIN ferme f ON f.id = v.ferme_id
            WHERE vr.type_reg = 1 AND vr.date_reg BETWEEN :start AND :end 
            ORDER BY v.date, vr.id DESC";

        foreach ($connection->fetchAllAssociative($sqlRecettesDetail, $params) as $r) {
            if ((float) $r['total_encaisse'] != 0.0) {
                $description = ($r['date'] == $r['date_reg'])
                    ? "Règlement Vente : " . $r['client_nom'] . ($r['note'] ? ' - ' . $r['note'] : '')
                    : "Remboursement crédit : " . $r['client_nom'] . ($r['note'] ? ' - ' . $r['note'] : '');

                $cashflowDetails[] = [
                    'type'         => 'recette',
                    'ferme_id'     => $r['ferme_id'],
                    'groupbyid'    => $r['ferme_id'],
                    'date'         => $r['date_reg'],
                    'ferme'        => $r['ferme_nom'],
                    'description'  => $description,
                    'nom'          => $r['client_nom'] ?? '-',
                    'note'         => $r['note'] ?? '-',
                    'type_reg'     => 1,
                    'quantite'     => (float) $r['quantite'],
                    'prixunitaire' => (float) $r['prixunitaire'],
                    'montant'      => (float) $r['total_encaisse'],
                ];
            }
        }

        // 8. DETAILS - DEPENSES FOURNISSEURS & DIVERS
        $sqlFregDetail = "
            SELECT  dr.id AS reg_id,
                    MIN(f.id) AS ferme_id,
                    COALESCE(fr.id, 0) AS fournisseur_id,
                    dr.date_reg AS date,
                    GROUP_CONCAT(DISTINCT f.nom SEPARATOR ', ') AS ferme,
                    fr.rs AS fournisseur,
                    GROUP_CONCAT(DISTINCT d.description SEPARATOR ' / ') AS dep_desc,
                    dr.note AS reg_note,
                    dr.montant,
                    dr.type_reg
            FROM depense_reglement dr
            LEFT JOIN fournisseur fr ON fr.id = dr.fournisseur_id
            LEFT JOIN freglement r ON r.dep_reg_id = dr.id
            LEFT JOIN depense d ON d.id = r.depense_id
            LEFT JOIN ferme f ON f.id = d.ferme_id
            WHERE dr.date_reg BETWEEN :start AND :end
              AND dr.type_reg = 1
            GROUP BY dr.id
            ORDER BY dr.date_reg, dr.id";

        foreach ($connection->fetchAllAssociative($sqlFregDetail, $params) as $r) {
            $fournisseur = trim((string) ($r['fournisseur'] ?? ''));
            $ferme       = trim((string) ($r['ferme'] ?? ''));
            $depDesc     = trim((string) ($r['dep_desc'] ?? ''));
            $regNote     = trim((string) ($r['reg_note'] ?? ''));

            $isDivers = ($fournisseur === '') || (mb_strtolower($fournisseur) === 'divers');
            $nomAffiche = $isDivers ? 'Divers' : $fournisseur;
            $descAffiche = $depDesc !== '' ? $depDesc : ($regNote !== '' ? $regNote : '-');

            $cashflowDetails[] = [
                'type'         => 'reg_frs',
                'ferme_id'     => $r['ferme_id'] ?? '-',
                'groupbyid'    => $r['fournisseur_id'] ?: 'all',
                'date'         => $r['date'],
                'description'  => $descAffiche,
                'ferme'        => $ferme !== '' ? $ferme : '-',
                'type_reg'     => $r['type_reg'],
                'nom'          => $nomAffiche,
                'note'         => $regNote !== '' ? $regNote : ($depDesc !== '' ? $depDesc : '-'),
                'quantite'     => 0,
                'prixunitaire' => 0,
                'montant'      => (float) $r['montant'],
            ];
        }

        // 9. DETAILS - FRAIS GENERAUX
        $sqlFraisDetail = "
            SELECT 
                f.date, 
                f.montant AS total, 
                f.note, 
                tr.name AS mode_paiement, 
                f.id AS groupeby_id
            FROM frais_generale f
            LEFT JOIN type_operation tr ON f.type_operation_id = tr.id
            WHERE f.date BETWEEN :start AND :end 
              AND f.type_operation_id = 1
            ORDER BY f.date, f.id";

        foreach ($connection->fetchAllAssociative($sqlFraisDetail, $params) as $r) {
            $cashflowDetails[] = [
                'type'         => 'frais',
                'ferme_id'     => '-',
                'groupbyid'    => $r['groupeby_id'],
                'date'         => $r['date'],
                'ferme'        => '-',
                'description'  => $r['note'] ?? '-',
                'nom'          => '-',
                'note'         => $r['note'] ?? '-',
                'type_reg'     => $r['mode_paiement'] ?? 'Espèce',
                'quantite'     => 0,
                'prixunitaire' => 0,
                'montant'      => (float) $r['total'],
            ];
        }

        // 10. OPERATIONS DE CAISSE OU BANQUE
        $sqlOpDetail = "
            SELECT 
                o.id AS op_id,
                o.dateop,
                o.note,
                t.name, 
                b.rib, 
                o.montant,
                o.typeop
            FROM operation o
            INNER JOIN type_operation t ON t.id = o.typeop
            INNER JOIN compte_banquaire b ON b.id = o.compte_id
            WHERE o.typeop IN (1, 7, 8) 
              AND o.dateop BETWEEN :start AND :end
            ORDER BY o.dateop, o.id";

        foreach ($connection->fetchAllAssociative($sqlOpDetail, $params) as $r) {
            $cashflowDetails[] = [
                'type'         => 'operation',
                'ferme_id'     => '-',
                'description'  => ($r['note'] ?? '') . " (compte: " . $r['rib'] . ")",
                'groupbyid'    => $r['op_id'],
                'date'         => $r['dateop'],
                'ferme'        => '-',
                'nom'          => '-',
                'note'         => $r['note'] ?? '-',
                'type_reg'     => $r['name'] ?? '-',
                'quantite'     => 0,
                'prixunitaire' => 0,
                'montant'      => (float) $r['montant'],
            ];

            $linesop[] = [
                'type'      => 'operation',
                'ferme_id'  => '-',
                'date'      => $r['dateop'],
                'groupbyid' => $r['op_id'],
                'categorie' => 'Operation de Caisse ou Banque',
                'desc'      => $r['name'] . " (compte : " . $r['rib'] . " : " . ($r['note'] ?? '') . ")",
                'ca'        => 0,
                'entree'    => ($r['typeop'] == 8) ? (float) $r['montant'] : 0,
                'sortie'    => ($r['typeop'] != 8) ? (float) $r['montant'] : 0,
            ];
        }

        // 11. CALCUL DES TOTAUX ET SOLDES PROGRESSIFS
        $totalEntree = 0;
        $totalSortie = 0;
        $cumul = 0;
        foreach ($lines as &$line) {
            $totalEntree += $line['entree'];
            $totalSortie += $line['sortie'];
            $cumul += ($line['entree'] - $line['sortie']);
            $line['solde_progressif'] = $cumul;
        }
        unset($line);
        $soldeFinal1 = $cumul;

        $totalEntreeOp = 0;
        $totalSortieOp = 0;
        foreach ($linesop as &$line) {
            $totalEntreeOp += $line['entree'];
            $totalSortieOp += $line['sortie'];
            $cumul += ($line['entree'] - $line['sortie']);
            $line['solde_progressif'] = $cumul;
        }
        unset($line);
        $soldeFinal2 = $cumul;

        return $this->render('cashflow/index.html.twig', [
            'rapport'         => $rapport,
            'cashflowDetails' => $cashflowDetails,
            'lines'           => $lines,
            'linesop'         => $linesop,
            'totalEntreeOp'   => $totalEntreeOp + $totalEntree,
            'totalSortieOp'   => $totalSortieOp + $totalSortie,
            'totalEntree'     => $totalEntree,
            'totalSortie'     => $totalSortie,
            'soldeFinal1'     => $soldeFinal1,
            'soldeFinal2'     => $soldeFinal2,
            'name'            => '',
            'rib'             => '',
            'montant'         => 0,
            'diff'            => ($totalEntree + $totalEntreeOp) - ($totalSortie + $totalSortieOp),
            'date_debut'      => $date_debut,
            'date_fin'        => $date_fin,
            'menuindex'       => 27,
            'notifFlag'       => false,
            'notifTitre'      => '',
            'notifMsg'        => '',
            'notifType'       => 's',
        ]);
    }
}