// Tests de la mise en page stéréo (sans navigateur) : node --test tests/js
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const L = createRequire(import.meta.url)('../../assets/stereo-layout.js');
const near = (a, b, eps = 1e-6) => assert.ok(Math.abs(a - b) < eps, `${a} ≉ ${b}`);

test('eyeRects : une source 2D donne la même image aux deux yeux', () => {
    const e = L.eyeRects('2d', 1000, 500);
    assert.deepEqual(e.left, { x: 0, y: 0, w: 1000, h: 500 });
    assert.deepEqual(e.right, e.left);
    near(e.aspect, 2);
});

test('eyeRects : demi-largeur — chaque vue est anamorphosée, le rapport réel est celui de l’image entière', () => {
    const e = L.eyeRects('hsbs', 4608, 2592);
    assert.deepEqual(e.left, { x: 0, y: 0, w: 2304, h: 2592 });
    assert.deepEqual(e.right, { x: 2304, y: 0, w: 2304, h: 2592 });
    near(e.aspect, 4608 / 2592);
});

test('eyeRects : pleine largeur, demi-hauteur, pleine hauteur', () => {
    near(L.eyeRects('fsbs', 3840, 1080).aspect, 1920 / 1080);
    const h = L.eyeRects('htab', 1920, 1080);
    assert.deepEqual(h.right, { x: 0, y: 540, w: 1920, h: 540 });
    near(h.aspect, 1920 / 1080);
    near(L.eyeRects('ftab', 1920, 2160).aspect, 1920 / 1080);
});

test('contain : centre et conserve le rapport', () => {
    const r = L.contain(16 / 9, 1000, 1000);
    assert.deepEqual([r.x, r.w], [0, 1000]);
    near(r.h, 562.5);
    near(r.y, 218.75);
    const tall = L.contain(0.5, 1000, 400);
    near(tall.h, 400);
    near(tall.w, 200);
    near(tall.x, 400);
});

test('placeEyes 2d : une seule vue', () => {
    const p = L.placeEyes('2d', 16 / 9, 1280, 720);
    assert.equal(p.right, null);
    assert.deepEqual([p.left.x, p.left.y, p.left.w, p.left.h], [0, 0, 1280, 720]);
});

test('placeEyes sbs : chaque vue écrasée de moitié dans sa moitié d’écran (le téléviseur la ré-étire)', () => {
    const p = L.placeEyes('sbs', 16 / 9, 1280, 720);
    assert.deepEqual([p.left.x, p.left.w, p.left.h], [0, 640, 720]);
    assert.deepEqual([p.right.x, p.right.w], [640, 640]);
});

test('placeEyes sbs : image plus étroite que l’écran -> centrée dans chaque moitié', () => {
    const p = L.placeEyes('sbs', 1, 1280, 720); // carrée : 720x720 plein écran, écrasée à 360 de large
    near(p.left.w, 360);
    near(p.left.x + p.left.w / 2, 320); // centre de la moitié gauche
    near(p.right.x + p.right.w / 2, 960);
});

test('placeEyes tab : moitiés haute et basse', () => {
    const p = L.placeEyes('tab', 16 / 9, 1280, 720);
    assert.deepEqual([p.left.y, p.left.h, p.left.w], [0, 360, 1280]);
    assert.deepEqual([p.right.y, p.right.h], [360, 360]);
});

test('placeEyes parallel : sans déformation', () => {
    const p = L.placeEyes('parallel', 16 / 9, 1280, 720);
    near(p.left.w / p.left.h, 16 / 9);
    near(p.right.x, 640 + p.left.x);
});

test('placeEyes anaglyphes : vues superposées', () => {
    for (const mode of Object.keys(L.ANAGLYPHS)) {
        const p = L.placeEyes(mode, 16 / 9, 1280, 720);
        assert.deepEqual(p.left, p.right);
    }
    assert.equal(L.isAnaglyph('sbs'), false);
});

test('matrices anaglyphes : 4×5 coefficients, œil gauche rouge / droit cyan', () => {
    for (const [id, m] of Object.entries(L.ANAGLYPHS)) {
        assert.equal(m.left.length, 20, id);
        assert.equal(m.right.length, 20, id);
    }
    const c = L.ANAGLYPHS['ana-color'];
    assert.deepEqual(c.left.slice(0, 5), [1, 0, 0, 0, 0]);   // R <- R
    assert.deepEqual(c.right.slice(0, 5), [0, 0, 0, 0, 0]);  // pas de rouge à droite
    assert.deepEqual(c.right.slice(5, 10), [0, 1, 0, 0, 0]); // G <- G
    // un blanc pur doit rester blanc une fois les deux yeux additionnés
    for (const id of ['ana-color', 'ana-gray', 'ana-dubois', 'ana-gm']) {
        const m = L.ANAGLYPHS[id];
        for (let row = 0; row < 3; row++) {
            const sum = (k) => m[k].slice(row * 5, row * 5 + 3).reduce((a, b) => a + b, 0);
            const total = sum('left') + sum('right');
            assert.ok(total > 0.9 && total < 1.4, `${id} ligne ${row} : ${total}`);
        }
    }
});

test('vitesse du diaporama : bornes et sens', () => {
    const slowest = L.INTERVALS.length - 1;
    assert.equal(L.INTERVALS[L.DEFAULT_INTERVAL_INDEX], 5);
    assert.ok(L.INTERVALS[L.stepInterval(3, -1)] < 5); // « + » : plus rapide
    assert.ok(L.INTERVALS[L.stepInterval(3, 1)] > 5);  // « - » : plus lent
    assert.equal(L.stepInterval(0, -1), 0);
    assert.equal(L.stepInterval(slowest, 1), slowest);
});

test('wrapIndex : bouclage et butées', () => {
    assert.equal(L.wrapIndex(0, 5, -1, true), 4);
    assert.equal(L.wrapIndex(4, 5, 1, true), 0);
    assert.equal(L.wrapIndex(0, 5, -1, false), 0);
    assert.equal(L.wrapIndex(4, 5, 1, false), 4);
});
