<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TestController extends AbstractController
{
    #[Route('/test', name: 'app_test')]
    public function index( testRepository $test): Response
    {
        $tests=$testRepository->createQueryBuilder('e')
        ->join('e.lot_incubution','1')
        ->join('l.ferme','f')
        ->where('f.societe =:$id')
        ->setParameter('sid',3)
        ->getQuery()
        ->getResult();

        return $this->render('test/index.html.twig', [
            'tests' => '$test',
            
        ]);
    }
}
