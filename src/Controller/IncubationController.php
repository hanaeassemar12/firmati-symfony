<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class IncubationController extends AbstractController{
    #[Route('/incubation', name: 'app_incubation_list')]
    public function list(Connection $connection, Request $request): Response{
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
                (SELECT GROUP_CONCAT(CONCAT(cl.rs, ' (', v.quantite, ' pce à ', v.prix_unitaire, ' DH', IF(v.is_vaccine = 1, ' - Vacciné', ''), ')') SEPARATOR ' / ') 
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
        // Récupérer la liste des clients pour chaque lot d'incubation (pour les factures individuelles)
            foreach ($incubations as &$inc) {
                $inc['clients_list'] = $connection->fetchAllAssociative(
                    "SELECT DISTINCT v.client_id, cl.rs 
                    FROM incub_vente v 
                    JOIN client cl ON v.client_id = cl.id 
                    WHERE v.incub_id = ?",
                    [$inc['id']]
                );
            }
            unset($inc);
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
    public function add(Connection $connection): Response{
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
    public function save(Request $request, Connection $connection): Response{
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
    // 1. Récupération de l'incubation
    $inc = $connection->fetchAssociative("SELECT * FROM incub WHERE id = ?", [$id]);
    if (!$inc) {
        $this->addFlash('danger', 'Lot d\'incubation introuvable.');
        return $this->redirectToRoute('app_incubation_list');
    }
    if ($request->isMethod('POST')) {
        $submittedToken = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('eclosion_' . $id, $submittedToken)) {
            $this->addFlash('danger', 'Token CSRF invalide. Veuillez réessayer.');
            return $this->redirectToRoute('app_incubation_eclosion', ['id' => $id]);
        }
        // --------------------------------------------
        $poussins = (int) $request->request->get('poussins', 0);
        $dechet   = (int) $request->request->get('dechet', 0);   
        $totalIncube = (int) ($inc['quantite'] ?? 0); 
        // 2. Calcul automatique sécurisé des œufs clairs côté serveur
        $oeufsClairs = max(0, $totalIncube - $poussins - $dechet);
        // 3. Validation : Poussins + Déchets ne doivent pas dépasser le total incubé
        if (($poussins + $dechet) > $totalIncube) {
            $this->addFlash('danger', sprintf(
                'Erreur : La somme des poussins (%d) et des déchets (%d) dépasse le total incubé (%d).',
                $poussins, $dechet, $totalIncube
            ));
            return $this->redirectToRoute('app_incubation_eclosion', ['id' => $id]);
        }
        $clients = $request->request->all('ventes'); 
        $totalVendu = 0;
        foreach ($clients as $vente) {
            if (!empty($vente['client_id']) && !empty($vente['quantite'])) {
                $totalVendu += (float) $vente['quantite'];
            }
        }
        // 4. Validation : Le total vendu ne doit pas dépasser le nombre de poussins réussis
        if ($totalVendu > $poussins) {
            $this->addFlash('danger', sprintf(
                'Erreur : Le total des poussins vendus (%g) dépasse le nombre de poussins réussis (%d).',
                $totalVendu, $poussins
            ));
            return $this->redirectToRoute('app_incubation_eclosion', ['id' => $id]);
        }
        // 5. Exécution sécurisée en Transaction SQL
        try {
            $connection->transactional(function() use ($connection, $id, $poussins, $dechet, $oeufsClairs, $clients) {
                // Mise à jour de la table principal 'incub'
                $connection->update('incub', [
                    'poussins'     => $poussins,
                    'dechet'       => $dechet,
                    'oeufs_clairs' => $oeufsClairs,
                ], ['id' => $id]);
                // Suppression des anciennes ventes rattachées
                $connection->delete('incub_vente', ['incub_id' => $id]);  
                // Insertion des nouvelles lignes de distribution
                foreach ($clients as $vente) {
                    if (!empty($vente['client_id']) && $vente['quantite'] > 0) {    
                        $isVaccine   = isset($vente['is_vaccine']) ? (int)$vente['is_vaccine'] : 0;
                        $fraisVaccin = !empty($vente['frais_vaccin']) ? (float)$vente['frais_vaccin'] : 0;      
                        $quantite    = (float) $vente['quantite'];
                        $prix        = (float) $vente['prix'];
                        $connection->insert('incub_vente', [
                            'incub_id'      => $id,
                            'client_id'     => $vente['client_id'],
                            'quantite'      => $quantite,
                            'prix_unitaire' => $prix,
                            'is_vaccine'    => $isVaccine,
                            'frais_vaccin'  => $fraisVaccin,
                            'total_ligne'   => $quantite * ($prix + $fraisVaccin)
                        ]);
                    }
                }
            });
            $this->addFlash('success', 'Éclosion et distributions enregistrées avec succès !');
            return $this->redirectToRoute('app_incubation_list');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Une erreur est survenue lors de la sauvegarde : ' . $e->getMessage());
            return $this->redirectToRoute('app_incubation_eclosion', ['id' => $id]);
        }
    } 
    $ventes  = $connection->fetchAllAssociative("SELECT * FROM incub_vente WHERE incub_id = ?", [$id]);
    $clients = $connection->fetchAllAssociative("SELECT id, rs FROM client WHERE societe_id = 2 AND type_client = 'repro' ORDER BY rs ASC");
    return $this->render('incubation/eclosion.html.twig', [
        'inc'        => $inc,
        'clients'    => $clients,
        'ventes'     => $ventes,
        'menuindex'  => 33,
        'notifFlag'  => false,
        'notifTitre' => '',
        'notifMsg'   => '',
        'notifType'  => 's',
    ]);
}
   #[Route('/incubation/reglement/{id}', name: 'app_incubation_reglement')]
public function reglement(int $id, Request $request, Connection $connection): Response{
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
    public function delete(int $id, Request $request, Connection $connection): RedirectResponse{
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
    #[Route('/incubation/reglement/edit/{id}', name: 'app_incubation_reglement_edit', methods: ['POST'])]
    public function editReglement(int $id, Request $request, Connection $connection): RedirectResponse{
        $reglement = $connection->fetchAssociative("SELECT * FROM incub_reglement WHERE id = ?", [$id]);
        if (!$reglement) {
            $this->addFlash('error', 'Règlement introuvable.');
            return $this->redirectToRoute('app_incubation_list');
        }
        $submittedToken = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('edit_reglement_' . $id, $submittedToken)) {
            $this->addFlash('error', 'Token CSRF invalide.');
            return $this->redirectToRoute('app_incubation_reglement', ['id' => $reglement['incub_id']]);
        }
        $connection->update('incub_reglement', [
            'client_id'          => $request->request->get('client_id'),
            'mode_paiement'      => $request->request->get('mode_paiement'),
            'montant'            => $request->request->get('montant'),
            'date_reglement'     => $request->request->get('date_reglement'),
            'compte_destination' => $request->request->get('compte_destination'),
            'num_piece'          => $request->request->get('num_piece'),
            'date_echeance'      => !empty($request->request->get('date_echeance')) ? $request->request->get('date_echeance') : null,
            'fournisseur_id'     => !empty($request->request->get('fournisseur_id')) ? $request->request->get('fournisseur_id') : null,
            'note'               => $request->request->get('note'),
        ], ['id' => $id]);
        $this->addFlash('success', 'Règlement modifié avec succès !');
        return $this->redirectToRoute('app_incubation_reglement', ['id' => $reglement['incub_id']]);
    }
    #[Route('/incubation/reglement/delete/{id}', name: 'app_incubation_reglement_delete', methods: ['POST'])]
    public function deleteReglement(int $id, Request $request, Connection $connection): RedirectResponse{
        $reglement = $connection->fetchAssociative("SELECT * FROM incub_reglement WHERE id = ?", [$id]);
        if (!$reglement) {
            $this->addFlash('error', 'Règlement introuvable.');
            return $this->redirectToRoute('app_incubation_list');
        }
        if (!$this->isCsrfTokenValid('delete_reglement_' . $id, $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }
        $connection->delete('incub_reglement', ['id' => $id]);
        $this->addFlash('success', 'Règlement supprimé avec succès !');
        return $this->redirectToRoute('app_incubation_reglement', ['id' => $reglement['incub_id']]);
    }
   #[Route('/incubation/facture-print/{incubId}/{clientId}', name: 'app_incubation_facture_print')]
    public function facturePrint(int $incubId, int $clientId, Connection $connection): Response{
        $data = $this->getFactureData($incubId, $clientId, $connection);
        if (!$data) return $this->redirectToRoute('app_incubation_list');
        return $this->render('incubation/facture_print.html.twig', $data);
    }
    #[Route('/incubation/facture-word/{incubId}/{clientId}', name: 'app_incubation_facture_word')]
    public function factureWord(int $incubId, int $clientId, Connection $connection): Response{
        $data = $this->getFactureData($incubId, $clientId, $connection);
        if (!$data) return $this->redirectToRoute('app_incubation_list');
        // Génération du contenu HTML adapté pour Word
        $html = $this->renderView('incubation/facture_word.html.twig', $data);
        // Nom du fichier téléchargé
        $fileName = 'Facture_' . $data['facture_num'] . '.doc';
        // Envoi des entêtes HTTP pour forcer le téléchargement sous format Word
        return new Response($html, 200, [
            'Content-Type'        => 'application/msword; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0'
        ]);
    }
    /**
     * Méthode privée pour centraliser la récupération des données de facture
     */
    private function getFactureData(int $incubId, int $clientId, Connection $connection): ?array{
        $inc = $connection->fetchAssociative(
            "SELECT i.*, f.nom as ferme_nom 
             FROM incub i 
             LEFT JOIN affaire a ON i.affaire_id = a.id 
             LEFT JOIN ferme f ON a.ferme_id = f.id 
             WHERE i.id = ?",
            [$incubId]
        );
        if (!$inc) {
            $this->addFlash('error', 'Lot d\'incubation introuvable.');
            return null;
        }
        $client = $connection->fetchAssociative("SELECT * FROM client WHERE id = ?", [$clientId]);
        if (!$client) {
            $this->addFlash('error', 'Client introuvable.');
            return null;
        }
        $ventes = $connection->fetchAllAssociative(
            "SELECT * FROM incub_vente WHERE incub_id = ? AND client_id = ?",
            [$incubId, $clientId]
        );
       $totalHT = 0;
foreach ($ventes as $v) {
    $totalHT += (float) $v['total_ligne']; // On réutilise directement la valeur calculée en BDD
}
        if (extension_loaded('intl')) {
            $formatter = new \NumberFormatter('fr', \NumberFormatter::SPELLOUT);
            $totalLettres = ucfirst($formatter->format($totalHT)) . ' Dirhams';
        } else {
            $totalLettres = $this->convertNombreEnLettres($totalHT);
        }
        return [
            'inc'           => $inc,
            'client'        => $client,
            'ventes'        => $ventes,
            'facture_num'   => 'F' . date('Y-m') . '-' . sprintf('%03d', $incubId),
            'date_facture'  => $inc['eclos_date'] ?? date('Y-m-d'),
            'objet'         => 'Vente de poussins et prestations d\'incubation',
            'total_ht'      => $totalHT,
            'tva'           => 0,
            'total_lettres' => $totalLettres,
        ];
    }
    /**
     * Convertisseur de secours d'entier en lettres (Français)
     */
    private function convertNombreEnLettres(int $number): string{
        if ($number === 0) return 'Zéro';
        $units = ['', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf'];
        $under100 = function($n) use (&$units) {
            if ($n < 10) return $units[$n];
            $teens = [10=>'dix', 11=>'onze', 12=>'douze', 13=>'treize', 14=>'quatorze', 15=>'quinze', 16=>'seize', 17=>'dix-sept', 18=>'dix-huit', 19=>'dix-neuf'];
            if ($n < 20) return $teens[$n];
            $tens = [2=>'vingt', 3=>'trente', 4=>'quarante', 5=>'cinquante', 6=>'soixante', 7=>'soixante-dix', 8=>'quatre-vingt', 9=>'quatre-vingt-dix'];
            $d = (int)($n / 10);
            $r = $n % 10;
            if ($d == 7) {
                return 'soixante-' . ($r == 1 ? 'et-un' : ($r == 0 ? 'dix' : [11=>'onze',12=>'douze',13=>'treize',14=>'quatorze',15=>'quinze',16=>'seize',17=>'dix-sept',18=>'dix-huit',19=>'dix-neuf'][$r+10]));
            }
            if ($d == 9) {
                return 'quatre-vingt-' . ($r == 0 ? 'dix' : [11=>'onze',12=>'douze',13=>'treize',14=>'quatorze',15=>'quinze',16=>'seize',17=>'dix-sept',18=>'dix-huit',19=>'dix-neuf'][$r+10]);
            }
            $prefix = $tens[$d];
            if ($r == 0) return $prefix . ($d == 8 ? 's' : '');
            if ($r == 1 && $d != 8) return $prefix . ' et un';
            return $prefix . '-' . $units[$r];
        };
        $under1000 = function($n) use (&$units, $under100) {
            if ($n < 100) return $under100($n);
            $h = (int)($n / 100);
            $r = $n % 100;
            $prefix = ($h == 1) ? 'cent' : $units[$h] . ' cent' . ($r == 0 ? 's' : '');
            return $r == 0 ? $prefix : $prefix . ' ' . $under100($r);
        };
        if ($number < 1000) {
            return ucfirst($under1000($number));
        }
        if ($number < 1000000) {
            $thousands = (int)($number / 1000);
            $rest = $number % 1000;
            $prefix = ($thousands == 1) ? 'mille' : $under1000($thousands) . ' mille';
            return ucfirst($rest == 0 ? $prefix : $prefix . ' ' . $under1000($rest));
        }
        return (string)$number;
    }
}