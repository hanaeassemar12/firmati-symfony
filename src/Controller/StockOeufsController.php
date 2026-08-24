<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class StockOeufsController extends AbstractController
{
    #[Route('/stock-oeufs', name: 'app_stock_oeufs')]
    public function index(Connection $connection): Response
    { 
        $sql = "SELECT * FROM view_stock_oeufs";
        $stocks = $connection->fetchAllAssociative($sql);

        return $this->render('stock_oeufs/oeufs.html.twig', [
            'stocks' => $stocks
        ]);
    }
}