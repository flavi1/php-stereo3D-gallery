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
     *  - ana-* : les deux vues superposées (les filtres de couleur font le reste).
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

    /*
     * Matrices feColorMatrix (4 lignes × 5 colonnes) appliquées à chaque œil.
     * Les deux images filtrées sont ensuite additionnées (mix-blend-mode: screen) ;
     * l'œil gauche passe par le filtre rouge (ou vert pour vert/magenta).
     * Dubois : coefficients de « A new method for creating anaglyphs with minimal retinal rivalry » (2001).
     */
    var ANAGLYPHS = {
        'ana-color': {
            left: [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0]
        },
        'ana-gray': {
            left: [0.299, 0.587, 0.114, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [0, 0, 0, 0, 0, 0.299, 0.587, 0.114, 0, 0, 0.299, 0.587, 0.114, 0, 0, 0, 0, 0, 1, 0]
        },
        'ana-dubois': {
            left: [0.437, 0.449, 0.164, 0, 0, -0.062, -0.062, -0.024, 0, 0, -0.048, -0.05, -0.017, 0, 0, 0, 0, 0, 1, 0],
            right: [-0.011, -0.032, -0.007, 0, 0, 0.377, 0.761, 0.009, 0, 0, -0.026, -0.093, 1.234, 0, 0, 0, 0, 0, 1, 0]
        },
        'ana-gm': {
            left: [0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 1, 0]
        }
    };

    function isAnaglyph(mode) {
        return Object.prototype.hasOwnProperty.call(ANAGLYPHS, mode);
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
        ANAGLYPHS: ANAGLYPHS,
        isAnaglyph: isAnaglyph,
        INTERVALS: INTERVALS,
        DEFAULT_INTERVAL_INDEX: DEFAULT_INTERVAL_INDEX,
        stepInterval: stepInterval,
        wrapIndex: wrapIndex
    };
});
