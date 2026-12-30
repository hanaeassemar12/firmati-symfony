<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SituationClientPoussinController extends AbstractController
{
    #[Route('/situation-clients-poussins', name: 'app_situation_clients_poussins')]
    public function index(Request $request, Connection $connection): Response
    {
        $clientId  = $request->query->get('client_id');
        $fermeId   = $request->query->get('ferme_id');
        $dateDebut = $request->query->get('date_debut');
        $dateFin   = $request->query->get('date_fin');

        $sql = "SELECT 
                    MAX(v.id) as id, 
                    v.incub_id, 
                    c.id as client_id,
                    c.rs as client_nom, 
                    i.eclos_date as date_vente, 
                    a.ferme_id,
                    SUM(v.quantite) as quantite, 
                    AVG(v.prix_unitaire) as prix_unitaire,
                    SUM(v.total_ligne) as montant_total,
                    COALESCE((
                        SELECT SUM(r.montant) 
                        FROM incub_reglement r 
                        WHERE r.incub_id = v.incub_id AND r.client_id = c.id
                    ), 0) as montant_paye
                FROM incub_vente v
                JOIN client c ON v.client_id = c.id
                JOIN incub i ON v.incub_id = i.id
                LEFT JOIN affaire a ON i.affaire_id = a.id
                WHERE i.societe_id = 2";

        $params = [];
        if (!empty($clientId)) {
            $sql .= " AND c.id = :client_id";
            $params['client_id'] = (int) $clientId;
        }
        if (!empty($fermeId)) {
            $sql .= " AND a.ferme_id = :ferme_id";
            $params['ferme_id'] = (int) $fermeId;
        }
        if (!empty($dateDebut)) {
            $sql .= " AND i.eclos_date >= :date_debut";
            $params['date_debut'] = $dateDebut;
        }
        if (!empty($dateFin)) {
            $sql .= " AND i.eclos_date <= :date_fin";
            $params['date_fin'] = $dateFin;
        }
        $sql .= " GROUP BY v.incub_id, c.id, c.rs, i.eclos_date, a.ferme_id";
        $sql .= " ORDER BY i.eclos_date DESC";

        $clientsSituation = $connection->fetchAllAssociative($sql, $params);

        $totalMontantGlobal = 0.0;
        $totalPayeGlobal    = 0.0;
        $totalResteGlobal   = 0.0;
        $recapMap           = [];
        $today              = new \DateTimeImmutable('today');

        foreach ($clientsSituation as &$item) {
            $montantTotal = (float) ($item['montant_total'] ?? 0);
            $montantPaye  = (float) ($item['montant_paye'] ?? 0);
            $reste        = $montantTotal - $montantPaye;
            $resteCredit  = max(0.0, $reste);

            $echeanceEstimee = null;
            $depasse60Jours   = false;
            if (!empty($item['date_vente'])) {
                try {
                    $dateEclosion    = new \DateTimeImmutable((string) $item['date_vente']);
                    $echeanceEstimee = $dateEclosion->modify('+60 days');
                    $depasse60Jours   = ($echeanceEstimee < $today) && ($resteCredit > 0.009);
                } catch (\Exception) {
                    $echeanceEstimee = null;
                }
            }

            $item['reste_a_payer']    = $reste;
            $item['echeance_60j']     = $echeanceEstimee ? $echeanceEstimee->format('Y-m-d') : null;
            $item['depasse_60_jours'] = $depasse60Jours;

            $totalMontantGlobal += $montantTotal;
            $totalPayeGlobal    += $montantPaye;
            $totalResteGlobal   += $resteCredit;

            $cid = (int) $item['client_id'];
            if (!isset($recapMap[$cid])) {
                $recapMap[$cid] = [
                    'client_id'      => $cid,
                    'client_nom'     => $item['client_nom'],
                    'montant_total'  => 0.0,
                    'montant_paye'   => 0.0,
                    'reste_credit'   => 0.0,
                    'nb_lignes'      => 0,
                    'depasse_60_j'   => false,
                ];
            }
            $recapMap[$cid]['montant_total'] += $montantTotal;
            $recapMap[$cid]['montant_paye']  += $montantPaye;
            $recapMap[$cid]['reste_credit']  += $resteCredit;
            $recapMap[$cid]['nb_lignes']     += 1;
            if ($depasse60Jours) {
                $recapMap[$cid]['depasse_60_j'] = true;
            }
        }
        unset($item);

        $recapClients = array_values($recapMap);
        usort($recapClients, static fn(array $a, array $b): int => strcmp((string) $a['client_nom'], (string) $b['client_nom']));

        $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
        $fermes  = $connection->fetchAllAssociative("SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2 ORDER BY nom ASC");

        return $this->render('situation/clients_poussins.html.twig', [
            'clientsSituation' => $clientsSituation,
            'recapClients'     => $recapClients,
            'clients'          => $clients,
            'fermes'           => $fermes,
            'menuindex'        => 11,
            'notifFlag'        => false,
            'notifTitre'       => '',
            'notifMsg'         => '',
            'notifType'        => 's',
            'totals' => [
                'montant' => $totalMontantGlobal,
                'paye'    => $totalPayeGlobal,
                'reste'   => $totalResteGlobal,
            ],
            'filters' => [
                'client_id'  => $clientId,
                'ferme_id'   => $fermeId,
                'date_debut' => $dateDebut,
                'date_fin'   => $dateFin,
            ],
        ]);
    }
}