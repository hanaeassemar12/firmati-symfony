<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class BandeClotureeController extends AbstractController
{
    #[Route('/bandes-cloturees', name: 'app_bande_cloturee_recap', methods: ['GET'])]
    public function index(Request $request, Connection $connection): Response
    {
        $fermeId   = $request->query->get('ferme_id');
        $dateDebut = $request->query->get('date_debut');
        $dateFin   = $request->query->get('date_fin');

        $where  = [
            'a.societe_id = :societeId',
            'a.date_close IS NOT NULL',
        ];
        $params = ['societeId' => 2];

        if (!empty($fermeId)) {
            $where[]            = 'a.ferme_id = :ferme_id';
            $params['ferme_id'] = (int) $fermeId;
        }
        if (!empty($dateDebut)) {
            $where[]              = 'a.date_close >= :date_debut';
            $params['date_debut'] = $dateDebut;
        }
        if (!empty($dateFin)) {
            $where[]            = 'a.date_close <= :date_fin';
            $params['date_fin'] = $dateFin;
        }

        // Agrégation des ventes Fumier par bande
        $fumierRows = $connection->fetchAllAssociative("
            SELECT
                affaire_id,
                COUNT(*) AS nb_ventes_fumier,
                COALESCE(SUM(nbr_voyages), 0) AS total_voyages,
                COALESCE(SUM(montant_total), 0) AS ca_fumier,
                COALESCE(SUM(montant_paye), 0) AS paye_fumier
            FROM vente_fumier
            WHERE societe_id = 2
            GROUP BY affaire_id
        ");
        $fumierByAffaire = [];
        foreach ($fumierRows as $r) {
            $fumierByAffaire[(int) $r['affaire_id']] = $r;
        }

        // Agrégation des ventes Réforme par bande
        $reformeRows = $connection->fetchAllAssociative("
            SELECT
                affaire_id,
                COALESCE(SUM(nombre_sujets), 0) AS sujets_reforme,
                COALESCE(SUM(poids_kg), 0) AS tonnage_reforme,
                COALESCE(SUM(montant_total), 0) AS ca_reforme,
                COALESCE(SUM(montant_paye), 0) AS paye_reforme
            FROM vente_reforme
            WHERE societe_id = 2
            GROUP BY affaire_id
        ");
        $reformeByAffaire = [];
        foreach ($reformeRows as $r) {
            $reformeByAffaire[(int) $r['affaire_id']] = $r;
        }

        // Agrégation Incubation & Vente Poussins par bande (via incub.affaire_id)
        $incubRows = $connection->fetchAllAssociative("
            SELECT
                i.affaire_id,
                COALESCE(SUM(v.quantite), 0) AS qte_poussins,
                COALESCE(SUM(v.total_ligne), 0) AS ca_poussins
            FROM incub i
            LEFT JOIN incub_vente v ON v.incub_id = i.id
            WHERE i.societe_id = 2
            GROUP BY i.affaire_id
        ");
        $incubByAffaire = [];
        foreach ($incubRows as $r) {
            $incubByAffaire[(int) $r['affaire_id']] = $r;
        }

        $sql = "SELECT
                    a.id,
                    a.reference AS code_lot,
                    a.date_deb,
                    a.date_close,
                    a.nb_femelles_initial,
                    a.nb_males_initial,
                    fm.nom AS ferme_nom
                FROM affaire a
                LEFT JOIN ferme fm ON a.ferme_id = fm.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY a.date_close DESC, a.id DESC";

        $bandes = $connection->fetchAllAssociative($sql, $params);

        $totaux = [
            'effectif_init'  => 0,
            'qte_poussins'   => 0,
            'ca_poussins'    => 0.0,
            'ca_reforme'     => 0.0,
            'voyages_fumier' => 0,
            'ca_fumier'      => 0.0,
            'ca_global'      => 0.0,
            'reste_fumier'   => 0.0,
            'reste_reforme'  => 0.0,
        ];

        $lignes = [];
        foreach ($bandes as $b) {
            $aid = (int) $b['id'];
            $fum = $fumierByAffaire[$aid] ?? [];
            $ref = $reformeByAffaire[$aid] ?? [];
            $inc = $incubByAffaire[$aid] ?? [];

            $effectifInit  = (int) ($b['nb_femelles_initial'] ?? 0) + (int) ($b['nb_males_initial'] ?? 0);
            $qtePoussins   = (int) ($inc['qte_poussins'] ?? 0);
            $caPoussins    = (float) ($inc['ca_poussins'] ?? 0);
            $caReforme     = (float) ($ref['ca_reforme'] ?? 0);
            $payeReforme   = (float) ($ref['paye_reforme'] ?? 0);
            $voyagesFumier = (int) ($fum['total_voyages'] ?? 0);
            $caFumier      = (float) ($fum['ca_fumier'] ?? 0);
            $payeFumier    = (float) ($fum['paye_fumier'] ?? 0);

            $caGlobal     = $caPoussins + $caReforme + $caFumier;
            $resteFumier  = $caFumier - $payeFumier;
            $resteReforme = $caReforme - $payeReforme;

            // Duree en semaines
            $dureeSem = null;
            if (!empty($b['date_deb']) && !empty($b['date_close'])) {
                $d1 = new \DateTimeImmutable($b['date_deb']);
                $d2 = new \DateTimeImmutable($b['date_close']);
                $dureeSem = (int) floor($d1->diff($d2)->days / 7);
            }

            // Statut simple base sur les recettes enregistrees (a croiser avec charges si table dispo)
            $statut = $caGlobal > 0 ? 'Clôturée / Actif' : 'Clôturée (Sans CA)';

            $totaux['effectif_init']  += $effectifInit;
            $totaux['qte_poussins']   += $qtePoussins;
            $totaux['ca_poussins']    += $caPoussins;
            $totaux['ca_reforme']     += $caReforme;
            $totaux['voyages_fumier'] += $voyagesFumier;
            $totaux['ca_fumier']      += $caFumier;
            $totaux['ca_global']      += $caGlobal;
            $totaux['reste_fumier']   += $resteFumier;
            $totaux['reste_reforme']  += $resteReforme;

            $lignes[] = [
                'id'             => $aid,
                'code_lot'       => $b['code_lot'],
                'ferme_nom'      => $b['ferme_nom'] ?? '-',
                'date_deb'       => $b['date_deb'],
                'date_close'     => $b['date_close'],
                'duree_sem'      => $dureeSem,
                'effectif_init'  => $effectifInit,
                'qte_poussins'   => $qtePoussins,
                'ca_poussins'    => $caPoussins,
                'sujets_reforme' => (int) ($ref['sujets_reforme'] ?? 0),
                'ca_reforme'     => $caReforme,
                'voyages_fumier' => $voyagesFumier,
                'ca_fumier'      => $caFumier,
                'ca_global'      => $caGlobal,
                'reste_fumier'   => $resteFumier,
                'reste_reforme'  => $resteReforme,
                'statut'         => $statut,
            ];
        }

        $fermes = $connection->fetchAllAssociative(
            "SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2 ORDER BY nom ASC"
        );

        return $this->render('bande_cloturee/index.html.twig', [
            'lignes'     => $lignes,
            'totaux'     => $totaux,
            'fermes'     => $fermes,
            'filters'    => [
                'ferme_id'   => $fermeId,
                'date_debut' => $dateDebut,
                'date_fin'   => $dateFin,
            ],
            'menuindex'  => 12,
            'notifFlag'  => false,
            'notifTitre' => '',
            'notifMsg'   => '',
            'notifType'  => 's',
        ]);
    }
}