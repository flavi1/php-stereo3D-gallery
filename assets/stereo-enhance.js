/*
 * Amélioration d'une photo stéréo à l'affichage : étapes déclaratives appliquées dans l'ordre à une image RGBA
 * (sans DOM, testable avec Node). Le fichier d'origine n'est jamais modifié.
 *
 * Une « recette » est un objet JSON : { schema: 'stereo-enhance/1', steps: [ { op: '…', … }, … ] }.
 * Une étape inconnue, ou dont un paramètre est invalide, est ignorée : une recette plus récente reste utilisable.
 * Les calculs qui dépendent de la photo (niveaux, équilibre des yeux) sont faits ici, sur les DEUX vues ensemble,
 * pour ne jamais désaccorder la stéréo.
 *
 * Étapes (v1)
 *  - eye-balance : aligne la moyenne de chaque canal de la vue droite sur celle de la vue gauche (gain borné par maxGain).
 *  - levels      : point noir et point blanc estimés sur la luminance des deux vues (centiles low/high) ; le point noir
 *                  ne dépasse pas maxBlack, le point blanc ne descend pas sous minWhite (fractions de 255).
 *  - saturation  : amount × la chroma autour de la luminance Rec. 601, atténué dans les hautes lumières.
 *  - sharpen     : masque flou sur la luminance, par vue ; le rayon est exprimé en pixels *affichés* (un format demi-largeur
 *                  est deux fois plus fin en largeur) ; threshold (0–1) évite de renforcer le bruit.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory(require('./stereo-layout.js'));
    } else {
        root.Stereo3DEnhance = factory(root.Stereo3DLayout);
    }
})(typeof self !== 'undefined' ? self : this, function (L) {
    'use strict';

    var SCHEMA = 'stereo-enhance/1';

    // Réglage proposé quand une photo ne porte aucune recette : mesuré sur un appareil 3D ancien (noirs relevés, couleurs ternes, flou).
    var DEFAULT_RECIPE = {
        schema: SCHEMA,
        steps: [
            { op: 'eye-balance', maxGain: 1.2 },
            { op: 'levels', low: 0.005, high: 0.998, maxBlack: 0.2, minWhite: 0.7 },
            { op: 'saturation', amount: 1.25 },
            { op: 'sharpen', radius: 1.6, amount: 0.8, threshold: 0.015 }
        ]
    };

    var MAX_PIXELS = 36000000;

    function num(v, def, min, max) {
        return typeof v === 'number' && isFinite(v) ? Math.max(min, Math.min(max, v)) : def;
    }

    /** Recette valide (ou null) : accepte l'objet ou son JSON. */
    function parseRecipe(input) {
        var r = input;
        if (typeof input === 'string') {
            try { r = JSON.parse(input); } catch (e) { return null; }
        }
        if (!r || typeof r !== 'object' || typeof r.schema !== 'string' || r.schema.indexOf('stereo-enhance/') !== 0 || !Array.isArray(r.steps)) { return null; }
        if (parseInt(r.schema.split('/')[1], 10) !== 1) { return null; } // version majeure inconnue
        return r;
    }

    function views(layout, w, h) {
        var e = L.eyeRects(layout, w, h);
        var two = layout !== '2d';
        return { left: e.left, right: e.right, aspect: e.aspect, two: two };
    }

    function eachPixel(d, rect, w, fn, step) {
        step = step || 1;
        for (var y = rect.y; y < rect.y + rect.h; y += step) {
            var o = (y * w + rect.x) * 4;
            for (var x = 0; x < rect.w; x += step, o += 4 * step) { fn(o); }
        }
    }

    function eyeBalance(d, w, h, v, p) {
        if (!v.two) { return; }
        var maxGain = num(p.maxGain, 1.2, 1, 2);
        var sl = [0, 0, 0], sr = [0, 0, 0], n = 0;
        eachPixel(d, v.left, w, function (o) { sl[0] += d[o]; sl[1] += d[o + 1]; sl[2] += d[o + 2]; n++; }, 4);
        eachPixel(d, v.right, w, function (o) { sr[0] += d[o]; sr[1] += d[o + 1]; sr[2] += d[o + 2]; }, 4);
        var g = [1, 1, 1];
        for (var c = 0; c < 3; c++) {
            if (n && sr[c] > 0) { g[c] = Math.max(1 / maxGain, Math.min(maxGain, sl[c] / sr[c])); }
        }
        if (g[0] === 1 && g[1] === 1 && g[2] === 1) { return; }
        eachPixel(d, v.right, w, function (o) {
            d[o] = d[o] * g[0]; d[o + 1] = d[o + 1] * g[1]; d[o + 2] = d[o + 2] * g[2]; // Uint8ClampedArray borne
        });
    }

    function levels(d, w, h, v, p) {
        var low = num(p.low, 0.005, 0, 0.2), high = num(p.high, 0.998, 0.8, 1);
        var maxBlack = num(p.maxBlack, 0.2, 0, 0.5) * 255, minWhite = num(p.minWhite, 0.7, 0.4, 1) * 255;
        var hist = new Uint32Array(256), total = 0;
        var whole = { x: 0, y: 0, w: w, h: h };
        eachPixel(d, whole, w, function (o) {
            hist[(d[o] * 77 + d[o + 1] * 150 + d[o + 2] * 29) >> 8]++; total++;
        }, 2);
        var acc = 0, black = 0, white = 255, i;
        for (i = 0; i < 256; i++) { acc += hist[i]; if (acc > total * low) { black = i; break; } }
        acc = 0;
        for (i = 0; i < 256; i++) { acc += hist[i]; if (acc >= total * high) { white = i; break; } }
        black = Math.min(black, maxBlack);
        white = Math.max(white, minWhite, black + 40);
        if (black <= 0 && white >= 255) { return; }
        var lut = new Uint8ClampedArray(256), scale = 255 / (white - black);
        for (i = 0; i < 256; i++) { lut[i] = (i - black) * scale; }
        eachPixel(d, whole, w, function (o) { d[o] = lut[d[o]]; d[o + 1] = lut[d[o + 1]]; d[o + 2] = lut[d[o + 2]]; });
    }

    function saturation(d, w, h, v, p) {
        var k = num(p.amount, 1, 0, 3) - 1;
        if (k === 0) { return; }
        eachPixel(d, { x: 0, y: 0, w: w, h: h }, w, function (o) {
            var y = 0.299 * d[o] + 0.587 * d[o + 1] + 0.114 * d[o + 2];
            var t = Math.max(0, Math.min(1, (y - 217) / 38)); // hautes lumières : pas de teinte ajoutée
            var m = 1 + k * (1 - t * t * (3 - 2 * t));
            d[o] = y + (d[o] - y) * m; d[o + 1] = y + (d[o + 1] - y) * m; d[o + 2] = y + (d[o + 2] - y) * m;
        });
    }

    // Flou gaussien approché par trois passes de boîte, séparable ; sigma en pixels de l'image source.
    function boxes(sigma) {
        var wi = Math.floor(Math.sqrt(12 * sigma * sigma / 3 + 1));
        var wl = wi % 2 === 0 ? wi - 1 : wi;
        var wu = wl + 2;
        var m = Math.round((12 * sigma * sigma - 3 * wl * wl - 12 * wl - 9) / (-4 * wl - 4));
        return [0, 1, 2].map(function (i) { return i < m ? wl : wu; });
    }

    function boxBlurLine(src, dst, n, stride, offset, r) {
        var len = 2 * r + 1, sum = 0, i, last = offset + (n - 1) * stride;
        for (i = -r; i <= r; i++) { sum += src[offset + Math.max(0, Math.min(n - 1, i)) * stride]; }
        for (i = 0; i < n; i++) {
            dst[offset + i * stride] = sum / len;
            sum += src[Math.min(last, offset + (i + r + 1) * stride)] - src[Math.max(offset, offset + (i - r) * stride)];
        }
    }

    function gaussian(plane, tmp, w, h, sx, sy) {
        var passes = [[sx, 1, w, h], [sy, w, h, w]]; // [sigma, pas, longueur de la ligne, nombre de lignes]
        for (var a = 0; a < 2; a++) {
            var s = passes[a][0];
            if (s < 0.45) { continue; }
            var stride = passes[a][1], n = passes[a][2], lines = passes[a][3];
            var bw = boxes(s);
            for (var b = 0; b < 3; b++) {
                var r = (bw[b] - 1) >> 1;
                for (var l = 0; l < lines; l++) {
                    var offset = a === 0 ? l * w : l;
                    boxBlurLine(plane, tmp, n, stride, offset, r);
                }
                var t = plane; plane = tmp; tmp = t;
            }
        }
        return plane;
    }

    function sharpen(d, w, h, v, p) {
        var radius = num(p.radius, 1.6, 0.5, 6), amount = num(p.amount, 0.8, 0, 3), thr = num(p.threshold, 0.015, 0, 0.2) * 255;
        if (amount === 0) { return; }
        var eyes = v.two ? [v.left, v.right] : [v.left];
        eyes.forEach(function (r) {
            var n = r.w * r.h, y = new Float32Array(n), a = new Float32Array(n), t = new Float32Array(n), i = 0;
            eachPixel(d, r, w, function (o) { y[i++] = 0.299 * d[o] + 0.587 * d[o + 1] + 0.114 * d[o + 2]; });
            a.set(y);
            var density = r.w / (v.aspect * r.h); // 0,5 pour un format demi-largeur
            var blurred = gaussian(a, t, r.w, r.h, radius * density, radius);
            i = 0;
            eachPixel(d, r, w, function (o) {
                var diff = y[i] - blurred[i]; i++;
                var m = Math.abs(diff) - thr;
                if (m <= 0) { return; }
                var add = (diff < 0 ? -m : m) * amount;
                d[o] += add; d[o + 1] += add; d[o + 2] += add;
            });
        });
    }

    var OPS = { 'eye-balance': eyeBalance, levels: levels, saturation: saturation, sharpen: sharpen };

    /**
     * Applique la recette en place à des pixels RGBA (Uint8ClampedArray de w*h*4).
     * Renvoie la liste des opérations réellement appliquées.
     */
    function enhance(rgba, w, h, layout, recipe) {
        var r = parseRecipe(recipe);
        var done = [];
        if (!r || w * h > MAX_PIXELS) { return done; }
        var v = views(layout, w, h);
        r.steps.forEach(function (step) {
            var fn = step && OPS[step.op];
            if (!fn) { return; }
            fn(rgba, w, h, v, step);
            done.push(step.op);
        });
        return done;
    }

    return { SCHEMA: SCHEMA, DEFAULT_RECIPE: DEFAULT_RECIPE, MAX_PIXELS: MAX_PIXELS, parseRecipe: parseRecipe, enhance: enhance };
});
