<?php
namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\JsonResponse;

class CreditController extends AbstractController
{
  #[Route('/credit/list', name: 'credit_config_list')]
    public function creditList(Request $request, Connection $connection): Response
    {
        //Récupère l'ID du compte depuis l'URL
        $compteId = $request->query->get('compte');
        //Récupère la liste de tous les RIB pour remplir la liste déroulante de filtrage.
        $comptes = $connection->fetchAllAssociative("SELECT id, rib FROM compte_banquaire");
        // 1. Prépare la requête pour lister les crédits en récupérant aussi le RIB de la banque liée.
        $sql = "SELECT c.*, b.rib,
                    (SELECT COUNT(*) FROM tab_amortissement WHERE id_credit = c.id_credit) as total_mois,
                    (SELECT COUNT(*) FROM tab_amortissement WHERE id_credit = c.id_credit AND paid = 0) as mois_restants,
                    COALESCE((SELECT SUM(total) FROM tab_amortissement WHERE id_credit = c.id_credit AND paid = 1), 0) as dossier_paye,
                    COALESCE((SELECT SUM(total) FROM tab_amortissement WHERE id_credit = c.id_credit AND paid = 0), 0) as dossier_reste
                FROM credit c 
                JOIN compte_banquaire b ON c.id = b.id";
        
        $params = [];
        //Ajoute une condition WHERE à la requête si l'utilisateur a choisi un compte spécifique.
        if ($compteId) {
            $sql .= " WHERE c.id = ?";
            $params = [$compteId];
        }
        //Exécute la requête SQL pour obtenir la liste des dossiers de crédits.
        $credits = $connection->fetchAllAssociative($sql, $params);
        //Prépare la requête pour lister les échéances de paiement en y joignant le nom du crédit.
        $sqlEch = "SELECT t.*, c.nom_credit FROM tab_amortissement t 
                                            JOIN credit c ON t.id_credit = c.id_credit";
        if ($compteId) {
            $sqlEch .= " WHERE c.id = ?";
        }
        $sqlEch .= " ORDER BY t.date_echeance ASC";
        //Exécute la requête pour obtenir toutes les dates de paiement.
        $echeances = $connection->fetchAllAssociative($sqlEch, $params);
        // Calcule le montant total, ce qui est payé et ce qu'il reste à payer selon le compte.
        $sqlStats = "
            SELECT 
                SUM(t.total) as total_global,
                SUM(CASE WHEN t.paid = 1 THEN t.total ELSE 0 END) as total_paye,
                SUM(CASE WHEN t.paid = 0 THEN t.total ELSE 0 END) as reste_a_payer
            FROM tab_amortissement t
            JOIN credit c ON t.id_credit = c.id_credit
        ";
        
        $paramsStats = [];
        // Ajoute une condition WHERE à la requête des stats si l'utilisateur a choisi un compte spécifique.
        if ($compteId) {
            $sqlStats .= " WHERE c.id = ?";
            $paramsStats = [$compteId];
        }
        
        $stats = $connection->fetchAssociative($sqlStats, $paramsStats);
        //Envoie toutes ces données à la vue Twig pour l'affichage final.
      return $this->render('credit/list.html.twig', [
            'credits' => $credits,
            'comptes' => $comptes,
            'echeances' => $echeances,
            'stats' => $stats,
            'current_compte' => $compteId,
             'menuindex'        => 27,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
    #[Route('/credit/edit/{id}', name: 'credit_edit')] 
    public function creditEdit($id, Request $request, Connection $connection): Response{
        //$connection->fetchAssociative(...) : Cette méthode exécute la requête SQL et retourne une seule ligne sous forme de tableau
        //On demande à la base de données de trouver toutes les colonnes du crédit dont l'identifiant est celui passé dans l'URL. 
        $credit = $connection->fetchAssociative("SELECT * FROM credit WHERE id_credit = ?", [$id]);
        //Contrairement à la ligne précédente, celle-ci récupère toutes les lignes trouvées.
        $comptes = $connection->fetchAllAssociative("SELECT id, rib FROM compte_banquaire");
        //Construit le formulaire de modification en utilisant les données récupérées.
        //On récupère uniquement l'ID technique et le numéro de RIB de tous les comptes bancaires enregistrés.
        $form = $this->createFormBuilder($credit)
            ->add('nom_credit', TextType::class, ['attr' => ['class' => 'form-control']])
            ->add('id', ChoiceType::class, [
                'choices' => array_combine(array_column($comptes, 'rib'), array_column($comptes, 'id')),
                'attr' => ['class' => 'form-control'],
                'label' => 'Compte Bancaire'
            ])
            ->add('montant_total', NumberType::class, ['scale' => 2, 'attr' => ['class' => 'form-control']])
            ->add('submit', SubmitType::class, ['label' => 'Enregistrer les modifications', 'attr' => ['class' => 'btn btn-primary']])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $connection->update('credit', [
                'nom_credit' => $data['nom_credit'],
                'id' => $data['id'],
                'montant_total' => $data['montant_total']
            ], ['id_credit' => $id]);

            $this->addFlash('success', 'Crédit mis à jour avec succès.');
            return $this->redirectToRoute('credit_config_list');
        }
        return $this->render('credit/edit.html.twig', [
            'form' => $form->createView(),
             'menuindex'        => 27,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
    #[Route('/credit/add', name: 'credit_add')]
    public function creditAdd(Request $request, Connection $connection): Response
    {
        $comptes = $connection->fetchAllAssociative("SELECT id, rib FROM compte_banquaire");
        
        $form = $this->createFormBuilder()
            ->add('nom_credit', TextType::class, ['attr' => ['class' => 'form-control']])
            ->add('id_banque', ChoiceType::class, [
                'choices' => array_combine(array_column($comptes, 'rib'), array_column($comptes, 'id')),
                'attr' => ['class' => 'form-control']
            ])
            // L-utilisateur kydkhel l-Montant Hors Taxe (HT) hna
            ->add('montant_total', NumberType::class, ['scale' => 2, 'attr' => ['class' => 'form-control', 'placeholder' => 'Montant HT']])
            ->add('nb_mois', NumberType::class, ['attr' => ['class' => 'form-control']])
            ->add('tva_taux', ChoiceType::class, [
                'choices' => ['20%' => 0.20, '14%' => 0.14, '10%' => 0.10, '0%' => 0],
                'attr' => ['class' => 'form-control']
            ])
            // Champ Taux d'intérêt ghir l-affichage kima tlbat
            ->add('taux_interet', NumberType::class, [
                'scale' => 2, 
                'required' => false,
                'attr' => ['class' => 'form-control', 'placeholder' => 'Ex: 1.07']
            ])
            ->add('date_debut', DateType::class, ['widget' => 'single_text', 'attr' => ['class' => 'form-control']])
            ->add('submit', SubmitType::class, ['label' => 'Créer le dossier', 'attr' => ['class' => 'btn btn-primary']])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            
            // 1. Calcul Simple (HT + TVA = TTC / Mois)
            $montantHT = (float)$data['montant_total'];
            $nbMois = (int)$data['nb_mois'];
            $tauxTva = (float)$data['tva_taux'];
            
            $totalTVA = $montantHT * $tauxTva;
            $montantTTC = $montantHT + $totalTVA;
            
            $loyerHt = round($montantHT / $nbMois, 2);
            $tvaMontant = round($totalTVA / $nbMois, 2);
            $totalMensuel = round($montantTTC / $nbMois, 2);

            // Insertion dyal l-credit b l-montant TTC
            $connection->insert('credit', [
                'nom_credit' => $data['nom_credit'],
                'id' => $data['id_banque'], 
                'montant_total' => $montantTTC, // Kan-sauvgardiw TTC
                'date_contrat' => $data['date_debut']->format('Y-m-d')
            ]);
            $idCredit = $connection->lastInsertId();
            
            $dateEch = clone $data['date_debut'];
            
            // Boucle simple
            for ($i = 1; $i <= $nbMois; $i++) {
                $connection->insert('tab_amortissement', [
                    'id_credit' => $idCredit,
                    'date_echeance' => $dateEch->format('Y-m-d'),
                    'loyer' => $loyerHt,
                    'tva' => $tvaMontant,
                    'total' => $totalMensuel,
                    'paid' => 0
                ]);
                $dateEch->modify('+1 month');
            }
            return $this->redirectToRoute('credit_details', ['id' => $idCredit]);
        }
        
        return $this->render('credit/add.html.twig', [
            'form' => $form->createView(),
             'menuindex'        => 27,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's', 
    ]);
    }
   #[Route('/credit/details/{id}', name: 'credit_details')] 
    public function details($id, Connection $connection): Response
    {
        $credit = $connection->fetchAssociative("
            SELECT c.*, b.rib 
            FROM credit c 
            JOIN compte_banquaire b ON c.id = b.id 
            WHERE c.id_credit = ?", [$id]);

        $echeances = $connection->fetchAllAssociative("
            SELECT * FROM tab_amortissement 
            WHERE id_credit = ? 
            ORDER BY date_echeance ASC", [$id]);

        return $this->render('credit/details.html.twig', [
            'credit' => $credit,
            'echeances' => $echeances,
             'menuindex'        => 27,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
   #[Route('/credit/payer/{tab_id}', name: 'credit_payer_action')] 
      public function payerAction($tab_id, Connection $connection): Response
    {
        $ech = $connection->fetchAssociative("
            SELECT t.*, c.id as banque_id, c.nom_credit 
            FROM tab_amortissement t 
            JOIN credit c ON t.id_credit = c.id_credit 
            WHERE t.tab_id = ?", [$tab_id]);

        if (!$ech) return $this->redirectToRoute('credit_config_list');

        // 1. INSERTION DANS LA TABLE OPERATION
       $connection->insert('operation', [
            'compte_id'  => $ech['banque_id'],
            'dateop'     => date('Y-m-d'),
            'montant'    => $ech['total'],
            'modeop'     => 6, // 6 = Prélèvement Automatique
            'note'       => "REGLEMENT " . $ech['nom_credit'] . " - ECH " . $ech['date_echeance'],
            'typeop'     => 6, 
            'societe_id' => 2,
        ]);
        // 2. MAJ TABLE AMORTISSEMENT
       $connection->update('tab_amortissement', [
            'paid' => 1,
            'date_payment' => date('Y-m-d'),
            'mode' => '6' 
        ], ['tab_id' => $tab_id]);
        // 3. MAJ SOLDE BANCAIRE
        $connection->executeStatement(
            "UPDATE compte_banquaire SET solde = solde - :mnt WHERE id = :id",
            ['mnt' => $ech['total'], 'id' => $ech['banque_id']]
        );
       $this->addFlash('success', 'Paiement validé et solde mis à jour !');
        return $this->redirectToRoute('credit_config_list', [
            'compte' => $ech['banque_id'] ,
             'menuindex'        => 27,
            'notifFlag'      => false,
            'notifTitre'      => '',
            'notifMsg'      => '',
            'notifType'      => 's',
        ]);
    }
  #[Route('/credit/delete/{id}', name: 'credit_delete', methods: ['GET', 'POST'])]
    public function creditDelete($id, Request $request, Connection $connection): Response
    {
        $credit = $connection->fetchAssociative("SELECT * FROM credit WHERE id_credit = ?", [$id]);
        if (!$credit) {
            $this->addFlash('error', 'Dossier introuvable.');
            return $this->redirectToRoute('credit_config_list');
        }
        if ($request->isMethod('POST')) {
            $connection->delete('tab_amortissement', ['id_credit' => $id]);
            $connection->delete('credit', ['id_credit' => $id]);
            $this->addFlash('success', 'Le dossier a été définitivement supprimé.');
            return $this->redirectToRoute('credit_config_list');
        }
        return $this->render('credit/delete.html.twig', [
            'credit' => $credit, 
            'id' => $id
        ]);
    }
    #[Route('/credit/update-echeance/{tab_id}', name: 'credit_update_echeance', methods: ['POST'])]
     public function updateEcheance($tab_id, Request $request, Connection $connection): Response
    {
        $newTotal = (float)$request->request->get('total');
        
        // 1. Récupérer l'échéance actuelle 
        $currentEch = $connection->fetchAssociative("SELECT * FROM tab_amortissement WHERE tab_id = ?", [$tab_id]);
        
        if (!$currentEch) {
            $this->addFlash('error', 'Échéance introuvable.');
            return $this->redirectToRoute('credit_config_list');
        }

        $idCredit = $currentEch['id_credit'];
        $credit = $connection->fetchAssociative("SELECT montant_total FROM credit WHERE id_credit = ?", [$idCredit]);
        
        // Calcul du taux TVA au prorata
        $tauxTva = ($currentEch['loyer'] > 0) ? ($currentEch['tva'] / $currentEch['loyer']) : 0.20; 
        $newLoyer = round($newTotal / (1 + $tauxTva), 2);
        $newTva = round($newTotal - $newLoyer, 2);

        // Mise à jour de la ligne modifiée
        $connection->update('tab_amortissement', [
            'total' => $newTotal,
            'loyer' => $newLoyer,
            'tva' => $newTva
        ], ['tab_id' => $tab_id]);

        // 3. Recalculer le reste à payer sur les échéances NON PAYÉES restantes
        $totalDejaPaye = $connection->fetchOne(
            "SELECT SUM(total) FROM tab_amortissement WHERE id_credit = ? AND (paid = 1 OR tab_id = ?)", 
            [$idCredit, $tab_id]
        );
        
        $resteAPartager = (float)$credit['montant_total'] - (float)$totalDejaPaye;
        
        $echeancesRestantes = $connection->fetchAllAssociative(
            "SELECT tab_id 
             FROM tab_amortissement 
             WHERE id_credit = ? AND paid = 0 AND tab_id > ? 
             ORDER BY date_echeance ASC", 
            [$idCredit, $tab_id]
        );

        if (count($echeancesRestantes) > 0) {
            $nouvelleMensualite = round($resteAPartager / count($echeancesRestantes), 2);
            
            foreach ($echeancesRestantes as $index => $ech) {
                if ($index === count($echeancesRestantes) - 1) {
                    $cumulAnterieur = $connection->fetchOne("
                        SELECT SUM(total) 
                        FROM tab_amortissement 
                        WHERE id_credit = ? AND tab_id < ?", [$idCredit, $ech['tab_id']]);
                    $nouvelleMensualite = (float)$credit['montant_total'] - (float)$cumulAnterieur;
                }
                
                $mHt = round($nouvelleMensualite / (1 + $tauxTva), 2);
                $mTva = round($nouvelleMensualite - $mHt, 2);

                $connection->update('tab_amortissement', [
                    'total' => $nouvelleMensualite,
                    'loyer' => $mHt,
                    'tva' => $mTva
                ], ['tab_id' => $ech['tab_id']]);
            }
        }
        $this->addFlash('success', 'Échéancier ajusté avec succès.');
        return $this->redirectToRoute('credit_details', [       
            'id' => $idCredit,
            'menuindex' => 27,
            'notifFlag' => false,
            'notifTitre' => '',
            'notifMsg' => '',
            'notifType' => 's',
        ]);
    }
}