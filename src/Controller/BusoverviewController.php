<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BusoverviewController extends AbstractController
{
    #[Route('/busoverview', name: 'app_busoverview')]
    public function busoverview(Connection $connection, Request $request): Response
    {
        $year = (int) $request->query->get('year', date('Y'));
        $month = (int) $request->query->get('month', date('n'));
        // VENTES + DEPENSES
        $sqlMain = "
            SELECT 
                'Vente' as libelle,
                COALESCE(SUM(CASE WHEN MONTH(date)=1 THEN quantite*prixunitaire ELSE 0 END),0) m1,
                COALESCE(SUM(CASE WHEN MONTH(date)=2 THEN quantite*prixunitaire ELSE 0 END),0) m2,
                COALESCE(SUM(CASE WHEN MONTH(date)=3 THEN quantite*prixunitaire ELSE 0 END),0) m3,
                COALESCE(SUM(CASE WHEN MONTH(date)=4 THEN quantite*prixunitaire ELSE 0 END),0) m4,
                COALESCE(SUM(CASE WHEN MONTH(date)=5 THEN quantite*prixunitaire ELSE 0 END),0) m5,
                COALESCE(SUM(CASE WHEN MONTH(date)=6 THEN quantite*prixunitaire ELSE 0 END),0) m6,
                COALESCE(SUM(CASE WHEN MONTH(date)=7 THEN quantite*prixunitaire ELSE 0 END),0) m7,
                COALESCE(SUM(CASE WHEN MONTH(date)=8 THEN quantite*prixunitaire ELSE 0 END),0) m8,
                COALESCE(SUM(CASE WHEN MONTH(date)=9 THEN quantite*prixunitaire ELSE 0 END),0) m9,
                COALESCE(SUM(CASE WHEN MONTH(date)=10 THEN quantite*prixunitaire ELSE 0 END),0) m10,
                COALESCE(SUM(CASE WHEN MONTH(date)=11 THEN quantite*prixunitaire ELSE 0 END),0) m11,
                COALESCE(SUM(CASE WHEN MONTH(date)=12 THEN quantite*prixunitaire ELSE 0 END),0) m12
            FROM vente
            WHERE YEAR(date) = :y
            UNION ALL
            SELECT 
                'Depense' as libelle,
                COALESCE(SUM(CASE WHEN MONTH(date)=1 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=2 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=3 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=4 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=5 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=6 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=7 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=8 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=9 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=10 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=11 THEN quantite*prixunitaire ELSE 0 END),0),
                COALESCE(SUM(CASE WHEN MONTH(date)=12 THEN quantite*prixunitaire ELSE 0 END),0)
            FROM depense
            WHERE YEAR(date) = :y
        ";
        $mainData = $connection->fetchAllAssociative($sqlMain, ['y' => $year]);
        // FRAIS GENERAUX
        $sqlFrais = "
            SELECT c.compte,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=1 THEN f.montant ELSE 0 END),0) m1,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=2 THEN f.montant ELSE 0 END),0) m2,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=3 THEN f.montant ELSE 0 END),0) m3,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=4 THEN f.montant ELSE 0 END),0) m4,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=5 THEN f.montant ELSE 0 END),0) m5,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=6 THEN f.montant ELSE 0 END),0) m6,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=7 THEN f.montant ELSE 0 END),0) m7,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=8 THEN f.montant ELSE 0 END),0) m8,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=9 THEN f.montant ELSE 0 END),0) m9,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=10 THEN f.montant ELSE 0 END),0) m10,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=11 THEN f.montant ELSE 0 END),0) m11,
                COALESCE(SUM(CASE WHEN MONTH(f.date)=12 THEN f.montant ELSE 0 END),0) m12
            FROM compte_fg c
            LEFT JOIN frais_generale f 
                ON c.id = f.compte_id 
                AND YEAR(f.date) = :y
            GROUP BY c.id, c.compte
        ";
        $fraisDetails = $connection->fetchAllAssociative($sqlFrais, ['y' => $year]);
        return $this->render('busoverview/busoverview.html.twig', [
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'mainData' => $mainData,
            'fraisDetails' => $fraisDetails,
            'months' => ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre']
        ]);
    }
   #[Route('/busoverview/details/{type}/{year}/{month}', name: 'busoverview_details')]
public function busoverviewDetails(
    string $type,
    int $year,
    int $month,
    Connection $connection
): Response {
    switch ($type) {
        // VENTE
        case 'vente':
            $sql = "
                SELECT 
                    v.date,
                    f.nom AS ferme,
                    a.reference AS affaire,
                    c.rs AS client,
                    v.description,
                    v.quantite,
                    v.prixunitaire
                FROM vente v
                LEFT JOIN affaire a ON v.affaire_id = a.id
                LEFT JOIN ferme f ON a.ferme_id = f.id
                LEFT JOIN client c ON v.client_id = c.id
                WHERE YEAR(v.date) = :year
                AND MONTH(v.date) = :month
                ORDER BY v.date DESC
            ";
            break;
        // DEPENSE
        case 'depense':
            $sql = "
                SELECT 
                    d.date,
                    f.nom AS ferme,
                    a.reference AS affaire,
                    fr.rs AS fournisseur,
                    d.description,
                    d.quantite,
                    d.prixunitaire
                FROM depense d
                LEFT JOIN affaire a ON d.affaire_id = a.id
                LEFT JOIN ferme f ON a.ferme_id = f.id
                LEFT JOIN fournisseur fr ON d.fournisseur_id = fr.id
                WHERE YEAR(d.date) = :year
                AND MONTH(d.date) = :month
                ORDER BY d.date DESC
            ";
            break;
        // FRAIS GENERAUX 
        case 'frais_administratifs':
        case 'frais_personnel':
        case 'frais_generaux':
        case 'gasoil':
        case 'banque':
        case 'cnss':
            $compteMap = [
                'frais_administratifs' => 'Frais Administratifs',
                'frais_personnel'      => 'Frais (Personnel et autres)',
                'frais_generaux'       => 'Frais Généraux',
                'gasoil'               => 'Gasoil',
                'banque'               => 'Banque',
                'cnss'                 => 'CNSS',
            ];
            $sql = "
                SELECT 
                    f.date,
                    c.compte,
                    so.souscompte,
                    f.note,
                    f.montant
                FROM frais_generale f
                JOIN compte_fg c ON f.compte_id = c.id
                JOIN sous_compte_fg so ON f.souscompte_id = so.id
                WHERE YEAR(f.date) = :year
                AND MONTH(f.date) = :month
                ORDER BY f.date DESC
            ";
            $details = $connection->fetchAllAssociative($sql, [
                'year' => $year,
                'month' => $month,
                'compte' => $compteMap[$type]
            ]);
            return $this->render('busoverview/details.html.twig', [
                'items' => $details,
                'type' => $type,
                'year' => $year,
                'month' => $month
            ]);
        default:
            throw $this->createNotFoundException('Type invalide');
    }
    // Pour vente et depense
    $details = $connection->fetchAllAssociative($sql, [
        'year' => $year,
        'month' => $month
    ]);

    return $this->render('busoverview/details.html.twig', [
        'items' => $details,
        'type' => $type,
        'year' => $year,
        'month' => $month
    ]);
}
}
