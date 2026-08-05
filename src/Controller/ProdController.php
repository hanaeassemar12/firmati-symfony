<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;

final class ProdController extends AbstractController
{
    #[Route('/prod', name: 'app_prod')]
    public function list(Request $req, connexion $conn): Response
    {
        $r=$req->query->get('date_debut`');
        return $this->render('prod/index.html.twig', [
            'controller_name' => 'ProdController',
        ]);
    }
}
