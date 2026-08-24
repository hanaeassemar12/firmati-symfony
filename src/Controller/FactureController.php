<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use NumberToWords\NumberToWords;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FactureController extends AbstractController
{
    #[Route('/vente/facture/{id}', name: 'app_vente_facture')]
    public function imprimerFacture(int $id, Connection $connection): Response
    {
        $sql = '
            SELECT 
                v.id,
                v.date,
                v.description,
                v.quantite,
                v.prixunitaire,
                (v.quantite * v.prixunitaire) AS total_ht,
                c.rs AS client_nom,
                c.phone AS client_tel,
                c.adresse AS client_adresse,
                c.cin AS client_cin
            FROM vente v
            LEFT JOIN client c ON c.id = v.client_id
            WHERE v.id = :id
        ';   
        $vente = $connection->fetchAssociative($sql, ['id' => $id]);
        if (!$vente) {
            throw $this->createNotFoundException('Facture introuvable.');
        }
        $total = (float) ($vente['total_ht'] ?? 0);
        
        $numberToWords = new NumberToWords();
        $numberTransformer = $numberToWords->getNumberTransformer('fr');
        $totalEnLettres = $numberTransformer->toWords($total);

        return $this->render('facture/facture.html.twig', [
            'vente' => $vente,
            'total_en_lettres' => $totalEnLettres,
        ]);
    }
}