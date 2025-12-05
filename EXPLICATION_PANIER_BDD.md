# 📚 EXPLICATION : Panier avec Base de Données

## 📌 Résumé
Ce document explique comment fonctionne le système de panier sauvegardé en base de données au lieu de la session PHP.

---

## 🔄 AVANT vs MAINTENANT

### ❌ AVANT : Panier en SESSION
```php
// Ajouter au panier
$panier = $session->get('panier', []); // Récupère un tableau depuis la session
$panier[$id]++; // Augmente la quantité
$session->set('panier', $panier); // Sauvegarde dans la session
```

**Problème :**
- La session = fichier temporaire sur le serveur
- Quand tu te déconnectes → session vidée → panier perdu ❌
- Change d'ordinateur → pas de panier ❌

### ✅ MAINTENANT : Panier en BASE DE DONNÉES

**Table `panier` :**
```
id | user_id | produit_id | quantite
1  | 5       | 10         | 2        ← User 5 a 2x le produit 10
2  | 5       | 15         | 1        ← User 5 a 1x le produit 15
3  | 8       | 10         | 3        ← User 8 a 3x le produit 10
```

**Avantages :**
- ✅ Le panier reste après déconnexion
- ✅ Le panier suit l'utilisateur partout (PC, mobile, etc.)
- ✅ Permanent et sécurisé

---

## 🛠️ COMMENT ÇA FONCTIONNE

### 1️⃣ AJOUTER UN PRODUIT AU PANIER

```php
public function ajouterAuPanier(int $id, EntityManagerInterface $em, 
                                ProduitRepository $produitRepository, 
                                PanierRepository $panierRepository): Response
{
    // ÉTAPE 1 : Récupérer l'utilisateur connecté
    $user = $this->getUser();
    
    if (!$user) {
        return $this->redirectToRoute('app_login'); // Si pas connecté → page de connexion
    }
    
    // ÉTAPE 2 : Récupérer le produit depuis la base de données
    $produit = $produitRepository->find($id);
    // SQL : SELECT * FROM produit WHERE id = 10;
    
    // ÉTAPE 3 : Vérifier si ce produit est DÉJÀ dans le panier de cet utilisateur
    $panierItem = $panierRepository->findOneBy([
        'user' => $user,        // Pour CET utilisateur
        'produit' => $produit   // CE produit spécifique
    ]);
    // SQL : SELECT * FROM panier WHERE user_id = 5 AND produit_id = 10;
    
    // ÉTAPE 4 : Si le produit existe déjà
    if ($panierItem) {
        // Juste augmenter la quantité de +1
        $panierItem->setQuantite($panierItem->getQuantite() + 1);
        // SQL : UPDATE panier SET quantite = quantite + 1 WHERE id = 1;
    } else {
        // ÉTAPE 5 : Sinon, créer une NOUVELLE ligne
        $panierItem = new Panier();           // Créer un nouvel objet
        $panierItem->setUser($user);          // Associer à l'utilisateur
        $panierItem->setProduit($produit);    // Associer au produit
        $panierItem->setQuantite(1);          // Quantité initiale = 1
        $em->persist($panierItem);            // Préparer l'insertion en BDD
        // SQL : INSERT INTO panier (user_id, produit_id, quantite) VALUES (5, 10, 1);
    }
    
    // ÉTAPE 6 : Sauvegarder en base de données
    $em->flush(); // Exécute toutes les requêtes SQL préparées
    
    return $this->redirectToRoute('app_commandes_index');
}
```

**En résumé :**
1. Je vérifie qui est connecté
2. Je cherche le produit
3. Je regarde si ce produit est déjà dans SON panier
4. Si oui → j'augmente la quantité
5. Si non → je crée une nouvelle ligne
6. Je sauvegarde en BDD

---

### 2️⃣ AFFICHER LE PANIER

```php
public function indexPanier(PanierRepository $panierRepository): Response
{
    // ÉTAPE 1 : Récupérer l'utilisateur connecté
    $user = $this->getUser();
    
    if (!$user) {
        return $this->redirectToRoute('app_login');
    }
    
    // ÉTAPE 2 : Chercher TOUTES les lignes de panier de cet utilisateur
    $paniers = $panierRepository->findBy(['user' => $user]);
    // SQL : SELECT * FROM panier WHERE user_id = 5;
    
    // ÉTAPE 3 : Construire le tableau pour l'affichage
    $produitsPanier = [];
    foreach ($paniers as $panierItem) {
        $produit = $panierItem->getProduit(); // Récupère l'objet Produit lié
        
        $produitsPanier[] = [
            'produit' => $produit,                    // Objet Produit complet
            'quantite' => $panierItem->getQuantite(), // La quantité
            'panierItemId' => $panierItem->getId()    // ⚠️ ID de la LIGNE (pas du produit!)
        ];
    }
    
    return $this->render('commandes/index_panier.html.twig', [
        'produitsPanier' => $produitsPanier
    ]);
}
```

**Exemple de résultat :**
```php
$produitsPanier = [
    [
        'produit' => Produit{id: 10, nom: "Clavier Asus ROG", prix: 50},
        'quantite' => 2,
        'panierItemId' => 1  // ← ID de la ligne dans la table panier
    ],
    [
        'produit' => Produit{id: 15, nom: "Souris Logitech", prix: 30},
        'quantite' => 1,
        'panierItemId' => 2
    ]
];
```

---

### 3️⃣ SUPPRIMER UN PRODUIT DU PANIER

```php
public function retirerDuPanier(int $id, EntityManagerInterface $em, 
                                PanierRepository $panierRepository): Response
{
    $user = $this->getUser();
    
    if (!$user) {
        return $this->redirectToRoute('app_login');
    }
    
    // ÉTAPE 1 : Trouver la ligne de panier par son ID
    $panierItem = $panierRepository->find($id);
    // SQL : SELECT * FROM panier WHERE id = 1;
    
    // ÉTAPE 2 : Vérifier que cette ligne appartient bien à l'utilisateur connecté
    // ⚠️ SÉCURITÉ : Empêche quelqu'un de supprimer le panier d'un autre !
    if ($panierItem && $panierItem->getUser() === $user) {
        $em->remove($panierItem);  // Préparer la suppression
        $em->flush();               // Exécuter
        // SQL : DELETE FROM panier WHERE id = 1;
    }
    
    return $this->redirectToRoute('app_commandes_index');
}
```

---

### 4️⃣ SUPPRIMER PLUSIEURS PRODUITS

```php
public function retirerPlusieursDuPanier(Request $request, EntityManagerInterface $em, 
                                         PanierRepository $panierRepository): Response
{
    $user = $this->getUser();
    
    // ÉTAPE 1 : Récupérer les IDs des lignes à supprimer (depuis les checkboxes)
    $ids = $request->request->all('ids');
    // Exemple : [1, 2, 5]
    
    $count = 0;
    
    if ($ids) {
        foreach ($ids as $id) {
            // ÉTAPE 2 : Pour chaque ID, trouver la ligne
            $panierItem = $panierRepository->find($id);
            
            // ÉTAPE 3 : Vérifier que c'est bien le panier de l'utilisateur
            if ($panierItem && $panierItem->getUser() === $user) {
                $em->remove($panierItem);
                $count++;
            }
        }
        
        // ÉTAPE 4 : Sauvegarder toutes les suppressions
        $em->flush();
        // SQL : DELETE FROM panier WHERE id IN (1, 2, 5);
        
        if ($count > 0) {
            $this->addFlash('success', $count . ' produit(s) supprimé(s)');
        }
    }
    
    return $this->redirectToRoute('app_commandes_index');
}
```

---

## 🔑 LES CONCEPTS CLÉS

### 1. **EntityManagerInterface $em**
Le gestionnaire de base de données de Symfony (Doctrine)

```php
$em->persist($objet);  // Prépare à AJOUTER en BDD
$em->remove($objet);   // Prépare à SUPPRIMER en BDD
$em->flush();          // EXÉCUTE toutes les requêtes SQL préparées
```

**Pourquoi persist() puis flush() ?**
- `persist()` = "mémorise" l'action à faire
- `flush()` = exécute TOUTES les actions en une seule fois
- Plus rapide et plus sûr (transaction SQL)

---

### 2. **Repository**
Classe qui permet de chercher des données en base de données

```php
// Chercher par ID
$produit = $produitRepository->find(10);
// SQL : SELECT * FROM produit WHERE id = 10;

// Chercher toutes les lignes avec un critère
$paniers = $panierRepository->findBy(['user' => $user]);
// SQL : SELECT * FROM panier WHERE user_id = 5;

// Chercher UNE ligne avec plusieurs critères
$panierItem = $panierRepository->findOneBy([
    'user' => $user,
    'produit' => $produit
]);
// SQL : SELECT * FROM panier WHERE user_id = 5 AND produit_id = 10 LIMIT 1;
```

---

### 3. **$this->getUser()**
Retourne l'utilisateur actuellement connecté

```php
$user = $this->getUser();

if (!$user) {
    // Personne n'est connecté
    return $this->redirectToRoute('app_login');
}

// Utiliser l'utilisateur
$panierItem->setUser($user);
```

---

### 4. **Les Entités (Objets)**
Représentation PHP d'une ligne de base de données

```php
// Créer un nouvel objet
$panierItem = new Panier();

// Définir des valeurs (SETTERS)
$panierItem->setUser($user);
$panierItem->setProduit($produit);
$panierItem->setQuantite(1);

// Récupérer des valeurs (GETTERS)
$quantite = $panierItem->getQuantite();  // → 1
$produit = $panierItem->getProduit();    // → Objet Produit
$user = $panierItem->getUser();          // → Objet User
```

---

## ⚠️ POINT IMPORTANT : panierItemId vs produit.id

### AVANT (Session) :
```php
// On supprimait avec l'ID du PRODUIT
unset($panier[10]); // Supprime le produit ID 10
```

### MAINTENANT (BDD) :
```php
// On supprime la LIGNE de panier (pas le produit!)
$em->remove($panierItem); // Supprime la ligne ID 1
```

**Pourquoi ?**

Table panier :
```
id | user_id | produit_id | quantite
1  | 5       | 10         | 2       ← On supprime cette LIGNE (ID 1)
2  | 5       | 15         | 1
```

- `produit.id` = 10 (c'est le clavier)
- `panierItem.id` = 1 (c'est la ligne dans le panier)

**Dans le template :**
```twig
{# AVANT (mauvais) #}
<a href="{{ path('app_panier_remove', {'id': produitPanier.produit.id}) }}">

{# MAINTENANT (correct) #}
<a href="{{ path('app_panier_remove', {'id': produitPanier.panierItemId}) }}">
```

URL générée : `/commandes/remove/1` (ID de la ligne, pas du produit!)

---

## 📊 COMPARAISON SESSION vs BDD

| Aspect | SESSION | BASE DE DONNÉES |
|--------|---------|-----------------|
| **Sauvegarder** | `$session->set('panier', $panier)` | `$em->persist($panierItem); $em->flush();` |
| **Récupérer** | `$session->get('panier', [])` | `$panierRepository->findBy(['user' => $user])` |
| **Supprimer** | `unset($panier[$id])` | `$em->remove($panierItem); $em->flush();` |
| **Durée** | Temporaire (quelques heures) | Permanent (toujours) |
| **Connexion requise** | Non | Oui |
| **Multi-appareils** | Non | Oui ✅ |
| **Survit à la déconnexion** | Non ❌ | Oui ✅ |

---

## 🎯 FLUX COMPLET : Ajouter un produit

```
1. Utilisateur clique "Ajouter au panier" sur le produit ID 10
   ↓
2. URL : /commandes/add/10
   ↓
3. Contrôleur : ajouterAuPanier($id = 10)
   ↓
4. Récupère l'utilisateur connecté (ID 5)
   ↓
5. Récupère le produit ID 10 depuis la BDD
   ↓
6. Cherche dans la table panier : 
   SELECT * FROM panier WHERE user_id = 5 AND produit_id = 10;
   ↓
7a. SI TROUVÉ → UPDATE panier SET quantite = quantite + 1
7b. SI PAS TROUVÉ → INSERT INTO panier VALUES (5, 10, 1)
   ↓
8. flush() → Exécute la requête SQL
   ↓
9. Redirection vers /commandes (page du panier)
   ↓
10. Affichage du panier avec le nouveau produit
```

---

## 🔐 SÉCURITÉ

**Vérification importante :**
```php
if ($panierItem && $panierItem->getUser() === $user) {
    $em->remove($panierItem);
}
```

**Pourquoi ?**
- Empêche un utilisateur de supprimer le panier d'un autre
- Exemple : User 5 ne peut pas supprimer la ligne ID 3 (qui appartient à User 8)

Sans cette vérification, quelqu'un pourrait faire :
```
/commandes/remove/3  ← Ligne qui ne lui appartient pas !
```

---

## 📝 RÉSUMÉ

**Ce qui a changé :**
1. ❌ Plus de `$session->get()` et `$session->set()`
2. ✅ Utilisation de `Panier` (entité) avec `persist()` et `flush()`
3. ✅ Relation avec l'utilisateur : `setUser($user)`
4. ✅ Utilisation des IDs de lignes de panier au lieu des IDs de produits

**Avantages :**
- Panier permanent
- Multi-appareils
- Plus professionnel
- Meilleure sécurité

**Inconvénient :**
- Nécessite d'être connecté (mais c'est logique pour un panier personnel!)

---

📅 **Date de création :** 19 novembre 2025  
💻 **Projet :** E-commerce Symfony - Tech Store  
👤 **Auteur :** GitHub Copilot
