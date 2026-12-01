# Carrousel de la page d’accueil

## Écran d’administration

**Configurer → Général → Accueil Louzir → Modifier le carrousel** (`/admin/configuration/home-hero`). Les réglages suivent le canal ; les textes suivent la langue choisie dans la barre de langues, et toutes les langues sont enregistrées ensemble. La page « Accueil Louzir » garde les autres sections, ainsi que l’e-mail de contact et les liens des réseaux.

- **Version affichée** : *Carrousel photo* (version d’origine, active par défaut) ou *Garde-robe*. Chaque version garde ses réglages quand l’autre est active. Le choix montre un aperçu de vos propres images.
- **Carrousel photo** : ordre (flèches ou glisser), activation, aperçu ordinateur et téléphone, image, cadrage, voile, textes et lien des trois diapositives.
- **Garde-robe** : grand titre, rotation, image d’entrée facultative et tenues (8 au plus).
- **Boutons et bandeau** : bouton boutiques, intitulé des réseaux et bandeau sous le carrousel.

Un champ de texte vide reprend le texte d’origine, affiché en gris. Les images apparaissent dès leur choix et peuvent être annulées avant l’enregistrement. Quitter la page avec des modifications non enregistrées demande confirmation. Les erreurs renvoyées par le serveur sont listées en haut et mènent au champ concerné.

## Garde-robe

Chaque tenue contient un nom et une courte phrase par langue, une couleur de fond, une photo du mannequin qui la porte, et 2 ou 3 produits du catalogue placés sur la photo (clic, glisser ou flèches du clavier). Une tenue masquée peut rester incomplète ; une tenue affichée exige un nom dans la langue principale, une photo et 2 ou 3 produits.

**Photos à fournir** : une par tenue, PNG ou WebP à fond transparent, en pied et en hauteur (par exemple 900 × 1600 px, au moins 600 px de haut et 1,2 fois plus haute que large), 5 Mo maximum et idéalement moins de 400 Ko. Garder la même pose, le même cadrage et le même mannequin d’une tenue à l’autre pour que le fondu soit naturel. L’image d’entrée suit les mêmes règles : elle montre la silhouette avant le premier choix ; sans elle, la première tenue est portée d’emblée. Le dépôt ne contient aucune photo de ce type : les images existantes sont des paysages non détourés.

La limite réelle d’envoi est la plus petite entre 5 Mo et `upload_max_filesize` de PHP ; l’écran l’affiche. Sur le serveur, prévoir `upload_max_filesize = 5M` (ou plus) et `post_max_size = 32M` pour enregistrer plusieurs photos à la fois.

- Rien du catalogue n’est recopié : seuls l’identifiant du produit et sa position sont enregistrés (`general.louzir_home.wardrobe.wardrobe-outfits`, un document JSON par canal). Noms, images et liens sont lus à l’affichage ; prix, stock et options sont relus par `GET /api/home/wardrobe`, jamais mis en cache avec la page.
- Produit configurable : une liste propose les déclinaisons disponibles. Autres produits à options : lien vers la fiche. Produit en rupture : listé « Indisponible », exclu du total et du panier. Produit désactivé, non visible ou retiré du canal : absent.
- L’ajout de l’ensemble envoie une requête `/api/checkout/cart` par pièce : les contrôles de stock et le Pixel Meta s’appliquent à chacune. Le message précise ce qui a été ajouté ou non.
- Si aucune tenue n’est affichable (par exemple si tous les produits ont été désactivés), la boutique affiche le carrousel photo. Une photo introuvable est remplacée par un buste dessiné. Sans JavaScript, la première tenue et les liens de ses pièces restent visibles.
- Présentation : titre sur deux lignes (la seconde en italique, en partie derrière la tête), cartes montrant la photo de chaque tenue, répétées pour remplir l’ovale (les copies sont ignorées par le clavier et les lecteurs d’écran). Les pièces qui volent sont des fragments de la photo de la tenue, découpés autour de chaque repère : elles se posent exactement où le vêtement est porté. Placez donc le repère au centre du vêtement. Il n’apparaît qu’au survol de la pièce dans la liste.
- Les cartes tournent sur un ovale incliné sans dépendance externe ; l’animation n’utilise que `transform` et `opacity`, s’arrête hors écran, au survol d’une carte, au focus clavier et avec le bouton pause. La préférence de réduction des animations et le réglage « Animations de l’accueil » suppriment rotation et envol. Flèches, Début et Fin changent de tenue (sens inversé en arabe) ; un glissement horizontal aussi.

Code : `Shop/Helpers/Wardrobe`, `views/home/wardrobe*.blade.php`, `Admin/Http/Controllers/HomeHeroController`, `Admin/Http/Requests/HomeHeroForm`, `views/configuration/home-hero/`.

## Carrousel photo

- Images : JPEG, PNG ou WebP, maximum 5 Mo. Un paysage proche de 16:9, d’au moins 1600 px de large, est conseillé. Les trois images fournies mesurent 1672 × 941 px et pèsent 182 à 205 Ko en WebP.
- Cadrage horizontal ordinateur/mobile et vertical : 0 % correspond au bord gauche/haut, 50 % au centre, 100 % au bord droit/bas. Le voile sombre règle la lisibilité du texte.
- Les textes sont enregistrés pour la langue choisie. Les images, liens et réglages sont communs aux langues, et propres au canal choisi.
- Défilement automatique et durée (3 à 30 secondes) sont communs aux diapositives. **Rétablir l’image d’origine** puis **Enregistrer** remet le visuel fourni.
- Les boutons boutiques et réseaux reprennent les réglages existants. La première diapositive conserve les images et textes personnalisés déjà enregistrés.

Les flèches, la pagination, le clavier et le geste horizontal permettent de naviguer. Les flèches se trouvent au milieu des côtés de l’image. Le défilement continue au survol et après un clic sur les flèches. Il se suspend au focus clavier, pendant un geste tactile et quand l’onglet est masqué. Le bouton pause conserve le choix du visiteur. Le visuel coton inclut des chaussettes et reste remplaçable depuis la troisième diapositive. La préférence de réduction des animations désactive la lecture automatique au chargement. Une seule diapositive masque les commandes ; aucune diapositive active masque le hero. Sans JavaScript, la première diapositive reste visible.

## Vérification

Les tests PHP utilisent les transactions du projet. Exécuter avec une base de test configurée :

```powershell
php vendor/bin/pest packages/Louzir/Admin/tests/Feature/Configuration/HeroCarouselTest.php packages/Louzir/Admin/tests/Feature/Configuration/HomeHeroTest.php packages/Louzir/Admin/tests/Feature/Configuration/StitchHomeTest.php packages/Louzir/Shop/tests/Feature/HomeContentTest.php --compact
```

Contrôle navigateur sur un site local disposant des trois diapositives par défaut :

```powershell
$env:HERO_TEST_URL='http://127.0.0.1:8000'
node tests/browser/hero-carousel.cjs
```

Garde-robe et écran d’administration, sur une base jetable dont le nom finit par `_test` (le script crée un administrateur de test, des tenues et des paniers, puis supprime ses photos) :

```powershell
$env:DB_DATABASE='louzir_wardrobe_test'; $env:CACHE_STORE='array'; $env:RESPONSE_CACHE_ENABLED='false'; $env:MAIL_MAILER='array'
$env:WARDROBE_TEST_FIXTURE = php tests/browser/wardrobe-fixture.php
php artisan serve --port=8017 --no-reload   # dans un autre terminal, avec les mêmes variables
$env:WARDROBE_TEST_ALLOW_WRITES='1'; node tests/browser/wardrobe.cjs
```

Pour le carrousel photo, le script utilise Edge par défaut (modifiable avec PLAYWRIGHT_CHANNEL), vérifie navigation, lecture automatique, pause, tactile, largeur 320/390 px, réduction des animations, fonctionnement sans JavaScript et absence d’erreurs JavaScript. Les captures sont dans storage/framework/testing/hero-desktop.png et hero-mobile.png.

Les vérifications de cette intervention ont utilisé une base MariaDB isolée (port 33317, base hero_carousel_test), car la connexion MySQL du fichier .env était refusée. Le fichier .env et les données du site n’ont pas été modifiés.

## Affichage mobile et animations

Sur téléphone (jusqu’à 640 px), les photos du carrousel utilisent un format paysage 8:5 au-dessus du texte. Les flèches restent au centre de la photo et les commandes de lecture sous le contenu. La hauteur dépend du contenu, sans minimum de 760 px. Les réglages de cadrage mobile et vertical de chaque diapositive restent lus depuis l’administration. Les versions tablette et ordinateur conservent le texte sur l’image.

Une seule diapositive est visible pendant la navigation pour éviter les textes et images en double pendant un fondu. La photo reçoit un léger fondu de 350 ms. Au changement de diapositive, les textes apparaissent en cascade, sans superposition avec la précédente. Les sections sous la ligne de flottaison apparaissent une seule fois : léger déplacement de 8 px sur ordinateur avec pointeur précis, simple fondu sans déplacement sur téléphone et tablette. Le contenu déjà visible au chargement n’est pas masqué puis réaffiché. La préférence de réduction des animations désactive ces effets.

Le logo du bandeau et du menu mobile de l’administration possède des dimensions explicites : 90 × 28 px sur téléphone et 104 × 32 px au-delà. Le fichier reste modifiable dans Configurer → Général → Design. Un logo personnalisé est conservé lors du changement de thème clair/sombre.

Le scénario `node tests/browser/responsive-home-admin.cjs` vérifie les trois diapositives aux largeurs 320, 360, 390, 430, 640, 768, 1024 et 1440 px, le cadrage, les commandes, les animations et le logo de l’administration. Il utilise le compte administrateur de développement ou les variables DELIVERY_TEST_ADMIN_EMAIL et DELIVERY_TEST_ADMIN_PASSWORD. Les captures responsive-home-*.png et responsive-admin-*.png sont enregistrées dans storage/framework/testing.

## Animations inspirées de la référence

La page https://yalla-souk.tn/fr a servi de référence pour le rythme des apparitions, les ombres au survol et le retour visuel à la pression des boutons. Les textes, images, logo, polices et couleurs de Louzir sont conservés. Aucun fichier, script ni élément de marque du site de référence n’est intégré à la boutique. La capture de référence est conservée dans storage/framework/testing/yalla-souk-reference-desktop.png ; les captures Louzir sont landing-motion-desktop.png et landing-motion-mobile.png dans le même dossier.

Configurer → Général → Accueil Louzir → Animations de l’accueil permet d’activer les effets, de régler leur durée sur ordinateur (250 à 1000 ms, 700 par défaut) et le décalage entre éléments (0 à 120 ms, 60 par défaut). Sur téléphone et tablette, la durée est plafonnée à 350 ms et le décalage à 30 ms. Ces réglages suivent le canal, s’appliquent dans toutes les langues et sont validés côté serveur. Le défilement automatique du carrousel et le bandeau conservent leurs commandes indépendantes. Les effets ne déplacent pas les images du carrousel et ne modifient pas les hauteurs de mise en page.

Les collections et cartes boutiques gagnent une ombre progressive au survol avec souris. Les boutons utilisent une ombre douce et une pression à 97 % de leur taille. Les effets se terminent sans boucle, se suspendent pour le focus clavier et respectent la réduction des animations. Le scénario tests/browser/home-motion.cjs couvre ces comportements ; tests/browser/home-motion-admin.cjs vérifie les sauvegardes natives sur une base jetable avec MOTION_TEST_ALLOW_WRITES=1, puis restaure les valeurs initiales. HomeMotionTest couvre la sauvegarde, la publication dans les langues du site et la validation des limites sans dépendre des métadonnées du navigateur.
