<?php
/*
namespace App\Controller;

use App\Entity\Commandes;
use App\Entity\Panier;
use App\Form\CommandesType;
use App\Repository\CommandesRepository;
use App\Repository\CommandeRepository;
use App\Repository\ProduitRepository;
use App\Repository\PanierRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

#[Route('/commandes')]
final class CommandesController extends AbstractController
{
    #[Route('/admin/commandes',name: 'app_commandes_index_admin', methods: ['GET'])]
    public function index(CommandesRepository $commandesRepository): Response
    {
        return $this->render('commandes/index.html.twig', [
            'commandes' => $commandesRepository->findAll(),
        ]);
    }

    #[Route(name: 'app_commandes_index', methods: ['GET'])]
    public function indexPanier(PanierRepository $panierRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        // Récupérer toutes les lignes de panier de l'utilisateur
        $paniers = $panierRepository->findBy(['user' => $user]);
        
        $produitsPanier = [];
        foreach ($paniers as $panierItem) {
            $produit = $panierItem->getProduit();
            
            $produitsPanier[] = [
                'produit' => $produit,
                'quantite' => $panierItem->getQuantite(),
                'panierItemId' => $panierItem->getId(),
                'total' => $produit->getPrix() * $panierItem->getQuantite()
            ];
        }
        
        return $this->render('commandes/index_panier.html.twig', [
            'produitsPanier' => $produitsPanier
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
        
        // Vérifier si le produit est déjà dans le panier
        $panierItem = $panierRepository->findOneBy([
            'user' => $user,
            'produit' => $produit
        ]);
        
        if ($panierItem) {
            // Incrémenter la quantité
            $panierItem->setQuantite($panierItem->getQuantite() + 1);
        } else {
            // Créer une nouvelle ligne de panier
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
        
        // Vérifier que c'est bien le panier de l'utilisateur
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
                
                // Vérifier que c'est bien le panier de l'utilisateur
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

    #[Route('/valider-commande', name: 'app_commandes_valider', methods: ['POST'])]
    public function validerCommande(PanierRepository $panierRepository, EntityManagerInterface $em): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        // Récupérer tous les articles du panier
        $paniers = $panierRepository->findBy(['user' => $user]);
        
        if (empty($paniers)) {
            $this->addFlash('warning', 'Votre panier est vide');
            return $this->redirectToRoute('app_produit_index');
        }
        
        // Créer une nouvelle commande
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
        
        // Sauvegarder la commande
        $em->persist($commande);
        $em->flush();
        
        // Vider le panier
        foreach ($paniers as $panierItem) {
            $em->remove($panierItem);
        }
        $em->flush();
        
        return $this->redirectToRoute('app_commandes_index_commande');
    }

    #[Route('/mes-commandes', name: 'app_commandes_index_commande', methods: ['GET'])]
    public function indexCommande(CommandesRepository $commandeRepository): Response
    {
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }
        
        $commandes = $commandeRepository->findBy(
            ['user' => $user],
            ['dateCommande' => 'DESC']
        );
        
        return $this->render('commandes/index_commande.html.twig', [
            'commande' => $commandes,
        ]);
    }
}*/