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

**Mode d'affichage par l'adresse.** `?viewmode=<mode>` choisit le mode à l'ouverture de la visionneuse, et devient le réglage enregistré pour cet utilisateur (dans son navigateur) : `2d`, `sbs`, `tab`, `parallel`, `ana-rc` (rouge/cyan), `ana-gm` (vert/magenta), `ana-ab` (ambre/bleu). Exemple : `https://exemple.org/?viewmode=ana-rc` ; il se combine aux autres paramètres (`?dir=2026/12/02&viewmode=ana-rc`, `?show=mon-diaporama&viewmode=ana-rc`). Un identifiant inconnu est ignoré.

**Téléphone et tablette.** Un toucher bref sur l'image masque les contrôles (comme un clic), le suivant les ramène ; un balayage horizontal change de photo (gauche : suivante, droite : précédente ; une secousse rapide suffit). Le glisser fonctionne aussi à la souris sur l'image. En paysage, la visionneuse passe en plein écran, en portrait elle en sort (comme une vidéo YouTube) ; si le navigateur refuse le plein écran sans geste de l'utilisateur, il est lancé au toucher suivant. Une vidéo à l'arrêt porte un grand symbole ▶ au centre pour la distinguer d'une image.

Raccourcis (actifs seulement dans la visionneuse) : `←` `→` photo précédente/suivante, `Début` `Fin`, `Espace` lecture/pause du diaporama, `+` / `-` vitesse du diaporama (niveau 1 à 8, soit une photo toutes les 30 s à 1 s ; niveau 5 = 5 s par défaut), `F` plein écran, `M` mode suivant, `H` masquer/afficher les contrôles (comme un clic sur l'image), double-clic sur l'image : plein écran (souris), `Échap` fermer. Dans la grille (éditeur), `Espace` sur une vignette la coche ou la décoche, `Maj` + `Espace` étend la sélection, `Entrée` l'ouvre.

La barre de contrôles se masque après 5 s sans mouvement de souris.

### Convergence (anaglyphes)

Les photos prises avec deux objectifs parallèles mettent tout le sujet « devant » l'écran : il porte une frange rouge et une frange cyan et se fond mal. Comme dans tout logiciel d'anaglyphes, il faut caler le sujet à la profondeur de l'écran en décalant une vue par rapport à l'autre. **Réglages ▸ Convergence** (ou les touches `[` et `]`, par pas de 0,25 %, ± 6 % de la largeur d'une vue, mémorisé par le navigateur ; **2,3 % par défaut**, le bouton de remise à zéro y revient) décale la vue droite et rogne les bords sans recouvrement. On règle jusqu'à ce que le sujet principal n'ait presque plus de bord coloré.

### Chargement et contrôles

La photo demandée est chargée en priorité : les préchargements des voisines sont abandonnés, et `bin/stereo3d-gallery` lance le serveur PHP avec 4 processus (`PHP_CLI_SERVER_WORKERS`) pour qu'une vignette lente ne la bloque pas. Pendant le chargement, une animation remplace la photo précédente (immobile si `prefers-reduced-motion`). Les contrôles n'apparaissent qu'au mouvement de la souris ou au focus clavier (`Tab`), jamais à une flèche ; un clic sur l'image les masque aussitôt.

### Réglage des couleurs des anaglyphes

Le préréglage par défaut (rouge/cyan **calibré**) est une base « lentilles » (`#ff2d2d` / `#2dd2ff`) avec la vue droite atténuée (× 0,84), un léger piédestal (0,07) et la soustraction entre les yeux activée, réglages retenus sur un écran de référence. Le préréglage **Dubois** reste disponible : c'est un bon compromis, mais il suppose des primaires d'écran et des filtres de lunettes « typiques » : sur un autre écran ou avec d'autres lunettes, on voit un peu de rouge ou de cyan en double (fantôme). Pour le papier, les préréglages fixes suffisent ; pour un écran, mieux vaut un réglage personnel.

Le préréglage **Rouge/cyan anti-fantôme** vise les lunettes dont la lentille rouge laisse passer du vert et du bleu de l'écran (cas fréquent avec des lunettes en carton devant un écran LCD, où le « rouge fantôme » domine). Deux leviers agissent ensemble : le rouge de l'œil gauche est relevé (noirs à 0,164 en sRGB, luminance × 0,88), donc la fuite pèse moins devant lui, et le vert et le bleu de l'œil droit sont atténués (× 0,6), donc il y en a moins qui fuit (fuites mesurées sur un jeu de lunettes : environ 16 % du vert et 7 % du bleu à travers la lentille rouge). Sur une photo 3D réelle, la part de pixels où le fantôme dépasse la moitié du signal passe d'environ 33 % à 5 %. Le prix : une vue droite plus sombre et des noirs un peu laiteux. Ce n'est pas le préréglage par défaut.

### Rendu SVG ou canvas

**Réglages ▸ Rendu des anaglyphes** (visible pour les modes anaglyphes) choisit entre deux moteurs, mémorisés dans le navigateur :

- **SVG** (par défaut) : un filtre du navigateur applique les matrices, rapide et utilisable aussi pour les vidéos ;
- **Canvas** : chaque vue est dessinée à la taille de l'écran (limitée à 4 Mpx, puis agrandie), puis mélangée pixel par pixel en JavaScript (environ 0,1 à 0,2 s en 1080p ; le changement de réglage de couleur ne refait que le mélange). Les matrices donnent les mêmes pixels qu'en SVG. Ce moteur permet des préréglages que le filtre ne sait pas faire, comme **Rouge/cyan adaptatif** : le rouge de l'œil gauche reprend la luminance de la vue gauche, et le vert et le bleu de l'œil droit sont atténués, en lumière linéaire, après un relèvement des noirs du rouge (0,12) et une atténuation de 25 % du vert et du bleu, seulement là où leur fuite à travers la lentille rouge dépasserait 25 % de la luminosité du rouge (sans descendre sous 10 % de l'image d'origine, avec un lissage de 6 px).

Chaque rendu a son propre préréglage choisi, et la liste des préréglages change (celui-ci n'existe qu'en canvas). Les réglages personnels fonctionnent avec les deux. Les vidéos restent en SVG, même quand le canvas est choisi.


Dans **Réglages ▸ Calibrer à partir de ce réglage…**, vous indiquez la **couleur de chaque lentille** (la teinte que prend un carré blanc vu à travers elle) avec deux sélecteurs de couleur. Les valeurs de départ sont celles de lunettes en carton (rouge/cyan, vert/magenta, ambre/bleu). Le programme calcule alors les matrices par moindres carrés dans l'espace XYZ, comme la méthode de Dubois, mais avec vos lentilles à la place de spectres mesurés : une lentille qui laisse passer un peu de l'autre couleur est compensée. Un motif de test envoie un carré clair à un seul œil ; vous le regardez avec l'autre œil et ajustez jusqu'à ce qu'il disparaisse :

- **Couleurs des lentilles** : ajouter à une lentille un peu de la teinte de l'autre augmente la correction du fantôme ;
- **Soustraire la lumière de l'autre œil** (case décochée par défaut) : correction avancée, qui retire de chaque œil ce que l'autre image lui laisse voir. Décochée, chaque œil est écrêté seul puis les deux sont additionnés, comme dans le protocole de Dubois et dans les premières versions ; cochée, le calcul est exact mais peut créer un fantôme en négatif si la couleur des lentilles ne correspond pas aux vôtres. Essayez avec et sans ;
- **Anti-fantômes** (avec la soustraction) : relève les noirs (idée de Sanftmann et Weiskopf, 2011) pour laisser de la marge aux soustractions de lumière, que l'écran ne peut pas faire sous zéro, au prix d'un peu de contraste ;
- **Intensité** de chaque œil, et **saturation** (de la couleur au noir et blanc, contre la rivalité rétinienne).

Le réglage est nommé, enregistré dans le navigateur (`localStorage`) et proposé dans un second menu « Mes réglages ». Il peut être exporté et importé en fichier JSON pour être copié sur un autre appareil ; un fichier importé est validé et borné.

Limites : les matrices sont appliquées aux valeurs sRGB telles quelles (Dubois les conçoit pour de la lumière linéaire). Le filtre SVG en espace linéaire écraserait les ombres, car ses résultats intermédiaires tiennent sur 8 bits (mesuré : 4 niveaux distincts au lieu de 28 dans les ombres). Le calibrage reste perceptuel et ne remplace pas une mesure au spectromètre.

La photo entière est dessinée une fois, un seul filtre SVG décale la vue droite sur la vue gauche et applique les matrices : chaque œil est écrêté seul puis additionné (Dubois), ou, avec la soustraction entre les yeux, les parties négatives sont retranchées avant l'unique écrêtage final. Il n'y a pas de mode de fusion CSS ; le canvas n'est utilisé que si on le demande (voir ci-dessous).

## Périodes, sélection et diaporamas

- **Dossier ou période.** `?dir=2026/11/30` affiche un dossier ; `?from=2026-11-01&to=2026-11-30` affiche toutes les photos de l'arborescence `AAAA/MM/JJ/` (celle de dcim-import) entre deux dates incluses, groupées par jour. Une seule borne suffit (« depuis », « jusqu'à »). Le panneau latéral permet de saisir la période puis de décocher des dates ; la page se recharge avec ces dates exclues. Plafond : 5000 photos (option `maxRangePhotos`).
- **Sélection et actions groupées.** Chaque vignette porte une case à cocher et un menu « ⋮ » (éditeur seulement). Maj + clic sélectionne une plage. Dès qu'une photo est cochée, une barre d'actions apparaît : *Créer un diaporama*, *Ajouter à…* (un diaporama existant, ou un nouveau), *Supprimer*, *Tout désélectionner*. La sélection est gardée par le navigateur (`sessionStorage`) : on peut la construire en changeant de dossier ou de période. Le menu « ⋮ » d'une vignette propose *Ajouter à un diaporama…*, *Télécharger* (l'original, jamais redimensionné) et *Supprimer le fichier…*. La visionneuse a aussi un bouton *Ajouter à un diaporama…* à côté de *Télécharger*.
- **Navigation par date.** Sur un dossier daté de la forme `AAAA/MM/JJ`, `AAAA/MM` ou `AAAA`, deux boutons mènent au jour (ou au mois, ou à l'année) précédent et suivant **qui contient au moins une photo ou vidéo** : les jours vides ou ne contenant que d'autres fichiers sont sautés, et le passage d'un mois ou d'une année à l'autre est automatique. Le bouton est absent s'il n'y a rien avant ou après. Les liens sont de vrais liens (`rel="prev"` / `rel="next"`), sans JavaScript.
- **Description des images (texte alternatif).** Le menu « ⋮ » d'une vignette (*Modifier la description…*) et le bouton *Description* de la visionneuse ouvrent une boîte de saisie (500 caractères au plus). Le texte est enregistré dans un fichier XMP **à côté de l'original** (`IMG.avif` → `IMG.avif.xmp`, propriété `dc:description`), comme le font darktable, digiKam ou Lightroom : tous les formats sont pris en charge et l'original n'est jamais réécrit. Il est lu par les lecteurs d'écran à la place du nom du fichier. À défaut de fichier `.xmp`, la galerie utilise une description déjà intégrée à l'image (paquet XMP `dc:description` dans les 256 premiers Ko du fichier, ou EXIF `ImageDescription` d'un JPEG). Texte alternatif final : `<description> · 8 décembre 2026, 15:58:48 · 3D` ; sans description : `8 décembre 2026, 15:58:48 · 3D` (ou le nom du fichier si la date est inconnue ; `· vidéo` pour une vidéo). Le fichier `.xmp` suit la photo dans `.trash/` ; un `.xmp` écrit par un autre logiciel est complété sans toucher à ses autres propriétés, et jamais écrasé s'il est illisible. Les descriptions sont mises en cache (`captions.json` dans le dossier de cache).
- **Suppression de fichiers.** Toujours après confirmation. Les fichiers ne sont pas effacés : ils sont déplacés dans `.trash/` à la racine de la galerie, avec leur chemin relatif (`.trash/2026/12/05/10_00_00.jpg`, suffixe « (2) » en cas de doublon). Les dossiers cachés sont ignorés par la galerie ; on récupère un fichier par FTP. Il n'y a pas de suppression définitive depuis l'interface. Les diaporamas qui contenaient un fichier supprimé l'ignorent.
- **Vidéos : durée et icône.** La durée s'affiche sur la vignette et dans la visionneuse avant la lecture (« 0:00 / 1:23 »). Le serveur la lit avec `ffprobe` ou, pour les MP4 / MOV, directement dans le fichier (boîte `moov`, sans `ffprobe`) ; à défaut le navigateur la lit dans les métadonnées. Les vidéos ont leur propre icône (cadre avec triangle, pause du même style) pour ne pas les confondre avec la lecture du diaporama (▶ seul). L'estimation de durée d'un diaporama à vitesse fixe vaut photos × vitesse + durée des vidéos ; à vitesse automatique, la durée des vidéos est retirée de l'audio avant de répartir le reste sur les photos.
- **Retirer depuis la visionneuse.** Dans l'éditeur d'un diaporama, le bouton « Retirer du diaporama » de la visionneuse enlève la photo affichée de la liste (le fichier n'est pas touché) et affiche sa voisine ; la notification propose « Annuler ». Raccourci : `Ctrl + Suppr` (`Ctrl + Retour arrière` sur Mac).
- **Filtrer la liste d'un diaporama.** En édition d'un diaporama, le panneau latéral ne sert plus à parcourir la bibliothèque (la sélection par période disparaît) : il filtre la liste, par type (*Photos* / *Vidéos*) et par relief (*2D* / *3D*), avec les compteurs. Rien n'est modifié ni enregistré ; les messages et lieux sont masqués tant qu'un filtre est actif, et *Monter* / *Descendre* / le glisser-déposer sautent par-dessus les lignes masquées.
- **Importer un fichier depuis le diaporama** (bouton *Importer un fichier…*, éditeur seulement). Pour remplacer une vidéo par son montage (OpenShot, etc.) : exportez le montage, cochez la ligne de l'ancienne vidéo (Ctrl + clic), cliquez *Importer un fichier…*. Le fichier est envoyé et rangé dans la bibliothèque comme le ferait dcim-import, `AAAA/MM/JJ/HH_MM_SS[_N][.3D.XXX].ext` (jamais d'écrasement : un compteur `_N` s'ajoute avant le suffixe 3D), puis inséré dans la liste. La boîte propose :
  - la **date et l'heure** : par défaut lues dans le fichier (EXIF d'une photo ; date de création d'une vidéo, convertie à l'heure du serveur), à défaut sa date de modification, ou saisies à la main. En remplacement, la date de la ligne remplacée est proposée d'office (le nouveau fichier prend alors le suffixe `_1` si la seconde est la même) ;
  - le **format** : d'après le nom du fichier (`.3D.HSBS`, `.3D.HTAB`…), ou imposé (2D, côte à côte, haut-bas ; demi ou pleine résolution) ; en remplacement, celui de la ligne remplacée est repris si le nom ne dit rien ;
  - la **position** dans la liste (numéro de ligne, par défaut après la ligne cochée ou à la fin), ou *Remplacer « … » dans ce diaporama* (l'ancien fichier reste dans la bibliothèque, sauf si l'on coche *Mettre aussi le fichier remplacé à la corbeille de la galerie*, qui le déplace dans `.trash/` comme *Supprimer le fichier*).
  Formats acceptés : `jpg`, `jpeg`, `png`, `webp`, `gif`, `avif`, `mp4`, `m4v`, `mov`, `webm`, `mkv` ; la signature du contenu est contrôlée. Taille maximale : option `mediaMaxBytes` (2 Gio par défaut), à accorder avec `post_max_size` de PHP ; un fichier refusé pour sa taille donne un message clair.
  *Régler la date d'un montage sous Linux* (facultatif : on peut aussi la saisir dans la boîte) :
  - date de modification du fichier, utilisée en dernier recours : `touch -d "2026-12-20 14:03:10" montage.mp4`, ou la même que l'original : `touch -r original.mp4 montage.mp4` ;
  - date de création d'une vidéo (lue avant la date de modification ; exprimée en UTC, le serveur la convertit à son heure locale) : `ffmpeg -i montage.mp4 -c copy -metadata creation_time="2026-12-20T13:03:10Z" montage-date.mp4`, ou reprise de l'original : `ffmpeg -i montage.mp4 -i original.mp4 -map 0 -map_metadata 1 -c copy montage-date.mp4` ;
  - date d'une photo : `exiftool "-AllDates=2026:12:20 14:03:10" photo.jpg` (heure locale, sans fuseau).
- **Messages, changements de lieu et tri par date.** Au-dessus de la liste d'un diaporama, trois boutons : *Ajouter un message* (titre, description facultative, durée en secondes, fond noir / blanc / clair / sombre), *Ajouter un changement de lieu* (lieu de départ et d'arrivée, durée, légende facultative affichée en bas de la carte : `"caption"`, 120 caractères au plus) et *Trier par date*. Un champ *Position dans la liste* permet de choisir la ligne qu'il prendra le nouvel élément (par défaut : après la ligne cochée, sinon à la fin). Le départ d'un changement de lieu reprend l'arrivée du précédent. Chaque lieu se cherche par son nom (le serveur interroge OpenStreetMap / Nominatim : il lui faut un accès HTTPS sortant ; option `geocoder` pour l'adapter) ou se saisit en latitude / longitude (virgule ou point décimal). La visionneuse affiche le message centré, ou un planisphère avec les deux points et le trajet jaune qui se trace en pointillé sur des terres vert foncé (sans animation si le système demande de réduire les animations). Le planisphère est intégré (`assets/world-map.js`, Natural Earth via le paquet npm `world-atlas`, domaine public) : aucune requête externe. Pour un petit trajet (vue de moins de 40°, par exemple Hà Tiên → Phú Quốc), la visionneuse charge en plus des tuiles de 30° × 30° tirées de Natural Earth au 1:10 millions (`assets/world/`, 72 fichiers, 3 Mo au total, chargés seulement pour les cellules visibles) ; le cadrage descend jusqu'à 0,8° de large. Le trajet est cadré dans la zone que les barres de commandes ne recouvrent pas, et la légende se place au-dessus d'elles ; en portrait, les textes sont dimensionnés d'après les deux côtés de l'écran pour rester lisibles sur mobile. En 3D, la carte est dupliquée pour chaque œil. Dans le fichier `.diaporama.json`, ce sont des objets à côté des chemins : `{"type":"message","title":"…","text":"…","seconds":6,"bg":"dark"}` et `{"type":"place","from":{"name":"Lyon","lat":45.76,"lon":4.83},"to":{…},"seconds":8}`. Le tri par date, après confirmation (et avec « Annuler »), ordonne les médias par chemin (`AAAA/MM/JJ/HH_MM_SS`) puis par date du fichier ; un message ou un lieu reste collé à la photo qui le précède. Les messages et lieux ne sont ni téléchargeables ni légendables ; leur durée compte comme une durée fixe en vitesse synchronisée avec l'audio.
- **Vidéos 3D en sortie identique à la source.** Une vidéo 3D côte à côte affichée en mode « côte à côte » (ou haut/bas en « haut/bas »), sans inversion des yeux et quand l'image occupe toute la largeur (ou toute la hauteur) de l'écran, est lue telle quelle dans une seule balise vidéo : ni découpe ni synchronisation. Dans les autres cas (yeux inversés, bandes noires latérales, vision parallèle), chaque œil a sa vidéo, recalée en douceur par la vitesse de lecture ; l'anaglyphe n'en utilise qu'une, filtrée.
- **Musique.** À vitesse fixe, la liste audio recommence quand elle se termine avant les photos, et continue indéfiniment si « Lecture en boucle » est cochée ; sans boucle, la musique s'arrête avec le diaporama. À vitesse synchronisée avec l'audio sans boucle, la musique ne recommence pas après le dernier morceau.
- **En-tête et mise en page.** L'en-tête (titre, fil d'Ariane, langue, ⚙ paramètres en icône, mode éditeur / déconnexion) reste collé en haut au défilement ; sur un petit écran il se compacte (fil d'Ariane sur une ligne). Dans la liste de lecture, la barre *Lancer le diaporama* / *Supprimer le diaporama* et les réglages restent collés sous l'en-tête (sur petit écran, seule la barre de boutons). Une flèche ronde en bas à droite ramène en haut de page. La mise à jour de la galerie (`git pull`) est dans les paramètres (⚙).
- **Filtres.** Le panneau latéral propose *Photos* / *Vidéos* et *2D* / *3D* (avec le nombre de médias de chaque type). Ils ne changent que l'affichage : la visionneuse ne parcourt que les médias affichés, « Tout sélectionner » ne prend que les vignettes visibles et une sélection déjà faite est conservée, ce qui permet de la construire filtre après filtre. Les filtres ne sont pas mémorisés d'une page à l'autre.
- **Un diaporama est une liste de lecture.** `<titre>.diaporama.json` à côté de `index.php` (ou dans `slideshowDir`) ; `?show=<identifiant>` ouvre l'éditeur de liste (visiteurs : la grille). Dans la liste des diaporamas, le bouton *Dupliquer* crée « <titre> (copie) » avec les mêmes photos, la même vitesse et la même liste audio. Pour chaque ligne : poignée de glisser-déposer (souris et tactile), boutons *Monter* / *Descendre*, bouton *Retirer* (sans icône de corbeille et sans rouge, pour ne pas le confondre avec la suppression du fichier ; un message permet d'annuler). Au clavier, Alt + ↑ / ↓ sur la poignée. Sélection multiple : Maj + clic (plage) ou Ctrl/⌘ + clic (une à une) sur les poignées ou sur le fond des lignes ; glisser une ligne sélectionnée déplace toute la sélection (Alt + ↑ / ↓ aussi ; Ctrl + Espace ou Maj + Espace au clavier ; Échap efface la sélection ; clic sur une ligne non modifiée sans touche : désélection). Pas encore de sélection multiple au tactile. Les lecteurs d'écran entendent « <nom> monté / descendu ». Les changements sont enregistrés automatiquement ; si le fichier a été modifié ailleurs entre-temps, l'enregistrement s'arrête et la page demande de se recharger. Format :

  ```json
  {"format": "stereo3d-gallery-slideshow", "version": 1, "title": "Vacances", "created": "2026-12-02T10:41:00+01:00",
   "updated": "2026-12-03T09:12:00+01:00", "interval": 5,
   "photos": ["2026/11/30/10_00_00.3D.HSBS.jpg"]}
  ```

  Ni mode d'affichage ni format stéréo : la personne qui lit choisit 2D, 3D ou anaglyphe, et le format de chaque photo est détecté à partir de son nom. Les chemins sont relatifs, sans `..` ni segment caché ; les photos disparues sont ignorées à la lecture.
- **Liste visible de tous.** Les diaporamas enregistrés sont listés dans le panneau latéral pour les visiteurs aussi ; *Copier le lien* est proposé à tous et ajoute `&viewmode=` avec le mode d'affichage de la personne qui copie (2d, sbs, ana-rc…). Dupliquer et supprimer restent réservés à l'éditeur.
- **Écran allumé.** Pendant la lecture d'un diaporama ou d'une vidéo, la visionneuse demande au navigateur de ne pas mettre l'écran en veille (API Screen Wake Lock, quand le navigateur la propose ; en HTTPS ou en local). Le verrou est rendu à la pause et à la fermeture.
- **Lecture en boucle.** Case cochée par défaut (`"loop": true`) ; décochée, le diaporama s'arrête sur la dernière photo au lieu de recommencer (changer de photo à la main reste possible, et boucle). La case est dans l'éditeur du diaporama et dans la boîte « Créer un diaporama » ; le *Réglage* de la visionneuse la change pour la lecture en cours seulement. Chaque photo de la liste a un bouton *Lire à partir d'ici*.
- **Vitesse.** De 1 à 30 s par photo, ou **Automatique** (`"interval": 0`) : la durée totale de la liste audio est répartie sur les photos, de sorte que la dernière photo s'affiche à la fin du dernier morceau. La durée est mesurée par le navigateur ; sans audio, 5 s. Les vidéos étant lues jusqu'au bout, leur durée est d'abord retirée de celle de l'audio ; le reste est réparti sur les photos fixes (minimum 1 s).
- **Fond sonore.**
  - *Diaporama enregistré* : si un fichier `<titre>.m3u` (même identifiant que le diaporama) se trouve à côté de `<titre>.diaporama.json`, ses morceaux sont lus en boucle pendant le diaporama. L'éditeur le modifie dans l'onglet **Audio** de la liste de lecture (même ergonomie que les photos) : ajout d'un son déjà présent dans la galerie, ou **téléversement** (`mp3`, `ogg`, `opus`, `flac`, `wav`, `m4a`, `aac`, rangé dans `audio/` sans jamais écraser un fichier ; taille maximale 50 Mo, option `audioMaxBytes`, à accorder avec `upload_max_filesize` et `post_max_size` de PHP). Les adresses déjà présentes dans le `.m3u` sont conservées.
  - Un bouton haut-parleur de la barre du bas ouvre un petit panneau : titre et position de la piste, piste précédente / suivante, pause, arrêt (retour au début), coupure du son et volume. La touche `A` coupe ou rétablit le son ; `Échap` referme d'abord le panneau. La coupure du son et le volume sont mémorisés par le navigateur ; la pause et l'arrêt ne valent que pour la visite en cours. Sur téléphone, le curseur de volume est masqué (le volume se règle avec les touches de l'appareil). **Quand une playlist existe, les vidéos sont muettes** et la musique continue pendant leur lecture.
  - Chemins acceptés dans le `.m3u` (sons `mp3`, `ogg`, `opus`, `flac`, `wav`, `m4a`, `aac`) : relatifs au `.m3u` et situés dans la galerie ; adresses du **même site** (`/musique/a.mp3`, `https://ce-site/…`) ; adresses d'**autres sites** seulement si elles figurent dans l'option `musicOrigins` (`['https://musique.example']`, ajoutée à la CSP `media-src`) ; fichiers **de l'ordinateur** (`~/Musique/a.mp3`, chemins absolus, `../`) uniquement en local (option `localMusic`, activée par l'utilitaire en ligne de commande), servis par des adresses signées (HMAC) qui ne donnent accès qu'aux fichiers son listés. Le reste est ignoré.
- **AVIF.** Les photos `.avif` sont lues comme les JPEG (les noms `….3D.HSBS.avif` indiquent le format stéréo). Les navigateurs récents les affichent ; pour les vignettes, PHP utilise GD s'il sait lire l'AVIF, sinon `ffmpeg` décode l'image (une vignette d'attente est dessinée si aucun des deux n'est disponible).
- **Vidéos.** `mp4`, `m4v`, `mov`, `webm` (VP9 + Opus) et `mkv` copiés dans `AAAA/MM/JJ/` apparaissent avec les photos (badge ▶ et durée). Avec `ffmpeg` et `ffprobe` dans le `PATH` (ou `STEREO3D_FFMPEG_DIR`), la vignette est extraite de la vidéo, mise en cache comme les autres ; sans eux, une vignette d'attente est dessinée. Les noms `….3D.HSBS.mp4`, `….3D.HTAB.mp4`… indiquent le format stéréo. Dans la visionneuse, lecture/pause, barre de position, en diaporama, la vidéo est lue jusqu'au bout (pas de minuterie de photo) avant de passer à la suivante ; en 3D, deux vidéos synchronisées (une par œil). Les navigateurs ne lisent pas tous les codecs (H.265 notamment) : la vignette reste visible, la lecture peut échouer.
- **Index.** Les dimensions et durées lues dans les fichiers (surtout `ffprobe`) sont gardées dans `index.sqlite` du dossier de cache (clé : chemin, date, taille). Le parcours d'un jour ou d'une période n'ouvre donc plus chaque fichier ; seule la première vignette de chaque photo coûte du calcul. Extension `pdo_sqlite` requise, sinon la galerie fonctionne sans index.
- **Langues.** Anglais, français, khmer, vietnamien (`src/lang/*.json`), sélecteur en haut à droite. Ordre : `?lang=` (mémorisé dans le cookie `s3d_lang`), cookie, en-tête `Accept-Language` du navigateur, puis anglais. Les traductions khmère et vietnamienne gagneraient à être relues par une personne dont c'est la langue.
- **Télécharger** la photo affichée : bouton dans les contrôles de la visionneuse. Un menu à côté propose le fichier **original** (nommé `AAAA-MM-JJ_HH_MM_SS….ext`) ou un **rendu** dans l'un des modes d'affichage (2D, SBS, TAB, côte à côte sans déformation, anaglyphes avec le réglage couleur courant, convergence et inversion comprises), calculé dans le navigateur et enregistré en JPEG pleine résolution (`….ana-rc.jpg`, `….3D.FSBS.jpg`…). Par défaut, le menu suit le mode affiché ; quand le rendu serait identique à la source (SBS sur une source SBS, image 2D), c'est l'original qui est téléchargé. Les vidéos se téléchargent telles quelles.

### Tailles des images (vignettes et vues)

Le serveur fabrique et met en cache **deux tailles seulement**, réglables en mode éditeur (bouton « Paramètres » de l’en-tête, à côté de « Mettre à jour la galerie ») :

| Profil | Par défaut | Bornes |
|---|---|---|
| Vignettes | 480 × 360, qualité 80 | 96–1024 px, qualité 40–95 |
| Vues de la visionneuse | 2560 × 1440, qualité 82 | 640–4096 px, qualité 40–95 |

Chaque profil est une **boîte « contenir »** : le rapport d'aspect est conservé, il n'y a ni agrandissement ni recadrage (recadrer couperait une partie d'une paire stéréo). Les JPEG sont progressifs, l'orientation EXIF est appliquée, et les photos déjà plus petites que la boîte sont servies telles quelles. Les valeurs sont enregistrées dans `.image-profiles.json` (dossier de cache) ; « Vider le cache » supprime les fichiers fabriqués.

Protection contre le déni de service : aucune adresse n'accepte de dimension (`?thumb=` et `?view=` ne prennent que le chemin de la photo), donc au plus deux fichiers en cache par photo ; une seule fabrication à la fois par fichier (verrou) ; sources trop grandes refusées ; valeurs de l'éditeur plafonnées côté serveur.

**Le téléchargement donne toujours l'original en pleine taille**, y compris les rendus (anaglyphe, côte à côte…), calculés à partir du fichier d'origine et non de la vue réduite.

Si le serveur ne sait pas fabriquer une vignette (AVIF sans décodeur GD ni ffmpeg, vidéo sans ffmpeg), le navigateur affiche l'original, ou la première image de la vidéo ; le panneau de l'éditeur liste les capacités du serveur (GD, JPEG, PNG, WebP, AVIF, ffmpeg).

### Mise à jour depuis la galerie

Avec l'option `'libDir' => $lib` dans `index.php` (déjà présente dans `dist/index.php`), l'éditeur connecté voit le bouton **Mettre à jour la galerie**, qui lance `git pull --ff-only` dans le dossier de la bibliothèque et affiche le résultat. Il faut que `git` soit installé, que le dossier de la bibliothèque soit un dépôt cloné (pas une archive) et que l'utilisateur du serveur web puisse y écrire ; si git signale une « propriété douteuse », exécutez en ligne de commande `git config --global --add safe.directory /chemin/vers/php-stereo3d-gallery` pour cet utilisateur. Les fonctions `proc_open` ne doivent pas être désactivées dans `php.ini`.

### Éditeur et visiteur

| | Visiteur | Éditeur |
|---|---|---|
| Parcourir dossiers et périodes, lire, télécharger | oui | oui |
| Ouvrir un diaporama par son lien, copier son lien | oui | oui |
| Voir la liste des diaporamas | non (on y accède par le lien) | oui |
| Créer, modifier, réordonner, supprimer (diaporamas et fichiers), téléverser un son | non (403) | oui |

Le rôle est décidé dans `index.php`, par l'option `editor` : un objet `Editor` (connexion par mot de passe, session PHP : `php -r 'echo password_hash("…", PASSWORD_DEFAULT);'`, puis variable `STEREO3D_EDITOR_HASH` ou `$editorHash`), ou, pour un CMS (Grav, WordPress…), une fonction qui répond « l'utilisateur est connecté et autorisé » : `'editor' => fn () => utilisateur_est_admin()`. Sans option, tout le monde est visiteur.

En local, `bin/stereo3d-gallery` rend toujours éditeur, mais seulement sur une adresse de bouclage : avec `--host=0.0.0.0` le serveur est en lecture seule. Le partage par lien n'est pas proposé en local (`share => false`). Les écritures exigent `Content-Type: application/json`, l'en-tête `X-Stereo3D: 1` et une origine identique, ce qui interdit les envois depuis un autre site.

Passer d'une photo à l'autre par glissement fait suivre le doigt à l'image, qui revient en place si le geste est abandonné ; la suivante entre par le côté (CSS pur, désactivé avec `prefers-reduced-motion`). Cet effet n'accompagne que le geste du doigt : jamais les flèches, les boutons ni la lecture automatique. « Télécharger » est un bouton double : le lien, et une flèche (un `<select>` natif transparent posé dessus, nommé « Format du téléchargement ») pour choisir le format.

## Accessibilité

- La visionneuse est un `<div role="dialog" aria-modal="true">` : un `<dialog>` natif ne peut pas passer en plein écran (Chrome le refuse). Le reste de la page est rendu inerte, le focus est piégé, `Échap` ferme et le focus revient sur la vignette d'origine. Les boîtes « Réglages » et « Calibrage » sont, elles, de vrais `<dialog>` modaux.
- Motif carrousel APG : les annonces `aria-live` sont coupées pendant le diaporama ; les changements de réglage sont annoncés par une région `role="status"`.
- Dérogations assumées à « contrôles visibles 5 s après mouvement de souris » : ils restent visibles tant que le focus clavier est dedans et réapparaissent à toute touche, et restent joignables par Tab quand ils sont masqués. Le diaporama est à l'arrêt par défaut et se met en pause à l'ouverture des réglages.
- Curseurs de calibrage avec valeur lisible (`aria-valuetext`), `prefers-reduced-motion`, `forced-colors`, thèmes clair/sombre ; audit axe-core sans violation sur la page, la visionneuse, les réglages et le calibrage.

## Sécurité

CSP stricte (`default-src 'none'`, scripts et styles `'self'`, requêtes et formulaires limités au même site), protection contre la traversée de chemins et les liens symboliques sortants, JSON embarqué échappé.

## Tests

```
php tests/run.php                      # bibliothèque PHP (ffmpeg requis pour les tests vidéo)
node --test tests/js/layout.test.mjs   # géométrie stéréo
python3 tests/e2e/run.py               # Playwright + Chrome : modes, pixels des anaglyphes, calibrage, clavier, sélection et diaporamas, connexion éditeur (option --axe)
```

## Limites

Pas de MPO/.jps, vignettes d'images en GD uniquement (pas d'Imagick), vignettes de vidéos par ffmpeg, orientation EXIF lue pour les JPEG (photos de téléphone prises en portrait : vignettes et dimensions), HEIC non géré. Le calibrage se fait à l'œil nu : il corrige les couleurs, pas la profondeur.

## Licence

MIT.

## Icônes

L'interface de l'éditeur utilise des icônes de [Tabler Icons](https://tabler.io/icons) (licence MIT), intégrées sous forme de sprite SVG dans la page. Le style de l'éditeur est dans `assets/ui.css` (séparé de `assets/viewer.css`) ; ses scripts sont `assets/ui-core.js` (boîtes de dialogue, menus, messages), `assets/selection.js` et `assets/playlist.js`, chargés uniquement pour l'éditeur.
