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
    for (const mode of ['ana-rc', 'ana-gm', 'ana-ab']) {
        const p = L.placeEyes(mode, 16 / 9, 1280, 720);
        assert.deepEqual(p.left, p.right);
        assert.equal(L.isAnaglyph(mode), true);
    }
    assert.equal(L.isAnaglyph('sbs'), false);
    assert.equal(L.isAnaglyph('ana-xx'), false);
    assert.equal(L.familyOf('ana-gm'), 'gm');
    assert.equal(L.familyOf('2d'), null);
});

const byte = (c) => c.map((v) => Math.round(v * 255));

test('préréglages : chaque famille a un préréglage par défaut valide', () => {
    for (const family of L.FAMILIES) {
        const p = L.presetProfile(L.DEFAULT_PRESET[family]);
        assert.equal(p.family, family);
        assert.equal(p.gainL, 1);
        assert.equal(p.ghostR, 0);
    }
    assert.equal(L.presetProfile('inconnu'), null);
    assert.equal(L.presetProfile('__proto__'), null);
});

test('buildMatrices : sans réglage = la base telle quelle', () => {
    const m = L.buildMatrices(L.presetProfile('rc-dubois'));
    assert.deepEqual(m.left, L.BASES['rc-dubois'].left);
    assert.deepEqual(m.right, L.BASES['rc-dubois'].right);
});

test('Dubois : un blanc reste blanc', () => {
    const m = L.buildMatrices(L.presetProfile('rc-dubois'));
    assert.deepEqual(byte(L.mixPixel(m, [1, 1, 1], [1, 1, 1])), [255, 255, 255]);
});

test('Dubois : rouge à gauche, cyan à droite (chaque œil écrêté seul, comme dans son protocole)', () => {
    const m = L.buildMatrices(L.presetProfile('rc-dubois'));
    assert.deepEqual(byte(L.mixPixel(m, [1, 0, 0], [0, 1, 1])), [111, 196, 255]);
    // avec soustraction entre les yeux (cancel), le même pixel est plus sombre
    assert.deepEqual(byte(L.mixPixel(m, [1, 0, 0], [0, 1, 1], true)), [101, 181, 255]);
});

test('sans soustraction, un coefficient négatif ne change rien hors de son image', () => {
    const m = L.buildMatrices(L.presetProfile('rc-dubois'));
    // l’image gauche claire n’enlève rien au vert et au bleu venus de l’image droite
    const a = L.mixPixel(m, [1, 1, 1], [0.5, 0.5, 0.5]);
    const b = L.mixPixel(m, [0, 0, 0], [0.5, 0.5, 0.5]);
    near(a[1], b[1]); near(a[2], b[2]);
    assert.ok(L.mixPixel(m, [1, 1, 1], [0.5, 0.5, 0.5], true)[1] < b[1], 'avec soustraction, le vert diminue');
    assert.equal(L.presetProfile('rc-dubois').cancel, false);
    assert.equal(L.normalizeProfile({ id: 'a', base: 'rc-dubois', cancel: 'oui' }).cancel, false);
    assert.equal(L.normalizeProfile({ id: 'a', base: 'rc-dubois', cancel: true }).cancel, true);
});

test('rouge/cyan couleur : le rouge vient de l’œil gauche, vert et bleu de l’œil droit', () => {
    const m = L.buildMatrices(L.presetProfile('rc-color'));
    assert.deepEqual(byte(L.mixPixel(m, [1, 0.5, 0.5], [0.2, 0.7, 0.9])), [255, 179, 230]);
    assert.deepEqual(byte(L.mixPixel(m, [1, 1, 1], [0, 0, 0])), [255, 0, 0]);
});

test('gain : multiplie l’intensité de son œil seulement', () => {
    const m = L.buildMatrices({ ...L.presetProfile('rc-color'), gainL: 0.5 });
    assert.deepEqual(byte(L.mixPixel(m, [1, 1, 1], [1, 1, 1])), [128, 255, 255]);
});

test('suppression du fantôme : retire la luminance de l’autre image du canal de l’œil', () => {
    const m = L.buildMatrices({ ...L.presetProfile('rc-color'), ghostL: 0.2, ghostR: 0.1 });
    assert.deepEqual(
        byte(L.mixPixel(m, [0.8, 0.8, 0.8], [0.5, 0.5, 0.5], true)),
        byte([0.8 - 0.2 * 0.5, 0.5 - 0.1 * 0.8, 0.5 - 0.1 * 0.8])
    );
    for (const v of L.mixPixel(m, [0, 0, 0], [1, 1, 1], true)) { assert.ok(v >= 0 && v <= 1); }
});

test('saturation 0 : l’œil ne voit plus que la luminance', () => {
    const m = L.buildMatrices({ ...L.presetProfile('rc-color'), saturation: 0 });
    const lum = 0.299 * 0.9 + 0.587 * 0.2 + 0.114 * 0.4;
    assert.deepEqual(byte(L.mixPixel(m, [0.9, 0.2, 0.4], [0, 0, 0])), [Math.round(lum * 255), 0, 0]);
});

test('la chaîne du filtre SVG (demi-échelle, soustraction inversée) donne le pixel du calcul exact', () => {
    const samples = [[0, 0, 0], [1, 1, 1], [1, 0, 0], [0, 1, 0], [0, 0, 1], [0.5, 0.5, 0.5], [0.9, 0.3, 0.1], [0.2, 0.7, 0.95]];
    const profiles = [
        ...L.PRESET_IDS.map((id) => L.presetProfile(id)),
        { ...L.presetProfile('rc-dubois'), ghostL: 0.15, ghostR: 0.25, gainL: 1.2, saturation: 0.6 },
        { ...L.presetProfile('gm-color'), ghostL: 0.3, ghostR: 0.3 }
    ];
    for (const p of profiles) {
        const m = L.buildMatrices(p);
        for (const l of samples) {
            for (const r of samples) {
                const exact = L.mixPixel(m, l, r, true);
                const chain = L.mixPixelFiltered(m, l, r);
                exact.forEach((v, i) => near(chain[i], v, 0.0025));
            }
        }
    }
});

test('splitHalf : parties positive et négative, alpha conservé', () => {
    const { pos, neg } = L.splitHalf(L.buildMatrices(L.presetProfile('rc-dubois')).right);
    assert.equal(pos.length, 20);
    assert.ok(pos.every((v) => v >= 0) && neg.every((v) => v >= 0));
    assert.deepEqual(pos.slice(15), [0, 0, 0, 1, 0]);
    assert.deepEqual(neg.slice(15), [0, 0, 0, 1, 0]);
    near(pos[12], 1.234 / 2);
    near(neg[10], 0.026 / 2);
});

test('normalizeProfile : données non fiables bornées ou refusées', () => {
    const ok = L.normalizeProfile({ id: 'custom-a1', name: '  Mon écran \n', base: 'rc-dubois', gainL: 9, gainR: -3, ghostL: 0.2, ghostR: 'x', saturation: 0.5, extra: 1 });
    assert.equal(ok.name, 'Mon écran');
    assert.equal(ok.gainL, L.LIMITS.gain[1]);
    assert.equal(ok.gainR, L.LIMITS.gain[0]);
    assert.equal(ok.ghostR, 0);
    assert.equal(ok.family, 'rc');
    assert.equal('extra' in ok, false);
    for (const bad of [null, 5, 'x', {}, { id: 'a b', base: 'rc-dubois' }, { id: 'x', base: 'nope' }, { id: 'x', base: '__proto__' }, { id: '../x', base: 'rc-dubois' }]) {
        assert.equal(L.normalizeProfile(bad), null, JSON.stringify(bad));
    }
    assert.equal(L.normalizeProfile({ id: 'x', base: 'gm-color', name: 'a'.repeat(100) }).name.length, 40);
});

test('anaglyphGeometry : photo entière à l’échelle, vue droite ramenée sur la vue gauche', () => {
    let g = L.anaglyphGeometry(L.eyeRects('hsbs', 4608, 2592), 4608, 2592, 1280, 720, false);
    assert.deepEqual(g.clip, { x: 1, y: 0, w: 1278, h: 720 }); // 1 px rogné de chaque côté de la jonction
    assert.deepEqual(g.image, { x: 0, y: 0, w: 2560, h: 720 });
    assert.equal(g.shift.dx, -1280);
    assert.equal(g.shift.dy + 0, 0);
    g = L.anaglyphGeometry(L.eyeRects('hsbs', 4608, 2592), 4608, 2592, 1280, 720, true); // yeux inversés
    assert.deepEqual(g.image, { x: -1280, y: 0, w: 2560, h: 720 });
    assert.equal(g.shift.dx, 1280);
    g = L.anaglyphGeometry(L.eyeRects('htab', 1920, 1080), 1920, 1080, 1000, 1000, false);
    assert.equal(g.shift.dx + 0, 0);
    assert.equal(g.shift.dy, -(g.clip.h + 2));
    g = L.anaglyphGeometry(L.eyeRects('2d', 800, 600), 800, 600, 1600, 900, false); // 2D : aucun décalage
    assert.deepEqual([g.shift.dx + 0, g.shift.dy + 0], [0, 0]);
    assert.deepEqual(g.clip, { x: 200, y: 0, w: 1200, h: 900 });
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

// ---- modèle à lentilles ----------------------------------------------------

const eyeSees = (hex, d) => {
    // luminance perçue par un œil derrière une lentille : Y des primaires d'écran filtrées (valeurs linéaires)
    const t = L.lensTransmission(hex);
    return 0.2126729 * t[0] * d[0] + 0.7151522 * t[1] * d[1] + 0.071175 * t[2] * d[2];
};

test('lentilles : transmission normalisée et couleurs invalides refusées', () => {
    const t = L.lensTransmission('#ff0000');
    assert.equal(t[0], 1);
    assert.ok(t[1] < 1e-6 && t[2] < 1e-6);
    assert.ok(Math.max(...L.lensTransmission('#336699')) === 1);
    const p = L.normalizeProfile({ id: 'c1', name: 'x', base: 'rc-lens', lensL: 'rouge', lensR: '#AABBCC', pedestal: 9 });
    assert.equal(p.lensL, L.BASES['rc-lens'].lens.left, 'couleur invalide : valeur de la base');
    assert.equal(p.lensR, '#aabbcc');
    assert.equal(p.pedestal, L.LIMITS.pedestal[1], 'anti-fantômes borné');
});

test('lentilles : le blanc dans les deux vues reste blanc, le noir reste noir', () => {
    for (const id of ['rc-lens', 'gm-lens', 'ab-lens']) {
        const m = L.buildMatrices(L.presetProfile(id));
        for (const v of L.mixPixel(m, [1, 1, 1], [1, 1, 1])) { assert.ok(Math.abs(v - 1) < 0.02, `${id} blanc`); }
        for (const v of L.mixPixel(m, [0, 0, 0], [0, 0, 0])) { assert.ok(v < 0.001, `${id} noir`); }
    }
});

test('lentilles idéales : le rouge va à l’œil gauche, le cyan à l’œil droit', () => {
    const m = L.buildMatrices({ ...L.presetProfile('rc-lens'), lensL: '#ff0000', lensR: '#00ffff' });
    const red = L.mixPixel(m, [1, 1, 1], [0, 0, 0]);   // image gauche blanche seule
    assert.ok(red[0] > 0.3 && red[1] < 0.01 && red[2] < 0.01, `rouge seulement : ${red}`);
    const cyan = L.mixPixel(m, [0, 0, 0], [1, 1, 1]);
    assert.ok(cyan[0] < 0.01 && cyan[1] > 0.3 && cyan[2] > 0.9, `cyan seulement : ${cyan}`);
});

test('lentilles qui fuient : la couleur des lentilles réduit le fantôme dans l’autre œil', () => {
    const trueL = '#ff6040';   // lentille « rouge » qui laisse passer un peu de vert
    const trueR = '#80d0ff';   // lentille « cyan » qui laisse passer beaucoup de rouge
    const bg = [0.4, 0.4, 0.4];
    const leak = (profile) => {
        const m = L.buildMatrices(profile);
        const withSquare = L.mixPixel(m, [1, 1, 1], bg, true);
        const without = L.mixPixel(m, bg, bg, true);
        // ce que l'œil droit voit de plus quand l'image gauche contient le carré blanc
        return Math.abs(eyeSees(trueR, withSquare) - eyeSees(trueR, without));
    };
    const naive = leak(L.presetProfile('rc-color'));
    const calibrated = leak({ ...L.presetProfile('rc-lens'), lensL: trueL, lensR: trueR });
    const calibratedPedestal = leak({ ...L.presetProfile('rc-lens'), lensL: trueL, lensR: trueR, pedestal: 0.3 });
    assert.ok(calibrated < naive * 0.5, `fuite ${calibrated.toFixed(3)} contre ${naive.toFixed(3)} sans calibrage`);
    assert.ok(calibratedPedestal <= calibrated + 1e-9, 'l’anti-fantômes n’aggrave pas la fuite');
});

test('anti-fantômes : relève le noir sans toucher au blanc', () => {
    const base = L.presetProfile('rc-lens');
    const m = L.buildMatrices({ ...base, pedestal: 0.3 });
    const black = L.mixPixel(m, [0, 0, 0], [0, 0, 0], true);
    assert.ok(black.some((v) => v > 0.1), `noir relevé : ${black}`);
    for (const v of L.mixPixel(m, [1, 1, 1], [1, 1, 1])) { assert.ok(Math.abs(v - 1) < 0.02); }
});

test('convergence : la vue droite glisse, la zone de recouvrement est rognée', () => {
    const rects = L.eyeRects('hsbs', 4608, 2592);
    const base = L.anaglyphGeometry(rects, 4608, 2592, 1280, 720, false, 0);
    const g = L.anaglyphGeometry(rects, 4608, 2592, 1280, 720, false, 0.02);   // +2 % de 1280 px = 26 px
    assert.equal(g.shift.dx, base.shift.dx + 26);
    assert.equal(g.clip.x, base.clip.x + 26);
    assert.equal(g.clip.w, base.clip.w - 26);
    const n = L.anaglyphGeometry(rects, 4608, 2592, 1280, 720, false, -0.02);
    assert.equal(n.shift.dx, base.shift.dx - 26);
    assert.equal(n.clip.x, base.clip.x);
    assert.equal(n.clip.w, base.clip.w - 26);
    const big = L.anaglyphGeometry(rects, 4608, 2592, 1280, 720, false, 5);     // borné
    assert.equal(big.shift.dx, base.shift.dx + Math.round(L.CONVERGE_MAX * 1278));
    const flat = L.anaglyphGeometry(L.eyeRects('2d', 800, 600), 800, 600, 1600, 900, false, 0.05);
    assert.deepEqual([flat.shift.dx + 0, flat.shift.dy + 0], [0, 0], 'aucun effet en 2D');
});

test('rc-anti : rouge relevé à gauche, vert et bleu reconstruits à droite, aucun rouge venant de la vue droite', () => {
    const m = L.buildMatrices(L.presetProfile('rc-anti'));
    // ligne rouge : uniquement la vue gauche, avec un noir relevé
    assert.ok(Math.abs(m.left[4] - 0.164) < 1e-9);
    assert.deepEqual(m.right.slice(0, 5), [0, 0, 0, 0, 0]);
    // lignes vert et bleu : uniquement la vue droite
    assert.deepEqual(m.left.slice(5, 15), [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]);
    // le vert de la vue droite vient surtout du vert et du rouge, plus du bleu ; le bleu garde le bleu
    assert.ok(m.right[6] > m.right[5] && m.right[5] > m.right[7]);
    assert.ok(m.right[12] > 0.55);
    // le blanc ne dépasse pas 1 une fois chaque œil écrêté ; la vue droite est volontairement atténuée (anti-fantôme)
    const white = (row, mat) => Math.min(1, mat[row * 5] + mat[row * 5 + 1] + mat[row * 5 + 2] + mat[row * 5 + 4]);
    assert.ok(white(0, m.left) > 0.99);
    assert.ok(white(1, m.right) > 0.8 && white(1, m.right) < 0.9 && white(2, m.right) > 0.8 && white(2, m.right) < 0.9);
});

test('mixBuffers : mêmes pixels que mixPixel, avec et sans soustraction', () => {
    const colors = [[200, 100, 50], [30, 120, 220], [255, 255, 255], [0, 0, 0], [128, 128, 128]];
    for (const id of ['rc-dubois', 'rc-color', 'rc-gray', 'rc-anti']) {
        for (const cancel of [false, true]) {
            const m = L.buildMatrices({ ...L.presetProfile(id), cancel });
            const left = new Uint8ClampedArray(colors.flatMap((c) => [...c, 255]));
            const right = new Uint8ClampedArray([...colors].reverse().flatMap((c) => [...c, 255]));
            const out = L.mixBuffers(left, right, m, cancel, null, colors.length, 1);
            colors.forEach((c, i) => {
                const r = colors[colors.length - 1 - i];
                const ref = L.mixPixel(m, c.map((v) => v / 255), r.map((v) => v / 255), cancel).map((v) => Math.round(v * 255));
                assert.deepEqual([out[4 * i], out[4 * i + 1], out[4 * i + 2]], ref, `${id} cancel=${cancel} pixel ${i}`);
                assert.equal(out[4 * i + 3], 255);
            });
        }
    }
});

test('limiteur de fuite adaptatif : respecte le plafond, garde le plancher, ne touche pas au rouge', () => {
    const ad = L.BASES['rc-adaptive'].adaptive;
    const m = L.buildMatrices(L.presetProfile('rc-adaptive'));
    const lin = (v) => { const c = v / 255; return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; };
    const dark = [20, 20, 20], bright = [230, 230, 230], green = [30, 200, 60];
    const mk = (l, r) => L.mixBuffers(new Uint8ClampedArray([...l, 255]), new Uint8ClampedArray([...r, 255]), m, false, null, 1, 1);
    const lim = (l, r) => L.mixBuffers(new Uint8ClampedArray([...l, 255]), new Uint8ClampedArray([...r, 255]), m, false, ad, 1, 1);
    // le rouge n'est jamais modifié, seulement vert et bleu
    for (const [l, r] of [[dark, green], [bright, green], [green, bright]]) {
        assert.equal(lim(l, r)[0], mk(l, r)[0]);
        assert.ok(lim(l, r)[1] <= mk(l, r)[1] && lim(l, r)[2] <= mk(l, r)[2]);
    }
    // vue gauche claire : peu ou pas d'atténuation ; vue gauche sombre : atténuation, mais jamais sous le plancher
    const a = lim(bright, green); const b = lim(dark, green); const raw = mk(dark, green);
    assert.ok(a[1] >= lin(0) && a[1] > b[1]);
    assert.ok(lin(b[1]) >= ad.floor * lin(raw[1]) - 1e-3, 'plancher');
    // rapport fuite / signal : au plus le plafond (hors plancher)
    const leak = (px) => 0.7152 * ad.fG * lin(px[1]) + 0.0722 * ad.fB * lin(px[2]);
    const pass = (px) => 0.2126 * lin(px[0]);
    const mid = lim([200, 200, 200], [200, 200, 200]); // fuite brute 0,54 : le plafond s'applique, le plancher non
    assert.ok(leak(mid) / pass(mid) <= ad.ceiling + 0.02, `fuite/signal ${leak(mid) / pass(mid)}`);
});

test('le flou du limiteur ne change pas une image uniforme', () => {
    const ad = L.BASES['rc-adaptive'].adaptive;
    const m = L.buildMatrices(L.presetProfile('rc-adaptive'));
    const n = 7 * 5;
    const l = new Uint8ClampedArray(4 * n); const r = new Uint8ClampedArray(4 * n);
    for (let i = 0; i < n; i++) { l.set([90, 90, 90, 255], 4 * i); r.set([180, 200, 160, 255], 4 * i); }
    const out = L.mixBuffers(l, r, m, false, ad, 7, 5);
    for (let i = 1; i < n; i++) { assert.deepEqual(Array.from(out.slice(4 * i, 4 * i + 4)), Array.from(out.slice(0, 4))); }
});

test('exportPlan : le rendu identique à la source renvoie l’original', () => {
    assert.equal(L.exportPlan('hsbs', 4608, 2592, 'sbs').original, true);
    assert.equal(L.exportPlan('htab', 1920, 1080, 'tab').original, true);
    assert.equal(L.exportPlan('fsbs', 3840, 1080, 'parallel').original, true);
    assert.equal(L.exportPlan('2d', 1000, 500, 'ana-rc').original, true);
});

test('exportPlan : tailles des rendus, chaque vue à son rapport réel', () => {
    assert.deepEqual(L.exportPlan('hsbs', 4608, 2592, 'ana-rc'), { original: false, width: 4608, height: 2592 });
    assert.deepEqual(L.exportPlan('hsbs', 4608, 2592, '2d'), { original: false, width: 4608, height: 2592 });
    assert.deepEqual(L.exportPlan('hsbs', 4608, 2592, 'parallel'), { original: false, width: 9216, height: 2592 });
    assert.deepEqual(L.exportPlan('hsbs', 4608, 2592, 'tab'), { original: false, width: 4608, height: 2592 });
    assert.deepEqual(L.exportPlan('fsbs', 3840, 1080, 'sbs'), { original: false, width: 1920, height: 1080 });
    assert.deepEqual(L.exportPlan('htab', 1920, 1080, 'sbs'), { original: false, width: 1920, height: 1080 });
});

test('exportPlan : un rendu trop grand est réduit (dimensions paires)', () => {
    const p = L.exportPlan('hsbs', 16000, 9000, 'parallel');
    assert.ok(p.width * p.height <= 36e6 + 1e5 && p.width % 2 === 0 && p.height % 2 === 0, JSON.stringify(p));
});

test('rc-ecran : préréglage par défaut rouge/cyan, identique au réglage personnel de référence', () => {
    assert.equal(L.DEFAULT_PRESET.rc, 'rc-ecran');
    assert.equal(L.PRESET_IDS[0], 'rc-ecran');
    const custom = L.normalizeProfile({ id: 'custom-x', name: 'Mon écran OK', base: 'rc-lens', gainL: 1, gainR: 0.84, ghostL: 0, ghostR: 0, saturation: 1, pedestal: 0.07, cancel: true, lensL: '#ff2d2d', lensR: '#2dd2ff' });
    const preset = L.presetProfile('rc-ecran');
    const { id, name, base, ...a } = custom;
    const { id: i2, name: n2, base: b2, ...b } = preset;
    assert.deepEqual(b, a);
    assert.deepEqual(L.buildMatrices(preset), L.buildMatrices(custom));
});
