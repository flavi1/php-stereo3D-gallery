# php-stereo3d-gallery

Galerie PHP de photos avec visionneuse **3D stéréoscopique** rendue en **SVG** (pas de canvas), accessible au clavier et aux lecteurs d'écran. Conçue pour les photos importées par [dcim-import](https://github.com/flavi1/dcim-import) (`AAAA/MM/JJ/HH_MM_SS[.3D.HSBS].jpg`), mais elle lit n'importe quel dossier d'images.

Aucune dépendance : PHP ≥ 8.1 avec l'extension GD, un navigateur récent.

## Utilisation

### 1. Déposer `index.php` dans le dossier à parcourir

Copiez `dist/index.php` à la racine du dossier de photos et indiquez où se trouve la bibliothèque, soit en éditant `$lib`, soit avec la variable d'environnement `STEREO3D_GALLERY_LIB`. Le dossier devient une galerie, sous-dossiers compris. Les dossiers et fichiers cachés (commençant par un point) ne sont jamais servis.

### 2. En local, sans serveur web

```
php bin/stereo3d-gallery ~/Images/Photos            # http://127.0.0.1:8080
php bin/stereo3d-gallery DIR --host=0.0.0.0 --port=9000 --title="Mes photos"
```

## Convention de nommage

La disposition stéréo est lue dans le nom du fichier, comme Kodi/Emby : un mot `3D` suivi de `HSBS`, `FSBS`, `HTAB`, `FTAB` (ou `SBS`, `TAB`, `OU`), séparés par `.`, `_`, `-` ou espace. Sans ce marquage, la photo est 2D.

## Visionneuse

| Mode | Usage |
|---|---|
| 2D | œil gauche seul ; une photo 2D est dupliquée sur les deux yeux dans les modes 3D |
| Côte à côte / Dessus-dessous | téléviseurs 3D, casques VR (chaque vue est écrasée de moitié) |
| Vision parallèle | deux vues non déformées |
| Anaglyphe rouge/cyan, vert/magenta, ambre/bleu | lunettes anaglyphes (voir « Réglage des couleurs ») |

Le bouton **Réglages** ouvre une boîte avec le mode d'affichage, « Inverser les yeux » (pour les paires croisées) et, pour les anaglyphes, le réglage des couleurs. Les choix sont mémorisés dans le navigateur.

Raccourcis (actifs seulement dans la visionneuse) : `←` `→` photo précédente/suivante, `Début` `Fin`, `Espace` lecture/pause du diaporama, `+` / `-` vitesse du diaporama (niveau 1 à 8, soit une photo toutes les 30 s à 1 s ; niveau 5 = 5 s par défaut), `F` plein écran, `M` mode suivant, `Échap` fermer.

La barre de contrôles se masque après 5 s sans mouvement de souris.

### Réglage des couleurs des anaglyphes

Le préréglage par défaut (rouge/cyan **Dubois**) est un bon compromis, mais il suppose des primaires d'écran et des filtres de lunettes « typiques » : sur un autre écran ou avec d'autres lunettes, on voit un peu de rouge ou de cyan en double (fantôme). Pour le papier, les préréglages fixes suffisent ; pour un écran, mieux vaut un réglage personnel.

Dans **Réglages ▸ Calibrer à partir de ce réglage…**, un motif de test envoie un carré clair à un seul œil. Vous le regardez avec l'autre œil seulement, et réglez jusqu'à ce qu'il ne reste aucun résidu :

- **Suppression du fantôme** (un curseur par œil) : retranche du canal de l'œil une fraction de la luminance de l'autre image ;
- **Intensité** de chaque œil : réduit la fuite à la source ;
- **Saturation** : de la couleur au noir et blanc, pour réduire la rivalité rétinienne.

Le réglage est créé à partir du préréglage sélectionné (rouge/cyan, vert/magenta ou ambre/bleu), nommé, enregistré dans le navigateur (`localStorage`) et proposé dans un second menu « Mes réglages ». Il peut être exporté et importé en fichier JSON pour être copié sur un autre appareil ; un fichier importé est validé et borné.

Le calcul est exact : la photo entière est dessinée une fois, un seul filtre SVG décale la vue droite sur la vue gauche et applique les matrices, dont les coefficients négatifs (Dubois) sont soustraits avant l'unique écrêtage final. Il n'y a ni canvas ni mode de fusion CSS.

## Accessibilité

- La visionneuse est un `<div role="dialog" aria-modal="true">` : un `<dialog>` natif ne peut pas passer en plein écran (Chrome le refuse). Le reste de la page est rendu inerte, le focus est piégé, `Échap` ferme et le focus revient sur la vignette d'origine. Les boîtes « Réglages » et « Calibrage » sont, elles, de vrais `<dialog>` modaux.
- Motif carrousel APG : les annonces `aria-live` sont coupées pendant le diaporama ; les changements de réglage sont annoncés par une région `role="status"`.
- Dérogations assumées à « contrôles visibles 5 s après mouvement de souris » : ils restent visibles tant que le focus clavier est dedans et réapparaissent à toute touche, et restent joignables par Tab quand ils sont masqués. Le diaporama est à l'arrêt par défaut et se met en pause à l'ouverture des réglages.
- Curseurs de calibrage avec valeur lisible (`aria-valuetext`), `prefers-reduced-motion`, `forced-colors`, thèmes clair/sombre ; audit axe-core sans violation sur la page, la visionneuse, les réglages et le calibrage.

## Sécurité

CSP stricte (`default-src 'none'`, scripts et styles `'self'`), protection contre la traversée de chemins et les liens symboliques sortants, JSON embarqué échappé.

## Tests

```
php tests/run.php                      # bibliothèque PHP
node --test tests/js/layout.test.mjs   # géométrie stéréo
python3 tests/e2e/run.py               # Playwright + Chrome : modes, pixels des anaglyphes, calibrage, clavier (option --axe)
```

## Limites

Photos seulement (pas de vidéo), pas de MPO/.jps, vignettes GD uniquement (pas d'Imagick), orientation EXIF lue pour les JPEG (photos de téléphone prises en portrait : vignettes et dimensions), HEIC non géré. Le calibrage se fait à l'œil nu : il corrige les couleurs, pas la profondeur.

## Licence

MIT.
