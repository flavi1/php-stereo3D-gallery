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
| Rouge/cyan (Dubois, couleur, gris), vert/magenta | lunettes anaglyphes |

Une case « Inverser les yeux » corrige les paires croisées. Le choix est mémorisé dans le navigateur.

Raccourcis (actifs seulement dans la visionneuse) : `←` `→` photo précédente/suivante, `Début` `Fin`, `Espace` lecture/pause du diaporama, `+` / `-` vitesse du diaporama (niveau 1 à 8, soit une photo toutes les 30 s à 1 s ; niveau 5 = 5 s par défaut), `F` plein écran, `Échap` fermer.

La barre de contrôles se masque après 5 s sans mouvement de souris.

## Accessibilité

- Visionneuse en `<dialog>` modal : focus piégé, rendu au déclencheur à la fermeture.
- Motif carrousel APG : les annonces `aria-live` sont coupées pendant le diaporama ; les changements de réglage sont annoncés par une région `role="status"`.
- Dérogations assumées à « contrôles visibles 5 s après mouvement de souris » : ils restent visibles tant que le focus clavier est dedans et réapparaissent à toute touche. Le diaporama est à l'arrêt par défaut.
- `prefers-reduced-motion`, `forced-colors`, thèmes clair/sombre ; audit axe-core sans violation.

## Sécurité

CSP stricte (`default-src 'none'`, scripts et styles `'self'`), protection contre la traversée de chemins et les liens symboliques sortants, JSON embarqué échappé.

## Tests

```
php tests/run.php                      # bibliothèque PHP
node --test tests/js/layout.test.mjs   # géométrie stéréo
python3 tests/e2e/run.py               # Playwright + Chrome (option --axe)
```

## Limites

Photos seulement (pas de vidéo), pas de MPO/.jps, vignettes GD uniquement (pas d'Imagick), orientation EXIF ignorée. L'anaglyphe SVG est une approximation de Dubois (valeurs négatives écrêtées par œil).

## Licence

MIT.
