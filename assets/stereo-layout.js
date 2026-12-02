/*
 * Mathématiques de mise en page stéréo, sans DOM (testables avec Node).
 *
 * Vocabulaire
 *  - disposition source : '2d' | 'hsbs' | 'fsbs' | 'htab' | 'ftab' (voir StereoLayout.php)
 *  - mode d'affichage   : '2d' | 'sbs' | 'tab' | 'parallel' | 'ana-*'
 *  - « half » : chaque vue est écrasée de moitié dans la source (format des TV 3D)
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.Stereo3DLayout = factory();
    }
})(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    /**
     * Rectangles des deux vues dans l'image source et rapport d'aspect *réel* d'une vue.
     * Une source 2D donne la même image aux deux yeux.
     */
    function eyeRects(layout, w, h) {
        var hw = w / 2;
        var hh = h / 2;
        switch (layout) {
            case 'hsbs':
                return { left: r(0, 0, hw, h), right: r(hw, 0, hw, h), aspect: w / h };
            case 'fsbs':
                return { left: r(0, 0, hw, h), right: r(hw, 0, hw, h), aspect: hw / h };
            case 'htab':
                return { left: r(0, 0, w, hh), right: r(0, hh, w, hh), aspect: w / h };
            case 'ftab':
                return { left: r(0, 0, w, hh), right: r(0, hh, w, hh), aspect: w / hh };
            default:
                return { left: r(0, 0, w, h), right: r(0, 0, w, h), aspect: w / h };
        }
    }

    function r(x, y, w, h) {
        return { x: x, y: y, w: w, h: h };
    }

    /** Plus grand rectangle d'un rapport d'aspect donné, centré dans vw × vh. */
    function contain(aspect, vw, vh) {
        var w = vw;
        var h = w / aspect;
        if (h > vh) {
            h = vh;
            w = h * aspect;
        }
        return r((vw - w) / 2, (vh - h) / 2, w, h);
    }

    /**
     * Rectangles de destination (en pixels de la fenêtre) des vues gauche et droite.
     * `right` vaut null pour l'affichage 2D.
     *
     *  - sbs : le téléviseur étire chaque moitié de l'écran sur toute la largeur -> on écrase de moitié ;
     *  - tab : idem à la verticale ;
     *  - parallel : chaque vue dans sa moitié d'écran, sans déformation (casque, vision parallèle) ;
     *  - ana-* : les deux vues superposées (voir anaglyphGeometry) ;
     */
    function placeEyes(mode, aspect, vw, vh) {
        var f;
        switch (mode) {
            case 'sbs':
                f = contain(aspect, vw, vh);
                return {
                    left: r(f.x / 2, f.y, f.w / 2, f.h),
                    right: r(vw / 2 + f.x / 2, f.y, f.w / 2, f.h)
                };
            case 'tab':
                f = contain(aspect, vw, vh);
                return {
                    left: r(f.x, f.y / 2, f.w, f.h / 2),
                    right: r(f.x, vh / 2 + f.y / 2, f.w, f.h / 2)
                };
            case 'parallel':
                f = contain(aspect, vw / 2, vh);
                return { left: r(f.x, f.y, f.w, f.h), right: r(vw / 2 + f.x, f.y, f.w, f.h) };
            case '2d':
                return { left: contain(aspect, vw, vh), right: null };
            default:
                if (isAnaglyph(mode)) {
                    f = contain(aspect, vw, vh);
                    return { left: f, right: r(f.x, f.y, f.w, f.h) };
                }
                return { left: contain(aspect, vw, vh), right: null };
        }
    }

    // ------------------------------------------------------------------ anaglyphes

    /*
     * Un anaglyphe est la somme de deux images filtrées : sortie = M_gauche · G + M_droite · D,
     * écrêtée à [0, 1]. Les matrices (4 lignes RVBA × 5 colonnes, format feColorMatrix) de base
     * viennent de la littérature ; Dubois : « A new method for creating anaglyphs with minimal
     * retinal rivalry » (2001). Un profil ajoute des réglages par-dessus une base :
     *
     *  - gainL / gainR : intensité de chaque œil (réduit la fuite à la source) ;
     *  - ghostL / ghostR : suppression du fantôme. L'œil gauche (lentille rouge) voit un peu de
     *    l'image de droite ; on retranche donc de son canal une fraction de la luminance de
     *    l'image de droite (ghostL), et symétriquement (ghostR) ;
     *  - saturation : 1 = couleurs, 0 = noir et blanc (réduit la rivalité rétinienne).
     */
    var LUMA = [0.299, 0.587, 0.114];
    var ALPHA_ROW = [0, 0, 0, 1, 0];

    var BASES = {
        'rc-color': {
            family: 'rc',
            left: [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0]
        },
        'rc-gray': {
            family: 'rc',
            left: [0.299, 0.587, 0.114, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [0, 0, 0, 0, 0, 0.299, 0.587, 0.114, 0, 0, 0.299, 0.587, 0.114, 0, 0, 0, 0, 0, 1, 0]
        },
        'rc-dubois': {
            family: 'rc',
            left: [0.437, 0.449, 0.164, 0, 0, -0.062, -0.062, -0.024, 0, 0, -0.048, -0.05, -0.017, 0, 0, 0, 0, 0, 1, 0],
            right: [-0.011, -0.032, -0.007, 0, 0, 0.377, 0.761, 0.009, 0, 0, -0.026, -0.093, 1.234, 0, 0, 0, 0, 0, 1, 0]
        },
        'gm-color': {
            family: 'gm',
            left: [0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0]
        },
        // ambre (R + V) pour l'œil gauche, bleu (luminance) pour l'œil droit
        'ab-color': {
            family: 'ab',
            left: [1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0.299, 0.587, 0.114, 0, 0, 0, 0, 0, 1, 0]
        }
    };

    /** Familles d'anaglyphes = modes d'affichage « ana-<famille> ». */
    var FAMILIES = ['rc', 'gm', 'ab'];
    var PRESET_IDS = ['rc-dubois', 'rc-color', 'rc-gray', 'gm-color', 'ab-color'];
    var DEFAULT_PRESET = { rc: 'rc-dubois', gm: 'gm-color', ab: 'ab-color' };

    var LIMITS = { gain: [0.4, 1.6], ghost: [0, 0.6], saturation: [0, 1] };

    function clamp(v, lo, hi) { return Math.min(hi, Math.max(lo, v)); }

    function isAnaglyph(mode) {
        return typeof mode === 'string' && mode.indexOf('ana-') === 0 && FAMILIES.indexOf(mode.slice(4)) >= 0;
    }

    function familyOf(mode) { return isAnaglyph(mode) ? mode.slice(4) : null; }

    /** Profil sans aucun réglage : la base telle quelle. */
    function presetProfile(id) {
        if (!Object.prototype.hasOwnProperty.call(BASES, id)) { return null; }
        return {
            id: id, family: BASES[id].family, base: id,
            gainL: 1, gainR: 1, ghostL: 0, ghostR: 0, saturation: 1
        };
    }

    /**
     * Valide et borne un profil venant du stockage ou d'un fichier importé (donnée non fiable).
     * Retourne null s'il est inutilisable.
     */
    function normalizeProfile(raw) {
        if (!raw || typeof raw !== 'object') { return null; }
        if (typeof raw.id !== 'string' || !/^[\w-]{1,48}$/.test(raw.id)) { return null; }
        if (typeof raw.base !== 'string' || !Object.prototype.hasOwnProperty.call(BASES, raw.base)) { return null; }
        var num = function (v, def, lim) {
            return typeof v === 'number' && isFinite(v) ? clamp(v, lim[0], lim[1]) : def;
        };
        var name = typeof raw.name === 'string' ? raw.name.replace(/[\u0000-\u001f]/g, ' ').trim().slice(0, 40) : '';
        return {
            id: raw.id, name: name, family: BASES[raw.base].family, base: raw.base,
            gainL: num(raw.gainL, 1, LIMITS.gain), gainR: num(raw.gainR, 1, LIMITS.gain),
            ghostL: num(raw.ghostL, 0, LIMITS.ghost), ghostR: num(raw.ghostR, 0, LIMITS.ghost),
            saturation: num(raw.saturation, 1, LIMITS.saturation)
        };
    }

    function round5(v) { return Math.round(v * 1e5) / 1e5; }

    /** Matrices (20 coefficients chacune) de l'œil gauche et de l'œil droit pour un profil. */
    function buildMatrices(profile) {
        var base = BASES[profile.base];
        var s = profile.saturation;
        var out = {};
        var owner = [];
        for (var i = 0; i < 3; i++) {
            owner.push(rowWeight(base.left, i) >= rowWeight(base.right, i)); // ligne « gauche » ?
        }
        [['left', profile.gainL], ['right', profile.gainR]].forEach(function (pair) {
            var src = base[pair[0]];
            var gain = pair[1];
            var m = [];
            for (var row = 0; row < 3; row++) {
                var o = row * 5;
                for (var j = 0; j < 3; j++) {
                    // couleur désaturée c' = s·c + (1-s)·luma(c) ; coefficient sur c_j
                    var v = 0;
                    for (var k = 0; k < 3; k++) {
                        v += src[o + k] * ((k === j ? s : 0) + (1 - s) * LUMA[j]);
                    }
                    m.push(v * gain);
                }
                m.push(0, src[o + 4] * gain);
            }
            out[pair[0]] = m.concat(ALPHA_ROW);
        });
        for (var r = 0; r < 3; r++) {
            for (var c = 0; c < 3; c++) {
                if (owner[r]) {
                    out.right[r * 5 + c] -= profile.ghostL * LUMA[c];
                } else {
                    out.left[r * 5 + c] -= profile.ghostR * LUMA[c];
                }
            }
        }
        out.left = out.left.map(round5);
        out.right = out.right.map(round5);
        return out;
    }

    function rowWeight(m, row) {
        return Math.abs(m[row * 5]) + Math.abs(m[row * 5 + 1]) + Math.abs(m[row * 5 + 2]);
    }

    /**
     * Sépare une matrice en parties positive et négative, toutes deux à demi-échelle : un filtre
     * SVG écrête chaque résultat intermédiaire à [0, 1], et la ligne bleue de Dubois dépasse 1.
     * Le filtre recompose : sortie = 2·(P_g + P_d) − 2·(N_g + N_d).
     */
    function splitHalf(m) {
        var pos = [];
        var neg = [];
        for (var i = 0; i < 15; i++) {
            pos.push(round5(Math.max(m[i], 0) / 2));
            neg.push(round5(Math.max(-m[i], 0) / 2));
        }
        return { pos: pos.concat(ALPHA_ROW), neg: neg.concat(ALPHA_ROW) };
    }

    /** Pixel de sortie attendu (entrées et sorties dans [0, 1]) : référence mathématique exacte. */
    function mixPixel(matrices, left, right) {
        var out = [];
        for (var row = 0; row < 3; row++) {
            var v = matrices.left[row * 5 + 4] + matrices.right[row * 5 + 4];
            for (var k = 0; k < 3; k++) {
                v += matrices.left[row * 5 + k] * left[k] + matrices.right[row * 5 + k] * right[k];
            }
            out.push(clamp(v, 0, 1));
        }
        return out;
    }

    /** Même calcul, mais par la chaîne de primitives du filtre SVG (avec ses écrêtages intermédiaires). */
    function mixPixelFiltered(matrices, left, right) {
        var L = splitHalf(matrices.left);
        var R = splitHalf(matrices.right);
        var apply = function (m, c, row) {
            return clamp(m[row * 5] * c[0] + m[row * 5 + 1] * c[1] + m[row * 5 + 2] * c[2] + m[row * 5 + 4], 0, 1);
        };
        var out = [];
        for (var row = 0; row < 3; row++) {
            var p = clamp(apply(L.pos, left, row) + apply(R.pos, right, row), 0, 1);
            var n = clamp(apply(L.neg, left, row) + apply(R.neg, right, row), 0, 1);
            var nbar = clamp(1 - 2 * n, 0, 1);
            out.push(clamp(2 * p + nbar - 1, 0, 1));
        }
        return out;
    }

    /**
     * Géométrie du rendu anaglyphe en un seul filtre : la photo entière est dessinée à l'échelle
     * (image), le filtre décale la vue droite sur la vue gauche (shift), la sortie est rognée à
     * la zone de la vue gauche (clip). Tout est arrondi au pixel pour que le décalage soit net.
     */
    function anaglyphGeometry(rects, imgW, imgH, vw, vh, swap) {
        var f = contain(rects.aspect, vw, vh);
        var clip = r(Math.round(f.x), Math.round(f.y), Math.max(1, Math.round(f.w)), Math.max(1, Math.round(f.h)));
        var a = swap ? rects.right : rects.left;
        var b = swap ? rects.left : rects.right;
        var sx = clip.w / a.w;
        var sy = clip.h / a.h;
        var shift = { dx: -(b.x - a.x) * sx, dy: -(b.y - a.y) * sy };
        var image = r(clip.x - a.x * sx, clip.y - a.y * sy, imgW * sx, imgH * sy);
        // L'interpolation de l'image mélange la dernière colonne d'une vue avec la première de
        // l'autre : on rogne 1 px de chaque côté, sur l'axe où les deux vues se touchent.
        if (shift.dx !== 0 && clip.w > 4) { clip = r(clip.x + 1, clip.y, clip.w - 2, clip.h); }
        if (shift.dy !== 0 && clip.h > 4) { clip = r(clip.x, clip.y + 1, clip.w, clip.h - 2); }
        return { clip: clip, image: image, shift: shift };
    }

    /** Vitesses du diaporama (secondes entre deux photos). */
    var INTERVALS = [1, 2, 3, 5, 8, 12, 20, 30];
    var DEFAULT_INTERVAL_INDEX = 3;

    /** direction > 0 : plus lent (intervalle plus long) ; < 0 : plus rapide. Reste dans les bornes. */
    function stepInterval(index, direction) {
        return Math.min(INTERVALS.length - 1, Math.max(0, index + (direction > 0 ? 1 : -1)));
    }

    /** Index suivant avec bouclage optionnel ; reste sur place aux extrémités sans bouclage. */
    function wrapIndex(index, count, step, loop) {
        var next = index + step;
        if (loop) {
            return ((next % count) + count) % count;
        }
        return Math.min(count - 1, Math.max(0, next));
    }

    return {
        eyeRects: eyeRects,
        contain: contain,
        placeEyes: placeEyes,
        BASES: BASES,
        FAMILIES: FAMILIES,
        PRESET_IDS: PRESET_IDS,
        DEFAULT_PRESET: DEFAULT_PRESET,
        LIMITS: LIMITS,
        isAnaglyph: isAnaglyph,
        familyOf: familyOf,
        presetProfile: presetProfile,
        normalizeProfile: normalizeProfile,
        buildMatrices: buildMatrices,
        splitHalf: splitHalf,
        mixPixel: mixPixel,
        mixPixelFiltered: mixPixelFiltered,
        anaglyphGeometry: anaglyphGeometry,
        INTERVALS: INTERVALS,
        DEFAULT_INTERVAL_INDEX: DEFAULT_INTERVAL_INDEX,
        stepInterval: stepInterval,
        wrapIndex: wrapIndex
    };
});
