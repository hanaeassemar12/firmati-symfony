<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class IncubationController extends AbstractController
{
    #[Route('/incubation', name: 'app_incubation_list')]
public function list(Connection $connection, Request $request): Response
{
    $fermeId   = $request->query->get('ferme_id');
    $dateDebut = $request->query->get('date_debut');
    $dateFin   = $request->query->get('date_fin');

    $whereClause = "WHERE i.societe_id = 2 AND f.type_ferme = 2";
    $params = [];

    if (!empty($fermeId)) {
        $whereClause .= " AND f.id = :ferme_id";
        $params['ferme_id'] = $fermeId;
    }
    if (!empty($dateDebut)) {
        $whereClause .= " AND i.incub_date >= :date_debut";
        $params['date_debut'] = $dateDebut;
    }
    if (!empty($dateFin)) {
        $whereClause .= " AND i.incub_date <= :date_fin";
        $params['date_fin'] = $dateFin;
    }
    $sql = "SELECT i.*, f.nom as ferme_nom, a.reference as code_bande,
            (SELECT GROUP_CONCAT(CONCAT(cl.rs, ' (', v.quantite, ' pce à ', v.prix_unitaire, ' DH)') SEPARATOR ' / ') 
             FROM incub_vente v 
             JOIN client cl ON v.client_id = cl.id 
             WHERE v.incub_id = i.id) as details_ventes,
            (SELECT SUM(v.total_ligne) FROM incub_vente v WHERE v.incub_id = i.id) as total_ca_lot,
            (SELECT SUM(r.montant) FROM incub_reglement r WHERE r.incub_id = i.id) as total_paye,
            FLOOR(DATEDIFF(i.incub_date, COALESCE(a.date_deb, i.incub_date)) / 7) as age_semaines
            FROM incub i 
            LEFT JOIN affaire a ON i.affaire_id = a.id
            LEFT JOIN ferme f ON a.ferme_id = f.id 
            {$whereClause}
            ORDER BY i.incub_date DESC";             
            
    $incubations = $connection->fetchAllAssociative($sql, $params);  

    $fermes = $connection->fetchAllAssociative(
        "SELECT id, nom FROM ferme WHERE societe_id = 2 AND type_ferme = 2 ORDER BY nom ASC"
    );
    return $this->render('incubation/list.html.twig', [
        'incubations' => $incubations,
        'fermes'      => $fermes,
        'fermeId'     => $fermeId,
        'dateDebut'   => $dateDebut,
        'dateFin'     => $dateFin,
        'menuindex'   => 33,
        'notifFlag'   => false,
        'notifTitre'  => '',
        'notifMsg'    => '',
        'notifType'   => 's',
    ]); 
}
    #[Route('/incubation/add', name: 'app_incubation_add')]
    public function add(Connection $connection): Response
    {
        $fermes = $connection->fetchAllAssociative(
            "SELECT id, nom 
             FROM ferme 
             WHERE societe_id = 2 AND type_ferme = 2 
             ORDER BY nom ASC"
        );   
        $bandesActives = $connection->fetchAllAssociative(
            "SELECT a.id, a.ferme_id, a.reference as code_bande 
             FROM affaire a 
             JOIN ferme f ON a.ferme_id = f.id 
             WHERE a.societe_id = 2 AND f.type_ferme = 2 AND a.date_close IS NULL"
        );
        return $this->render('incubation/add.html.twig', [
            'fermes' => $fermes,
            'bandesActives' => $bandesActives,
            'menuindex'        => 33,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
    #[Route('/incubation/save', name: 'app_incubation_save', methods: ['POST'])]
    public function save(Request $request, Connection $connection): Response
    {
        $batimentText = $request->request->get('batiment_text');
        $connection->insert('incub', [
            'societe_id'   => 2,
            'affaire_id'   => $request->request->get('affaire_id'),       
            'batiment_id'  => !empty($batimentText) ? $batimentText : null, 
            'categorie_id' => 5,
            'incub_date'   => $request->request->get('incub_date'),
            'transf_date'  => $request->request->get('transf_date'),
            'eclos_date'   => $request->request->get('eclos_date'),
            'quantite'     => $request->request->get('quantite'),
            'prod_date'    => date('Y-m-d') 
        ]);
        $this->addFlash('success', 'Mise en incubation réussie !');
        return $this->redirectToRoute('app_incubation_list');
    }
    #[Route('/incubation/eclosion/{id}', name: 'app_incubation_eclosion')]
    public function eclosion(int $id, Request $request, Connection $connection): Response
    {
        if ($request->isMethod('POST')) {
            $connection->update('incub', [
                'poussins'     => $request->request->get('poussins'),
                'dechet'       => $request->request->get('dechet'),
                'oeufs_clairs' => $request->request->get('oeufs_clairs'),
            ], ['id' => $id]);
            $connection->delete('incub_vente', ['incub_id' => $id]);  
            $clients = $request->request->all('ventes'); 
            foreach ($clients as $vente) {
                if (!empty($vente['client_id']) && $vente['quantite'] > 0) {
                    $connection->insert('incub_vente', [
                        'incub_id'      => $id,
                        'client_id'     => $vente['client_id'],
                        'quantite'      => $vente['quantite'],
                        'prix_unitaire' => $vente['prix'],
                        'total_ligne'   => $vente['quantite'] * $vente['prix']
                    ]);
                }
            }
            $this->addFlash('success', 'Éclosion et distributions enregistrées !');
            return $this->redirectToRoute('app_incubation_list');
        } 
        $inc = $connection->fetchAssociative("SELECT * FROM incub WHERE id = ?", [$id]);
        $ventes = $connection->fetchAllAssociative("SELECT * FROM incub_vente WHERE incub_id = ?", [$id]);
        $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
        return $this->render('incubation/eclosion.html.twig', [
            'inc' => $inc,
            'clients' => $clients,
            'ventes' => $ventes,
            'menuindex'        => 33,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
   #[Route('/incubation/reglement/{id}', name: 'app_incubation_reglement')]
public function reglement(int $id, Request $request, Connection $connection): Response
{
    // 1. Validation dyal POST + CSRF Token
    if ($request->isMethod('POST')) {
        $submittedToken = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('add_reglement_'.$id, $submittedToken)) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        $connection->insert('incub_reglement', [
    'incub_id'           => $id,
    'client_id'          => $request->request->get('client_id'),
    'mode_paiement'      => $request->request->get('mode_paiement'),
    'montant'            => $request->request->get('montant'),
    'date_reglement'     => $request->request->get('date_reglement'),
    'compte_destination' => $request->request->get('compte_destination'),
    'num_piece'          => $request->request->get('num_piece'),
    'date_echeance'      => $request->request->get('date_echeance'),
    'fournisseur_id'     => $request->request->get('fournisseur_id'),
    'note'               => $request->request->get('note')
]);

        $this->addFlash('success', 'Règlement enregistré !');
        return $this->redirectToRoute('app_incubation_reglement', ['id' => $id]);
    }
    $inc = $connection->fetchAssociative(
        "SELECT i.*, f.nom as ferme_nom 
         FROM incub i 
         LEFT JOIN affaire a ON i.affaire_id = a.id 
         LEFT JOIN ferme f ON a.ferme_id = f.id 
         WHERE i.id = ?", 
        [$id]
    );

    if (!$inc) {
        $this->addFlash('error', 'Lot d\'incubation introuvable.');
        return $this->redirectToRoute('app_incubation_list');
    }

    // 3. Totaux globaux
    $totalCA   = $connection->fetchOne("SELECT SUM(total_ligne) FROM incub_vente WHERE incub_id = ?", [$id]) ?: 0;
    $totalPaye = $connection->fetchOne("SELECT SUM(montant) FROM incub_reglement WHERE incub_id = ?", [$id]) ?: 0;
    $reste     = $totalCA - $totalPaye;

    // 4. Historique des règlements
    $historique = $connection->fetchAllAssociative(
        "SELECT r.*, c.rs as client_nom 
         FROM incub_reglement r 
         LEFT JOIN client c ON r.client_id = c.id 
         WHERE r.incub_id = ?
         ORDER BY r.date_reglement DESC, r.id DESC", 
        [$id]
    );

    // 5. Liste des clients pour le select du formulaire
    $clientsAcheteurs = $connection->fetchAllAssociative(
        "SELECT id, rs 
         FROM client 
         WHERE societe_id = 2 AND type_client = 'repro' 
         ORDER BY rs ASC"
    );
    // 6. Récapitulatif par client 
    $recapClients = $connection->fetchAllAssociative(
        "SELECT c.id as client_id,
                c.rs as client_nom, 
                SUM(v.quantite) as quantite, 
                SUM(v.total_ligne) as ca_client,
                COALESCE((
                    SELECT SUM(r.montant) 
                    FROM incub_reglement r 
                    WHERE r.incub_id = v.incub_id AND r.client_id = c.id
                ), 0) as paye_client
         FROM incub_vente v
         JOIN client c ON v.client_id = c.id
         WHERE v.incub_id = ?
         GROUP BY c.id, c.rs, v.incub_id", 
        [$id]
    );
    return $this->render('incubation/reglement.html.twig', [
        'inc'              => $inc,
        'incubation'       => $inc,
        'totalCA'          => $totalCA,
        'totalPaye'        => $totalPaye,
        'reste'            => $reste,
        'historique'       => $historique,
        'clientsAcheteurs' => $clientsAcheteurs,
        'recapClients'     => $recapClients,
        'menuindex'        => 33,
        'notifFlag'        => false,
        'notifTitre'       => '',
        'notifMsg'         => '',
        'notifType'        => 's',
    ]);
}
    #[Route('/incubation/delete/{id}', name: 'app_incubation_delete', methods: ['POST'])]
    public function delete(int $id, Request $request, Connection $connection): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('delete_incub_'.$id, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }
        $incubation = $connection->fetchAssociative(
            "SELECT id FROM incub WHERE id = ?",
            [$id]
        );
        if (!$incubation) {
            $this->addFlash('error', 'Incubation introuvable.');
            return $this->redirectToRoute('app_incubation_list');
        }
        // Suppression des ventes liées
        $connection->delete('incub_vente', [
            'incub_id' => $id
        ]);
        // Suppression des règlements liés
        $connection->delete('incub_reglement', [
            'incub_id' => $id
        ]);
        // Suppression de l'incubation
        $connection->delete('incub', [
            'id' => $id
        ]);
        $this->addFlash('success', 'Incubation supprimée avec succès.');
        return $this->redirectToRoute('app_incubation_list');
    }
}