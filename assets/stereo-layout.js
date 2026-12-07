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
        // Anti-fantôme. Mesuré sur des lunettes dont la lentille rouge laisse passer du vert et du bleu : la vue droite
        // (vert + bleu) s'ajoute alors à la vue gauche derrière le verre rouge, surtout là où la gauche est sombre et la
        // droite claire. Deux leviers, ensemble : le rouge de l'œil gauche est relevé (noirs à 0,164, luminance × 0,88),
        // donc la fuite pèse moins devant lui ; le vert et le bleu de l'œil droit sont atténués (× 0,6), donc il y en a
        // moins qui fuit. Sur une photo 3D réelle, la part de pixels où le fantôme dépasse la moitié du signal passe
        // d'environ 33 % à 5 %. Le prix : une vue droite plus sombre et des noirs de la vue gauche un peu laiteux.
        'rc-anti': {
            family: 'rc',
            left: [0.7151, 0.4374, 0.2776, 0, 0.164, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0],
            right: [0, 0, 0, 0, 0, 0.27, 0.534, 0.018, 0, 0, 0.288, 0, 0.594, 0, 0, 0, 0, 0, 1, 0]
        },
        // Rendu canvas uniquement. Rouge de l'œil gauche = luminance de la vue gauche (noirs à 0,04) ;
        // vert et bleu de l'œil droit = ceux de la vue droite, mais atténués pixel par pixel, en lumière
        // linéaire, pour que la fuite à travers la lentille rouge (fG, fB : part de luminosité qui passe)
        // ne dépasse pas « ceiling » fois la luminosité du rouge. « floor » garde au moins cette part de
        // l'image droite ; « blur » (px) lisse le facteur pour ne pas y recopier la texture de l'autre vue.
        'rc-adaptive': {
            family: 'rc',
            canvasOnly: true,
            adaptive: { fG: 0.16, fB: 0.07, ceiling: 0.25, floor: 0.1, blur: 6 },
            left: [0.26312, 0.51656, 0.10032, 0, 0.12, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0], // 0,88 × luminance + 0,12
            right: [0, 0, 0, 0, 0, 0, 0.75, 0, 0, 0, 0, 0, 0.75, 0, 0, 0, 0, 0, 1, 0]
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

    /*
     * Bases « à lentilles » : les matrices sont calculées à partir de la couleur de chaque lentille
     * (la teinte d'un carré blanc vu à travers elle), par moindres carrés dans l'espace XYZ comme
     * Dubois, mais avec ces couleurs au lieu de spectres mesurés. Valeurs de départ typiques de
     * lunettes en carton ; l'utilisateur les ajuste.
     */
    BASES['rc-lens'] = { family: 'rc', lens: { left: '#ff2d2d', right: '#2dd2ff' } };
    // Préréglage par défaut des lunettes rouge/cyan : base « lentilles » avec les réglages retenus sur l'écran
    // de référence (vue droite un peu atténuée, léger piédestal, suppression de la diaphonie).
    BASES['rc-ecran'] = { family: 'rc', lens: { left: '#ff2d2d', right: '#2dd2ff' }, defaults: { gainR: 0.84, pedestal: 0.07, cancel: true } };
    BASES['gm-lens'] = { family: 'gm', lens: { left: '#2dff2d', right: '#ff2dff' } };
    BASES['ab-lens'] = { family: 'ab', lens: { left: '#ffc02d', right: '#2d4dff' } };
    var LENS_BASE = { rc: 'rc-lens', gm: 'gm-lens', ab: 'ab-lens' };

    /** Familles d'anaglyphes = modes d'affichage « ana-<famille> ». */
    var FAMILIES = ['rc', 'gm', 'ab'];
    var PRESET_IDS = ['rc-ecran', 'rc-dubois', 'rc-color', 'rc-gray', 'rc-anti', 'rc-adaptive', 'gm-color', 'ab-color'];
    var RENDERERS = ['svg', 'canvas'];

    /** Préréglages proposés pour une famille et un rendu (certains n'existent qu'en canvas). */
    function presetsFor(family, renderer) {
        return PRESET_IDS.filter(function (id) {
            return BASES[id].family === family && (renderer === 'canvas' || !BASES[id].canvasOnly);
        });
    }
    var DEFAULT_PRESET = { rc: 'rc-ecran', gm: 'gm-color', ab: 'ab-color' };

    var CONVERGE_MAX = 0.06; // ± 6 % de la largeur d'une vue
    var LIMITS = { gain: [0.4, 1.6], ghost: [0, 0.6], saturation: [0, 1], pedestal: [0, 0.5] };

    function clamp(v, lo, hi) { return Math.min(hi, Math.max(lo, v)); }

    function isAnaglyph(mode) {
        return typeof mode === 'string' && mode.indexOf('ana-') === 0 && FAMILIES.indexOf(mode.slice(4)) >= 0;
    }

    function familyOf(mode) { return isAnaglyph(mode) ? mode.slice(4) : null; }

    /** Profil sans aucun réglage : la base telle quelle. */
    function presetProfile(id) {
        if (!Object.prototype.hasOwnProperty.call(BASES, id)) { return null; }
        var profile = {
            id: id, family: BASES[id].family, base: id,
            gainL: 1, gainR: 1, ghostL: 0, ghostR: 0, saturation: 1, pedestal: 0, cancel: false,
            lensL: lensDefault(id, 'left'), lensR: lensDefault(id, 'right')
        };
        var set = BASES[id].defaults || {};
        Object.keys(set).forEach(function (k) { profile[k] = set[k]; });
        return profile;
    }

    function lensDefault(id, eye) {
        return BASES[id].lens ? BASES[id].lens[eye] : null;
    }

    var HEX = /^#[0-9a-f]{6}$/;

    function hexOr(v, def) {
        return typeof v === 'string' && HEX.test(v.toLowerCase()) ? v.toLowerCase() : def;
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
            saturation: num(raw.saturation, 1, LIMITS.saturation),
            pedestal: num(raw.pedestal, 0, LIMITS.pedestal),
            cancel: raw.cancel === true,
            lensL: hexOr(raw.lensL, lensDefault(raw.base, 'left')),
            lensR: hexOr(raw.lensR, lensDefault(raw.base, 'right'))
        };
    }

    function round5(v) { return Math.round(v * 1e5) / 1e5; }

    // ---- algèbre 3×3 pour le calcul à partir des lentilles
    var XYZ = [[0.4124564, 0.3575761, 0.1804375], [0.2126729, 0.7151522, 0.071175], [0.0193339, 0.119192, 0.9503041]];

    function mul(a, b) {
        return a.map(function (row) {
            return b[0].map(function (_, j) { return row[0] * b[0][j] + row[1] * b[1][j] + row[2] * b[2][j]; });
        });
    }

    function transpose(a) { return a[0].map(function (_, j) { return a.map(function (row) { return row[j]; }); }); }

    function inverse(m) {
        var a = m[0][0], b = m[0][1], c = m[0][2], d = m[1][0], e = m[1][1], f = m[1][2], g = m[2][0], h = m[2][1], i = m[2][2];
        var det = a * (e * i - f * h) - b * (d * i - f * g) + c * (d * h - e * g);
        if (Math.abs(det) < 1e-12) { return null; }
        return [
            [(e * i - f * h) / det, (c * h - b * i) / det, (b * f - c * e) / det],
            [(f * g - d * i) / det, (a * i - c * g) / det, (c * d - a * f) / det],
            [(d * h - e * g) / det, (b * g - a * h) / det, (a * e - b * d) / det]
        ];
    }

    function srgbToLinear(v) { return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }

    /** Transmission (linéaire, max = 1) de chaque primaire d'écran à travers une lentille de cette couleur. */
    function lensTransmission(hex) {
        var t = [1, 3, 5].map(function (i) { return srgbToLinear(parseInt(hex.slice(i, i + 2), 16) / 255); });
        var top = Math.max(t[0], t[1], t[2], 1e-6);
        return t.map(function (v) { return v / top; });
    }

    /**
     * Matrices de l'œil gauche et de l'œil droit pour deux lentilles : chaque œil perçoit
     * XYZ(primaires filtrées par sa lentille) ; on cherche l'image d'écran d qui s'approche le plus,
     * aux moindres carrés, des couleurs voulues pour les deux yeux (désaturées par « saturation »).
     * d = (BgᵀBg + BdᵀBd + εI)⁻¹ (BgᵀQ·S·G + BdᵀQ·S·D), avec B = Q·diag(transmission).
     */
    function lensMatrices(lensL, lensR, saturation) {
        var q = XYZ;
        var sat = [0, 1, 2].map(function (i) {
            return [0, 1, 2].map(function (j) { return (i === j ? saturation : 0) + (1 - saturation) * LUMA[j]; });
        });
        var b = [lensL, lensR].map(function (hex) {
            var t = lensTransmission(hex);
            return q.map(function (row) { return row.map(function (v, j) { return v * t[j]; }); });
        });
        var gram = mul(transpose(b[0]), b[0]).map(function (row, i) {
            var other = mul(transpose(b[1]), b[1])[i];
            return row.map(function (v, j) { return v + other[j] + (i === j ? 1e-3 : 0); });
        });
        var inv = inverse(gram) || [[1, 0, 0], [0, 1, 0], [0, 0, 1]];
        var ms = b.map(function (bi) { return mul(inv, mul(transpose(bi), mul(q, sat))); });
        // Le blanc dans les deux vues doit rester un blanc plein (comme chez Dubois) : chaque canal
        // d'écran est mis à l'échelle pour que la somme de ses coefficients vaille 1.
        for (var r = 0; r < 3; r++) {
            var total = 0;
            for (var c = 0; c < 3; c++) { total += ms[0][r][c] + ms[1][r][c]; }
            if (total > 0.2) {
                for (var e = 0; e < 2; e++) { for (var c2 = 0; c2 < 3; c2++) { ms[e][r][c2] /= total; } }
            }
        }
        return ms.map(function (m) {
            var flat = [];
            m.forEach(function (row) { flat.push(row[0], row[1], row[2], 0, 0); });
            return flat.concat(ALPHA_ROW);
        });
    }

    /** Matrices (20 coefficients chacune) de l'œil gauche et de l'œil droit pour un profil. */
    function buildMatrices(profile) {
        var def = BASES[profile.base];
        var base = def;
        var s = profile.saturation;
        if (def.lens) { // la saturation est déjà dans le calcul aux moindres carrés
            var lens = lensMatrices(profile.lensL || def.lens.left, profile.lensR || def.lens.right, s);
            base = { left: lens[0], right: lens[1] };
            s = 1;
        }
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
        // « anti-fantômes » : les images d'entrée sont relevées de p (noir -> p), ce qui laisse de la
        // marge aux soustractions de lumière que l'écran ne peut pas faire sous zéro.
        var p = profile.pedestal || 0;
        if (p > 0) {
            ['left', 'right'].forEach(function (eye) {
                for (var row = 0; row < 3; row++) {
                    var o = row * 5;
                    var sum = out[eye][o] + out[eye][o + 1] + out[eye][o + 2];
                    for (var col = 0; col < 3; col++) { out[eye][o + col] *= 1 - p; }
                    out[eye][o + 4] += p * sum;
                }
            });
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

    /**
     * Pixel de sortie attendu (entrées et sorties dans [0, 1]).
     *  - cancel faux (méthode de Dubois telle qu'il la décrit, et ancien rendu) : chaque œil est calculé
     *    et écrêté à [0, 1] seul, puis les deux sont additionnés (et écrêtés) ; un coefficient négatif
     *    n'agit que dans sa propre image ;
     *  - cancel vrai : référence mathématique exacte, la lumière négative d'un œil est soustraite à l'autre.
     */
    function mixPixel(matrices, left, right, cancel) {
        if (!cancel) {
            var one = function (m, c, row) {
                return clamp(m[row * 5] * c[0] + m[row * 5 + 1] * c[1] + m[row * 5 + 2] * c[2] + m[row * 5 + 4], 0, 1);
            };
            return [0, 1, 2].map(function (row) {
                return clamp(one(matrices.left, left, row) + one(matrices.right, right, row), 0, 1);
            });
        }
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

    var Y_R = 0.2126, Y_G = 0.7152, Y_B = 0.0722;
    var LIN8 = null;
    var SRGB4K = null;

    function tables() {
        if (LIN8) { return; }
        LIN8 = new Float32Array(256);
        for (var i = 0; i < 256; i++) {
            var c = i / 255;
            LIN8[i] = c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        }
        SRGB4K = new Uint8ClampedArray(4096);
        for (var j = 0; j < 4096; j++) {
            var l = j / 4095;
            SRGB4K[j] = Math.round((l <= 0.0031308 ? 12.92 * l : 1.055 * Math.pow(l, 1 / 2.4) - 0.055) * 255);
        }
    }

    /** Moyenne glissante (carré de côté 2r+1, bords prolongés), séparable. */
    function boxBlur(src, w, h, r) {
        var tmp = new Float32Array(src.length);
        var dst = new Float32Array(src.length);
        var d = 2 * r + 1;
        var x, y, k, sum, base;
        for (y = 0; y < h; y++) {
            base = y * w;
            sum = 0;
            for (k = -r; k <= r; k++) { sum += src[base + clamp(k, 0, w - 1)]; }
            for (x = 0; x < w; x++) {
                tmp[base + x] = sum / d;
                sum += src[base + Math.min(x + r + 1, w - 1)] - src[base + Math.max(x - r, 0)];
            }
        }
        for (x = 0; x < w; x++) {
            sum = 0;
            for (k = -r; k <= r; k++) { sum += tmp[clamp(k, 0, h - 1) * w + x]; }
            for (y = 0; y < h; y++) {
                dst[y * w + x] = sum / d;
                sum += tmp[Math.min(y + r + 1, h - 1) * w + x] - tmp[Math.max(y - r, 0) * w + x];
            }
        }
        return dst;
    }

    /** Atténue vert et bleu (lumière linéaire) là où leur fuite dépasserait ceiling × la luminosité du rouge. */
    function limitLeak(out, w, h, ad) {
        tables();
        var n = w * h;
        var s = new Float32Array(n);
        var i, p;
        for (i = 0, p = 0; i < n; i++, p += 4) {
            var pass = Y_R * LIN8[out[p]];
            var leak = Y_G * ad.fG * LIN8[out[p + 1]] + Y_B * ad.fB * LIN8[out[p + 2]];
            s[i] = leak > 1e-6 ? clamp(ad.ceiling * pass / leak, ad.floor, 1) : 1;
        }
        if (ad.blur > 0) { s = boxBlur(s, w, h, ad.blur); }
        for (i = 0, p = 0; i < n; i++, p += 4) {
            if (s[i] < 0.999) {
                out[p + 1] = SRGB4K[Math.round(LIN8[out[p + 1]] * s[i] * 4095)];
                out[p + 2] = SRGB4K[Math.round(LIN8[out[p + 2]] * s[i] * 4095)];
            }
        }
    }

    /**
     * Rendu canvas : mêmes matrices que le filtre SVG (écrêtage de chaque œil puis somme, ou somme
     * exacte avec « cancel »), sur deux tampons RGBA de même taille, plus l'éventuel limiteur de fuite
     * adaptatif d'un préréglage canvas. Renvoie un Uint8ClampedArray RGBA opaque.
     */
    function mixBuffers(left, right, matrices, cancel, adaptive, w, h, out) {
        var n = w * h;
        out = out || new Uint8ClampedArray(4 * n);
        var ml = matrices.left;
        var mr = matrices.right;
        for (var i = 0, p = 0; i < n; i++, p += 4) {
            var lr = left[p] / 255, lg = left[p + 1] / 255, lb = left[p + 2] / 255;
            var rr = right[p] / 255, rg = right[p + 1] / 255, rb = right[p + 2] / 255;
            for (var row = 0; row < 3; row++) {
                var o = row * 5;
                var a = ml[o] * lr + ml[o + 1] * lg + ml[o + 2] * lb + ml[o + 4];
                var b = mr[o] * rr + mr[o + 1] * rg + mr[o + 2] * rb + mr[o + 4];
                var v = cancel ? a + b : clamp(a, 0, 1) + clamp(b, 0, 1);
                out[p + row] = Math.round(clamp(v, 0, 1) * 255);
            }
            out[p + 3] = 255;
        }
        if (adaptive) { limitLeak(out, w, h, adaptive); }
        return out;
    }

    /**
     * Géométrie du rendu anaglyphe en un seul filtre : la photo entière est dessinée à l'échelle
     * (image), le filtre décale la vue droite sur la vue gauche (shift), la sortie est rognée à
     * la zone de la vue gauche (clip). Tout est arrondi au pixel pour que le décalage soit net.
     */
    function anaglyphGeometry(rects, imgW, imgH, vw, vh, swap, converge) {
        var f = contain(rects.aspect, vw, vh);
        var clip = r(Math.round(f.x), Math.round(f.y), Math.max(1, Math.round(f.w)), Math.max(1, Math.round(f.h)));
        var a = swap ? rects.right : rects.left;
        var b = swap ? rects.left : rects.right;
        var sx = clip.w / a.w;
        var sy = clip.h / a.h;
        var shift = { dx: -(b.x - a.x) * sx, dy: -(b.y - a.y) * sy };
        var image = r(clip.x - a.x * sx, clip.y - a.y * sy, imgW * sx, imgH * sy);
        // Convergence : la vue droite glisse de « converge » (fraction de la largeur d'une vue) vers la
        // droite, pour caler le sujet à la profondeur de l'écran ; on ne garde que la zone où les deux
        // vues se recouvrent (comme « recadrer sur la zone de recouvrement » en retouche).
        var extra = Math.round(clamp(converge || 0, -CONVERGE_MAX, CONVERGE_MAX) * clip.w);
        if (extra !== 0 && Math.abs(extra) < clip.w / 2 && (shift.dx !== 0 || shift.dy !== 0)) {
            shift = { dx: shift.dx + extra, dy: shift.dy };
            clip = extra > 0 ? r(clip.x + extra, clip.y, clip.w - extra, clip.h) : r(clip.x, clip.y, clip.w + extra, clip.h);
        }
        // L'interpolation de l'image mélange la dernière colonne d'une vue avec la première de
        // l'autre : on rogne 1 px de chaque côté, sur l'axe où les deux vues se touchent.
        if (shift.dx !== 0 && clip.w > 4) { clip = r(clip.x + 1, clip.y, clip.w - 2, clip.h); }
        if (shift.dy !== 0 && clip.h > 4) { clip = r(clip.x, clip.y + 1, clip.w, clip.h - 2); }
        return { clip: clip, image: image, shift: shift };
    }

    /**
     * Fichier produit par le téléchargement d'un rendu. `original` : le rendu serait identique à la
     * source (même disposition, ou source 2D qui s'affiche telle quelle dans tous les modes), on
     * propose donc le fichier d'origine. Sinon : taille du rendu, chaque vue étant remise à son
     * rapport d'aspect réel (une demi-largeur SBS est rétablie en pleine largeur).
     */
    var EXPORT_MAX_PIXELS = 36000000;

    function exportPlan(layout, w, h, mode) {
        var native = { sbs: 'hsbs', tab: 'htab', parallel: 'fsbs' };
        if (layout === '2d' || native[mode] === layout) { return { original: true, width: w, height: h }; }
        var e = eyeRects(layout, w, h);
        var dh = layout === 'htab' ? h : e.left.h;
        var dw = Math.round(dh * e.aspect);
        var width = dw;
        var height = dh;
        if (mode === 'sbs') { width = 2 * Math.round(dw / 2); }
        else if (mode === 'tab') { height = 2 * Math.round(dh / 2); }
        else if (mode === 'parallel') { width = 2 * dw; }
        var k = Math.min(1, Math.sqrt(EXPORT_MAX_PIXELS / (width * height)));
        if (k < 1) { width = Math.max(2, Math.round(width * k / 2) * 2); height = Math.max(2, Math.round(height * k / 2) * 2); }
        return { original: false, width: width, height: height };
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
        LENS_BASE: LENS_BASE,
        CONVERGE_MAX: CONVERGE_MAX,
        lensMatrices: lensMatrices,
        lensTransmission: lensTransmission,
        LIMITS: LIMITS,
        isAnaglyph: isAnaglyph,
        familyOf: familyOf,
        presetProfile: presetProfile,
        normalizeProfile: normalizeProfile,
        buildMatrices: buildMatrices,
        splitHalf: splitHalf,
        mixPixel: mixPixel,
        mixPixelFiltered: mixPixelFiltered,
        mixBuffers: mixBuffers,
        presetsFor: presetsFor,
        RENDERERS: RENDERERS,
        anaglyphGeometry: anaglyphGeometry,
        exportPlan: exportPlan,
        INTERVALS: INTERVALS,
        DEFAULT_INTERVAL_INDEX: DEFAULT_INTERVAL_INDEX,
        stepInterval: stepInterval,
        wrapIndex: wrapIndex
    };
});
