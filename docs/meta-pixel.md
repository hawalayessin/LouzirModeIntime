# Pixel Meta

## Activation

1. Dans le Gestionnaire d’événements Meta, créer un Pixel (ensemble de données Web) et copier son identifiant.
2. Dans l’administration : **Configurer → Général → Pixel Meta**, par canal. Saisir l’identifiant, activer et enregistrer.
3. Vérifier avec l’onglet *Tester les événements* de Meta, après avoir accepté les cookies sur la boutique.

L’option **Attendre l’accord du visiteur** est active par défaut. Le bandeau s’affiche alors dans toutes les langues. Sans acceptation de « Ciblage et publicité », aucune requête n’est envoyée à Meta. Le refus est mémorisé et le bouton **Préférences cookies** du pied de page permet de changer d’avis.

## Événements

| Événement | Moment |
| --- | --- |
| `PageView` | Chaque page suivie |
| `ViewContent` | Fiche produit |
| `ViewCategory` (personnalisé) | Page de collection |
| `Search` | Recherche |
| `AddToCart` | Réponse réussie de l’API panier |
| `InitiateCheckout` | Page de commande |
| `Purchase` | Page de confirmation, une fois par commande (`eventID` : `order-<numéro>`) |

`content_ids` contient le SKU du produit principal, y compris pour un produit à variantes. Un catalogue Meta doit utiliser ces mêmes identifiants.

Le Pixel est absent des pages de compte, connexion, mot de passe et désinscription. La collecte automatique (`autoConfig`) est désactivée et aucune donnée personnelle n’est ajoutée aux événements.

## Limites

- Pas de Conversions API : un bloqueur de publicité ou un refus empêche la mesure. `eventID` permet de l’ajouter sans doublons.
- L’achat est envoyé à la création de la commande, avant la confirmation administrateur et l’encaissement à la livraison.
- Vérifier dans Meta que les valeurs en TND sont acceptées.
- La page de confidentialité doit mentionner le Pixel.

## Tests

`packages/Louzir/Shop/tests/Feature/MetaPixelTest.php` et `tests/browser/meta-pixel.cjs`. Le second passe une commande : base jetable uniquement. Les requêtes vers Meta y sont simulées.
