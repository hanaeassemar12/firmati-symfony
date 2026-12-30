<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FumierController extends AbstractController
{
    private const SOCIETE_ID = 2;

    #[Route('/fumier', name: 'app_fumier_list', methods: ['GET'])]
    public function index(Request $request, Connection $connection): Response
    {
        $filters = [
            'ferme_id'   => $request->query->get('ferme_id'),
            'client_id'  => $request->query->get('client_id'),
            'date_debut' => $request->query->get('date_debut'),
            'date_fin'   => $request->query->get('date_fin'),
        ];

        [$ventes, $totaux] = $this->fetchVentesEtTotaux($connection, $filters);

        return $this->render('fumier/index.html.twig', [
            'ventes'     => $ventes,
            'totaux'     => $totaux,
            'fermes'     => $this->fetchFermes($connection),
            'clients'    => $this->fetchClients($connection),
            'filters'    => $filters,
            'menuindex'  => 11,
            'notifFlag'  => false,
            'notifTitre' => '',
            'notifMsg'   => '',
            'notifType'  => 's',
        ]);
    }

    #[Route('/fumier/ajouter', name: 'app_fumier_ajouter', methods: ['GET', 'POST'])]
    public function ajouter(Request $request, Connection $connection): Response
    {
        if ($request->isMethod('POST')) {
            $affaireId    = (int) $request->request->get('affaire_id');
            $clientId     = (int) $request->request->get('client_id');
            $dateVente    = (string) $request->request->get('date_vente');
            $nbrVoyages   = max(0, (int) $request->request->get('nbr_voyages'));
            $prixUnitaire = max(0.0, (float) $request->request->get('prix_unitaire'));
            $montantTotal = round($nbrVoyages * $prixUnitaire, 2);
            $montantPaye  = min($montantTotal, max(0.0, (float) $request->request->get('montant_paye', 0)));

            $fermeId = (int) $request->request->get('ferme_id');
            if ($fermeId <= 0 && $affaireId > 0) {
                $fermeId = (int) $connection->fetchOne(
                    'SELECT ferme_id FROM affaire WHERE id = :id AND societe_id = :societeId',
                    ['id' => $affaireId, 'societeId' => self::SOCIETE_ID]
                );
            }

            $connection->insert('vente_fumier', [
                'societe_id'    => self::SOCIETE_ID,
                'ferme_id'      => $fermeId ?: null,
                'affaire_id'    => $affaireId ?: null,
                'client_id'     => $clientId ?: null,
                'date_vente'    => $dateVente,
                'nbr_voyages'   => $nbrVoyages,
                'prix_unitaire' => $prixUnitaire,
                'montant_total' => $montantTotal,
                'montant_paye'  => round($montantPaye, 2),
            ]);

            $this->addFlash('success', 'Vente fumier enregistrée avec succès.');

            return $this->redirectToRoute('app_fumier_list');
        }

        return $this->render('fumier/ajouter.html.twig', [
            'clients'    => $this->fetchClients($connection),
            'fermes'     => $this->fetchFermes($connection),
            'bandes'     => $this->fetchBandes($connection),
            'menuindex'  => 11,
            'notifFlag'  => false,
            'notifTitre' => '',
            'notifMsg'   => '',
            'notifType'  => 's',
        ]);
    }

    #[Route('/fumier/situation', name: 'app_fumier_situation', methods: ['GET'])]
    public function situation(Request $request, Connection $connection): Response
    {
        $filters = [
            'client_id'  => $request->query->get('client_id'),
            'ferme_id'   => $request->query->get('ferme_id'),
            'date_debut' => $request->query->get('date_debut'),
            'date_fin'   => $request->query->get('date_fin'),
        ];

        [$ventes, $totaux] = $this->fetchVentesEtTotaux($connection, $filters);

        return $this->render('fumier/situation.html.twig', [
            'ventes'       => $ventes,
            'totaux'       => $totaux,
            'clients'      => $this->fetchClients($connection),
            'fermes'       => $this->fetchFermes($connection),
            'fournisseurs' => $this->fetchFournisseurs($connection),
            'filters'      => $filters,
            'menuindex'    => 11,
            'notifFlag'    => false,
            'notifTitre'   => '',
            'notifMsg'     => '',
            'notifType'    => 's',
        ]);
    }

    #[Route('/fumier/{id}/modifier', name: 'app_fumier_modifier', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifier(int $id, Request $request, Connection $connection): Response
    {
        $fumier = $connection->fetchAssociative(
            "SELECT vf.*, COALESCE(a.ferme_id, vf.ferme_id) AS ferme_id
             FROM vente_fumier vf
             LEFT JOIN affaire a ON vf.affaire_id = a.id
             WHERE vf.id = :id AND vf.societe_id = :societeId",
            ['id' => $id, 'societeId' => self::SOCIETE_ID]
        );
        if (!$fumier) {
            throw $this->createNotFoundException('Vente fumier introuvable.');
        }

        if ($request->isMethod('POST')) {
            $affaireId    = (int) $request->request->get('affaire_id');
            $clientId     = (int) $request->request->get('client_id');
            $dateVente    = (string) $request->request->get('date_vente');
            $nbrVoyages   = max(0, (int) $request->request->get('nbr_voyages'));
            $prixUnitaire = max(0.0, (float) $request->request->get('prix_unitaire'));
            $montantTotal = round($nbrVoyages * $prixUnitaire, 2);

            $fermeId = (int) $request->request->get('ferme_id');
            if ($fermeId <= 0 && $affaireId > 0) {
                $fermeId = (int) $connection->fetchOne(
                    'SELECT ferme_id FROM affaire WHERE id = :id AND societe_id = :societeId',
                    ['id' => $affaireId, 'societeId' => self::SOCIETE_ID]
                );
            }

            $connection->update('vente_fumier', [
                'ferme_id'      => $fermeId ?: null,
                'affaire_id'    => $affaireId ?: null,
                'client_id'     => $clientId ?: null,
                'date_vente'    => $dateVente,
                'nbr_voyages'   => $nbrVoyages,
                'prix_unitaire' => $prixUnitaire,
                'montant_total' => $montantTotal,
            ], ['id' => $id, 'societe_id' => self::SOCIETE_ID]);

            $this->addFlash('success', 'Vente fumier mise à jour.');

            return $this->redirectToRoute('app_fumier_list');
        }

        return $this->render('fumier/modifier.html.twig', [
            'fumier'     => $fumier,
            'clients'    => $this->fetchClients($connection),
            'fermes'     => $this->fetchFermes($connection),
            'bandes'     => $this->fetchBandes($connection),
            'menuindex'  => 11,
            'notifFlag'  => false,
            'notifTitre' => '',
            'notifMsg'   => '',
            'notifType'  => 's',
        ]);
    }

    #[Route('/fumier/{id}/reglement', name: 'app_fumier_reglement', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reglement(int $id, Request $request, Connection $connection): Response
    {
        $venteId = $id > 0 ? $id : (int) $request->request->get('vente_id', 0);
        if ($venteId <= 0) {
            throw $this->createNotFoundException('Vente fumier introuvable.');
        }

        $vente = $connection->fetchAssociative(
            "SELECT id, montant_total, COALESCE(montant_paye, 0) AS montant_paye
             FROM vente_fumier
             WHERE id = :id AND societe_id = :societeId",
            ['id' => $venteId, 'societeId' => self::SOCIETE_ID]
        );
        if (!$vente) {
            throw $this->createNotFoundException('Vente fumier introuvable.');
        }

        $mode         = (string) $request->request->get('mode_saisie', 'total');
        $montantSaisi = max(0.0, (float) $request->request->get('montant_paye', 0));
        $actuelPaye   = (float) $vente['montant_paye'];
        $totalVente   = (float) $vente['montant_total'];

        $nouveauPaye = $mode === 'ajout'
            ? min($totalVente, $actuelPaye + $montantSaisi)
            : $montantSaisi;

        $connection->update('vente_fumier', [
            'montant_paye' => round($nouveauPaye, 2),
        ], ['id' => $venteId, 'societe_id' => self::SOCIETE_ID]);

        $this->addFlash('success', 'Règlement enregistré.');

        $redirectTo = (string) $request->request->get('redirect_to', '');
        if ($this->isSafeLocalRedirect($redirectTo)) {
            return $this->redirect($redirectTo);
        }

        return $this->redirectToRoute('app_fumier_situation');
    }

    private function isSafeLocalRedirect(string $url): bool
    {
        if ($url === '' || !str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return false;
        }

        return !preg_match('#^/[a-zA-Z][a-zA-Z0-9+.-]*:#', $url);
    }

    private function fetchVentesEtTotaux(Connection $connection, array $filters): array
    {
        $where  = ['vf.societe_id = :societeId'];
        $params = ['societeId' => self::SOCIETE_ID];

        if (!empty($filters['ferme_id'])) {
            $where[]            = 'COALESCE(a.ferme_id, vf.ferme_id) = :ferme_id';
            $params['ferme_id'] = (int) $filters['ferme_id'];
        }
        if (!empty($filters['client_id'])) {
            $where[]             = 'vf.client_id = :client_id';
            $params['client_id'] = (int) $filters['client_id'];
        }
        if (!empty($filters['date_debut'])) {
            $where[]              = 'vf.date_vente >= :date_debut';
            $params['date_debut'] = $filters['date_debut'];
        }
        if (!empty($filters['date_fin'])) {
            $where[]            = 'vf.date_vente <= :date_fin';
            $params['date_fin'] = $filters['date_fin'];
        }

        $sql = "SELECT
                    vf.id,
                    vf.date_vente,
                    vf.nbr_voyages,
                    vf.prix_unitaire,
                    vf.montant_total,
                    COALESCE(vf.montant_paye, 0) AS montant_paye,
                    (vf.montant_total - COALESCE(vf.montant_paye, 0)) AS reste_a_payer,
                    vf.affaire_id,
                    vf.client_id,
                    c.rs AS client_nom,
                    a.reference AS bande_ref,
                    a.reference AS bande_code,
                    fm.nom AS ferme_nom
                FROM vente_fumier vf
                LEFT JOIN client c ON vf.client_id = c.id
                LEFT JOIN affaire a ON vf.affaire_id = a.id
                LEFT JOIN ferme fm ON COALESCE(a.ferme_id, vf.ferme_id) = fm.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY vf.date_vente DESC, vf.id DESC";

        $ventes = $connection->fetchAllAssociative($sql, $params);

        $totaux = [
            'voyages' => 0,
            'total'   => 0.0,
            'montant' => 0.0,
            'paye'    => 0.0,
            'reste'   => 0.0,
        ];

        foreach ($ventes as $v) {
            $totaux['voyages'] += (int) ($v['nbr_voyages'] ?? 0);
            $montant = (float) ($v['montant_total'] ?? 0);
            $totaux['total']   += $montant;
            $totaux['montant'] += $montant;
            $totaux['paye']    += (float) ($v['montant_paye'] ?? 0);
            $totaux['reste']   += (float) ($v['reste_a_payer'] ?? 0);
        }

        return [$ventes, $totaux];
    }

    private function fetchFermes(Connection $connection): array
    {
        return $connection->fetchAllAssociative(
            "SELECT id, nom FROM ferme WHERE societe_id = :societeId AND type_ferme = 2 ORDER BY nom ASC",
            ['societeId' => self::SOCIETE_ID]
        );
    }

    private function fetchClients(Connection $connection): array
    {
        return $connection->fetchAllAssociative(
            "SELECT id, rs FROM client WHERE societe_id = :societeId ORDER BY rs ASC",
            ['societeId' => self::SOCIETE_ID]
        );
    }

    private function fetchBandes(Connection $connection): array
    {
        return $connection->fetchAllAssociative(
            "SELECT id, reference AS code, ferme_id FROM affaire WHERE societe_id = :societeId ORDER BY id DESC",
            ['societeId' => self::SOCIETE_ID]
        );
    }

    private function fetchFournisseurs(Connection $connection): array
    {
        return $connection->fetchAllAssociative(
            "SELECT id, rs AS nom FROM fournisseur WHERE societe_id = :societeId ORDER BY rs ASC",
            ['societeId' => self::SOCIETE_ID]
        );
    }
}