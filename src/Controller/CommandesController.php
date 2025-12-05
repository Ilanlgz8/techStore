<?php

namespace App\Controller;

use App\Entity\Commandes;
use App\Entity\Panier;
use App\Form\CommandesType;
use App\Repository\CommandesRepository;
use App\Repository\ProduitRepository;
use App\Repository\PanierRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Stripe\Stripe;
use Stripe\Checkout\Session;

#[Route('/commandes')]
final class CommandesController extends AbstractController
{
    // ============ PANIER ============
    
    #[Route(name: 'app_commandes_index', methods: ['GET'])]
    public function indexPanier(PanierRepository $panierRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $paniers = $panierRepository->findBy(['user' => $user]);
        
        $produitsPanier = [];
        $totalGeneral = 0;
        
        foreach ($paniers as $panierItem) {
            $produit = $panierItem->getProduit();
            $sousTotal = $produit->getPrix() * $panierItem->getQuantite();
            
            $produitsPanier[] = [
                'produit' => $produit,
                'quantite' => $panierItem->getQuantite(),
                'panierItemId' => $panierItem->getId(),
                'total' => $sousTotal
            ];
            
            $totalGeneral += $sousTotal;
        }
        
        return $this->render('commandes/index_panier.html.twig', [
            'produitsPanier' => $produitsPanier,
            'totalGeneral' => $totalGeneral
        ]);
    }

    #[Route('/add/{id}', name: 'app_panier_add', methods: ['GET'])]
    public function ajouterAuPanier(int $id, EntityManagerInterface $em, ProduitRepository $produitRepository, PanierRepository $panierRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $produit = $produitRepository->find($id);
        
        if (!$produit) {
            $this->addFlash('error', 'Produit introuvable');
            return $this->redirectToRoute('app_produit_index');
        }
        
        $panierItem = $panierRepository->findOneBy([
            'user' => $user,
            'produit' => $produit
        ]);
        
        if ($panierItem) {
            $panierItem->setQuantite($panierItem->getQuantite() + 1);
        } else {
            $panierItem = new Panier();
            $panierItem->setUser($user);
            $panierItem->setProduit($produit);
            $panierItem->setQuantite(1);
            $em->persist($panierItem);
        }
        
        $em->flush();
        $this->addFlash('success', 'Produit ajouté au panier');
        
        return $this->redirectToRoute('app_commandes_index');
    }

    #[Route('/remove/{id}', name: 'app_panier_remove', methods: ['GET'])]
    public function retirerDuPanier(int $id, EntityManagerInterface $em, PanierRepository $panierRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $panierItem = $panierRepository->find($id);
        
        if ($panierItem && $panierItem->getUser() === $user) {
            $em->remove($panierItem);
            $em->flush();
            $this->addFlash('success', 'Produit retiré du panier');
        }
        
        return $this->redirectToRoute('app_commandes_index');
    }

    #[Route('/remove-multiple', name: 'app_panier_remove_multiple', methods: ['POST'])]
    public function retirerPlusieursDuPanier(Request $request, EntityManagerInterface $em, PanierRepository $panierRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $ids = $request->request->all('ids');
        $count = 0;
        
        if ($ids) {
            foreach ($ids as $id) {
                $panierItem = $panierRepository->find($id);
                
                if ($panierItem && $panierItem->getUser() === $user) {
                    $em->remove($panierItem);
                    $count++;
                }
            }
            
            $em->flush();
            
            if ($count > 0) {
                $this->addFlash('success', $count . ' produit(s) supprimé(s) du panier');
            }
        }
        
        return $this->redirectToRoute('app_commandes_index');
    }

    // ============ COMMANDES ============
    
    #[Route('/valider-commande', name: 'app_commandes_valider')]
    public function validerCommande(PanierRepository $panierRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $paniers = $panierRepository->findBy(['user' => $user]);
        
        if (empty($paniers)) {
            $this->addFlash('warning', 'Votre panier est vide');
            return $this->redirectToRoute('app_produit_index');
        }
        
        // Créer la commande
        $commande = new Commandes();
        $commande->setUser($user);
        $commande->setDateCommande(new \DateTime());
        $commande->setStatut('en_attente');
        
        // Calculer le total
        $total = 0;
        foreach ($paniers as $panierItem) {
            $total += $panierItem->getProduit()->getPrix() * $panierItem->getQuantite();
        }
        $commande->setTotal($total);
        
        $em->persist($commande);
        $em->flush();
        
        // Configurer Stripe
        Stripe::setApiKey($_ENV['STRIPE_SECRET_KEY']);
        
        // Créer les line items pour Stripe
        $lineItems = [];
        foreach ($paniers as $panierItem) {
            $produit = $panierItem->getProduit();
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => [
                        'name' => $produit->getNom(),
                        'description' => $produit->getDescription(),
                    ],
                    'unit_amount' => intval($produit->getPrix() * 100), // Stripe utilise les centimes
                ],
                'quantity' => $panierItem->getQuantite(),
            ];
        }
        
        // Créer la session Stripe Checkout
        $checkoutSession = Session::create([
            'payment_method_types' => ['card'],
            'line_items' => $lineItems,
            'mode' => 'payment',
            'success_url' => $this->generateUrl('app_commandes_success', ['id' => $commande->getId()], 0),
            'cancel_url' => $this->generateUrl('app_commandes_cancel', ['id' => $commande->getId()], 0),
            'metadata' => [
                'commande_id' => $commande->getId(),
            ],
        ]);
        
        // Rediriger vers Stripe Checkout
        return $this->redirect($checkoutSession->url);
    }
    
    #[Route('/paiement-success/{id}', name: 'app_commandes_success')]
    public function paiementSuccess(int $id, CommandesRepository $commandesRepository, PanierRepository $panierRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $commande = $commandesRepository->find($id);
        
        if (!$commande || $commande->getUser() !== $user) {
            $this->addFlash('error', 'Commande introuvable');
            return $this->redirectToRoute('app_commandes_index_commande');
        }
        
        // Mettre à jour le statut de la commande
        $commande->setStatut('payee');
        $em->flush();
        
        // Vider le panier
        $paniers = $panierRepository->findBy(['user' => $user]);
        foreach ($paniers as $panierItem) {
            $em->remove($panierItem);
        }
        $em->flush();
        
        $this->addFlash('success', 'Paiement réussi ! Votre commande #' . $commande->getId() . ' a été confirmée.');
        return $this->redirectToRoute('app_commandes_index_commande');
    }
    
    #[Route('/paiement-cancel/{id}', name: 'app_commandes_cancel')]
    public function paiementCancel(int $id, CommandesRepository $commandesRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $commande = $commandesRepository->find($id);
        
        if (!$commande || $commande->getUser() !== $user) {
            $this->addFlash('error', 'Commande introuvable');
            return $this->redirectToRoute('app_commandes_index_commande');
        }
        
        // Supprimer la commande annulée
        $em->remove($commande);
        $em->flush();
        
        $this->addFlash('warning', 'Paiement annulé. Votre panier a été conservé.');
        return $this->redirectToRoute('app_commandes_index');
    }

    #[Route('/mes-commandes', name: 'app_commandes_index_commande', methods: ['GET'])]
    public function indexCommande(CommandesRepository $commandesRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $commandes = $commandesRepository->findBy(
            ['user' => $user],
            ['dateCommande' => 'DESC']
        );
        
        return $this->render('commandes/index_commande.html.twig', [
            'commande' => $commandes
        ]);
    }

    // ============ ADMIN ============
    
    #[Route('/admin/commandes', name: 'app_commandes_index_admin', methods: ['GET'])]
    public function index(CommandesRepository $commandesRepository): Response
    {
        return $this->render('commandes/index.html.twig', [
            'commandes' => $commandesRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_commandes_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $commande = new Commandes();
        $form = $this->createForm(CommandesType::class, $commande);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($commande);
            $entityManager->flush();

            return $this->redirectToRoute('app_commandes_index_admin', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('commandes/new.html.twig', [
            'commande' => $commande,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_commandes_show', methods: ['GET'])]
    public function show(Commandes $commande): Response
    {
        return $this->render('commandes/show.html.twig', [
            'commande' => $commande,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_commandes_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Commandes $commande, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(CommandesType::class, $commande);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_commandes_index_admin', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('commandes/edit.html.twig', [
            'commande' => $commande,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_commandes_delete', methods: ['POST'])]
    public function delete(Request $request, Commandes $commande, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$commande->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($commande);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_commandes_index_admin', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/paiement', name: 'app_commandes_paiement')]
    public function paiement(PanierRepository $panierRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $paniers = $panierRepository->findBy(['user' => $user]);
        
        if (empty($paniers)) {
            $this->addFlash('warning', 'Votre panier est vide');
            return $this->redirectToRoute('app_produit_index');
        }
        
        // Calculer le total
        $totalGeneral = 0;
        foreach ($paniers as $panierItem) {
            $totalGeneral += $panierItem->getProduit()->getPrix() * $panierItem->getQuantite();
        }
        
        return $this->render('commandes/index_paiement.html.twig', [
            'totalGeneral' => $totalGeneral
        ]);
    }

}
