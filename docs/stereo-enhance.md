# stereo-enhance/1 : recette d'amélioration d'une photo stéréo

Une **recette** décrit, sous forme de JSON, les corrections que le programme de visionnage est invité à appliquer *à l'affichage*. Le fichier image n'est jamais modifié. Ce n'est pas une norme : c'est un format simple, documenté, pensé pour que d'autres visionneuses puissent l'implémenter.

```json
{
  "schema": "stereo-enhance/1",
  "steps": [
    { "op": "eye-balance", "maxGain": 1.2 },
    { "op": "levels", "low": 0.005, "high": 0.998, "maxBlack": 0.2, "minWhite": 0.7 },
    { "op": "saturation", "amount": 1.25 },
    { "op": "sharpen", "radius": 1.6, "amount": 0.8, "threshold": 0.015 }
  ]
}
```

## Règles

- Les étapes s'appliquent **dans l'ordre**, sur les pixels sRGB.
- Une étape inconnue, ou dont un paramètre est invalide, est **ignorée** ; une recette de schéma majeur inconnu (`stereo-enhance/2`) est ignorée en entier.
- Les valeurs qui dépendent de la photo (niveaux, équilibre des yeux) ne sont **pas** écrites dans la recette : la visionneuse les calcule, **sur les deux vues ensemble**, pour ne jamais désaccorder la stéréo.
- Si la photo est déjà corrigée, ne pas l'indiquer par une recette (l'absence de recette suffit).

## Étapes

| op | paramètres | effet |
|---|---|---|
| `eye-balance` | `maxGain` (1–2, déf. 1,2) | gain par canal sur la vue droite pour que sa moyenne égale celle de la vue gauche ; sans effet sur une photo 2D |
| `levels` | `low`, `high` (centiles de luminance), `maxBlack`, `minWhite` (fractions de 255) | point noir et point blanc estimés sur les deux vues ; le noir ne dépasse pas `maxBlack`, le blanc ne descend pas sous `minWhite` ; étirement linéaire identique sur les trois canaux |
| `saturation` | `amount` (déf. 1) | chroma × `amount` autour de la luminance Rec. 601, progressivement annulé dans les hautes lumières (luminance 217 → 255) |
| `sharpen` | `radius` (px affichés), `amount`, `threshold` (0–1) | masque flou sur la luminance, **par vue** ; le flou est anisotrope : un format demi-largeur (HSBS) est deux fois plus fin en largeur ; les différences sous `threshold` ne sont pas renforcées |

## Où la recette vient

1. Plus tard : un bloc XMP dans le fichier (espace de noms propre), écrit par dcim-import *après* vérification et indexation de la photo, sans toucher aux pixels.
2. Plus tard : un profil par appareil (fabricant + modèle de l'EXIF).
3. Aujourd'hui : la recette par défaut de `assets/stereo-enhance.js` (mesurée sur un appareil 3D ancien : noirs relevés, couleurs ternes, flou), appliquée quand la case « Améliorer les photos » est cochée dans les réglages.

Implémentation de référence : `assets/stereo-enhance.js` (aucune dépendance au DOM, testée avec Node).
