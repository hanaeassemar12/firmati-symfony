<?php
namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class FraisGenerauxController extends AbstractController
{
    #[Route('/frais', name: 'app_frais_generaux')]
    public function fgList(Request $request, Connection $connection): Response
    {
        $mois = $request->query->get('mois', date('m')); 
        $annee = $request->query->get('annee', date('Y'));
        $sc_id = $request->query->get('sous_compte');
        $search = $request->query->get('search'); 

        $dateDebut = "$annee-$mois-01";
        $dateFin = date("Y-m-t", strtotime($dateDebut)); 

        $comptes = $connection->fetchAllAssociative("SELECT id, compte FROM compte_fg");
        $sousComptes = $connection->fetchAllAssociative("SELECT id, souscompte FROM sous_compte_fg");
        $modes = $connection->fetchAllAssociative("SELECT id, name FROM type_operation");
        $comptesBancaires = $connection->fetchAllAssociative("SELECT id, contact, rib FROM compte_banquaire");

        $params = ['debut' => $dateDebut, 'fin' => $dateFin];
        
        $sql = "
            SELECT fg.id, 
                fg.date, 
                cfg.compte, 
                scfg.souscompte as centre_cout, 
                fg.note, 
                fg.montant, 
                tr.name as mode_reglement
            FROM frais_generale fg
            LEFT JOIN compte_fg cfg ON fg.compte_id = cfg.id
            LEFT JOIN sous_compte_fg scfg ON fg.souscompte_id = scfg.id
            LEFT JOIN type_operation tr ON fg.type_operation_id = tr.id
            WHERE fg.date BETWEEN :debut AND :fin
        ";

        if ($sc_id) {
            $sql .= " AND fg.souscompte_id = :sc";
            $params['sc'] = $sc_id;
        }

        // --- AJOUT DE LA RECHERCHE ---
        if ($search) {
            $sql .= " AND (fg.note LIKE :search OR cfg.compte LIKE :search OR scfg.souscompte LIKE :search OR fg.montant LIKE :search)";
            $params['search'] = '%' . $search . '%';
        }

        $sql .= " ORDER BY fg.date DESC";
        $fgs = $connection->fetchAllAssociative($sql, $params);
        $total = array_sum(array_column($fgs, 'montant'));

        return $this->render('divers/fgList.html.twig', [
            'fgs'              => $fgs,
            'comptes'          => $comptes,    
            'sousComptes'      => $sousComptes,  
            'comptesBancaires' => $comptesBancaires,
            'total'            => $total,
            'modes'            => $modes,
            'current_mois'     => $mois,  
            'current_an'       => $annee, 
            'current_sc'       => $sc_id,
            'current_search'   => $search, 
            'menuindex'        => 27
        ]);
    }
    #[Route('/frais/save', name: 'app_frais_generaux_save', methods: ['POST'])]
    public function save(Request $request, Connection $connection): Response
    {
        $compteId = $request->request->get('compte_id');
        $sousCompteId = $request->request->get('sous_compte');
        $compteBancaireId = $request->request->get('compte_banquaire_id');
        $date = $request->request->get('date');
        $montant = (float)$request->request->get('montant');
        $note = $request->request->get('note');
        $typeOpId = (int)$request->request->get('type_operation'); 
        if (!$compteId) {
            $this->addFlash('danger', 'Erreur : Le compte est obligatoire.');
            return $this->redirectToRoute('app_frais_generaux');
        }
        $connection->insert('frais_generale', [
        'compte_id'         => (int)$compteId,
        'souscompte_id'     => (int)$sousCompteId,
        'date'              => $date,
        'montant'           => $montant,
        'note'              => $note,
        'societe_id'        => 2,
        'type_operation_id' => $typeOpId, 
    ]);
    $modesBancaires = [2, 3, 4, 5, 6, 7];
    //$modesBancaires = [2, 3, 4, 5, 6, 7, 8, 9];
    if (in_array($typeOpId, $modesBancaires) && $compteBancaireId) {
    $connection->insert('operation', [
            'compte_id'  => $compteBancaireId, 
            'modeop'     => 2,
            'montant'    => $montant,
            'dateop'     => $date,
            'typeop'     => $typeOpId, 
            'note'       => "Frais : " . $note,
            'societe_id' => 2,
            'source'     => 0,
            'op_id'      => 0
        ]);
    }
        $this->addFlash('success', 'Frais ajouté avec succès !');
        return $this->redirectToRoute('app_frais_generaux');
    }
    #[Route('/frais/edit/{id}', name: 'app_frais_generaux_edit')]
    public function edit($id, Connection $connection): Response
    {
        $frais = $connection->fetchAssociative("
            SELECT fg.*, c.compte 
            FROM frais_generale fg 
            LEFT JOIN compte_fg c ON fg.compte_id = c.id 
            WHERE fg.id = ?", [$id]);
        if (!$frais) {
            throw $this->createNotFoundException('Frais non trouvé');
        }
        $operation = $connection->fetchAssociative("
        SELECT compte_id 
        FROM operation 
        WHERE montant = ? AND dateop = ? AND typeop = ? 
        LIMIT 1", 
        [$frais['montant'], $frais['date'], $frais['type_operation_id']]
    );
        $compteBancaireIdSelected = $operation ? $operation['compte_id'] : '';
        $comptes = $connection->fetchAllAssociative("SELECT id, compte FROM compte_fg");
        $sousComptes = $connection->fetchAllAssociative("SELECT id, souscompte FROM sous_compte_fg");
        $modes = $connection->fetchAllAssociative("SELECT id, name FROM type_operation");
        $comptesBancaires = $connection->fetchAllAssociative("SELECT id, contact, rib FROM compte_banquaire");
        return $this->render('divers/fgEdit.html.twig', [
            'frais' => $frais,
            'comptes' => $comptes,
            'comptesBancaires' => $comptesBancaires,
            'compteBancaireIdSelected' => $compteBancaireIdSelected, 
            'sousComptes' => $sousComptes,
            'modes' => $modes,
            'menuindex' => 27
        ]);
    }
    #[Route('/frais/update/{id}', name: 'app_frais_generaux_update', methods: ['POST'])]
    public function update($id, Request $request, Connection $connection): RedirectResponse
    {
        $oldFrais = $connection->fetchAssociative("SELECT * FROM frais_generale WHERE id = ?", [$id]);  
        if (!$oldFrais) {
            $this->addFlash('danger', 'Frais introuvable.');
            return $this->redirectToRoute('app_frais_generaux');
        }
        $compteId = $request->request->get('compte_id');
        $sousCompteId = $request->request->get('sous_compte');
        $typeOpId = (int)$request->request->get('type_operation');
        $date = $request->request->get('date');
        $montant = (float)$request->request->get('montant');
        $note = $request->request->get('note');
        $compteBancaireId = $request->request->get('compte_banquaire_id');
        $connection->delete('operation', [
        'montant' => $oldFrais['montant'],
        'dateop'  => $oldFrais['date'],
        'typeop'  => $oldFrais['type_operation_id']  
        ]);
            $connection->update('frais_generale', [
            'compte_id'         => (int)$compteId,
            'souscompte_id'     => (int)$sousCompteId,
            'date'              => $date,
            'montant'           => $montant,
            'note'              => $note,
            'type_operation_id' => $typeOpId,
        ], ['id' => $id]);
        $modesBancaires = [2, 3, 4, 5, 6, 7];
        if (in_array($typeOpId, $modesBancaires)&& $compteBancaireId) {
            $connection->insert('operation', [
                'compte_id'  => $compteBancaireId, 
                'modeop'     => 2,
                'montant'    => $montant,
                'dateop'     => $date,
                'typeop'     => $typeOpId, 
                'note'       => "Frais : " . $note,
                'societe_id' => 2,
                'source'     => 0,
                'op_id'      => 0
            ]);
        }
        $this->addFlash('success', 'Frais et mouvement bancaire mis à jour !');
        return $this->redirectToRoute('app_frais_generaux');
    }
    #[Route('/frais/delete/{id}', name: 'app_frais_generaux_delete', methods: ['GET', 'POST'])]
    public function delete($id, Request $request, Connection $connection): Response
    {
        $frais = $connection->fetchAssociative("
            SELECT fg.*, 
            c.compte 
            FROM frais_generale fg 
            LEFT JOIN compte_fg c ON fg.compte_id = c.id 
            WHERE fg.id = ?", [$id]);
        if (!$frais) {
            $this->addFlash('danger', 'Frais introuvable.');
            return $this->redirectToRoute('app_frais_generaux');
        }
        if ($request->isMethod('POST')) {
        $connection->delete('operation', [
            'montant' => $frais['montant'],
            'dateop'  => $frais['date'],
            'typeop'  => $frais['type_operation_id']
        ]);
        $connection->delete('frais_generale', ['id' => $id]);
        $this->addFlash('success', 'Supprimé avec succès.');
        return $this->redirectToRoute('app_frais_generaux');
    }
        return $this->render('divers/fgDelete.html.twig', [
            'frais' => $frais
        ]);
    }
}
