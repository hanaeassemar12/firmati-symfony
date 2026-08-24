<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ClientController extends AbstractController
{
    
    #[Route('/clients', name: 'app_client_index')]
    public function index(Connection $connection): Response
    {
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
    public function new(Request $request, Connection $connection): Response
    {
        if ($request->isMethod('POST')) {
            $rs = $request->request->get('rs');
            $phone = $request->request->get('phone') ?: null;
            $isFerme = $request->request->get('is_ferme') ? 1 : 0;
            // Insertion
            $connection->insert('client', [
                'societe_id' => 2,
                'rs' => $rs,
                'contact' => $rs,
                'phone' => $phone,
                'type_client' => 'repro',
                'is_ferme' => $isFerme 
            ]);
            return $this->redirectToRoute('app_client_index');
        }
        return $this->render('client/new.html.twig',[
            'menuindex'        => 11,
             'notifFlag'      => false,
             'notifTitre'      => '',
             'notifMsg'      => '',
              'notifType'      => 's',
        ]);
    }
}
