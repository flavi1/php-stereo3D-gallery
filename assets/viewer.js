/*
 * Visionneuse stéréo : rendu en SVG (pas de canvas), plein écran, diaporama, contrôles qui se
 * masquent 5 s après le dernier mouvement de souris, réglages et calibrage des anaglyphes.
 *
 * Accessibilité : la visionneuse est un <div role="dialog" aria-modal="true"> (un <dialog> natif ne
 * peut pas passer en plein écran) ; le reste de la page est rendu inerte, le focus est piégé,
 * Échap ferme et le focus revient sur la vignette. Réglages et calibrage sont de vrais <dialog>
 * modaux. Carrousel ARIA (APG), contrôles joignables au clavier même masqués (ils réapparaissent
 * dès qu'une touche est pressée ou qu'un contrôle reçoit le focus), annonces par régions live,
 * diaporama arrêté par défaut avec bouton pause.
 */
(function () {
    'use strict';

    var L = window.Stereo3DLayout;
    var dataEl = document.getElementById('gallery-data');
    var viewer = document.getElementById('viewer');
    if (!L || !dataEl || !viewer || typeof HTMLDialogElement !== 'function') {
        return; // sans JavaScript (ou navigateur ancien) : les vignettes ouvrent l'image d'origine
    }

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var IDLE_MS = 5000;
    var CACHE_SIZE = 5;
    var DEFAULT_CONVERGE = 0.023; // mesuré sur l'appareil 3D de l'auteur : vue droite décalée de 2,3 %
    var MAX_CUSTOM_PROFILES = 30;
    var MAX_CANVAS_PIXELS = 4000000; // au-delà, le canvas est calculé en plus basse résolution puis agrandi
    var STORAGE_KEY = 'stereo3d-gallery';
    var PROFILES_KEY = 'stereo3d-gallery-profiles';

    var data = JSON.parse(dataEl.textContent);
    var photos = data.photos;
    var t = data.i18n;
    var modeLabels = data.modeLabels;

    var $ = function (id) { return document.getElementById(id); };
    var el = {
        stage: $('viewer-stage'), svg: $('viewer-svg'), alt: $('viewer-alt'), error: $('viewer-error'), loading: $('viewer-loading'),
        title: $('viewer-title'), top: $('viewer-top'), bottom: $('viewer-bottom'),
        close: $('viewer-close'), settingsBtn: $('viewer-settings'), download: $('viewer-download'), dlFormat: $('viewer-download-format'), dlMore: $('viewer-download-more'), dlSplit: $('viewer-download-split'), music: $('viewer-music'), card: $('viewer-card'), remove: $('viewer-remove'),
        fullscreen: $('viewer-fullscreen'), prev: $('viewer-prev'), next: $('viewer-next'),
        play: $('viewer-play'), playIcon: $('viewer-play-icon'), slower: $('viewer-slower'),
        faster: $('viewer-faster'), interval: $('viewer-interval'),
        vplay: $('viewer-vplay'), vplayIcon: $('viewer-vplay-icon'), seek: $('viewer-seek'), vtime: $('viewer-time'),
        bigplay: $('viewer-bigplay'), live: $('viewer-live'), status: $('viewer-status'),
        settings: $('settings'), mode: $('settings-mode'), swap: $('settings-swap'), loop: $('settings-loop'), rendererBox: $('settings-renderer-box'), renderer: $('settings-renderer'), convergeBox: $('settings-converge-box'), converge: $('settings-converge'),
        convergeValue: $('settings-converge-value'), convergeReset: $('settings-converge-reset'),
        profileBox: $('settings-profile-box'), profile: $('settings-profile'),
        calibrateBtn: $('settings-calibrate'), deleteBtn: $('settings-delete'),
        exportBtn: $('settings-export'), importBtn: $('settings-import'), importFile: $('settings-import-file'),
        settingsClose: $('settings-close'), settingsStatus: $('settings-status'), settingsMessage: $('settings-message'),
        calib: $('calib'), calibSvg: $('calib-svg'), calibInstruction: $('calib-instruction'),
        calibName: $('calib-name'), calibMessage: $('calib-message'),
        calibSave: $('calib-save'), calibCancel: $('calib-cancel'), calibReset: $('calib-reset')
    };
    var labels = {
        play: el.play.getAttribute('aria-label'),
        fullscreen: el.fullscreen.textContent
    };
    var pauseLabel = null; // lu dans l'attribut data-pause du bouton de lecture

    // ---------------------------------------------------------------- état

    var state = {
        index: 0,
        mode: '2d',
        swap: false,
        converge: DEFAULT_CONVERGE, // décalage de la vue droite (anaglyphes), fraction de la largeur d'une vue
        intervalIndex: L.DEFAULT_INTERVAL_INDEX,
        renderer: 'svg',     // rendu des anaglyphes de photos : 'svg' (filtre) ou 'canvas' (calcul par pixel)
        profile: { rc: L.DEFAULT_PRESET.rc, gm: L.DEFAULT_PRESET.gm, ab: L.DEFAULT_PRESET.ab }, // id choisi par famille (rendu SVG)
        profileCanvas: { rc: L.DEFAULT_PRESET.rc, gm: L.DEFAULT_PRESET.gm, ab: L.DEFAULT_PRESET.ab }, // idem pour le rendu canvas
        custom: [],          // réglages personnels (normalisés)
        playing: false,
        current: null,       // { photo, img, w, h } de la photo affichée
        token: 0,            // invalide les chargements dépassés
        pushed: false,       // une entrée d'historique a été ajoutée à l'ouverture
        lastInput: 'mouse',
        selectOpen: false,
        opener: null,        // élément qui avait le focus avant l'ouverture (vignette)
        inerted: []          // éléments de la page rendus inertes pendant l'affichage
    };
    var cache = new Map();   // index -> { photo, kind, w, h }
    var vids = [];           // éléments <video> de la scène : œil gauche, œil droit, anaglyphe
    var videoState = { playing: false, time: 0, master: null, shown: [], timer: null };
    var playTimer = null;
    var idleTimer = null;

    // ---------------------------------------------------------------- stockage (best effort)

    function loadPrefs() {
        try {
            var saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
            if (saved.mode && modeLabels[saved.mode]) { state.mode = saved.mode; }
            state.swap = !!saved.swap;
            if (L.RENDERERS.indexOf(saved.renderer) >= 0) { state.renderer = saved.renderer; }
            if (typeof saved.converge === 'number' && isFinite(saved.converge)) {
                state.converge = Math.max(-L.CONVERGE_MAX, Math.min(L.CONVERGE_MAX, saved.converge));
            }
            if (typeof saved.intervalIndex === 'number' && saved.intervalIndex >= 0 &&
                saved.intervalIndex < L.INTERVALS.length) {
                state.intervalIndex = saved.intervalIndex;
            }
            [['profile', 'profile'], ['profileCanvas', 'profileCanvas']].forEach(function (pair) {
                var from = saved[pair[0]];
                if (from && typeof from === 'object') {
                    L.FAMILIES.forEach(function (f) {
                        if (typeof from[f] === 'string') { state[pair[1]][f] = from[f]; }
                    });
                }
            });
        } catch (e) { /* stockage indisponible : on garde les valeurs par défaut */ }
        try {
            var list = JSON.parse(localStorage.getItem(PROFILES_KEY) || '[]');
            state.custom = (Array.isArray(list) ? list : []).map(L.normalizeProfile)
                .filter(Boolean).slice(0, MAX_CUSTOM_PROFILES);
        } catch (e) { state.custom = []; }
        // un réglage choisi mais disparu : retour au préréglage de la famille
        L.RENDERERS.forEach(function (r) {
            L.FAMILIES.forEach(function (f) {
                if (!usableProfile(state[profileKey(r)][f], f, r)) { state[profileKey(r)][f] = L.DEFAULT_PRESET[f]; }
            });
        });
    }

    function savePrefs() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({
                mode: state.mode, swap: state.swap, renderer: state.renderer, converge: state.converge, intervalIndex: state.intervalIndex,
                profile: state.profile, profileCanvas: state.profileCanvas
            }));
        } catch (e) { /* ignoré */ }
    }

    function saveProfiles() {
        try { localStorage.setItem(PROFILES_KEY, JSON.stringify(state.custom)); } catch (e) { /* ignoré */ }
    }

    // ---------------------------------------------------------------- annonces

    function fmt(text, vars) {
        return text.replace(/\{(\w+)\}/g, function (m, k) { return k in vars ? vars[k] : m; });
    }

    function say(region, text) {
        region.textContent = '';
        window.setTimeout(function () { region.textContent = text; }, 40);
    }

    // Vitesse automatique (diaporama « synchronisé sur l'audio ») : la dernière photo se termine avec le dernier morceau.
    var auto = { on: false, seconds: 0 };

    function intervalSeconds() { return auto.on && auto.seconds > 0 ? auto.seconds : L.INTERVALS[state.intervalIndex]; }

    function measureTrack(url) {
        return new Promise(function (resolve) {
            var probe = new Audio();
            var done = function (value) { probe.removeAttribute('src'); resolve(value); };
            var timer = window.setTimeout(function () { done(NaN); }, 10000);
            probe.preload = 'metadata';
            probe.addEventListener('loadedmetadata', function () { window.clearTimeout(timer); done(probe.duration); });
            probe.addEventListener('error', function () { window.clearTimeout(timer); done(NaN); });
            probe.src = url;
        });
    }

    function computeAuto() {
        if (!auto.on || !tracks.length || !photos.length) { auto.seconds = 0; return Promise.resolve(); }
        var unknown = photos.filter(function (p) { return p.kind === 'video' && !(p.duration > 0); });
        var movies0 = window.S3DDuration ? Promise.all(unknown.map(function (p) {
            return window.S3DDuration.measure(p.url).then(function (d) { if (d > 0) { p.duration = d; } });
        })) : Promise.resolve();
        return movies0.then(function () { return Promise.all(tracks.map(measureTrack)); }).then(function (durations) {
            var total = durations.reduce(function (sum, d) { return sum + (isFinite(d) ? d : 0); }, 0);
            // Les vidéos sont lues jusqu'au bout : leur durée est retirée de l'audio, le reste est réparti sur les photos fixes.
            var movies = 0;
            var stills = 0;
            photos.forEach(function (p) {
                if (p.kind === 'video') { movies += p.duration || 0; } else if (isCard(p)) { movies += p.seconds || 0; } else { stills++; } // un message ou un lieu garde sa durée propre
            });
            auto.seconds = total > 0 && stills > 0 ? Math.min(600, Math.max(1, Math.round((total - movies) / stills * 10) / 10)) : 0;
            updateInterval();
            if (state.playing) { schedule(); }
        });
    }

    // ---------------------------------------------------------------- réglages de couleur

    function presetName(id) { return t['preset_' + id] || id; }

    function profileById(id) {
        var preset = L.presetProfile(id);
        if (preset) { preset.name = presetName(id); return preset; }
        for (var i = 0; i < state.custom.length; i++) {
            if (state.custom[i].id === id) { return state.custom[i]; }
        }
        return null;
    }

    function isCustom(profile) { return !!profile && profile.id.indexOf('custom-') === 0; }

    function profileKey(renderer) { return renderer === 'canvas' ? 'profileCanvas' : 'profile'; }

    // Un réglage est utilisable avec un rendu s'il existe, est de la bonne famille et, pour un préréglage
    // propre au canvas, si le rendu est le canvas. Les réglages personnels marchent avec les deux.
    function usableProfile(id, family, renderer) {
        var p = profileById(id);
        if (!p || p.family !== family) { return false; }
        return !(L.BASES[id] && L.BASES[id].canvasOnly && renderer !== 'canvas');
    }

    function currentProfile() {
        var family = L.familyOf(state.mode) || 'rc';
        return profileById(state[profileKey(state.renderer)][family]) || L.presetProfile(L.DEFAULT_PRESET[family]);
    }

    function newProfileId() {
        return 'custom-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    }

    // ---------------------------------------------------------------- scène SVG

    var eyes = {};
    var ana = {};
    var cnv = { key: '', left: null, right: null, out: null, w: 0, h: 0, fo: null, canvas: null, ctx: null, eyeL: null, eyeR: null };

    function svgEl(name, attrs) {
        var node = document.createElementNS(SVG_NS, name);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        return node;
    }

    /**
     * Filtre anaglyphe en une passe : la vue droite est décalée sur la vue gauche (feOffset),
     * chaque matrice est séparée en parties positive et négative (voir splitHalf) et la sortie
     * vaut 2·(P_g + P_d) − 2·(N_g + N_d), écrêtée une seule fois à la fin : les coefficients
     * négatifs de Dubois sont donc appliqués exactement.
     */
    function makeAnaFilter(id) {
        var filter = svgEl('filter', {
            id: id, filterUnits: 'userSpaceOnUse', primitiveUnits: 'userSpaceOnUse',
            'color-interpolation-filters': 'sRGB'
        });
        var matrix = function (input, result) {
            return svgEl('feColorMatrix', { 'in': input, type: 'matrix', result: result });
        };
        var sum = function (a, b, result) {
            return svgEl('feComposite', { 'in': a, in2: b, operator: 'arithmetic', k1: 0, k2: 1, k3: 1, k4: 0, result: result });
        };
        var current = null;
        // Deux montages, tous deux avec la vue droite décalée sur la vue gauche (feOffset) :
        //  - simple (Dubois tel que décrit, ancien rendu) : chaque œil est écrêté seul, puis on additionne ;
        //  - avec soustraction (cancel) : chaque matrice est séparée en parties positive et négative
        //    (voir splitHalf) et la sortie vaut 2·(P_g + P_d) − 2·(N_g + N_d), écrêtée une seule fois.
        var build = function (cancel) {
            current = cancel;
            filter.textContent = '';
            var shift = svgEl('feOffset', { 'in': 'SourceGraphic', result: 'r' });
            var nodes = [shift];
            if (cancel) {
                var invert = svgEl('feComponentTransfer', { 'in': 'n', result: 'nb' });
                ['R', 'G', 'B'].forEach(function (c) {
                    invert.appendChild(svgEl('feFunc' + c, { type: 'linear', slope: -2, intercept: 1 }));
                });
                nodes.push(matrix('SourceGraphic', 'pl'), matrix('r', 'pr'), matrix('SourceGraphic', 'nl'), matrix('r', 'nr'),
                    sum('pl', 'pr', 'p'), sum('nl', 'nr', 'n'), invert,
                    svgEl('feComposite', { 'in': 'p', in2: 'nb', operator: 'arithmetic', k1: 0, k2: 2, k3: 1, k4: -1 }));
            } else {
                nodes.push(matrix('SourceGraphic', 'pl'), matrix('r', 'pr'), sum('pl', 'pr', 'out'));
            }
            nodes.forEach(function (n) { filter.appendChild(n); });
            return nodes;
        };
        var nodes = build(false);
        return {
            node: filter,
            update: function (matrices, region, offset, cancel) {
                cancel = !!cancel;
                if (cancel !== current) { nodes = build(cancel); }
                var set = function (i, values) { nodes[i].setAttribute('values', values.join(' ')); };
                if (cancel) {
                    var left = L.splitHalf(matrices.left);
                    var right = L.splitHalf(matrices.right);
                    set(1, left.pos); set(2, right.pos); set(3, left.neg); set(4, right.neg);
                } else {
                    set(1, matrices.left); set(2, matrices.right);
                }
                nodes[0].setAttribute('dx', offset.dx.toFixed(2));
                nodes[0].setAttribute('dy', offset.dy.toFixed(2));
                filter.setAttribute('x', region.x.toFixed(2));
                filter.setAttribute('y', region.y.toFixed(2));
                filter.setAttribute('width', region.w.toFixed(2));
                filter.setAttribute('height', region.h.toFixed(2));
            }
        };
    }

    // Une vidéo dans une scène SVG : <foreignObject> à la taille de la vidéo, recadré comme une photo par le
    // viewBox de l'œil (ou filtré en anaglyphe). Les styles passent par une classe (CSP : pas de style en ligne).
    function makeMovie() {
        var fo = svgEl('foreignObject', { x: 0, y: 0, width: 1, height: 1, display: 'none' });
        var video = document.createElement('video');
        video.className = 'vid';
        video.playsInline = true;
        video.preload = 'auto';
        video.disablePictureInPicture = true;
        video.setAttribute('tabindex', '-1');
        video.addEventListener('timeupdate', function () {
            if (video === videoState.master) { videoState.time = video.currentTime; updateVideoUI(); }
        });
        // La durée est connue dès les métadonnées : elle s'affiche avant la lecture (et sert aux estimations).
        video.addEventListener('loadedmetadata', function () { onVideoDuration(video); });
        video.addEventListener('durationchange', function () { onVideoDuration(video); });
        video.addEventListener('ended', function () { if (video === videoState.master) { onVideoEnded(); } });
        video.addEventListener('error', function () { // vidéo illisible : le diaporama passe à la suite
            if (video === videoState.master && state.playing) {
                window.clearTimeout(playTimer);
                playTimer = window.setTimeout(advance, 1500);
            }
        });
        fo.appendChild(video);
        return { fo: fo, video: video };
    }

    function buildScene() {
        var defs = svgEl('defs');
        ana.filter = makeAnaFilter('f-ana');
        ana.clipRect = svgEl('rect');
        var clip = svgEl('clipPath', { id: 'c-ana' });
        clip.appendChild(ana.clipRect);
        defs.appendChild(ana.filter.node);
        defs.appendChild(clip);
        el.svg.appendChild(defs);
        el.svg.appendChild(svgEl('rect', { x: 0, y: 0, width: '100%', height: '100%', fill: '#000' }));
        ['left', 'right'].forEach(function (side) {
            var group = svgEl('g', { 'class': 'eye eye--' + side, 'aria-hidden': 'true' });
            var crop = svgEl('svg', { preserveAspectRatio: 'none', overflow: 'hidden' });
            var image = svgEl('image', { x: 0, y: 0, preserveAspectRatio: 'none' });
            var movie = makeMovie();
            crop.appendChild(image);
            crop.appendChild(movie.fo);
            group.appendChild(crop);
            el.svg.appendChild(group);
            eyes[side] = { group: group, crop: crop, image: image, fo: movie.fo, video: movie.video };
        });
        ana.group = svgEl('g', { 'class': 'ana', 'aria-hidden': 'true', 'clip-path': 'url(#c-ana)', display: 'none' });
        var filtered = svgEl('g', { filter: 'url(#f-ana)' });
        ana.image = svgEl('image', { preserveAspectRatio: 'none' });
        var anaMovie = makeMovie();
        ana.fo = anaMovie.fo;
        ana.video = anaMovie.video;
        filtered.appendChild(ana.image);
        filtered.appendChild(ana.fo);
        ana.group.appendChild(filtered);
        el.svg.appendChild(ana.group);
        // rendu canvas : un <canvas> dans un <foreignObject> (position par attributs, sans style en ligne)
        cnv.fo = svgEl('foreignObject', { x: 0, y: 0, width: 1, height: 1, display: 'none', 'aria-hidden': 'true' });
        cnv.canvas = document.createElement('canvas');
        cnv.canvas.className = 'viewer__canvas';
        cnv.canvas.setAttribute('aria-hidden', 'true');
        cnv.fo.appendChild(cnv.canvas);
        el.svg.appendChild(cnv.fo);
        vids = [eyes.left.video, eyes.right.video, ana.video];
    }

    // Rendu canvas : chaque vue est dessinée à la taille de l'écran (la vue droite décalée comme avec le
    // filtre SVG), puis mélangée pixel par pixel. Les deux tampons sont gardés tant que la photo, la taille
    // ou le décalage ne changent pas : changer de réglage de couleur ne refait que le mélange.
    function renderCanvas(cur, g, prof) {
        var dpr = window.devicePixelRatio || 1;
        var scale = Math.min(dpr, Math.sqrt(MAX_CANVAS_PIXELS / (g.clip.w * g.clip.h)));
        var cw = Math.max(1, Math.round(g.clip.w * scale));
        var ch = Math.max(1, Math.round(g.clip.h * scale));
        var key = [cur.photo.url, cw, ch, g.image.x, g.image.y, g.image.w, g.image.h, g.shift.dx, g.shift.dy, g.clip.x, g.clip.y].join('|');
        if (cnv.key !== key) {
            [['eyeL', 0, 0, 'left'], ['eyeR', g.shift.dx, g.shift.dy, 'right']].forEach(function (e) {
                var c = cnv[e[0]] || (cnv[e[0]] = document.createElement('canvas'));
                c.width = cw;
                c.height = ch;
                var ctx = c.getContext('2d', { willReadFrequently: true });
                ctx.imageSmoothingEnabled = true;
                ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(cur.img, (g.image.x - g.clip.x + e[1]) * scale, (g.image.y - g.clip.y + e[2]) * scale, g.image.w * scale, g.image.h * scale);
                cnv[e[3]] = ctx.getImageData(0, 0, cw, ch).data;
            });
            cnv.key = key;
            cnv.w = cw;
            cnv.h = ch;
            cnv.out = null;
        }
        var def = L.BASES[prof.base];
        cnv.out = L.mixBuffers(cnv.left, cnv.right, L.buildMatrices(prof), prof.cancel, def && def.adaptive || null, cw, ch, cnv.out);
        if (cnv.canvas.width !== cw || cnv.canvas.height !== ch) { cnv.canvas.width = cw; cnv.canvas.height = ch; }
        if (!cnv.ctx) { cnv.ctx = cnv.canvas.getContext('2d'); }
        cnv.ctx.putImageData(new ImageData(cnv.out, cw, ch), 0, 0);
        cnv.fo.setAttribute('x', g.clip.x);
        cnv.fo.setAttribute('y', g.clip.y);
        cnv.fo.setAttribute('width', g.clip.w);
        cnv.fo.setAttribute('height', g.clip.h);
        cnv.fo.removeAttribute('display');
    }

    function placeEye(side, dest, src) {
        var eye = eyes[side];
        if (!dest) {
            eye.group.setAttribute('display', 'none');
            return;
        }
        eye.group.removeAttribute('display');
        eye.crop.setAttribute('x', dest.x.toFixed(2));
        eye.crop.setAttribute('y', dest.y.toFixed(2));
        eye.crop.setAttribute('width', dest.w.toFixed(2));
        eye.crop.setAttribute('height', dest.h.toFixed(2));
        eye.crop.setAttribute('viewBox', [src.x, src.y, src.w, src.h].join(' '));
    }

    function render() {
        var cur = state.current;
        var vw = el.stage.clientWidth;
        var vh = el.stage.clientHeight;
        if (!cur || !vw || !vh) { return; }
        if (cur.kind === 'card') { layoutCard(); return; }
        el.svg.setAttribute('viewBox', '0 0 ' + vw + ' ' + vh);
        var rects = L.eyeRects(cur.photo.layout, cur.w, cur.h);
        // une image 2D n'a qu'une vue : l'anaglyphe n'a rien à séparer, on l'affiche telle quelle (sans coloration)
        var flat = cur.photo.layout === '2d';
        if (L.isAnaglyph(state.mode) && !flat) {
            var g = L.anaglyphGeometry(rects, cur.w, cur.h, vw, vh, state.swap, state.converge);
            eyes.left.group.setAttribute('display', 'none');
            eyes.right.group.setAttribute('display', 'none');
            var prof = currentProfile();
            if (state.renderer === 'canvas' && cur.kind === 'image') { // photos seulement : les vidéos restent en SVG
                ana.group.setAttribute('display', 'none');
                renderCanvas(cur, g, prof);
                return;
            }
            cnv.fo.setAttribute('display', 'none');
            ana.group.removeAttribute('display');
            ana.filter.update(L.buildMatrices(prof), g.image, g.shift, prof.cancel);
            ana.clipRect.setAttribute('x', g.clip.x);
            ana.clipRect.setAttribute('y', g.clip.y);
            ana.clipRect.setAttribute('width', g.clip.w);
            ana.clipRect.setAttribute('height', g.clip.h);
            ana.image.setAttribute('x', g.image.x.toFixed(2));
            ana.image.setAttribute('y', g.image.y.toFixed(2));
            ana.image.setAttribute('width', g.image.w.toFixed(2));
            ana.image.setAttribute('height', g.image.h.toFixed(2));
            ['x', 'y', 'width', 'height'].forEach(function (k) {
                ana.fo.setAttribute(k, (k === 'x' ? g.image.x : k === 'y' ? g.image.y : k === 'width' ? g.image.w : g.image.h).toFixed(2));
            });
            syncVideos([ana.video]);
            return;
        }
        ana.group.setAttribute('display', 'none');
        cnv.fo.setAttribute('display', 'none');
        // Sortie identique à la source (3D côte à côte → mode côte à côte, haut/bas → haut/bas, sans inversion) :
        // une seule vidéo, lue telle quelle, sans découpe. Un seul décodage, donc rien à synchroniser.
        if (cur.kind === 'video' && !state.swap) {
            var same = null;
            if (state.mode === 'sbs' && (cur.photo.layout === 'hsbs' || cur.photo.layout === 'fsbs')) {
                var pl = L.placeEyes('sbs', rects.aspect, vw, vh);
                if (pl.left.x < 0.5) { same = { x: 0, y: pl.left.y, w: vw, h: pl.left.h }; } // pleine largeur
            } else if (state.mode === 'tab' && (cur.photo.layout === 'htab' || cur.photo.layout === 'ftab')) {
                var pt = L.placeEyes('tab', rects.aspect, vw, vh);
                if (pt.left.y < 0.5) { same = { x: pt.left.x, y: 0, w: pt.left.w, h: vh }; } // pleine hauteur
            }
            if (same) {
                placeEye('left', same, { x: 0, y: 0, w: cur.w, h: cur.h });
                placeEye('right', null, null);
                syncVideos([eyes.left.video]);
                return;
            }
        }
        var srcLeft = state.swap ? rects.right : rects.left;
        var srcRight = state.swap ? rects.left : rects.right;
        var dest = L.placeEyes(L.isAnaglyph(state.mode) ? '2d' : state.mode, rects.aspect, vw, vh);
        placeEye('left', dest.left, srcLeft);
        placeEye('right', dest.right, srcRight);
        syncVideos([dest.left ? eyes.left.video : null, dest.right ? eyes.right.video : null].filter(Boolean));
    }


    // ---------------------------------------------------------------- messages et changements de lieu

    function isCard(photo) { return !!photo && (photo.kind === 'message' || photo.kind === 'place'); }

    var cardRun = { raf: 0, start: 0, anims: [], mapWaiting: false };
    var SVG_NS = 'http://www.w3.org/2000/svg';
    var WORLD_URL = '?asset=world-map.js&v=1';

    function svgEl(name, attrs, parent) {
        var node = document.createElementNS(SVG_NS, name);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        if (parent) { parent.appendChild(node); }
        return node;
    }

    function stopCard() {
        window.cancelAnimationFrame(cardRun.raf);
        cardRun.raf = 0;
        cardRun.anims = [];
    }

    function hideCard() {
        stopCard();
        cardRun.start = 0;
        if (el.card) { el.card.hidden = true; el.card.textContent = ''; }
    }

    // La carte du monde (assez lourde) ne se charge que lorsqu'un changement de lieu est affiché.
    // Détail de la carte : au-dessous de DETAIL_MAX_W (en dixièmes de degré) on utilise les tuiles 1:10 M (assets/world/C-R.js,
    // cellules de 30°), chargées à la demande ; en attendant, le planisphère simplifié reste affiché.
    var DETAIL_MAX_W = 400;
    var tileState = {}; // clé → 'loading' | 'done' | 'failed'
    function tilesFor(view) {
        var list = [];
        if (view.w > DETAIL_MAX_W) { return list; }
        [-3600, 0, 3600].forEach(function (dx) {
            for (var c = 0; c < 12; c++) {
                for (var r = 0; r < 6; r++) {
                    var x0 = c * 300 + dx, y0 = r * 300;
                    if (x0 + 300 < view.x || x0 > view.x + view.w || y0 + 300 < view.y || y0 > view.y + view.h) { continue; }
                    list.push({ key: c + '-' + r, dx: dx });
                }
            }
        });
        return list;
    }
    function tileReady(key) { return !!(window.S3DTiles && window.S3DTiles[key]); }
    function loadTiles(tiles, callback) {
        tiles.forEach(function (tile) {
            if (tileState[tile.key]) { return; }
            tileState[tile.key] = 'loading';
            var script = document.createElement('script');
            script.src = '?asset=world/' + tile.key + '.js&v=1';
            script.onload = function () { tileState[tile.key] = 'done'; callback(); };
            script.onerror = function () { tileState[tile.key] = 'failed'; };
            document.head.appendChild(script);
        });
    }
    function tilesComplete(tiles) { return tiles.every(function (tile) { return tileReady(tile.key); }); }

    function withWorld(callback) {
        if (window.S3DWorld) { callback(); return; }
        if (cardRun.mapWaiting) { return; }
        cardRun.mapWaiting = true;
        var script = document.createElement('script');
        script.src = WORLD_URL;
        script.onload = function () { cardRun.mapWaiting = false; callback(); };
        script.onerror = function () { cardRun.mapWaiting = false; callback(); }; // sans carte : seuls le tracé et les noms s'affichent
        document.head.appendChild(script);
    }

    function showCard(entry) {
        el.card.hidden = false;
        el.card.setAttribute('role', 'img');
        el.card.setAttribute('aria-label', entry.photo.alt || entry.photo.title || '');
        cardRun.start = 0;
        if (entry.photo.kind === 'place') {
            layoutCard();
            withWorld(function () { if (state.current === entry) { cardRun.start = 0; layoutCard(); } });
        } else {
            layoutCard();
        }
    }

    function messagePage(photo) {
        var page = document.createElement('div');
        page.className = 'card__page card__page--' + (photo.bg || 'dark');
        var box = document.createElement('div');
        box.className = 'card__box';
        if (photo.headline) { var h = document.createElement('p'); h.className = 'card__title'; h.textContent = photo.headline; box.appendChild(h); }
        if (photo.text) { var d = document.createElement('p'); d.className = 'card__text'; d.textContent = photo.text; box.appendChild(d); }
        page.appendChild(box);
        return page;
    }

    // Plan fixe en dixièmes de degré (x = (longitude + 180) × 10, y = (90 − latitude) × 10), le départ et l'arrivée
    // pris par le plus court chemin : au-delà de l'antiméridien, l'arrivée est décalée d'un tour de carte.
    function mapGeometry(photo, aspect, top, bottom) {
        // top / bottom : parts de la hauteur recouvertes par les barres de commandes ; le trajet est cadré dans la bande visible.
        var band = Math.max(0.3, 1 - top - bottom);
        aspect = aspect / band;
        var a = { x: (photo.from.lon + 180) * 10, y: (90 - photo.from.lat) * 10 };
        var b = { x: (photo.to.lon + 180) * 10, y: (90 - photo.to.lat) * 10 };
        if (b.x - a.x > 1800) { b.x -= 3600; } else if (a.x - b.x > 1800) { b.x += 3600; }
        var dx = b.x - a.x;
        var dy = b.y - a.y;
        var dist = Math.sqrt(dx * dx + dy * dy);
        var mid = { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
        // courbe en arc, bombée vers le nord
        var nx = -dy / (dist || 1);
        var ny = dx / (dist || 1);
        if (ny > 0) { nx = -nx; ny = -ny; }
        var bulge = dist * 0.18;
        var ctrl = { x: mid.x + nx * bulge, y: mid.y + ny * bulge };
        var minX = Math.min(a.x, b.x, ctrl.x);
        var maxX = Math.max(a.x, b.x, ctrl.x);
        var minY = Math.min(a.y, b.y, ctrl.y);
        var maxY = Math.max(a.y, b.y, ctrl.y);
        var w = Math.max((maxX - minX) * 1.7, 8); // 0,8° au moins : un trajet de quelques dizaines de kilomètres reste lisible
        var h = Math.max((maxY - minY) * 1.7, 4);
        if (w / h < aspect) { w = h * aspect; } else { h = w / aspect; }
        if (w > 3600) { w = 3600; h = w / aspect; }
        var cx = (minX + maxX) / 2;
        var cy = (minY + maxY) / 2;
        var x0 = cx - w / 2;
        var fullH = h / band;
        var y0 = Math.max(0, Math.min(1800 - fullH, cy - h / 2 - top * fullH));
        h = fullH;
        var points = [];
        for (var i = 0; i <= 120; i++) {
            var u = i / 120;
            var m = 1 - u;
            points.push([m * m * a.x + 2 * m * u * ctrl.x + u * u * b.x, m * m * a.y + 2 * m * u * ctrl.y + u * u * b.y]);
        }
        return { a: a, b: b, view: { x: x0, y: y0, w: w, h: h }, band: band, points: points };
    }

    function placePage(photo, width, height, top, bottom) {
        var page = document.createElement('div');
        page.className = 'card__page card__page--map';
        var g = mapGeometry(photo, width / height, top / height, bottom / height);
        var unit = g.view.h * g.band / 100; // 1 % de la hauteur de la bande visible
        var svg = svgEl('svg', { viewBox: [g.view.x, g.view.y, g.view.w, g.view.h].join(' '), preserveAspectRatio: 'xMidYMid slice', 'aria-hidden': 'true', focusable: 'false', 'class': 'card__map' });
        svgEl('rect', { x: g.view.x - 4000, y: -2000, width: g.view.w + 8000, height: 6000, 'class': 'card__sea' }, svg);
        var tiles = tilesFor(g.view);
        var detailed = tiles.length > 0 && tilesComplete(tiles);
        if (tiles.length && !detailed) {
            loadTiles(tiles, function () {
                var cur = state.current;
                if (cur && cur.photo === photo && tilesComplete(tiles)) { layoutCard(); }
            });
        }
        if (detailed) {
            var kk = 0.01; // les tuiles sont en millièmes de degré, la vue en dixièmes
            tiles.forEach(function (tile) {
                var T = window.S3DTiles[tile.key];
                var tr = 'translate(' + tile.dx + ' 0) scale(' + kk + ')';
                svgEl('path', { d: T.land, 'class': 'card__land card__land--detail', transform: tr }, svg);
                if (T.borders) { svgEl('path', { d: T.borders, 'class': 'card__borders', transform: tr, 'stroke-width': (unit * 0.07 / kk).toFixed(0) }, svg); }
            });
        } else if (window.S3DWorld) {
            var W = window.S3DWorld;
            [-3600, 0, 3600].forEach(function (dx) {
                if (g.view.x + g.view.w < dx || g.view.x > dx + 3600) { return; }
                var land = svgEl('path', { d: W.land, 'class': 'card__land', transform: 'translate(' + dx + ' 0)', 'stroke-width': (unit * 0.12).toFixed(2) }, svg);
                void land;
                svgEl('path', { d: W.borders, 'class': 'card__borders', transform: 'translate(' + dx + ' 0)', 'stroke-width': (unit * 0.08).toFixed(2) }, svg);
            });
        }
        var trail = svgEl('path', { d: '', 'class': 'card__trail', 'stroke-width': (unit * 0.7).toFixed(2), 'stroke-linecap': 'round', 'stroke-dasharray': '0 ' + (unit * 1.9).toFixed(2) }, svg);
        var r = unit * 1.1;
        svgEl('circle', { cx: g.a.x, cy: g.a.y, r: r, 'class': 'card__from', 'stroke-width': (unit * 0.45).toFixed(2) }, svg);
        var to = svgEl('circle', { cx: g.b.x, cy: g.b.y, r: r, 'class': 'card__to', 'stroke-width': (unit * 0.3).toFixed(2) }, svg);
        to.setAttribute('display', 'none');
        var head = svgEl('circle', { cx: g.a.x, cy: g.a.y, r: r * 0.8, 'class': 'card__head', 'stroke-width': (unit * 0.3).toFixed(2) }, svg);
        var fs = (unit * 3.4).toFixed(2);
        var la = svgEl('text', { x: g.a.x, y: g.a.y - r * 2, 'text-anchor': 'middle', 'font-size': fs, 'stroke-width': (unit * 0.9).toFixed(2), 'class': 'card__label' }, svg);
        la.textContent = photo.from.name;
        var lb = svgEl('text', { x: g.b.x, y: g.b.y - r * 2, 'text-anchor': 'middle', 'font-size': fs, 'stroke-width': (unit * 0.9).toFixed(2), 'class': 'card__label' }, svg);
        lb.textContent = photo.to.name;
        lb.setAttribute('display', 'none');
        page.appendChild(svg);
        if (photo.caption) {
            var cap = document.createElement('p');
            cap.className = 'card__caption';
            cap.textContent = photo.caption;
            page.appendChild(cap);
        }
        cardRun.anims.push({ points: g.points, trail: trail, head: head, to: to, lb: lb, seconds: photo.seconds });
        return page;
    }

    // Une page est dessinée à la taille de la scène ; en 3D elle est reprise une fois par œil, réduite comme le veut le mode
    // (côte à côte : écrasée de moitié en largeur, haut/bas : en hauteur, vision parallèle : réduite de moitié).
    function layoutCard() {
        var cur = state.current;
        if (!cur || cur.kind !== 'card' || !el.card) { return; }
        var photo = cur.photo;
        var vw = el.stage.clientWidth;
        var vh = el.stage.clientHeight;
        if (!vw || !vh) { return; }
        var started = cardRun.start;
        stopCard();
        el.card.textContent = '';
        var mode = state.mode;
        var panes = [];
        if (mode === 'sbs') { panes = [{ x: 0, y: 0, w: vw / 2, h: vh, sx: 0.5, sy: 1 }, { x: vw / 2, y: 0, w: vw / 2, h: vh, sx: 0.5, sy: 1 }]; }
        else if (mode === 'tab') { panes = [{ x: 0, y: 0, w: vw, h: vh / 2, sx: 1, sy: 0.5 }, { x: 0, y: vh / 2, w: vw, h: vh / 2, sx: 1, sy: 0.5 }]; }
        else if (mode === 'parallel') { panes = [{ x: 0, y: 0, w: vw / 2, h: vh, sx: 0.5, sy: 0.5 }, { x: vw / 2, y: 0, w: vw / 2, h: vh, sx: 0.5, sy: 0.5 }]; }
        else { panes = [{ x: 0, y: 0, w: vw, h: vh, sx: 1, sy: 1 }]; }
        // Unité de mise en page (référence : 16:9). En portrait, la largeur seule donnerait des textes minuscules : on part de la
        // moyenne géométrique des deux côtés, un peu réduite pour que les titres ne se coupent pas en trop de lignes.
        var unit = Math.min(vw / 28, vh / 15.75);
        if (vh > vw) { unit = Math.max(unit, 0.75 * Math.sqrt(vw * vh) / 21); }
        // La barre de commandes du bas recouvre la scène : la légende se pose au-dessus d'elle.
        var barEl = document.getElementById('viewer-bottom');
        var stageBox = el.stage.getBoundingClientRect();
        var safeBottom = 0;
        var topEl = document.getElementById('viewer-top');
        var safeTop = 0;
        if (topEl && !topEl.hidden) { safeTop = Math.max(0, Math.round(topEl.getBoundingClientRect().bottom - stageBox.top)); }
        if (barEl && !barEl.hidden) { safeBottom = Math.max(0, Math.round(stageBox.bottom - barEl.getBoundingClientRect().top)); }
        // Légende : taille bornée par la bande visible (petit écran en paysage), et place réservée sous le trajet.
        var capFont = 0;
        var capReserve = 0;
        if (photo.kind === 'place' && photo.caption) {
            capFont = Math.max(11, Math.min(unit * 1.15, (vh - safeTop - safeBottom) * 0.13));
            var lines = Math.max(1, Math.ceil(photo.caption.length * capFont * 0.52 / (vw * 0.84)));
            capReserve = Math.round(capFont * (1.3 * lines + 1.4));
        }
        panes.forEach(function (spec) {
            var pane = document.createElement('div');
            pane.className = 'card__pane';
            pane.style.left = spec.x + 'px';
            pane.style.top = spec.y + 'px';
            pane.style.width = spec.w + 'px';
            pane.style.height = spec.h + 'px';
            var page = photo.kind === 'place' ? placePage(photo, vw, vh, safeTop, safeBottom + capReserve) : messagePage(photo);
            page.style.width = vw + 'px';
            page.style.height = vh + 'px';
            page.style.setProperty('--u', unit.toFixed(2) + 'px');
            page.style.setProperty('--safe-bottom', safeBottom + 'px');
            if (capFont) { page.style.setProperty('--cap-font', capFont.toFixed(1) + 'px'); }
            // en vision parallèle, la page réduite est centrée dans sa moitié ; sinon elle remplit la sienne
            var offsetY = spec.sy === 0.5 && spec.sx === 0.5 ? (spec.h - vh * 0.5) / 2 : 0;
            page.style.transform = 'translate(0px, ' + offsetY + 'px) scale(' + spec.sx + ', ' + spec.sy + ')';
            pane.appendChild(page);
            el.card.appendChild(pane);
        });
        if (photo.kind === 'place' && cardRun.anims.length) { runTrail(started); }
    }

    function easeInOut(u) { return u < 0.5 ? 2 * u * u : 1 - Math.pow(-2 * u + 2, 2) / 2; }

    function drawTrail(progress) {
        cardRun.anims.forEach(function (a) {
            var last = Math.max(1, Math.round(progress * (a.points.length - 1)));
            var d = 'M' + a.points[0][0].toFixed(1) + ' ' + a.points[0][1].toFixed(1);
            for (var i = 1; i <= last; i++) { d += 'L' + a.points[i][0].toFixed(1) + ' ' + a.points[i][1].toFixed(1); }
            a.trail.setAttribute('d', d);
            var p = a.points[last];
            a.head.setAttribute('cx', p[0].toFixed(1));
            a.head.setAttribute('cy', p[1].toFixed(1));
            var done = progress >= 1;
            a.head.setAttribute('display', done ? 'none' : 'inline');
            a.to.setAttribute('display', done ? 'inline' : 'none');
            a.lb.setAttribute('display', progress > 0.85 ? 'inline' : 'none');
        });
    }

    function runTrail(started) {
        var seconds = cardRun.anims[0].seconds || 8;
        var travel = Math.max(1, seconds * 0.7) * 1000; // le dernier tiers laisse la carte affichée
        if (!motionOk()) { drawTrail(1); return; }
        if (!cardRun.start) { cardRun.start = started || window.performance.now(); }
        var frame = function (now) {
            var u = Math.min(1, Math.max(0, (now - cardRun.start) / travel));
            drawTrail(easeInOut(u));
            cardRun.raf = u < 1 ? window.requestAnimationFrame(frame) : 0;
        };
        cardRun.raf = window.requestAnimationFrame(frame);
    }

    function setImage(entry) {
        var movie = entry.kind === 'video';
        ['left', 'right'].forEach(function (side) {
            var image = eyes[side].image;
            if (movie) {
                image.setAttribute('display', 'none');
                eyes[side].fo.setAttribute('width', entry.w);
                eyes[side].fo.setAttribute('height', entry.h);
                eyes[side].fo.removeAttribute('display');
                return;
            }
            eyes[side].fo.setAttribute('display', 'none');
            image.removeAttribute('display');
            image.setAttribute('href', shownUrl(entry.photo));
            image.setAttribute('width', entry.w);
            image.setAttribute('height', entry.h);
        });
        if (movie) {
            ana.image.setAttribute('display', 'none');
            ana.fo.removeAttribute('display');
        } else {
            ana.fo.setAttribute('display', 'none');
            ana.image.removeAttribute('display');
            ana.image.setAttribute('href', shownUrl(entry.photo));
        }
    }

    // ---------------------------------------------------------------- vidéos

    function fmtTime(seconds) {
        var s = Math.max(0, Math.floor(seconds || 0));
        return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
    }

    function isMovie() { return !!(state.current && state.current.kind === 'video'); }

    function movieDuration() {
        var m = videoState.master;
        return (m && isFinite(m.duration) && m.duration > 0) ? m.duration : (state.current ? state.current.photo.duration : 0) || 0;
    }

    function updateVideoUI() {
        var on = isMovie();
        [el.vplay, el.seek, el.vtime].forEach(function (node) { node.hidden = !on; });
        el.bigplay.hidden = !on || videoState.playing || !el.loading.hidden; // vidéo à l'arrêt : symbole « lecture » au centre
        if (!on) { return; }
        var dur = movieDuration();
        var text = fmtTime(videoState.time) + ' / ' + fmtTime(dur);
        el.vplay.setAttribute('aria-label', videoState.playing ? el.vplay.getAttribute('data-pause') : el.vplay.getAttribute('data-play'));
        var vuse = el.vplayIcon.querySelector('use');
        if (vuse) { vuse.setAttribute('href', videoState.playing ? '#i-video-pause' : '#i-video-play'); }
        if (document.activeElement !== el.seek) { el.seek.value = dur ? Math.round(videoState.time / dur * 1000) : 0; }
        el.seek.setAttribute('aria-valuetext', text);
        el.vtime.textContent = text;
    }

    // Les vidéos visibles dans le mode courant : la première est la référence (son et durée), les autres la suivent.
    function syncVideos(shown) {
        if (!isMovie()) { return; }
        var url = state.current.photo.url;
        var previous = videoState.master;
        videoState.shown = shown;
        videoState.master = shown[0] || null;
        vids.forEach(function (v) {
            if (shown.indexOf(v) < 0) {
                if (!v.paused) { v.pause(); }
                return;
            }
            if (v.getAttribute('src') !== url) {
                v.setAttribute('src', url);
                v.load();
            }
            v.muted = tracks.length > 0 || v !== videoState.master; // avec une playlist, les vidéos sont muettes
        });
        shown.forEach(function (v) { // une vidéo qui apparaît (changement de mode) reprend à l'instant courant
            if (v !== previous && Math.abs(v.currentTime - videoState.time) > 0.15) { seekWhenReady(v, videoState.time); }
        });
        if (videoState.playing) { shown.forEach(playElement); }
        updateVideoUI();
    }

    function seekWhenReady(v, time) {
        if (v.readyState >= 1) { v.currentTime = time; return; }
        v.addEventListener('loadedmetadata', function once() { v.removeEventListener('loadedmetadata', once); v.currentTime = time; });
    }

    function playElement(v) {
        var p = v.play();
        if (p && typeof p.catch === 'function') {
            p.catch(function () { // lecture refusée (autoplay) : la vidéo reste en pause, le bouton fonctionne
                if (v === videoState.master) {
                    videoState.playing = false; stopSync(); updateVideoUI(); syncMusic();
                    if (state.playing) { // diaporama : on n'attend pas indéfiniment une vidéo qui ne démarre pas
                        window.clearTimeout(playTimer);
                        playTimer = window.setTimeout(advance, intervalSeconds() * 1000);
                    }
                }
            });
        }
    }

    // Deux <video> lisent le même fichier (un par œil). Recaler l'œil droit à coups de currentTime toutes les 200 ms le
    // fige : chaque saut vide son tampon et le fait redécoder, donc il prend encore du retard. On procède autrement :
    //  - les deux vidéos avancent ou s'arrêtent ensemble (si l'une manque de données, l'autre l'attend, 2 s au plus) ;
    //  - un petit écart se rattrape en ajustant la vitesse de lecture de l'œil esclave (± 8 %), sans saut ;
    //  - on ne saute (currentTime) qu'au-delà d'une demi-seconde, et jamais pendant qu'un saut est en cours.
    function startSync() {
        window.clearInterval(videoState.timer);
        videoState.holdSince = 0;
        videoState.timer = window.setInterval(function () {
            var master = videoState.master;
            if (!master || !videoState.playing) { return; }
            var slaves = videoState.shown.filter(function (v) { return v !== master; });
            if (!slaves.length) { return; }
            var all = [master].concat(slaves);
            var ready = all.every(function (v) { return v.readyState >= 3 && !v.seeking; });
            var now = Date.now();
            if (!ready && !master.ended) {
                if (!videoState.holdSince) { videoState.holdSince = now; }
                if (now - videoState.holdSince < 2000) { // attente : tout le monde en pause sauf cas désespéré
                    all.forEach(function (v) { if (!v.paused) { v.pause(); } });
                    return;
                }
            }
            videoState.holdSince = 0;
            all.forEach(function (v) { if (v.paused && !master.ended) { playElement(v); } });
            slaves.forEach(function (v) {
                if (v.seeking) { return; }
                var drift = v.currentTime - master.currentTime; // > 0 : l'œil esclave est en avance
                if (Math.abs(drift) > 0.5) {
                    v.playbackRate = 1;
                    v.currentTime = master.currentTime;
                } else if (Math.abs(drift) > 0.03) {
                    v.playbackRate = Math.max(0.92, Math.min(1.08, 1 - drift * 1.5));
                } else if (v.playbackRate !== 1) {
                    v.playbackRate = 1;
                }
            });
        }, 150);
    }
    function stopSync() {
        window.clearInterval(videoState.timer);
        videoState.timer = null;
        vids.forEach(function (v) { if (v.playbackRate !== 1) { v.playbackRate = 1; } });
    }

    function playVideo() {
        if (!isMovie()) { return; }
        videoState.playing = true;
        videoState.shown.forEach(playElement);
        startSync();
        updateVideoUI();
        syncMusic();
    }

    function pauseVideo() {
        videoState.playing = false;
        stopSync();
        vids.forEach(function (v) { if (!v.paused) { v.pause(); } });
        updateVideoUI();
        syncMusic();
    }

    function resetVideos() { // changement de photo, fermeture : tout s'arrête et libère le réseau
        videoState.playing = false;
        videoState.time = 0;
        videoState.master = null;
        videoState.shown = [];
        stopSync();
        vids.forEach(function (v) {
            if (!v.paused) { v.pause(); }
            if (v.hasAttribute('src')) { v.removeAttribute('src'); v.load(); }
        });
    }

    function toggleVideo() {
        if (videoState.playing) { pauseVideo(); } else { playVideo(); }
    }

    function onVideoDuration(video) {
        if (video !== videoState.master || !isFinite(video.duration) || video.duration <= 0) { return; }
        var cur = state.current && state.current.photo;
        if (cur && cur.kind === 'video' && !(cur.duration > 0)) { cur.duration = video.duration; }
        updateVideoUI();
    }

    function onVideoEnded() {
        pauseVideo();
        if (state.playing) { window.clearTimeout(playTimer); advance(); } // diaporama : la fin de la vidéo fait avancer
    }

    function seekVideo(fraction) {
        var dur = movieDuration();
        if (!dur) { return; }
        videoState.time = fraction * dur;
        videoState.shown.forEach(function (v) { v.currentTime = videoState.time; });
        updateVideoUI();
    }

    // ---------------------------------------------------------------- chargement des photos

    var loading = new Map(); // index -> chargement d'image en cours

    // Image affichée : la vue réduite fabriquée par le serveur (profil « view ») si elle existe, sinon l'original.
    // Le téléchargement et les exports rendus repartent TOUJOURS de l'original en pleine taille.
    function shownUrl(photo) { return photo.view || photo.url; }

    function loadOriginal(photo) {
        if (!photo.view) { return Promise.resolve(state.current && state.current.photo === photo ? state.current : null).then(function (entry) { return entry || fetchOriginal(photo); }); }
        return fetchOriginal(photo);
    }

    function fetchOriginal(photo) {
        return new Promise(function (resolve, reject) {
            var img = new Image();
            img.onload = function () { resolve({ photo: photo, kind: 'image', img: img, w: img.naturalWidth, h: img.naturalHeight }); };
            img.onerror = function () { reject(new Error('load')); };
            img.src = photo.url;
        });
    }

    function load(index) {
        if (isCard(photos[index])) { // message ou changement de lieu : rien à charger
            return Promise.resolve({ photo: photos[index], kind: 'card', w: 1600, h: 900 });
        }
        if (cache.has(index)) {
            var hit = cache.get(index);
            cache.delete(index); // ré-insertion : plus récent
            cache.set(index, hit);
            return Promise.resolve(hit);
        }
        function remember(entry) {
            cache.set(index, entry);
            while (cache.size > CACHE_SIZE) {
                cache.delete(cache.keys().next().value);
            }
            return entry;
        }
        if (photos[index].kind === 'video') { // seules les métadonnées sont lues ici (dimensions telles qu'affichées)
            return new Promise(function (resolve, reject) {
                var probe = document.createElement('video');
                probe.preload = 'metadata';
                probe.muted = true;
                probe.onloadedmetadata = function () {
                    var entry = { photo: photos[index], kind: 'video', w: probe.videoWidth || photos[index].w, h: probe.videoHeight || photos[index].h };
                    probe.removeAttribute('src');
                    probe.load();
                    resolve(remember(entry));
                };
                probe.onerror = function () { reject(new Error('load')); };
                probe.src = photos[index].url;
            });
        }
        var pending = loading.get(index);
        if (pending) { return pending.promise; }
        var img = new Image();
        var job = { img: img };
        job.promise = new Promise(function (resolve, reject) {
            job.reject = reject;
            img.onload = function () {
                loading.delete(index);
                resolve(remember({ photo: photos[index], kind: 'image', img: img, w: img.naturalWidth, h: img.naturalHeight }));
            };
            img.onerror = function () { loading.delete(index); reject(new Error('load')); };
            img.src = shownUrl(photos[index]);
        });
        loading.set(index, job);
        return job.promise;
    }

    // Seule la photo demandée se charge : les préchargements des voisines encore en cours sont abandonnés
    // pour libérer le réseau (et le serveur, qui peut ne traiter qu'une requête à la fois).
    function cancelLoadsExcept(index) {
        loading.forEach(function (job, i) {
            if (i === index) { return; }
            loading.delete(i);
            job.img.onload = job.img.onerror = null;
            job.img.removeAttribute('src');
            job.promise.catch(function () { /* abandonné */ });
            job.reject(new Error('cancel'));
        });
    }

    function preloadAround(index) {
        [1, -1].forEach(function (d) {
            var i = L.wrapIndex(index, photos.length, d, true);
            if (i !== index && !cache.has(i)) { load(i).catch(function () { /* ignoré */ }); }
        });
    }

    // Nom proposé au téléchargement : « 2026-11-30_10_00_00.3D.HSBS.jpg » plutôt que « 10_00_00.3D.HSBS.jpg ».
    function downloadName(photo) {
        var m = /^(\d{4})\/(\d{2})\/(\d{2})\/([^/]+)$/.exec(photo.path);
        return m ? m[1] + '-' + m[2] + '-' + m[3] + '_' + m[4] : photo.name;
    }

    // ---- téléchargement : original ou rendu dans l'un des modes d'affichage (par défaut, celui affiché)
    var EXPORT_SUFFIX = { '2d': '.2D', sbs: '.3D.HSBS', tab: '.3D.HTAB', parallel: '.3D.FSBS' };

    function exportName(photo, mode) {
        var stem = downloadName(photo).replace(/\.[^.]+$/, '').replace(/\.3D\.[A-Z]+$/, '');
        return stem + (EXPORT_SUFFIX[mode] || '.' + mode) + '.jpg';
    }

    function buildDownloadFormats() {
        var first = document.createElement('option');
        first.value = 'orig';
        first.textContent = t.download_original;
        el.dlFormat.appendChild(first);
        Array.prototype.forEach.call(el.mode.options, function (o) {
            var opt = document.createElement('option');
            opt.value = o.value;
            opt.textContent = o.textContent;
            el.dlFormat.appendChild(opt);
        });
        el.dlFormat.setAttribute('aria-label', t.download_format);
        el.dlFormat.value = state.mode;
    }

    // Le choix de format n'a de sens que pour une photo 3D : une vidéo ou une image 2D se télécharge telle quelle.
    function updateDownloadChoice(photo) {
        el.dlSplit.hidden = isCard(photo); // pas de fichier à télécharger pour un message ou un lieu
        if (isCard(photo)) { return; }
        var single = photo.kind === 'video' || photo.layout === '2d';
        el.dlFormat.hidden = single;
        el.dlMore.hidden = single;
        el.dlSplit.classList.toggle('btn-split--single', single);
        describeDownload();
    }

    // Le nom accessible du lien reprend son texte visible puis le format choisi : « Télécharger (Anaglyphe rouge/cyan) ».
    function describeDownload() {
        var label = t.download;
        if (!el.dlFormat.hidden && el.dlFormat.selectedIndex >= 0) {
            label += ' (' + el.dlFormat.options[el.dlFormat.selectedIndex].textContent + ')';
        }
        el.download.setAttribute('aria-label', label);
    }

    el.dlFormat.addEventListener('change', describeDownload);

    function downloadChoice(photo) {
        return el.dlFormat.hidden ? 'orig' : el.dlFormat.value;
    }

    function drawEyes(ctx, img, rects, mode, W, H) {
        var a = state.swap ? rects.right : rects.left;
        var b = state.swap ? rects.left : rects.right;
        function put(src, x, y, w, h) { ctx.drawImage(img, src.x, src.y, src.w, src.h, x, y, w, h); }
        if (mode === 'sbs') { put(a, 0, 0, W / 2, H); put(b, W / 2, 0, W / 2, H); }
        else if (mode === 'tab') { put(a, 0, 0, W, H / 2); put(b, 0, H / 2, W, H / 2); }
        else if (mode === 'parallel') { put(a, 0, 0, W / 2, H); put(b, W / 2, 0, W / 2, H); }
        else { put(a, 0, 0, W, H); }
    }

    function exportCanvas(entry, mode, plan) {
        var rects = L.eyeRects(entry.photo.layout, entry.w, entry.h);
        var out = document.createElement('canvas');
        if (!L.isAnaglyph(mode)) {
            out.width = plan.width;
            out.height = plan.height;
            var octx = out.getContext('2d');
            octx.imageSmoothingQuality = 'high';
            drawEyes(octx, entry.img, rects, mode, plan.width, plan.height);
            return out;
        }
        var g = L.anaglyphGeometry(rects, entry.w, entry.h, plan.width, plan.height, state.swap, state.converge);
        var w = g.clip.w;
        var h = g.clip.h;
        var buffers = [[0, 0], [g.shift.dx, g.shift.dy]].map(function (shift) {
            var c = document.createElement('canvas');
            c.width = w;
            c.height = h;
            var ctx = c.getContext('2d', { willReadFrequently: true });
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(entry.img, g.image.x - g.clip.x + shift[0], g.image.y - g.clip.y + shift[1], g.image.w, g.image.h);
            return ctx.getImageData(0, 0, w, h).data;
        });
        var family = L.familyOf(mode);
        var prof = profileById(state[profileKey(state.renderer)][family]) || L.presetProfile(L.DEFAULT_PRESET[family]);
        var def = L.BASES[prof.base];
        var mixed = L.mixBuffers(buffers[0], buffers[1], L.buildMatrices(prof), prof.cancel, def && def.adaptive || null, w, h, null);
        out.width = w;
        out.height = h;
        out.getContext('2d').putImageData(new ImageData(mixed, w, h), 0, 0);
        return out;
    }

    function downloadRendered(photo, mode) {
        var current = state.current;
        if (!current || current.photo !== photo || current.kind !== 'image') { return; }
        el.download.setAttribute('aria-busy', 'true');
        loadOriginal(photo).then(function (entry) { renderDownload(photo, mode, entry); }, function () {
            el.download.removeAttribute('aria-busy');
            say(el.status, t.download_failed);
        });
    }

    function renderDownload(photo, mode, entry) {
        var plan = L.exportPlan(photo.layout, entry.w, entry.h, mode);
        // laisse le navigateur afficher l'état « occupé » avant le calcul
        setTimeout(function () {
            try {
                exportCanvas(entry, mode, plan).toBlob(function (blob) {
                    el.download.removeAttribute('aria-busy');
                    if (!blob) { say(el.status, t.download_failed); return; }
                    var url = URL.createObjectURL(blob);
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = exportName(photo, mode);
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    setTimeout(function () { URL.revokeObjectURL(url); }, 10000);
                }, 'image/jpeg', 0.95);
            } catch (e) {
                el.download.removeAttribute('aria-busy');
                say(el.status, t.download_failed);
            }
        }, 20);
    }

    el.download.addEventListener('click', function (ev) {
        var photo = photos[state.index];
        var mode = downloadChoice(photo);
        if (mode === 'orig' || L.exportPlan(photo.layout, photo.w || (state.current ? state.current.w : 0), photo.h || (state.current ? state.current.h : 0), mode).original) { return; }
        ev.preventDefault();
        downloadRendered(photo, mode);
    });

    function show(index, announce) {
        state.index = index;
        var token = ++state.token;
        var photo = photos[index];
        var position = fmt(t.photo_of, { n: index + 1, total: photos.length });
        el.title.textContent = position + ' – ' + photo.title;
        el.stage.setAttribute('aria-label', position);
        el.alt.textContent = photo.alt;
        el.stage.setAttribute('aria-busy', 'true');
        el.error.hidden = true;
        resetVideos();
        hideCard();
        state.current = null; // pas de rendu d'une ancienne vidéo pendant le chargement
        cancelLoadsExcept(index);
        var waiting = !cache.has(index);
        el.loading.hidden = !waiting;
        el.svg.setAttribute('display', waiting ? 'none' : 'inline'); // pas d'ancienne photo derrière l'animation
        updateVideoUI();
        updateHash(photo);
        ['viewer-caption', 'viewer-add'].forEach(function (id) { var b = $(id); if (b) { b.hidden = isCard(photo); } });
        if (!isCard(photo)) {
            el.download.href = photo.url;
            el.download.setAttribute('download', downloadName(photo));
        }
        updateDownloadChoice(photo);
        load(index).then(function (entry) {
            if (token !== state.token) { return; }
            state.current = entry;
            el.loading.hidden = true;
            if (entry.kind === 'card') {
                el.svg.setAttribute('display', 'none');
                showCard(entry);
                state.slideDir = null;
                endSwipe();
            } else {
                el.svg.removeAttribute('display');
                setImage(entry);
                render();
                slideIn();
            }
            updateVideoUI();
            if (entry.kind === 'video' && state.playing) { playVideo(); } // diaporama : la vidéo démarre seule
            el.stage.removeAttribute('aria-busy');
            if (announce && !state.playing) { say(el.live, position + ', ' + photo.alt); }
            preloadAround(index);
            schedule();
        }, function () {
            if (token !== state.token) { return; }
            state.slideDir = null;
            endSwipe();
            el.loading.hidden = true;
            el.svg.removeAttribute('display');
            el.stage.removeAttribute('aria-busy');
            el.error.textContent = t.load_error;
            el.error.hidden = false;
            say(el.status, t.load_error);
            schedule();
        });
    }

    // L'effet de glissement n'accompagne que le geste du doigt (swiped) : jamais les flèches, les boutons ni le diaporama
    // automatique, où il fatigue (surtout en 3D).
    function go(step, swiped) {
        state.slideDir = swiped ? (step > 0 ? 'next' : 'prev') : null;
        show(L.wrapIndex(state.index, photos.length, step, true), true);
    }

    // Effet de glissement : la nouvelle photo entre par le côté d'où l'on vient (animation CSS, coupée si l'utilisateur
    // demande moins de mouvement). Aucun effet sur le focus ni sur ce que lisent les lecteurs d'écran.
    function slideIn() {
        var dir = state.slideDir;
        state.slideDir = null;
        if (!dir || !motionOk()) { endSwipe(); return; }
        var svg = el.svg;
        svg.classList.remove('slide-next', 'slide-prev');
        void svg.getBoundingClientRect(); // relance l'animation même si la précédente n'est pas finie
        svg.classList.add('slide-' + dir);
        endSwipe();
        var done = function () { svg.classList.remove('slide-next', 'slide-prev'); svg.removeEventListener('animationend', done); };
        svg.addEventListener('animationend', done);
    }

    function motionOk() {
        return !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function endSwipe() {
        el.stage.classList.remove('is-swiping');
        el.stage.style.removeProperty('--swipe-x');
        el.stage.style.removeProperty('--swipe-r');
        el.stage.style.removeProperty('--swipe-o');
    }

    // ---------------------------------------------------------------- diaporama

    // Avance automatique du diaporama. Sans lecture en boucle, il s'arrête sur la dernière photo.
    function advance() {
        if (!state.loop && state.index >= photos.length - 1) {
            setPlaying(false, false);
            userPaused = false;
            if (audio && trackIndex !== 0) { trackIndex = 0; audio.src = tracks[0]; } // prochaine lecture : musique depuis le début
            say(el.status, t.slideshow_end);
            return;
        }
        go(1);
    }

    function schedule() {
        window.clearTimeout(playTimer);
        if (state.playing) {
            // Une vidéo en lecture n'a pas de minuterie : c'est sa fin (onVideoEnded) qui fait avancer. Si elle ne démarre
            // pas (lecture refusée, en pause), elle reste affichée tant qu'on ne la lance pas.
            if (isMovie()) { return; }
            var own = state.current && isCard(state.current.photo) ? state.current.photo.seconds : 0; // message / lieu : sa propre durée
            playTimer = window.setTimeout(function () { go(1); }, (own > 0 ? own : intervalSeconds()) * 1000);
        }
    }

    function updatePlayButton() {
        el.play.setAttribute('aria-label', state.playing ? pauseLabel : labels.play);
        el.playIcon.textContent = state.playing ? '❚❚' : '▶';
        el.live.setAttribute('aria-live', state.playing ? 'off' : 'polite'); // APG : pas d'annonce en lecture
    }

    // Fond sonore (fichier <titre>.m3u à côté du diaporama) : lu pendant le diaporama, sauf si coupé.
    var tracks = Array.isArray(data.music) ? data.music : [];
    var audio = null;
    var trackIndex = 0;
    var muted = false;
    try { muted = localStorage.getItem(STORAGE_KEY + '-muted') === '1'; } catch (e) { /* ignoré */ }
    var volume = 0.8; // mémorisé ; iPhone et iPad l'ignorent (leur volume se règle avec les touches du téléphone)
    try { var storedVolume = parseFloat(localStorage.getItem(STORAGE_KEY + '-volume')); if (storedVolume >= 0 && storedVolume <= 1) { volume = storedVolume; } } catch (e) { /* ignoré */ }
    var userPaused = false; // pause ou arrêt demandés à la main : valables pour cette visite seulement

    // Veille : tant qu'un diaporama ou une vidéo est en lecture, l'écran reste allumé (API Screen Wake Lock, si le
    // navigateur la propose). Le système la libère quand l'onglet est masqué : on la reprend au retour.
    var wakeLock = null;
    function syncWakeLock() {
        if (!('wakeLock' in navigator)) { return; }
        var wanted = isOpen() && (state.playing || videoState.playing) && !document.hidden;
        if (wanted && !wakeLock) {
            wakeLock = true; // évite deux demandes simultanées
            navigator.wakeLock.request('screen').then(function (lock) {
                if (wakeLock === true) {
                    wakeLock = lock;
                    lock.addEventListener('release', function () { if (wakeLock === lock) { wakeLock = null; } });
                } else { lock.release(); } // la lecture s'est arrêtée entre-temps
            }, function () { wakeLock = null; /* refusé (économie d'énergie…) : sans conséquence */ });
        } else if (!wanted && wakeLock) {
            var lock = wakeLock;
            wakeLock = null;
            if (lock !== true) { lock.release().catch(function () { /* déjà libérée */ }); }
        }
    }
    document.addEventListener('visibilitychange', syncWakeLock);

    function syncMusic() {
        syncWakeLock();
        updateMusicUI();
        if (!tracks.length) { return; }
        var wanted = (state.playing || videoState.playing) && !userPaused && isOpen(); // la musique continue pendant une vidéo (muette)
        if (!audio) {
            audio = new Audio();
            audio.preload = 'none';
            audio.addEventListener('ended', function () {
                // Vitesse fixe : la liste recommence tant que le diaporama dure (indéfiniment si « en boucle »).
                // Vitesse synchronisée avec l'audio : le diaporama dure exactement la liste, sans boucle on s'arrête avec elle.
                if (trackIndex === tracks.length - 1 && auto.on && auto.seconds > 0 && !state.loop) { return; }
                trackIndex = (trackIndex + 1) % tracks.length;
                audio.src = tracks[trackIndex];
                updateMusicUI();
                if (!userPaused && state.playing) { audio.play().catch(function () { /* lecture refusée */ }); }
            });
        }
        audio.muted = muted; // « couper le son » : la liste continue en silence
        audio.volume = volume;
        if (wanted) {
            if (!audio.src) { audio.src = tracks[trackIndex]; }
            audio.play().catch(function () { /* lecture refusée par le navigateur : le bouton reste utilisable */ });
        } else {
            audio.pause();
        }
    }

    // ---------------------------------------------------------------- commandes de la musique (panneau)

    /** Titre d'une piste : nom de fichier sans extension (l'adresse « ?music= » cache le chemin en base64). */
    function trackTitle(url) {
        try {
            var hidden = /[?&]music=([^&]+)/.exec(url);
            var path = hidden ? decodeURIComponent(escape(atob(hidden[1].replace(/-/g, '+').replace(/_/g, '/')))) : decodeURIComponent(url.split('?')[0].split('#')[0]);
            var name = path.split('/').pop() || path;
            return name.replace(/\.[A-Za-z0-9]{1,5}$/, '');
        } catch (e) { return url; }
    }

    function setIcon(id, name) { var u = $(id); if (u) { u.setAttribute('href', '#i-' + name); } }

    function updateMusicUI() {
        if (!el.music) { return; }
        var any = tracks.length > 0;
        el.music.hidden = !any;
        if (!any) { setMusicPanel(false, false); return; }
        setIcon('viewer-music-icon', muted ? 'volume-off' : 'volume');
        $('music-title').textContent = trackTitle(tracks[trackIndex] || tracks[0]);
        $('music-pos').textContent = fmt(t.music_track, { n: trackIndex + 1, total: tracks.length });
        var playing = state.playing || videoState.playing;
        $('music-state').textContent = userPaused ? t.music_st_paused : (!playing ? t.music_st_waiting : (muted ? t.music_st_muted : t.music_st_playing));
        var pause = $('music-pause');
        pause.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
        pause.setAttribute('aria-label', userPaused ? t.music_resume : t.music_pause);
        pause.title = userPaused ? t.music_resume : t.music_pause;
        setIcon('music-pause-icon', userPaused ? 'play' : 'pause');
        var mute = $('music-mute');
        mute.setAttribute('aria-pressed', muted ? 'true' : 'false');
        mute.setAttribute('aria-label', muted ? t.music_unmute : t.music_mute);
        mute.title = muted ? t.music_unmute : t.music_mute;
        setIcon('music-mute-icon', muted ? 'volume-off' : 'volume');
        $('music-volume').value = String(Math.round(volume * 100));
    }

    function setMusicPanel(open, focusButton) {
        var panel = $('viewer-music-panel');
        if (!panel || !el.music) { return; }
        if (open) { panel.style.bottom = Math.max(8, viewer.getBoundingClientRect().bottom - el.bottom.getBoundingClientRect().top + 8) + 'px'; } // juste au-dessus de la barre du bas, même si elle passe sur deux lignes
        panel.hidden = !open;
        el.music.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!open && focusButton) { el.music.focus(); }
    }

    function toggleMusic() { // couper / rétablir le son (réglage mémorisé)
        muted = !muted;
        try { localStorage.setItem(STORAGE_KEY + '-muted', muted ? '1' : '0'); } catch (e) { /* ignoré */ }
        syncMusic();
        say(el.status, muted ? t.music_off : t.music_on);
    }

    function togglePauseMusic() {
        userPaused = !userPaused;
        syncMusic();
        say(el.status, userPaused ? t.music_paused : t.music_resumed);
    }

    function stopMusic() { // pause + retour au début du premier morceau
        userPaused = true;
        trackIndex = 0;
        if (audio) { audio.pause(); audio.src = tracks[0]; }
        syncMusic();
        say(el.status, t.music_stopped);
    }

    function skipTrack(step) {
        if (!tracks.length) { return; }
        trackIndex = (trackIndex + step + tracks.length) % tracks.length;
        if (audio) { audio.src = tracks[trackIndex]; }
        syncMusic();
        say(el.status, fmt(t.music_track, { n: trackIndex + 1, total: tracks.length }) + ' : ' + trackTitle(tracks[trackIndex]));
    }

    function setPlaying(on, announce) {
        state.playing = on;
        if (on && isMovie() && !videoState.playing) { playVideo(); }
        if (!on && videoState.playing) { pauseVideo(); } // pause du diaporama : la vidéo en cours s'arrête aussi
        syncMusic();
        updatePlayButton();
        schedule();
        if (announce) { say(el.status, on ? t.playing : t.paused); }
    }

    // Niveau de vitesse : 1 = le plus lent, N = le plus rapide. « + » monte le niveau, comme
    // l'affichage ; l'intervalle entre deux photos, lui, raccourcit.
    function speedParams() {
        return { level: L.INTERVALS.length - state.intervalIndex, max: L.INTERVALS.length, n: intervalSeconds() };
    }

    function updateInterval() {
        var autoNow = auto.on && auto.seconds > 0;
        el.interval.textContent = fmt(autoNow ? t.interval_auto : t.interval, speedParams());
    }

    function changeSpeed(faster) {
        if (auto.on) { // un réglage manuel quitte la vitesse automatique (pour cette visite seulement)
            auto.on = false;
            var nearest = 0;
            L.INTERVALS.forEach(function (n, i) { if (Math.abs(n - auto.seconds) < Math.abs(L.INTERVALS[nearest] - auto.seconds)) { nearest = i; } });
            state.intervalIndex = auto.seconds > 0 ? nearest : state.intervalIndex;
        }
        var next = L.stepInterval(state.intervalIndex, faster ? -1 : 1);
        if (next !== state.intervalIndex) {
            state.intervalIndex = next;
            updateInterval();
            savePrefs();
            schedule();
        }
        say(el.status, fmt(t.interval_set, speedParams()));
    }

    // ---------------------------------------------------------------- modes d'affichage

    function setMode(mode, announce) {
        state.mode = mode;
        el.mode.value = mode;
        el.dlFormat.value = mode; // le téléchargement suit l'affichage tant qu'on n'a pas choisi un autre format
        describeDownload();
        syncProfileBox();
        render();
        savePrefs();
        if (announce) { say(el.status, fmt(t.mode_set, { mode: modeLabels[mode] })); }
    }

    function cycleMode() {
        var ids = Array.prototype.map.call(el.mode.options, function (o) { return o.value; });
        setMode(ids[(ids.indexOf(state.mode) + 1) % ids.length], true);
    }

    // Liste des réglages de la famille du mode courant (préréglages puis réglages personnels).
    var CONVERGE_STEP = 0.0025;

    function convergeText() {
        var pct = Math.round(state.converge * 1000) / 10;
        return (pct > 0 ? '+' : '') + pct.toLocaleString(document.documentElement.lang || undefined) + ' %';
    }

    function syncConverge() {
        el.convergeBox.hidden = !L.isAnaglyph(state.mode);
        el.converge.value = Math.round(state.converge / CONVERGE_STEP);
        var text = convergeText();
        el.converge.setAttribute('aria-valuetext', text);
        el.convergeValue.textContent = text;
    }

    function setConverge(value, announce) {
        var steps = Math.round(value / CONVERGE_STEP);
        state.converge = Math.max(-L.CONVERGE_MAX, Math.min(L.CONVERGE_MAX, steps * CONVERGE_STEP));
        syncConverge();
        render();
        savePrefs();
        if (announce) { say(el.status, fmt(t.converge_set, { value: convergeText() })); }
    }

    function syncProfileBox() {
        syncConverge();
        var family = L.familyOf(state.mode);
        el.profileBox.hidden = !family;
        el.rendererBox.hidden = !family;
        el.renderer.value = state.renderer;
        if (!family) { return; }
        var select = el.profile;
        select.textContent = '';
        var presets = document.createElement('optgroup');
        presets.label = select.getAttribute('data-presets');
        L.presetsFor(family, state.renderer).forEach(function (id) {
            presets.appendChild(new Option(presetName(id), id));
        });
        select.appendChild(presets);
        var mine = state.custom.filter(function (p) { return p.family === family; });
        if (mine.length) {
            var custom = document.createElement('optgroup');
            custom.label = select.getAttribute('data-custom');
            mine.forEach(function (p) { custom.appendChild(new Option(p.name || p.id, p.id)); });
            select.appendChild(custom);
        }
        select.value = state[profileKey(state.renderer)][family];
        el.deleteBtn.disabled = !isCustom(profileById(select.value));
    }

    function setRenderer(value, announce) {
        if (L.RENDERERS.indexOf(value) < 0) { return; }
        state.renderer = value;
        syncProfileBox();
        render();
        savePrefs();
        if (announce) { say(el.settingsStatus, fmt(t.renderer_set, { name: el.renderer.options[el.renderer.selectedIndex].text })); }
    }

    function setProfile(id, announce) {
        var family = L.familyOf(state.mode);
        if (!family || !profileById(id)) { return; }
        state[profileKey(state.renderer)][family] = id;
        el.profile.value = id;
        el.deleteBtn.disabled = !isCustom(profileById(id));
        render();
        savePrefs();
        if (announce) { say(el.settingsStatus, fmt(t.profile_set, { name: profileById(id).name })); }
    }

    function settingsMessage(text) {
        el.settingsMessage.textContent = text;
        say(el.settingsStatus, text);
    }

    // ---------------------------------------------------------------- plein écran

    function fullscreenElement() {
        return document.fullscreenElement || document.webkitFullscreenElement || null;
    }

    // C'est la visionneuse (un <div>) qui passe en plein écran : ses boîtes de réglages y restent
    // affichables, ce qui est impossible si le plein écran portait sur un <dialog> modal.
    function enterFullscreen() {
        var request = viewer.requestFullscreen || viewer.webkitRequestFullscreen;
        if (!request || fullscreenElement()) { return; }
        try {
            var result = request.call(viewer);
            if (result && result.catch) { result.catch(function () { state.wantFullscreen = true; /* refusé : au prochain toucher */ }); }
        } catch (e) { state.wantFullscreen = true; }
    }

    function exitFullscreen() {
        var exit = document.exitFullscreen || document.webkitExitFullscreen;
        try { if (fullscreenElement() && exit) { exit.call(document); } } catch (e) { /* ignoré */ }
    }

    function toggleFullscreen() {
        if (fullscreenElement()) { exitFullscreen(); } else { enterFullscreen(); }
    }

    // Téléphone ou tablette : le paysage passe en plein écran, le portrait en sort (comme une vidéo YouTube).
    // Un changement d'orientation n'est pas un geste de l'utilisateur et le navigateur peut refuser : on réessaie
    // alors au prochain toucher de l'image.
    var touchDevice = window.matchMedia ? window.matchMedia('(pointer: coarse)') : { matches: false };
    var landscape = window.matchMedia ? window.matchMedia('(orientation: landscape)') : { matches: false };

    function followOrientation() {
        if (!isOpen() || !touchDevice.matches) { return; }
        if (landscape.matches) { state.wantFullscreen = false; enterFullscreen(); }
        else { state.wantFullscreen = false; exitFullscreen(); }
    }

    function updateFullscreenButton() {
        var on = !!fullscreenElement();
        el.fullscreen.textContent = on ? el.fullscreen.getAttribute('data-exit') : labels.fullscreen;
        window.setTimeout(render, 50);
    }

    // ---------------------------------------------------------------- contrôles qui se masquent

    function controlsHaveFocus() {
        var a = document.activeElement;
        var panel = $('viewer-music-panel');
        return !!a && (el.top.contains(a) || el.bottom.contains(a) || (!!panel && panel.contains(a)));
    }

    function wake(kind) {
        state.lastInput = kind;
        viewer.classList.remove('is-idle');
        window.clearTimeout(idleTimer);
        idleTimer = window.setTimeout(onIdle, IDLE_MS);
    }

    // Clic sur l'image : le focus revient à la visionneuse et les contrôles se masquent sans attendre.
    function hideControlsNow() {
        state.lastInput = 'mouse';
        state.selectOpen = false;
        window.clearTimeout(idleTimer);
        if (controlsHaveFocus()) { viewer.focus(); }
        setMusicPanel(false, false);
        viewer.classList.add('is-idle');
    }

    function onIdle() {
        if (state.selectOpen) { wake(state.lastInput); return; }
        if (controlsHaveFocus()) {
            if (state.lastInput === 'keyboard') { wake('keyboard'); return; } // jamais de focus clavier masqué
            viewer.focus(); // focus souris : on le ramène sur la visionneuse avant de masquer
        }
        setMusicPanel(false, false);
        viewer.classList.add('is-idle');
    }

    // ---------------------------------------------------------------- ouverture, fermeture, historique

    function isOpen() { return !viewer.hidden; }

    function hashFor(photo) { return '#photo=' + encodeURIComponent(photo.path); }

    function updateHash(photo) {
        if (!isOpen() || !photo.path) { return; }
        try { history.replaceState(history.state, '', hashFor(photo)); } catch (e) { /* ignoré */ }
    }

    // Le reste de la page devient inerte (ni focus, ni lecteur d'écran) tant que la visionneuse est ouverte.
    function setBackgroundInert(on) {
        if (on) {
            state.inerted = Array.prototype.filter.call(document.body.children, function (n) {
                return n !== viewer && n.id !== 'toasts' && n.tagName !== 'SCRIPT' && !n.inert; // les toasts (annuler…) restent utilisables
            });
            state.inerted.forEach(function (n) { n.inert = true; });
        } else {
            state.inerted.forEach(function (n) { n.inert = false; });
            state.inerted = [];
        }
    }

    function openAt(index, pushState, kind) {
        if (!isOpen()) {
            state.opener = document.activeElement;
            viewer.hidden = false;
            document.documentElement.classList.add('has-viewer');
            setBackgroundInert(true);
            viewer.focus();
            if (pushState) {
                try { history.pushState({ stereo3d: true }, '', hashFor(photos[index])); state.pushed = true; }
                catch (e) { /* ignoré */ }
            }
        }
        setMode(state.mode, false);
        el.swap.checked = state.swap;
        updateInterval();
        updatePlayButton();
        wake(kind || 'keyboard'); // à l'ouverture, les contrôles sont visibles pendant 5 s
        show(index, false);
        if (pushState && touchDevice.matches && landscape.matches) { enterFullscreen(); } // ouvert en paysage sur un téléphone
    }

    function closeViewer() {
        if (!isOpen()) { return; }
        if (el.settings.open) { el.settings.close(); }
        if (el.calib.open) { el.calib.close(); }
        window.clearTimeout(playTimer);
        window.clearTimeout(idleTimer);
        state.playing = false;
        userPaused = false; // pause et arrêt ne valent que pour cette visite
        setMusicPanel(false, false);
        hideCard();
        resetVideos();
        syncMusic();
        state.token++;
        if (fullscreenElement()) { toggleFullscreen(); }
        viewer.hidden = true;
        viewer.classList.remove('is-idle');
        document.documentElement.classList.remove('has-viewer');
        setBackgroundInert(false);
        if (state.pushed) {
            state.pushed = false;
            try { history.back(); } catch (e) { /* ignoré */ }
        } else if (location.hash.indexOf('#photo=') === 0) {
            try { history.replaceState(null, '', location.pathname + location.search); } catch (e) { /* ignoré */ }
        }
        var opener = state.opener;
        state.opener = null;
        if (opener && document.contains(opener) && typeof opener.focus === 'function') { opener.focus(); }
    }

    function indexFromHash() {
        if (location.hash.indexOf('#photo=') !== 0) { return -1; }
        var path = decodeURIComponent(location.hash.slice(7));
        for (var i = 0; i < photos.length; i++) { if (photos[i].path === path) { return i; } }
        return -1;
    }

    // ---------------------------------------------------------------- clavier

    function isTextTarget(target) {
        return target && (target.tagName === 'SELECT' || target.tagName === 'INPUT' || target.tagName === 'TEXTAREA');
    }

    // Éléments atteignables au clavier dans la visionneuse (hors boîtes de réglages).
    function focusables() {
        var list = viewer.querySelectorAll('a[href], button:not([disabled]), select:not([disabled]), input:not([disabled]), [tabindex="0"]');
        return Array.prototype.filter.call(list, function (n) {
            return !n.closest('dialog') && n.getClientRects().length > 0;
        });
    }

    function trapTab(event) {
        var list = focusables();
        if (!list.length) { return; }
        var first = list[0];
        var last = list[list.length - 1];
        var active = document.activeElement;
        if (event.shiftKey && (active === first || active === viewer)) {
            last.focus();
            event.preventDefault();
        } else if (!event.shiftKey && (active === last || !viewer.contains(active))) {
            first.focus();
            event.preventDefault();
        }
    }

    function onKeydown(event) {
        // Ctrl + Suppr (Ctrl + Retour arrière sur Mac) : retirer la photo affichée du diaporama (éditeur). Annulable.
        if ((event.key === 'Delete' || event.key === 'Backspace') && (event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey
            && el.remove && !el.remove.hidden && !isTextTarget(event.target) && !(event.target.closest && event.target.closest('dialog'))) {
            event.preventDefault();
            el.remove.click();
            return;
        }
        if (event.ctrlKey || event.altKey || event.metaKey) { return; }
        // Les boîtes de réglages (<dialog>) gèrent seules leur clavier, Échap compris.
        if (event.target.closest && event.target.closest('dialog')) { return; }
        // Les flèches et raccourcis ne montrent pas les contrôles (ils masqueraient le diaporama) ;
        // Tab les révèle par le focus. On mémorise seulement que l'entrée est clavier.
        state.lastInput = 'keyboard';
        if (event.key === 'Tab') { wake('keyboard'); }
        var key = event.key;
        var target = event.target;
        var handled = true;
        if (key === 'Tab') {
            trapTab(event);
            return;
        } else if (key === 'Escape') {
            var musicPanel = $('viewer-music-panel');
            if (musicPanel && !musicPanel.hidden) { setMusicPanel(false, true); } else { closeViewer(); }
        } else if ((key === 'a' || key === 'A') && !isTextTarget(target) && tracks.length) {
            toggleMusic();
        } else if ((key === 'ArrowLeft' || key === 'ArrowRight') && !isTextTarget(target)) {
            go(key === 'ArrowRight' ? 1 : -1);
        } else if (key === 'Home' && !isTextTarget(target)) {
            show(0, true);
        } else if (key === 'End' && !isTextTarget(target)) {
            show(photos.length - 1, true);
        } else if (key === '+' || key === '=' || event.code === 'NumpadAdd') {
            changeSpeed(true);
        } else if (key === '-' || key === '_' || event.code === 'NumpadSubtract') {
            changeSpeed(false);
        } else if (key === ' ' && !isTextTarget(target) && target.tagName !== 'BUTTON') {
            if (isMovie()) { toggleVideo(); } else { setPlaying(!state.playing, true); }
        } else if ((key === 'f' || key === 'F') && !isTextTarget(target)) {
            toggleFullscreen();
        } else if ((key === '[' || key === ']') && L.isAnaglyph(state.mode) && !isTextTarget(target)) {
            setConverge(state.converge + (key === ']' ? CONVERGE_STEP : -CONVERGE_STEP), true);
        } else if ((key === 'h' || key === 'H') && !isTextTarget(target) && !event.ctrlKey && !event.metaKey && !event.altKey) {
            // Comme un clic sur l'image : masque les contrôles (le focus revient à la visionneuse), ou les ramène.
            if (viewer.classList.contains('is-idle')) { wake('keyboard'); } else { hideControlsNow(); viewer.focus(); }
        } else if ((key === 'm' || key === 'M') && !isTextTarget(target)) {
            cycleMode();
        } else {
            handled = false;
        }
        if (handled) { event.preventDefault(); }
    }

    // ---------------------------------------------------------------- boîte « Réglages »

    function openSettings() {
        if (state.playing) { setPlaying(false, false); } // pas de changement de photo derrière la boîte
        el.mode.value = state.mode;
        el.swap.checked = state.swap;
        el.loop.checked = state.loop;
        syncProfileBox();
        el.settingsMessage.textContent = '';
        el.settings.showModal();
    }

    function deleteCurrentProfile() {
        var family = L.familyOf(state.mode);
        var profile = family && profileById(state[profileKey(state.renderer)][family]);
        if (!isCustom(profile)) { return; }
        state.custom = state.custom.filter(function (p) { return p.id !== profile.id; });
        saveProfiles();
        L.RENDERERS.forEach(function (r) { // le réglage supprimé n'est plus choisi dans aucun rendu
            if (state[profileKey(r)][family] === profile.id) { state[profileKey(r)][family] = L.DEFAULT_PRESET[family]; }
        });
        syncProfileBox();
        render();
        savePrefs();
        settingsMessage(fmt(t.profile_deleted, { name: profile.name }));
        el.profile.focus();
    }

    function exportProfiles() {
        if (!state.custom.length) { settingsMessage(t.export_none); return; }
        var payload = JSON.stringify({ format: 'stereo3d-gallery-profiles', version: 1, profiles: state.custom }, null, 2);
        var url = URL.createObjectURL(new Blob([payload], { type: 'application/json' }));
        var link = document.createElement('a');
        link.href = url;
        link.download = 'stereo3d-reglages-couleurs.json';
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }

    function importProfiles(file) {
        if (!file) { return; }
        var reader = new FileReader();
        reader.onerror = function () { settingsMessage(t.import_error); };
        reader.onload = function () {
            var added = 0;
            try {
                var parsed = JSON.parse(String(reader.result));
                var list = Array.isArray(parsed) ? parsed : (parsed && parsed.profiles);
                (Array.isArray(list) ? list : []).forEach(function (raw) {
                    var profile = L.normalizeProfile(raw);
                    if (!profile || state.custom.length >= MAX_CUSTOM_PROFILES) { return; }
                    profile.id = newProfileId(); // jamais d'écrasement d'un réglage existant
                    if (!profile.name) { profile.name = t.calib_default_name; }
                    state.custom.push(profile);
                    added++;
                });
            } catch (e) {
                settingsMessage(t.import_error);
                return;
            }
            if (!added) { settingsMessage(t.import_none); return; }
            saveProfiles();
            syncProfileBox();
            settingsMessage(fmt(t.import_done, { n: added }));
        };
        reader.readAsText(file);
    }

    // ---------------------------------------------------------------- boîte « Calibrage »

    var calib = { built: false, draft: null, start: null, test: 'ghostR', pattern: null, filter: null };
    var SLIDERS = {
        pedestal: { key: 'pedestal', id: 'calib-pedestal' },
        gainL: { key: 'gainL', id: 'calib-gainL' }, gainR: { key: 'gainR', id: 'calib-gainR' },
        sat: { key: 'saturation', id: 'calib-sat' }
    };
    var LENSES = { lensL: 'calib-lensL', lensR: 'calib-lensR' }; // sélecteurs de couleur des lentilles
    var DRAFT_KEYS = ['gainL', 'gainR', 'ghostL', 'ghostR', 'saturation', 'pedestal', 'lensL', 'lensR', 'cancel'];
    var PATTERN = { w: 600, h: 400, light: '#ffffff', bg: '#808080' };

    function buildCalibScene() {
        var defs = svgEl('defs');
        calib.filter = makeAnaFilter('f-calib');
        var clip = svgEl('clipPath', { id: 'c-calib' });
        clip.appendChild(svgEl('rect', { x: 0, y: 0, width: PATTERN.w, height: PATTERN.h }));
        defs.appendChild(calib.filter.node);
        defs.appendChild(clip);
        el.calibSvg.appendChild(defs);
        var outer = svgEl('g', { 'clip-path': 'url(#c-calib)' });
        var filtered = svgEl('g', { filter: 'url(#f-calib)' });
        calib.pattern = svgEl('g');
        filtered.appendChild(calib.pattern);
        outer.appendChild(filtered);
        el.calibSvg.appendChild(outer);
        calib.built = true;
    }

    // Motif « côte à côte » : vue gauche dans [0, w], vue droite dans [w, 2w] ; le filtre les superpose.
    function drawPattern() {
        var g = calib.pattern;
        g.textContent = '';
        var w = PATTERN.w;
        var h = PATTERN.h;
        var rect = function (x, y, rw, rh, fill) {
            g.appendChild(svgEl('rect', { x: x, y: y, width: rw, height: rh, fill: fill }));
        };
        rect(0, 0, w, h, PATTERN.bg);
        rect(w, 0, w, h, PATTERN.bg);
        var square = function (offsetX) { rect(offsetX + 200, 100, 200, 200, PATTERN.light); };
        if (calib.test === 'ghostR') {
            square(0);                         // carré dans l'image de gauche seulement
        } else if (calib.test === 'ghostL') {
            square(w);                         // carré dans l'image de droite seulement
        } else {
            [['#303030', 40], ['#a0a0a0', 220], ['#e0e0e0', 400]].forEach(function (s) {
                [0, w].forEach(function (o) { rect(o + s[1], 130, 140, 140, s[0]); });
            });
        }
    }

    function renderCalibration() {
        calib.filter.update(
            L.buildMatrices(calib.draft),
            { x: 0, y: 0, w: PATTERN.w * 2, h: PATTERN.h },
            { dx: -PATTERN.w, dy: 0 },
            calib.draft.cancel
        );
        Object.keys(SLIDERS).forEach(function (name) {
            var input = $(SLIDERS[name].id);
            var value = calib.draft[SLIDERS[name].key];
            var text = Math.round(value * 100) + ' %';
            input.value = value;
            input.setAttribute('aria-valuetext', text);
            input.closest('.calib__row').querySelector('.calib__value').textContent = text;
        });
        Object.keys(LENSES).forEach(function (key) { $(LENSES[key]).value = calib.draft[key]; });
        $('calib-subtract').checked = !!calib.draft.cancel;
        $('calib-pedestal').closest('.calib__row').classList.toggle('is-off', !calib.draft.cancel);
    }

    function syncCalibTest() {
        calib.test = (document.querySelector('input[name="calib-test"]:checked') || {}).value || 'ghostR';
        Array.prototype.forEach.call(el.calib.querySelectorAll('.calib__row'), function (row) {
            row.hidden = row.getAttribute('data-tests').split(' ').indexOf(calib.test) < 0;
        });
        el.calibInstruction.textContent = t['calib_instr_' + calib.test];
        drawPattern();
    }

    function openCalibration() {
        var base = currentProfile();
        var family = base.family;
        var lensBase = L.LENS_BASE[family]; // le calibrage passe toujours par le modèle à lentilles
        var preset = L.presetProfile(lensBase);
        var fromLens = !!base.lensL;
        calib.draft = L.normalizeProfile({
            id: 'draft', name: isCustom(base) ? base.name : t.calib_default_name, base: lensBase,
            gainL: base.gainL, gainR: base.gainR, saturation: base.saturation, pedestal: base.pedestal || 0,
            lensL: fromLens ? base.lensL : preset.lensL, lensR: fromLens ? base.lensR : preset.lensR,
            cancel: !!base.cancel
        });
        calib.start = Object.assign({}, calib.draft, { id: base.id, name: base.name });
        if (!calib.built) { buildCalibScene(); }
        Array.prototype.forEach.call(el.calib.querySelectorAll('.calib__color'), function (span) {
            span.textContent = t['color_' + family + '_' + span.getAttribute('data-eye')] || '';
        });
        el.calibName.value = calib.draft.name;
        el.calibMessage.textContent = '';
        syncCalibTest();
        renderCalibration();
        el.calib.showModal();
    }

    function resetCalibration() {
        DRAFT_KEYS.forEach(function (k) { calib.draft[k] = calib.start[k]; });
        renderCalibration();
    }

    function saveCalibration() {
        var name = el.calibName.value.replace(/\s+/g, ' ').trim();
        if (!name) {
            el.calibMessage.textContent = t.profile_need_name;
            el.calibName.focus();
            return;
        }
        var existing = isCustom(calib.start) && calib.start.name === name ? calib.start : null;
        if (!existing && state.custom.length >= MAX_CUSTOM_PROFILES) {
            el.calibMessage.textContent = t.profile_limit;
            return;
        }
        var saved = L.normalizeProfile({
            id: existing ? existing.id : newProfileId(), name: name, base: calib.draft.base,
            gainL: calib.draft.gainL, gainR: calib.draft.gainR, saturation: calib.draft.saturation,
            pedestal: calib.draft.pedestal, lensL: calib.draft.lensL, lensR: calib.draft.lensR,
            cancel: calib.draft.cancel
        });
        state.custom = state.custom.filter(function (p) { return p.id !== saved.id; }).concat([saved]);
        saveProfiles();
        state[profileKey(state.renderer)][saved.family] = saved.id;
        savePrefs();
        syncProfileBox();
        render();
        el.calib.close();
        settingsMessage(fmt(t.profile_saved, { name: name }));
    }

    // ---------------------------------------------------------------- initialisation

    var started = false;

    function init() {
        if (started) { return; }
        started = true;
        loadPrefs();
        if (data.viewmode && modeLabels[data.viewmode]) { state.mode = data.viewmode; savePrefs(); } // « ?viewmode=… » : devient le réglage enregistré
        state.loop = !(data.slideshow && data.slideshow.loop === false);
        el.loop.checked = state.loop;
        if (data.slideshow && data.slideshow.interval === 0 && data.music && data.music.length) {
            auto.on = true; // durée de l'audio / nombre de photos, mesurée par le navigateur (voir computeAuto)
        } else if (data.slideshow && data.slideshow.interval) { // la vitesse enregistrée avec le diaporama, sans toucher aux préférences
            var wanted = L.INTERVALS.indexOf(data.slideshow.interval);
            if (wanted >= 0) { state.intervalIndex = wanted; }
        }
        pauseLabel = el.play.getAttribute('data-pause');
        buildScene();
        updateInterval();
        computeAuto();

        // Vignettes : un clic ouvre la visionneuse (sans JavaScript, le lien ouvre l'image d'origine).
        Array.prototype.forEach.call(document.querySelectorAll('a.thumb[data-index]'), function (a) {
            a.addEventListener('click', function (event) {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) { return; }
                event.preventDefault();
                // event.detail === 0 : clic synthétisé par le clavier (Entrée) -> contrôles gardés au clavier
                openAt(parseInt(a.getAttribute('data-index'), 10), true, event.detail === 0 ? 'keyboard' : 'mouse');
            });
        });

        el.close.addEventListener('click', closeViewer);
        el.prev.addEventListener('click', function () { go(-1); });
        el.next.addEventListener('click', function () { go(1); });
        el.play.addEventListener('click', function () { setPlaying(!state.playing, true); });
        el.vplay.addEventListener('click', toggleVideo);
        el.seek.addEventListener('input', function () { seekVideo(el.seek.value / 1000); });
        el.slower.addEventListener('click', function () { changeSpeed(false); });
        el.faster.addEventListener('click', function () { changeSpeed(true); });
        el.fullscreen.addEventListener('click', toggleFullscreen);
        if (el.music) {
            el.music.addEventListener('click', function () { setMusicPanel($('viewer-music-panel').hidden, false); });
            $('music-pause').addEventListener('click', togglePauseMusic);
            $('music-stop').addEventListener('click', stopMusic);
            $('music-prev').addEventListener('click', function () { skipTrack(-1); });
            $('music-next').addEventListener('click', function () { skipTrack(1); });
            $('music-mute').addEventListener('click', toggleMusic);
            $('music-volume').addEventListener('input', function (event) {
                volume = Math.max(0, Math.min(1, parseInt(event.target.value, 10) / 100));
                try { localStorage.setItem(STORAGE_KEY + '-volume', String(volume)); } catch (e) { /* ignoré */ }
                if (audio) { audio.volume = volume; }
            });
            document.addEventListener('pointerdown', function (event) { // un clic ailleurs referme le panneau
                var panel = $('viewer-music-panel');
                if (!panel.hidden && !panel.contains(event.target) && !el.music.contains(event.target)) { setMusicPanel(false, false); }
            });
            updateMusicUI();
        }
        el.settingsBtn.addEventListener('click', openSettings);

        // réglages
        buildDownloadFormats();
        el.mode.addEventListener('change', function () { setMode(el.mode.value, true); });
        el.loop.addEventListener('change', function () {
            state.loop = el.loop.checked; // pour cette lecture ; la valeur enregistrée se règle dans l'éditeur du diaporama
            say(el.settingsStatus, state.loop ? t.loop_on : t.loop_off);
        });
        el.swap.addEventListener('change', function () {
            state.swap = el.swap.checked;
            render();
            savePrefs();
            say(el.settingsStatus, state.swap ? t.swap_on : t.swap_off);
        });
        el.converge.addEventListener('input', function () { setConverge(el.converge.value * CONVERGE_STEP, false); });
        el.convergeReset.addEventListener('click', function () { setConverge(DEFAULT_CONVERGE, false); });
        el.profile.addEventListener('change', function () { setProfile(el.profile.value, true); });
        el.renderer.addEventListener('change', function () { setRenderer(el.renderer.value, true); });
        el.settingsClose.addEventListener('click', function () { el.settings.close(); });
        el.calibrateBtn.addEventListener('click', openCalibration);
        el.deleteBtn.addEventListener('click', deleteCurrentProfile);
        el.exportBtn.addEventListener('click', exportProfiles);
        el.importBtn.addEventListener('click', function () { el.importFile.click(); });
        el.importFile.addEventListener('change', function () {
            importProfiles(el.importFile.files && el.importFile.files[0]);
            el.importFile.value = '';
        });

        // calibrage
        Object.keys(SLIDERS).forEach(function (name) {
            $(SLIDERS[name].id).addEventListener('input', function (event) {
                calib.draft[SLIDERS[name].key] = parseFloat(event.target.value);
                calib.draft = L.normalizeProfile(calib.draft);
                renderCalibration();
            });
        });
        Object.keys(LENSES).forEach(function (key) {
            $(LENSES[key]).addEventListener('input', function (event) {
                calib.draft[key] = event.target.value;
                calib.draft = L.normalizeProfile(calib.draft);
                renderCalibration();
            });
        });
        $('calib-subtract').addEventListener('change', function (event) {
            calib.draft.cancel = event.target.checked;
            calib.draft = L.normalizeProfile(calib.draft);
            renderCalibration();
        });
        Array.prototype.forEach.call(document.querySelectorAll('input[name="calib-test"]'), function (radio) {
            radio.addEventListener('change', syncCalibTest);
        });
        el.calibSave.addEventListener('click', saveCalibration);
        el.calibCancel.addEventListener('click', function () { el.calib.close(); });
        el.calibReset.addEventListener('click', resetCalibration);
        el.calibName.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') { event.preventDefault(); saveCalibration(); }
        });

        viewer.addEventListener('keydown', onKeydown);
        // Souris seulement : un doigt qui glisse (balayage) ne doit pas faire réapparaître les contrôles.
        viewer.addEventListener('pointermove', function (event) { if (event.pointerType === 'mouse') { wake('mouse'); } });
        viewer.addEventListener('pointerdown', function (event) {
            if (event.pointerType !== 'touch' && el.stage.contains(event.target)) { hideControlsNow(); } // clic sur l'image : on masque
            else if (event.pointerType === 'touch' && el.stage.contains(event.target)) { state.lastInput = 'touch'; } // toucher : décidé au relâchement
            else { wake(event.pointerType === 'touch' ? 'touch' : 'mouse'); }
            swipe.start(event);
        });
        // Double-clic (souris) sur l'image : plein écran, contrôles masqués. Au toucher, le double toucher garde son rôle de bascule des contrôles.
        var lastPointer = 'mouse';
        viewer.addEventListener('pointerdown', function (event) { lastPointer = event.pointerType; }, true);
        viewer.addEventListener('dblclick', function (event) {
            if (lastPointer !== 'mouse' || !el.stage.contains(event.target) || event.target.closest('#viewer-bigplay')) { return; }
            event.preventDefault();
            hideControlsNow();
            toggleFullscreen();
        });
        viewer.addEventListener('pointermove', swipe.move);
        viewer.addEventListener('pointerup', swipe.end);
        viewer.addEventListener('pointercancel', swipe.cancel);
        viewer.addEventListener('focusin', function () {
            if (state.lastInput === 'keyboard') { wake('keyboard'); }
        });
        el.top.addEventListener('pointerdown', function () { state.selectOpen = false; });
        if (landscape.addEventListener) { landscape.addEventListener('change', followOrientation); }
        el.bigplay.addEventListener('click', toggleVideo);
        document.addEventListener('fullscreenchange', updateFullscreenButton);
        document.addEventListener('webkitfullscreenchange', updateFullscreenButton);
        window.addEventListener('popstate', function () {
            if (isOpen()) { state.pushed = false; closeViewer(); return; }
            var i = indexFromHash();
            if (i >= 0) { openAt(i, false); }
        });
        if (typeof ResizeObserver === 'function') {
            new ResizeObserver(render).observe(el.stage);
        } else {
            window.addEventListener('resize', render);
        }

        // Pour selection.js : lancer le diaporama depuis son premier cliché.
        window.Stereo3DViewer = {
            current: function () { return photos[state.index] || null; },
            /** Nouvelle description d'une photo (texte alternatif), saisie dans l'éditeur sans recharger la page. */
            setAlt: function (path, alt, caption) {
                photos.forEach(function (p, i) {
                    if (p.path !== path) { return; }
                    p.alt = alt;
                    p.caption = caption;
                    if (i === state.index) { el.alt.textContent = alt; }
                });
            },
            open: function (index, play) {
                openAt(index, true, 'keyboard');
                if (play) { setPlaying(true, true); }
            },
            /**
             * Met à jour la liste de lecture quand l'éditeur la modifie sans recharger la page :
             * { photos: [...], tracks: [urls], interval: 0 (auto) | secondes }.
             */
            update: function (next) {
                if (next.photos) {
                    photos.splice.apply(photos, [0, photos.length].concat(next.photos));
                    cache.clear(); // le cache est indexé par rang : il ne vaut plus rien si la liste change
                    cancelLoadsExcept(-1);
                }
                if (typeof next.show === 'number' && isOpen()) { // la photo affichée a quitté la liste : on affiche sa voisine
                    if (!photos.length) { closeViewer(); } else { state.slideDir = null; show(Math.max(0, Math.min(photos.length - 1, next.show)), true); }
                }
                if (next.tracks) {
                    tracks = next.tracks.slice();
                    trackIndex = 0;
                    if (audio) { audio.pause(); audio.removeAttribute('src'); }
                    updateMusicUI();
                }
                if (typeof next.loop === 'boolean') { state.loop = next.loop; el.loop.checked = next.loop; }
                if (typeof next.interval === 'number') {
                    auto.on = next.interval === 0 && tracks.length > 0;
                    var idx = L.INTERVALS.indexOf(next.interval);
                    if (idx >= 0) { state.intervalIndex = idx; }
                }
                auto.seconds = 0;
                updateInterval();
                computeAuto();
            }
        };

        var initial = indexFromHash();
        if (initial >= 0) { openAt(initial, false); }
    }

    // Balayage tactile gauche/droite pour changer de photo.
    // Glisser pour changer d'image : un balayage horizontal vers la gauche passe à la suivante, vers la droite à la
    // précédente (doigt, stylet, ou souris sur l'image). Un toucher bref masque ou ramène les contrôles.
    var swipe = (function () {
        var origin = null;
        var last = null;
        var dragging = false;

        // L'image suit le doigt (variables CSS lues par viewer.css) une fois le geste reconnu comme horizontal.
        function follow(dx, dy) {
            if (!motionOk()) { return; }
            if (!dragging) {
                if (Math.abs(dx) < 12 || Math.abs(dx) < 1.5 * Math.abs(dy)) { return; }
                dragging = true;
                el.stage.classList.add('is-swiping');
            }
            var width = el.stage.clientWidth || 1;
            var share = Math.max(-1, Math.min(1, dx / width));
            el.stage.style.setProperty('--swipe-x', Math.round(dx * 0.9) + 'px');
            el.stage.style.setProperty('--swipe-r', (share * 6).toFixed(2) + 'deg');
            el.stage.style.setProperty('--swipe-o', (1 - Math.min(0.6, Math.abs(share))).toFixed(2));
        }

        function finish(x, y, event, cancelled) {
            if (!origin) { return; }
            var wasDragging = dragging;
            dragging = false;
            var dx = x - origin.x;
            var dy = y - origin.y;
            var elapsed = Date.now() - origin.t;
            var tap = !cancelled && Math.abs(dx) < 12 && Math.abs(dy) < 12 && elapsed < 600;
            origin = null;
            last = null;
            var ax = Math.abs(dx);
            // Assez long et plutôt horizontal ; une secousse rapide compte dès 35 px.
            if ((ax > 60 || (ax > 35 && elapsed < 250)) && ax > 1.5 * Math.abs(dy)) {
                // L'ancienne photo reste « lancée » hors du cadre jusqu'à l'arrivée de la suivante (slideIn la remplace).
                if (wasDragging) {
                    el.stage.style.setProperty('--swipe-x', (dx < 0 ? '-' : '') + '100vw');
                    el.stage.style.setProperty('--swipe-o', '0');
                }
                go(dx < 0 ? 1 : -1, true);
                return;
            }
            if (wasDragging) { endSwipe(); } // geste annulé : la photo revient en place (transition CSS)
            // Toucher bref sur l'image : comme un clic (les contrôles se masquent), puis réapparaissent au toucher suivant.
            if (tap && event.pointerType === 'touch' && el.stage.contains(event.target) && !event.target.closest('#viewer-bigplay')) {
                if (state.wantFullscreen && landscape.matches && !fullscreenElement()) { state.wantFullscreen = false; enterFullscreen(); }
                if (viewer.classList.contains('is-idle')) { wake('touch'); } else { hideControlsNow(); }
            }
        }

        return {
            start: function (event) {
                origin = null;
                if (!event.isPrimary || event.target.closest('dialog, input, select, textarea, button:not(#viewer-bigplay)')) { return; }
                // à la souris, seulement sur l'image (les barres de contrôle gardent leurs clics)
                if (event.pointerType === 'mouse' && (event.button !== 0 || !el.stage.contains(event.target))) { return; }
                dragging = false;
                origin = { x: event.clientX, y: event.clientY, t: Date.now() };
                last = { x: event.clientX, y: event.clientY };
            },
            move: function (event) {
                if (origin && event.isPrimary) {
                    last = { x: event.clientX, y: event.clientY };
                    follow(last.x - origin.x, last.y - origin.y);
                }
            },
            end: function (event) { if (origin && event.isPrimary) { finish(event.clientX, event.clientY, event, false); } },
            // Le navigateur reprend le geste (défilement, retour arrière…) : on juge d'après le dernier point connu.
            cancel: function (event) { if (origin && last) { finish(last.x, last.y, event, true); } else { origin = null; dragging = false; endSwipe(); } }
        };
    })();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
