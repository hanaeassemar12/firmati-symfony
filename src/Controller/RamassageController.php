<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/ramassage')]
final class RamassageController extends AbstractController
{
    #[Route('/', name: 'app_ramassage_index', methods: ['GET'])]
    public function index(Connection $connection): Response
    {
        $sql = "
            SELECT r.*, f.nom as nom_ferme, t.libelle as type_oeuf_libelle 
            FROM ramassage r
            JOIN fermee f ON r.fermee_id = f.id
            JOIN type_oeuf t ON r.type_oeuf_id = t.id
            WHERE f.societe_id = 3
            ORDER BY r.date_ramassage DESC
        ";
        $ramassages = $connection->fetchAllAssociative($sql);

        return $this->render('ramassage/index.html.twig', [
            'ramassages' => $ramassages,
        ]);
    }

    #[Route('/new', name: 'app_ramassage_new', methods: ['GET', 'POST'])]
    public function new(Request $request, Connection $connection): Response
    {
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM fermee WHERE societe_id = 3");
        $types = $connection->fetchAllAssociative("SELECT id, libelle FROM type_oeuf");

        if ($request->isMethod('POST')) {
            $connection->insert('ramassage', [
                'fermee_id'      => $request->request->get('fermee_id'),
                'type_oeuf_id'   => $request->request->get('type_oeuf_id'),
                'quantite'       => $request->request->get('quantite'),
                'date_ramassage' => $request->request->get('date_ramassage'),
            ]);

            return $this->redirectToRoute('app_ramassage_index');
        }

        return $this->render('ramassage/new.html.twig', [
            'fermes' => $fermes,
            'types'  => $types
        ]);
    }
    #[Route('/{id}', name: 'app_ramassage_show', methods: ['GET'])]
    public function show($id, Connection $connection): Response
    {
        $sql = "
            SELECT r.*, f.nom as nom_ferme, t.libelle as type_oeuf_libelle 
            FROM ramassage r
            JOIN fermee f ON r.fermee_id = f.id
            JOIN type_oeuf t ON r.type_oeuf_id = t.id
            WHERE r.id = ?
        ";
        $ramassage = $connection->fetchAssociative($sql, [$id]);

        return $this->render('ramassage/show.html.twig', [
            'ramassage' => $ramassage,
        ]);
    }
    #[Route('/{id}/edit', name: 'app_ramassage_edit', methods: ['GET', 'POST'])]
    public function edit($id, Request $request, Connection $connection): Response
    {
        $ramassage = $connection->fetchAssociative("SELECT * FROM ramassage WHERE id = ?", [$id]);
        $fermes = $connection->fetchAllAssociative("SELECT id, nom FROM fermee WHERE societe_id = 3");
        $types = $connection->fetchAllAssociative("SELECT id, libelle FROM type_oeuf");
        if ($request->isMethod('POST')) {
            $connection->update('ramassage', [
                'fermee_id'      => $request->request->get('fermee_id'),
                'type_oeuf_id'   => $request->request->get('type_oeuf_id'),
                'quantite'       => $request->request->get('quantite'),
                'date_ramassage' => $request->request->get('date_ramassage'),
            ], ['id' => $id]);

            return $this->redirectToRoute('app_ramassage_index');
        }
        return $this->render('ramassage/edit.html.twig', [
            'ramassage' => $ramassage,
            'fermes'    => $fermes,
            'types'     => $types
        ]);
    }
    #[Route('/delete/{id}', name: 'app_ramassage_delete', methods: ['POST'])]
    public function delete($id, Connection $connection): Response
    {
        $connection->delete('ramassage', ['id' => $id]);
        return $this->redirectToRoute('app_ramassage_index');
    }
}