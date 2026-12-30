<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReformeController extends AbstractController
{
    #[Route('/reforme', name: 'app_reforme_index')]
    public function index(Connection $connection): Response
    {
        $fermes = $connection->fetchAllAssociative("
            SELECT id, nom 
            FROM ferme 
            WHERE societe_id = 2 AND type_ferme = 2 
            ORDER BY nom ASC"
        );

        $sql = "SELECT v.*, 
                       cl.rs AS client_nom, 
                       f.nom AS feme_nom, 
                       a.reference AS affaire_nom,
                       top.name AS mode_reglement_nom
                FROM vente_reforme v 
                LEFT JOIN client cl ON v.client_id = cl.id
                LEFT JOIN affaire a ON v.affaire_id = a.id
                LEFT JOIN ferme f ON v.ferme_id = f.id
                LEFT JOIN type_operation top ON v.type_reg = top.id
                WHERE v.societe_id = 2
                ORDER BY v.date_vente DESC, v.id DESC";
        $reformes = $connection->fetchAllAssociative($sql);

        $totaux = [
            'sujets'  => 0,
            'tonnage' => 0.0,
            'montant' => 0.0,
            'paye'    => 0.0,
            'reste'   => 0.0,
        ];

        foreach ($reformes as $r) {
            $montant = (float) ($r['montant_total'] ?? 0);
            $paye    = (float) ($r['montant_paye'] ?? 0);
            $totaux['sujets']  += (int) ($r['nombre_sujets'] ?? 0);
            $totaux['tonnage'] += (float) ($r['poids_kg'] ?? 0);
            $totaux['montant'] += $montant;
            $totaux['paye']    += $paye;
            $totaux['reste']   += ($montant - $paye);
        }

        return $this->render('reforme/index.html.twig', [
            'reformes'  => $reformes,
            'fermes'    => $fermes,
            'totaux'    => $totaux,
            'menuindex' => 11,
        ]);
    }

    #[Route('/reforme/new', name: 'app_reforme_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $connection): Response
    {
        if ($request->isMethod('POST')) {
            $nombreSujets = (int) $request->request->get('nombre_sujets');
            $poidsKg      = (float) $request->request->get('poids_kg');
            $prixUnitaire = (float) $request->request->get('prix_unitaire');
            $total        = round($poidsKg * $prixUnitaire, 2);
            $sexe         = in_array($request->request->get('sexe'), ['M', 'F'], true)
                ? $request->request->get('sexe')
                : null;
            $batiment     = trim((string) $request->request->get('batiment'));

            $connection->insert('vente_reforme', [
                'date_vente'    => $request->request->get('date_vente'),
                'client_id'     => (int) $request->request->get('client_id'),
                'ferme_id'      => (int) $request->request->get('ferme_id'),
                'affaire_id'    => (int) $request->request->get('affaire_id'),
                'sexe'          => $sexe,
                'batiment'      => $batiment !== '' ? $batiment : null,
                'nombre_sujets' => $nombreSujets,
                'poids_kg'      => $poidsKg,
                'prix_unitaire' => $prixUnitaire,
                'montant_total' => $total,
                'montant_paye'  => 0.00,
                'societe_id'    => 2,
            ]);

            $this->addFlash('success', 'Vente de réforme enregistrée avec succès.');
            return $this->redirectToRoute('app_reforme_index');
        }

        $bandesActives = $connection->fetchAllAssociative("
            SELECT
                a.id,
                a.ferme_id,
                a.reference AS code_bande,
                a.nb_femelles_initial,
                a.nb_males_initial,
                TIMESTAMPDIFF(WEEK, a.date_deb, CURRENT_DATE) AS age_actuel
            FROM affaire a
            JOIN ferme f ON a.ferme_id = f.id
            WHERE a.societe_id = 2
              AND f.type_ferme = 2
              AND a.date_close IS NULL
        ");
        $fermes = $connection->fetchAllAssociative("
            SELECT id, nom 
            FROM ferme 
            WHERE societe_id = 2 AND type_ferme = 2 
            ORDER BY nom ASC"
        );
        $clients = $connection->fetchAllAssociative("
            SELECT id, rs 
            FROM client 
            WHERE societe_id = 2 AND type_client = 'repro' 
            ORDER BY rs ASC
        ");

        return $this->render('reforme/new.html.twig', [
            'fermes'        => $fermes,
            'bandesActives' => $bandesActives,
            'clients'       => $clients,
            'menuindex'     => 11,
        ]);
    }

    #[Route('/reforme/edit/{id}', name: 'app_reforme_edit', methods: ['GET'])]
    public function edit(int $id, Connection $connection): Response
    {
        $reforme = $connection->fetchAssociative("SELECT * FROM vente_reforme WHERE id = ?", [$id]);
        if (!$reforme) {
            throw $this->createNotFoundException('Réforme introuvable');
        }

        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2 ORDER BY nom ASC");
        $bandesActives = $connection->fetchAllAssociative("
            SELECT a.id, a.ferme_id, a.reference AS code_bande, TIMESTAMPDIFF(WEEK, a.date_deb, CURRENT_DATE) AS age_actuel
            FROM affaire a
            JOIN ferme f ON a.ferme_id = f.id
            WHERE a.societe_id = 2 AND f.type_ferme = 2 AND a.date_close IS NULL
        ");
        $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");

        return $this->render('reforme/edit.html.twig', [
            'reforme'       => $reforme,
            'fermes'        => $fermes,
            'bandesActives' => $bandesActives,
            'clients'       => $clients,
            'menuindex'     => 11,
        ]);
    }

    #[Route('/reforme/update/{id}', name: 'app_reforme_update', methods: ['POST'])]
    public function update(int $id, Request $request, Connection $connection): RedirectResponse
    {
        try {
            $nombreSujets = (int) $request->request->get('nombre_sujets');
            $poidsKg      = (float) $request->request->get('poids_kg');
            $prixUnitaire = (float) $request->request->get('prix_unitaire');
            $total        = round($poidsKg * $prixUnitaire, 2);
            $sexe         = in_array($request->request->get('sexe'), ['M', 'F'], true)
                ? $request->request->get('sexe')
                : null;
            $batiment     = trim((string) $request->request->get('batiment'));

            $connection->update('vente_reforme', [
                'date_vente'    => $request->request->get('date_vente'),
                'client_id'     => (int) $request->request->get('client_id'),
                'ferme_id'      => (int) $request->request->get('ferme_id'),
                'affaire_id'    => (int) $request->request->get('affaire_id'),
                'sexe'          => $sexe,
                'batiment'      => $batiment !== '' ? $batiment : null,
                'nombre_sujets' => $nombreSujets,
                'poids_kg'      => $poidsKg,
                'prix_unitaire' => $prixUnitaire,
                'montant_total' => $total,
            ], ['id' => $id]);

            $this->addFlash('success', 'Vente de réforme mise à jour avec succès !');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur lors de la mise à jour.');
        }

        return $this->redirectToRoute('app_reforme_index');
    }

    #[Route('/reforme/situation', name: 'app_reforme_situation', methods: ['GET'])]
    public function situation(Request $request, Connection $connection): Response
    {
        $clientId  = $request->query->get('client_id');
        $fermeId   = $request->query->get('ferme_id');
        $dateDebut = $request->query->get('date_debut');
        $dateFin   = $request->query->get('date_fin');

        $where  = ['v.societe_id = 2'];
        $params = [];

        if (!empty($clientId)) {
            $where[]  = 'v.client_id = :client_id';
            $params['client_id'] = (int) $clientId;
        }
        if (!empty($fermeId)) {
            $where[]  = 'v.ferme_id = :ferme_id';
            $params['ferme_id'] = (int) $fermeId;
        }
        if (!empty($dateDebut)) {
            $where[]  = 'v.date_vente >= :date_debut';
            $params['date_debut'] = $dateDebut;
        }
        if (!empty($dateFin)) {
            $where[]  = 'v.date_vente <= :date_fin';
            $params['date_fin'] = $dateFin;
        }

        $sql = "SELECT v.*,
                       cl.rs AS client_nom,
                       f.nom AS ferme_nom,
                       a.reference AS affaire_nom,
                       top.name AS mode_reglement_nom
                FROM vente_reforme v
                LEFT JOIN client cl ON v.client_id = cl.id
                LEFT JOIN ferme f ON v.ferme_id = f.id
                LEFT JOIN affaire a ON v.affaire_id = a.id
                LEFT JOIN type_operation top ON v.type_reg = top.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY v.date_vente DESC, v.id DESC";

        $ventes = $connection->fetchAllAssociative($sql, $params);

        $totaux = [
            'sujets'  => 0,
            'tonnage' => 0.0,
            'total'   => 0.0,
            'paye'    => 0.0,
            'impaye'  => 0.0,
        ];

        foreach ($ventes as $v) {
            $total = (float) ($v['montant_total'] ?? 0);
            $paye  = (float) ($v['montant_paye'] ?? 0);
            $totaux['sujets']  += (int) ($v['nombre_sujets'] ?? 0);
            $totaux['tonnage'] += (float) ($v['poids_kg'] ?? 0);
            $totaux['total']   += $total;
            $totaux['paye']    += $paye;
            $totaux['impaye']  += ($total - $paye);
        }

        $clients = $connection->fetchAllAssociative("
            SELECT id, rs 
            FROM client 
            WHERE societe_id = 2 AND type_client = 'repro' 
            ORDER BY rs ASC
        ");
        $fermes = $connection->fetchAllAssociative("
            SELECT id, nom 
            FROM ferme 
            WHERE societe_id = 2 AND type_ferme = 2 
            ORDER BY nom ASC
        ");
        $fournisseurs = $connection->fetchAllAssociative("
            SELECT id, rs AS nom 
            FROM fournisseur 
            WHERE societe_id = 2 
            ORDER BY rs ASC
        ");

        return $this->render('reforme/situation.html.twig', [
            'ventes'       => $ventes,
            'totaux'       => $totaux,
            'clients'      => $clients,
            'fermes'       => $fermes,
            'fournisseurs' => $fournisseurs,
            'filters'      => [
                'client_id'  => $clientId,
                'ferme_id'   => $fermeId,
                'date_debut' => $dateDebut,
                'date_fin'   => $dateFin,
            ],
            'menuindex'    => 11,
        ]);
    }

    #[Route('/reforme/reglement/{id}', name: 'app_reforme_reglement', methods: ['POST'])]
    public function reglement(int $id, Request $request, Connection $connection): RedirectResponse
    {
        try {
            $typeReg      = (int) $request->request->get('mode_paiement');
            $dateEcheance = $request->request->get('date_echeance');
            $isCheque     = in_array($typeReg, [2, 3], true);

            $connection->update('vente_reforme', [
                'montant_paye'       => (float) $request->request->get('montant_paye'),
                'type_reg'           => $typeReg,
                'compte_destination' => $isCheque ? $request->request->get('compte_destination') : null,
                'num_piece'          => $isCheque ? $request->request->get('num_piece') : null,
                'date_echeance'      => ($isCheque && !empty($dateEcheance)) ? $dateEcheance : null,
                'fournisseur_id'     => ($isCheque && !empty($request->request->get('fournisseur_id')))
                    ? (int) $request->request->get('fournisseur_id')
                    : null,
            ], ['id' => $id]);

            $this->addFlash('success', 'Règlement enregistré avec succès.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur lors de l’enregistrement du règlement.');
        }

        $redirectUrl = $request->request->get('redirect_to');
        if (!empty($redirectUrl)) {
            return $this->redirect($redirectUrl);
        }

        return $this->redirectToRoute('app_reforme_situation');
    }

    #[Route('/reforme/delete/{id}', name: 'app_reforme_delete', methods: ['POST'])]
    public function delete(int $id, Connection $connection): RedirectResponse
    {
        try {
            $connection->delete('vente_reforme', ['id' => $id]);
            $this->addFlash('success', 'Réforme supprimée avec succès !');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur lors de la suppression.');
        }

        return $this->redirectToRoute('app_reforme_index');
    }

    #[Route('/reforme/details/{id}', name: 'app_reforme_details')]
    public function details(int $id, Connection $connection): Response
    {
        $reforme = $connection->fetchAssociative("
            SELECT vr.*, 
                f.nom as ferme_nom, 
                a.reference as code_bande,
                cl.rs as client_nom,
                fr.rs as fournisseur_nom,
                top.name as mode_reglement_nom
            FROM vente_reforme vr
            LEFT JOIN ferme f ON vr.ferme_id = f.id
            LEFT JOIN affaire a ON vr.affaire_id = a.id
            LEFT JOIN client cl ON vr.client_id = cl.id
            LEFT JOIN fournisseur fr ON vr.fournisseur_id = fr.id
            LEFT JOIN type_operation top ON vr.type_reg = top.id
            WHERE vr.id = ?", [$id]);
        if (!$reforme) {
            throw $this->createNotFoundException('Réforme introuvable');
        }

        return $this->render('reforme/details.html.twig', [
            'reforme'   => $reforme,
            'menuindex' => 11,
        ]);
    }
}