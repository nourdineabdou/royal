# Royal Gestion : application mobile (React Native / Expo)

Application Android et iPhone pour les modules **Stock**, **Achats**, **Comptabilité** et **Sortie cuisine**.
Elle utilise l'API Laravel du projet (`/api`, voir `routes/api.php`) avec les mêmes comptes et les mêmes droits que le site.

## Ce qui est prêt (version 1)

- Connexion (nom d'utilisateur ou e-mail), connexion mémorisée, changement du mot de passe provisoire.
- Accueil : les 4 modules actifs ; les autres sont grisés (« Bientôt sur mobile »).
- **Stock** :
  - voir le contenu de chaque magasin (« 3 × Carton de 12 bocaux + 2 kg en vrac »), avec les produits sous le seuil ;
  - consulter les mouvements ;
  - **sortie de produits par scan** (un scan = 1) ;
  - **stock initial** et **inventaire** par scan ou recherche (administrateurs).
- Scanner caméra en continu (lampe, saisie du code à la main), avec les mêmes règles de codes que le site (EAN-13, UPC-A…).
- Champs toujours visibles au-dessus du clavier.
- **Sortie cuisine** (mêmes règles que le site) :
  - cuisinier : nouvelle demande (scan ou recherche), « Je prends » (répartition entre ses sites s'il en a plusieurs), « Problème » pour renvoyer au magasin ;
  - magasinier : demandes à préparer (magasin, cuisinier qui reçoit, quantités, **préparation au scan**), nouvelle sortie au comptoir, annulation ;
  - responsable des achats : sorties importantes à approuver (quantités modifiables, stock restant affiché) ou à refuser avec motif.
- **Achats** (mêmes règles que le site) :
  - livraisons : commandes à réceptionner, **réception au scan** (cartons, sacs, bouteilles…) ou vrac pesé, bouton « Reçu conforme », manque / surplus signalés ; **réception directe** (marché) avec montant payé ;
  - bons de commande : à confirmer / à recevoir / facture à contrôler / à payer ; confirmer ou annuler (uniquement tant qu'ils sont en attente) ;
  - demandes d'achat : nouvelle demande (scan ou recherche), approbation (acheteur), validation (responsable des achats), refus avec motif ;
  - ruptures : produits sous le seuil, sélection → demande d'achat pré-remplie avec les quantités conseillées ;
  - restent sur le site : création des bons de commande, devis, prix, paiements, fournisseurs.
- **Comptabilité** (mêmes règles que le site) :
  - accueil : à payer aux fournisseurs, dette totale, dépenses du mois, caisses ouvertes / à valider ;
  - factures fournisseurs : contrôle (bloqué si des prix manquent), paiements partiels ou complets avec moyen de paiement ;
  - soldes fournisseurs (appel direct du fournisseur) ;
  - dépenses : liste et nouvelle dépense (type, montant, moyen, date) ;
  - caisses : encaissements par moyen de paiement, écart, validation d'une caisse fermée.
- Le responsable des achats peut aussi valider une facture depuis le détail d'une commande.

## Lancer en test sur un téléphone

1. Sur le PC, démarrer Laravel accessible au réseau :
   ```
   cd c:\laragon\www\royal
   php artisan migrate --force
   php artisan serve --host=0.0.0.0 --port=8000
   ```
2. Démarrer l'application :
   ```
   cd c:\laragon\www\royal\mobile
   npm install
   npx expo start
   ```
3. Sur le téléphone (même Wi-Fi que le PC), installer **Expo Go** et scanner le QR code affiché.
4. Dans l'application, adresse du serveur : `http://<IP-du-PC>:8000` (ex : `http://192.168.100.189:8000`).
   En production : l'adresse du site, par exemple `gestion.complexroyal.com`.

## Fabriquer le fichier à installer (APK / Play Store / App Store)

Avec EAS (dans le cloud, sans Android Studio) :
```
npx eas-cli@latest login
npx eas-cli@latest build --platform android --profile preview   # APK à installer directement
```

## Vérifications

```
npx tsc --noEmit     # typage
npx expo-doctor      # dépendances
```
