// Tests du module d'amélioration stéréo (sans navigateur) : node --test tests/js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const E = createRequire(import.meta.url)('../../assets/stereo-enhance.js');

function image(w, h, fn) {
    const px = new Uint8ClampedArray(w * h * 4);
    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
        const [r, g, b] = fn(x, y), o = (y * w + x) * 4;
        px[o] = r; px[o + 1] = g; px[o + 2] = b; px[o + 3] = 255;
    }
    return px;
}
const at = (px, w, x, y) => Array.from(px.subarray((y * w + x) * 4, (y * w + x) * 4 + 3));
const recipe = (...steps) => ({ schema: 'stereo-enhance/1', steps });

test('parseRecipe : accepte l’objet ou le JSON, refuse un autre schéma ou une version majeure inconnue', () => {
    assert.ok(E.parseRecipe(E.DEFAULT_RECIPE));
    assert.ok(E.parseRecipe(JSON.stringify(E.DEFAULT_RECIPE)));
    assert.equal(E.parseRecipe('pas du json'), null);
    assert.equal(E.parseRecipe({ schema: 'autre/1', steps: [] }), null);
    assert.equal(E.parseRecipe({ schema: 'stereo-enhance/2', steps: [] }), null);
    assert.equal(E.parseRecipe(null), null);
});

test('enhance : une étape inconnue est ignorée, les autres s’appliquent', () => {
    const px = image(8, 8, () => [100, 100, 100]);
    const done = E.enhance(px, 8, 8, '2d', recipe({ op: 'inconnue' }, { op: 'saturation', amount: 1 }));
    assert.deepEqual(done, ['saturation']);
});

test('levels : les noirs relevés reviennent à 0 et le blanc monte à 255, identiquement pour les deux vues', () => {
    // vue gauche 60..200, vue droite 60..200 : mêmes statistiques conjointes
    const w = 40, h = 20;
    const px = image(w, h, (x) => { const v = 60 + ((x % 20) / 19) * 140; return [v, v, v]; });
    E.enhance(px, w, h, 'hsbs', recipe({ op: 'levels', low: 0, high: 1, maxBlack: 0.5, minWhite: 0.4 }));
    assert.ok(at(px, w, 0, 0)[0] <= 1);
    assert.ok(at(px, w, 19, 0)[0] >= 254);
    assert.deepEqual(at(px, w, 0, 5), at(px, w, 20, 5));
});

test('levels : le point noir est plafonné (une scène de nuit n’est pas écrasée)', () => {
    const px = image(10, 10, () => [120, 120, 120]); // tout gris : black=120 plafonné à maxBlack
    E.enhance(px, 10, 10, '2d', recipe({ op: 'levels', low: 0.005, high: 0.998, maxBlack: 0.1, minWhite: 0.7 }));
    assert.ok(at(px, 10, 3, 3)[0] > 100);
});

test('eye-balance : la vue droite prend la moyenne de la vue gauche, la gauche ne bouge pas', () => {
    const w = 20, h = 10;
    const px = image(w, h, (x) => (x < 10 ? [100, 100, 100] : [80, 100, 120]));
    E.enhance(px, w, h, 'hsbs', recipe({ op: 'eye-balance', maxGain: 1.5 }));
    assert.deepEqual(at(px, w, 2, 2), [100, 100, 100]);
    const r = at(px, w, 15, 2);
    assert.ok(Math.abs(r[0] - 100) <= 1 && Math.abs(r[2] - 100) <= 1);
});

test('eye-balance : gain borné par maxGain, sans effet sur une photo 2D', () => {
    const w = 20, h = 10;
    const px = image(w, h, (x) => (x < 10 ? [200, 100, 100] : [50, 100, 100]));
    E.enhance(px, w, h, 'hsbs', recipe({ op: 'eye-balance', maxGain: 1.2 }));
    assert.equal(at(px, w, 15, 2)[0], 60);
    const flat = image(6, 6, () => [10, 20, 30]);
    E.enhance(flat, 6, 6, '2d', recipe({ op: 'eye-balance' }));
    assert.deepEqual(at(flat, 6, 1, 1), [10, 20, 30]);
});

test('saturation : éloigne les couleurs du gris, laisse le gris et les hautes lumières', () => {
    const px = image(3, 1, (x) => [[150, 100, 100], [128, 128, 128], [255, 250, 250]][x]);
    E.enhance(px, 3, 1, '2d', recipe({ op: 'saturation', amount: 1.5 }));
    assert.ok(at(px, 3, 0, 0)[0] > 150 && at(px, 3, 0, 0)[2] < 100);
    assert.deepEqual(at(px, 3, 1, 0), [128, 128, 128]);
    assert.deepEqual(at(px, 3, 2, 0), [255, 250, 250]);
});

test('sharpen : renforce un contour net, laisse une zone plate et ne mélange pas les deux vues', () => {
    const w = 40, h = 20;
    const px = image(w, h, (x) => { const v = (x % 20) < 10 ? 80 : 160; return [v, v, v]; });
    const before = at(px, w, 9, 10)[0];
    E.enhance(px, w, h, 'hsbs', recipe({ op: 'sharpen', radius: 1.6, amount: 1, threshold: 0 }));
    assert.ok(at(px, w, 9, 10)[0] < before, 'le côté sombre du contour s’assombrit');
    assert.ok(at(px, w, 10, 10)[0] > 160, 'le côté clair s’éclaircit');
    assert.deepEqual(at(px, w, 9, 10), at(px, w, 29, 10), 'chaque vue est traitée séparément et pareillement');
    const flat = image(10, 10, () => [90, 90, 90]);
    E.enhance(flat, 10, 10, '2d', recipe({ op: 'sharpen', radius: 1.6, amount: 2, threshold: 0 }));
    assert.deepEqual(at(flat, 10, 4, 4), [90, 90, 90]);
});

test('sharpen : le seuil évite de renforcer le bruit faible', () => {
    const px = image(10, 10, (x, y) => { const v = 100 + ((x + y) % 2); return [v, v, v]; });
    const before = Array.from(px);
    E.enhance(px, 10, 10, '2d', recipe({ op: 'sharpen', radius: 1.2, amount: 2, threshold: 0.05 }));
    assert.deepEqual(Array.from(px), before);
});
