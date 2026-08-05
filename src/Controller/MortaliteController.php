<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/mortalite')]
class MortaliteController extends AbstractController
{
    #[Route('/', name: 'app_mortalite_index', methods: ['GET'])]
    public function index(Connection $connection): Response
    {
        $sql = "
            SELECT m.*, f.nom as nom_ferme 
            FROM mortalite m
            JOIN fermee f ON m.ferme_id = f.id
            WHERE f.societe_id = 3
            ORDER BY m.date DESC
        ";
        $mortalites = $connection->fetchAllAssociative($sql);
        return $this->render('mortalite/index.html.twig', [
            'mortalites' => $mortalites,
        ]);
    }
    #[Route('/new', name: 'app_mortalite_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $connection): Response
    {
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM fermee WHERE societe_id = 3");

        if ($request->isMethod('POST')) {
            $connection->insert('mortalite', [
                'date'               => $request->request->get('date'),
                'ferme_id'           => $request->request->get('ferme_id'),
                'nb_morts_femelles'  => (int)$request->request->get('nb_morts_femelles'),
                'nb_morts_males'     => (int)$request->request->get('nb_morts_males'),
                'cause'              => $request->request->get('cause'),
            ]);
            $this->addFlash('danger', 'Mortalité enregistrée.');
            return $this->redirectToRoute('app_mortalite_index');
        }
        return $this->render('mortalite/new.html.twig', [
            'fermes' => $fermes,
        ]);
    }
}