# Application sur le téléphone et notifications push

## Pour le client

- **Installer** : un encart propose l’installation à partir de la deuxième page, jamais pendant la commande ni tant que le choix des cookies n’est pas fait. « Plus tard » le masque 30 jours. Le lien *Installer l’application* reste en bas de page quand le navigateur le permet (Chrome, Edge, Samsung Internet). Sur iPhone, l’encart explique *Partager → Sur l’écran d’accueil* dans Safari.
- **S’abonner** : *Activer les notifications*, en bas de page ou dans l’encart. Le même lien sert à arrêter. Sur iPhone (iOS 16.4 ou plus récent), l’abonnement n’est possible que depuis l’icône installée.
- Les navigateurs intégrés à Instagram et Facebook ne permettent ni l’installation ni les notifications.

## Pour le marchand

- **Envoyer** : Marketing → Communications → **Notifications push**. Titre (60 caractères) et message (180) dans la langue principale, traductions facultatives, page de la boutique à ouvrir, image facultative, destinataires (tous, clients connectés, visiteurs). *Tester sur ce navigateur* n’envoie qu’à l’administrateur, s’il a activé les notifications dans la boutique avec ce navigateur.
- **Suivre** : reçus par le service, ouverts, désabonnés, échecs. « Reçu par le service » ne garantit pas l’affichage : le téléphone peut être éteint (le message est gardé 24 h) ou en mode silencieux.
- **Reprendre** apparaît si un envoi a été interrompu ; un appareil ne reçoit jamais deux fois le même message.
- **Réglages** (par canal) : Configurer → Général → **Application et notifications**. Activation, nom et nom court.
- Le message s’affiche sur l’écran verrouillé : rester discret, sans détail de commande.

## Suivi automatique des commandes

Confirmation, expédition, annulation et remboursement partent automatiquement, à côté des e-mails, dans la langue de l’appareil. Seuls le numéro et l’étape sont affichés, jamais les produits.

- Commande d’un compte : appareils connectés à ce compte. Commande d’un invité : appareil qui l’a passée, abonné avant ou depuis la page de confirmation (*Suivre ma commande par notification*).
- Un appareil abonné depuis cette page ne reçoit que le suivi, pas les messages du marchand.
- Réglage par canal : *Suivi automatique des commandes*. Une panne de notification ne bloque jamais une commande (`Notification/Listeners/OrderPush`, envoi après la réponse et après la validation en base).

## Mise en ligne

1. `php artisan migrate` (tables `push_subscriptions`, `push_messages`, `push_deliveries`, `push_order_devices`).
2. HTTPS obligatoire (ou `localhost`). `APP_URL` doit être l’adresse publique.
3. Garder `APP_KEY` et la base : la clé d’envoi (`core_config`, code `louzir.push.vapid`) est créée à la première utilisation et chiffrée avec `APP_KEY`. La perdre oblige les abonnés à se réabonner. Les abonnements locaux et ceux du site publié sont distincts.
4. `php artisan optimize:clear && php artisan responsecache:clear`.

L’envoi part juste après la réponse de l’écran d’administration : aucun worker de file n’est nécessaire. Un passage dure 90 s au plus (par lots de 50) ; au-delà, *Reprendre* continue. Les messages programmés à l’avance ne sont pas proposés.

## Fonctionnement

- Web Push standard (RFC 8291 et 8292), sans Firebase ni dépendance ajoutée : `Notification/Services/{WebPushEncryption,Vapid,PushSender}`. Le contenu est chiffré pour chaque appareil.
- L’adresse d’un appareil n’est acceptée que pour les services de Google, Mozilla, Microsoft et Apple : le serveur ne peut pas être dirigé vers une autre adresse.
- Un appareil suit le compte connecté et en est détaché à la déconnexion. Supprimer un compte supprime ses appareils. Une adresse expirée (404 ou 410) est supprimée.
- `public/sw.js` ne met en cache que `offline.html` et l’icône : jamais une page, un prix ou un stock.
- Un clic passe par `/push/open/{jeton}`, qui compte l’ouverture et ne mène qu’à une page de la boutique.
- Icônes : `public/assets/app/`, tirées de `public/assets/louzir.png` (300 px). Les remplacer aux mêmes noms et dimensions pour une version plus fine.

## Vérification

```powershell
php vendor/bin/pest packages/Louzir/Shop/tests/Feature/PushDeviceTest.php packages/Louzir/Admin/tests/Feature/Marketing/PushNotificationTest.php
```

Navigateur, sur une base jetable préparée comme dans `hero-carousel.md` (`wardrobe-fixture.php`, serveur sur 8017) : `PUSH_TEST_ALLOW_WRITES=1 node tests/browser/push.cjs`. Avec `PUSH_TEST_REAL=1`, une fenêtre Edge reçoit une vraie notification.
