<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;
use Doctrine\DBAL\Connection;

final class FlisteController extends AbstractController
{
    #[Route('/fliste', name: 'app_fliste')]
    public function index(Request $request, Connection $connection): Response
    {
        $session = $request->getSession();

        // 1. GESTION DES FILTRES 
        if ($request->isMethod('POST')) {
            if ($request->request->has('fgms')) {
                $session->set('fgms', (int)$request->request->get('fgms'));
                $session->set('fgan', (int)$request->request->get('fgan'));
            }
            if ($request->request->has('fgcompte')) {
                $session->set('fgcompte', (int)$request->request->get('fgcompte'));
            }
            // On redirige pour éviter le renvoi du formulaire au rafraîchissement
            if (!$request->request->has('add_frais')) {
                return $this->redirectToRoute('app_fliste');
            }
        }

        // Valeurs par défaut si session vide
        if ($session->get('fgms') == null) $session->set('fgms', (int) date('m'));
        if ($session->get('fgan') == null) $session->set('fgan', (int) date('Y'));
        
        $ms = (int)$session->get('fgms');
        $an = (int)$session->get('fgan');
        $idCpt = (int)$session->get('fgcompte');

        if ($idCpt <= 0) {
            $idCpt = (int)$connection->fetchOne("SELECT id FROM compte_fg LIMIT 1");
            $session->set('fgcompte', $idCpt);
        }

        // 2. TRAITEMENT DE L'AJOUT
        if ($request->isMethod('POST') && $request->request->has('add_frais')) {
            $data = $request->request->all('add_frais');
            
            $sqlMode = "
            SELECT 
                name 
            FROM type_operation 
                WHERE id = :id";
            $modeName = $connection->fetchOne($sqlMode, ['id' => $data['type_operation']]);
            $noteFinale = "[" . $modeName . "] " . ($data['note'] ?? "");

            $connection->insert('frais_generale', [
                'compte_id'     => $idCpt,
                'souscompte_id' => $data['sous_compte'], 
                'date'          => $data['date'],
                'montant'       => $data['montant'],
                'note'          => $noteFinale,
                'societe_id'    => 1,
                'user_creat_id' => 1,
                'date_creat'    => date('Y-m-d'),
                'user_update_id'=> 1,
                'date_update'   => date('Y-m-d'),
            ]);

            return $this->redirectToRoute('app_fliste');
        }

        // 3. RÉCUPÉRATION DES DONNÉES
        $comptes = $connection->fetchAllAssociative("
        SELECT id, 
                compte 
                FROM compte_fg");
        $sousComptes = $connection->fetchAllAssociative("
        SELECT id, 
                souscompte 
                FROM sous_compte_fg 
                WHERE compte_id = :cpt", ['cpt' => $idCpt]);
        $modesPaiement = $connection->fetchAllAssociative("
        SELECT  id, 
                name 
                FROM type_operation");

        $sqlFrais = "
            SELECT fg.*, sc.souscompte as sc_nom 
            FROM frais_generale fg
            LEFT JOIN sous_compte_fg sc ON fg.souscompte_id = sc.id
            WHERE fg.compte_id = :cpt AND MONTH(fg.date) = :ms AND YEAR(fg.date) = :an
            ORDER BY fg.date DESC";
        $fgs = $connection->fetchAllAssociative($sqlFrais, ['cpt' => $idCpt, 'ms' => $ms, 'an' => $an]);

        return $this->render('fliste/index.html.twig', [
            'fgs'           => $fgs,
            'comptes'       => $comptes,
            'sousComptes'   => $sousComptes,
            'modesPaiement' => $modesPaiement,
            'currentCpt'    => $idCpt,
            'totalMois'     => array_sum(array_column($fgs, 'montant')),
            'ms'            => $ms,
            'an'            => $an,
            'can_insert'    => true,
            'can_show'      => true,
            'can_update'    => true,
            'can_delete'    => true,
        ]);
    }
}