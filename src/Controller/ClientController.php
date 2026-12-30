<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\RedirectResponse;

class ClientController extends AbstractController{

    #[Route('/clients', name: 'app_client_index')]
    public function index(Connection $connection): Response{
        $sql = "SELECT * FROM client WHERE type_client = 'repro' ORDER BY rs ASC";
        $clients = $connection->fetchAllAssociative($sql);
        return $this->render('client/index.html.twig', [
            'clients' => $clients,
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
        ]);
    }
  #[Route('/clients/ajouter', name: 'app_client_new', methods: ['GET', 'POST'])]
public function new(Request $request, Connection $connection): Response{
    if ($request->isMethod('POST')) {
        $typeClient = 'repro'; 
        $typePersonne = $request->request->get('type'); 
        $phone = $request->request->get('phone') ?: null;    
        $rs = ($typePersonne === 'physique') 
            ? $request->request->get('nom_complet') 
            : $request->request->get('rs');
        if ($typeClient === 'repro' && $typePersonne === 'morale') {
            $gerant = $request->request->get('gerant') ?: null;
            $ice = $request->request->get('ice') ?: null;
        } else {
            $gerant = null;
            $ice = null;
        }
        $connection->insert('client', [
            'societe_id'  => 2,
            'rs'          => $rs,
            'contact'     => $gerant ?: $rs,
            'phone'       => $phone,
            'type_client' => $typeClient,
            'gerant'      => $gerant,
            'ice'         => $ice,
            'is_ferme'    => 0
        ]);
        $this->addFlash('success', 'Client ajouté avec succès !');
        return $this->redirectToRoute('app_client_index');
    }
    return $this->render('client/new.html.twig', [
        'menuindex' => 11,
        'notifFlag' => false,
        'notifTitre' => '',
        'notifMsg' => '',
        'notifType' => 's',
    ]);
}
      #[Route('/clients/details/{id}', name: 'app_client_details')]
    public function details(int $id, Connection $connection): Response{
        $client = $connection->fetchAssociative("SELECT * FROM client WHERE id = ?", [$id]);        
        if (!$client) {
            throw $this->createNotFoundException('Client introuvable');
        }       
        return $this->render('client/details.html.twig', [
            'client' => $client,
            'menuindex' => 11,
            'notifFlag' => false,
            'notifTitre' => '',
            'notifMsg' => '',
            'notifType' => 's',
        ]);
    }
    #[Route('/clients/edit/{id}', name: 'app_clients_edit')]
    public function edit(int $id, Connection $connection): Response{  
        $client = $connection->fetchAssociative("SELECT * FROM client WHERE id = ?", [$id]);    
        if (!$client) {
            throw $this->createNotFoundException('Client introuvable');
        }  
        return $this->render('client/edit.html.twig', [
            'client' => $client,
            'menuindex' => 11,
            'notifFlag' => false,
            'notifTitre' => '',
            'notifMsg' => '',
            'notifType' => 's',
        ]);
    }
    #[Route('/clients/update/{id}', name: 'app_client_update', methods: ['POST'])]
public function update(int $id, Request $request, Connection $connection): RedirectResponse{
    try {
        $rs = $request->request->get('rs');
        $phone = $request->request->get('phone') ?: null;
        $isFerme = $request->request->get('is_ferme') ? 1 : 0;
        $connection->update('client', [
            'rs' => $rs,
            'contact' => $rs, 
            'phone' => $phone,
            'is_ferme' => $isFerme 
        ], ['id' => $id]);   
        $this->addFlash('success', 'Client mis à jour avec succès !');
    } catch (\Exception $e) {
        $this->addFlash('danger', 'Erreur lors de la mise à jour.');
    } 
    return $this->redirectToRoute('app_client_index');
}
  #[Route('/client/delete/{id}', name: 'app_client_delete', methods: ['POST'])]
    public function delete(int $id, Connection $connection): RedirectResponse{
        try {    
            $connection->delete('client', ['id' => $id]);         
            $this->addFlash('success', 'Client supprimé avec succès !');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur lors de la suppression.');
        }      
        return $this->redirectToRoute('app_client_index');
    }
}
