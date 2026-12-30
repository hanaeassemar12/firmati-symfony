<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use NumberToWords\NumberToWords;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FactureController extends AbstractController{
    #[Route('/incubation/facture/{id}', name: 'app_vente_facture')]
    public function imprimerFacture(int $id, Connection $connection): Response{
        $sql = '
            SELECT 
                v.*,
                i.incub_date,
                a.reference as code_bande,
                f.nom as ferme_nom,
                c.rs AS client_nom,
                c.phone AS client_tel,
                c.adresse AS client_adresse,
                c.cin AS client_cin
            FROM incub_vente v
            JOIN incub i ON v.incub_id = i.id
            LEFT JOIN client c ON v.client_id = c.id
            LEFT JOIN affaire a ON i.affaire_id = a.id
            LEFT JOIN ferme f ON a.ferme_id = f.id
            WHERE i.id = :id
            LIMIT 1
        ';          
        $vente = $connection->fetchAssociative($sql, ['id' => $id]);       
        if (!$vente) {
            throw $this->createNotFoundException('Facture introuvable pour cette incubation.');
        }
        // 1. Calcul du total de la ligne (Quantité * Prix unitaire)
        $totalLigne = ($vente['quantite'] * $vente['prix_unitaire']);        
        // 2. Frais de vaccination (0 si vide)
        $fraisVaccin = $vente['frais_vaccin'] ?? 0;
        // 3. Montant Net Total à Payer
        $montantTotalNet = $totalLigne + $fraisVaccin;      
        // 4. Conversion du montant en lettres (Dirhams + Centimes)
        $numberToWords = new NumberToWords();
        $numberTransformer = $numberToWords->getNumberTransformer('fr');   
        $dirhams = floor($montantTotalNet);
        $centimes = round(($montantTotalNet - $dirhams) * 100);
        $totalEnLettres = $numberTransformer->toWords($dirhams) . ' dirhams';
        if ($centimes > 0) {
            $totalEnLettres .= ' et ' . $numberTransformer->toWords($centimes) . ' centimes';
        }
        return $this->render('facture/facture.html.twig', [
            'vente' => $vente,
            'montant_total_net' => $montantTotalNet,
            'total_en_lettres' => $totalEnLettres,
        ]);
    }
}