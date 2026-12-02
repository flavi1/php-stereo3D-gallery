/*
 * Visionneuse stéréo : rendu en SVG (pas de canvas), plein écran, diaporama, contrôles qui se
 * masquent 5 s après le dernier mouvement de souris.
 *
 * Accessibilité : <dialog> modal natif, carrousel ARIA (APG), contrôles joignables au clavier même
 * masqués (ils réapparaissent dès qu'une touche est pressée ou qu'un contrôle reçoit le focus),
 * annonces par régions live, diaporama arrêté par défaut avec bouton pause.
 */
(function () {
    'use strict';

    var L = window.Stereo3DLayout;
    var dataEl = document.getElementById('gallery-data');
    var dialog = document.getElementById('viewer');
    if (!L || !dataEl || !dialog || typeof dialog.showModal !== 'function') {
        return; // sans JavaScript (ou navigateur ancien) : les vignettes ouvrent l'image d'origine
    }

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var IDLE_MS = 5000;
    var CACHE_SIZE = 5;
    var STORAGE_KEY = 'stereo3d-gallery';

    var data = JSON.parse(dataEl.textContent);
    var photos = data.photos;
    var t = data.i18n;
    var modeLabels = data.modeLabels;

    var $ = function (id) { return document.getElementById(id); };
    var el = {
        stage: $('viewer-stage'), svg: $('viewer-svg'), alt: $('viewer-alt'), error: $('viewer-error'),
        title: $('viewer-title'), top: $('viewer-top'), bottom: $('viewer-bottom'),
        close: $('viewer-close'), mode: $('viewer-mode'), swap: $('viewer-swap'),
        fullscreen: $('viewer-fullscreen'), prev: $('viewer-prev'), next: $('viewer-next'),
        play: $('viewer-play'), playIcon: $('viewer-play-icon'), slower: $('viewer-slower'),
        faster: $('viewer-faster'), interval: $('viewer-interval'),
        live: $('viewer-live'), status: $('viewer-status')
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
        intervalIndex: L.DEFAULT_INTERVAL_INDEX,
        playing: false,
        current: null,       // { photo, img, w, h } de la photo affichée
        token: 0,            // invalide les chargements dépassés
        pushed: false,       // une entrée d'historique a été ajoutée à l'ouverture
        lastInput: 'mouse',
        selectOpen: false,
        reopening: 0         // fermetures internes à ignorer (voir raiseDialog)
    };
    var cache = new Map();   // index -> { img, w, h }
    var playTimer = null;
    var idleTimer = null;

    // ---------------------------------------------------------------- stockage (best effort)

    function loadPrefs() {
        try {
            var saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
            if (saved.mode && modeLabels[saved.mode]) { state.mode = saved.mode; }
            state.swap = !!saved.swap;
            if (typeof saved.intervalIndex === 'number' && saved.intervalIndex >= 0 &&
                saved.intervalIndex < L.INTERVALS.length) {
                state.intervalIndex = saved.intervalIndex;
            }
        } catch (e) { /* stockage indisponible : on garde les valeurs par défaut */ }
    }

    function savePrefs() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({
                mode: state.mode, swap: state.swap, intervalIndex: state.intervalIndex
            }));
        } catch (e) { /* ignoré */ }
    }

    // ---------------------------------------------------------------- annonces

    function fmt(text, vars) {
        return text.replace(/\{(\w+)\}/g, function (m, k) { return k in vars ? vars[k] : m; });
    }

    function say(region, text) {
        region.textContent = '';
        window.setTimeout(function () { region.textContent = text; }, 40);
    }

    function intervalSeconds() { return L.INTERVALS[state.intervalIndex]; }

    // ---------------------------------------------------------------- scène SVG

    var eyes = {};

    function svgEl(name, attrs) {
        var node = document.createElementNS(SVG_NS, name);
        Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
        return node;
    }

    function buildScene() {
        var defs = svgEl('defs');
        Object.keys(L.ANAGLYPHS).forEach(function (id) {
            ['left', 'right'].forEach(function (side) {
                var filter = svgEl('filter', {
                    id: 'f-' + id + '-' + side,
                    'color-interpolation-filters': 'sRGB'
                });
                filter.appendChild(svgEl('feColorMatrix', {
                    type: 'matrix', values: L.ANAGLYPHS[id][side].join(' ')
                }));
                defs.appendChild(filter);
            });
        });
        el.svg.appendChild(defs);
        el.svg.appendChild(svgEl('rect', { class: 'viewer__bg', x: 0, y: 0, width: '100%', height: '100%', fill: '#000' }));
        ['left', 'right'].forEach(function (side) {
            var group = svgEl('g', { class: 'eye eye--' + side, 'aria-hidden': 'true' });
            var crop = svgEl('svg', { preserveAspectRatio: 'none', overflow: 'hidden' });
            var image = svgEl('image', { x: 0, y: 0, preserveAspectRatio: 'none' });
            crop.appendChild(image);
            group.appendChild(crop);
            el.svg.appendChild(group);
            eyes[side] = { group: group, crop: crop, image: image };
        });
    }

    function placeEye(side, dest, src, filterId, blend) {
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
        if (filterId) {
            eye.group.setAttribute('filter', 'url(#' + filterId + ')');
        } else {
            eye.group.removeAttribute('filter');
        }
        eye.group.classList.toggle('eye--blend', !!blend);
    }

    function render() {
        var cur = state.current;
        var vw = el.stage.clientWidth;
        var vh = el.stage.clientHeight;
        if (!cur || !vw || !vh) { return; }
        el.svg.setAttribute('viewBox', '0 0 ' + vw + ' ' + vh);
        var rects = L.eyeRects(cur.photo.layout, cur.w, cur.h);
        var srcLeft = state.swap ? rects.right : rects.left;
        var srcRight = state.swap ? rects.left : rects.right;
        var dest = L.placeEyes(state.mode, rects.aspect, vw, vh);
        var ana = L.isAnaglyph(state.mode);
        placeEye('left', dest.left, srcLeft, ana ? 'f-' + state.mode + '-left' : null, false);
        placeEye('right', dest.right, srcRight, ana ? 'f-' + state.mode + '-right' : null, ana);
    }

    function setImage(entry) {
        ['left', 'right'].forEach(function (side) {
            var image = eyes[side].image;
            image.setAttribute('href', entry.photo.url);
            image.setAttribute('width', entry.w);
            image.setAttribute('height', entry.h);
        });
    }

    // ---------------------------------------------------------------- chargement des photos

    function load(index) {
        if (cache.has(index)) {
            var hit = cache.get(index);
            cache.delete(index); // ré-insertion : plus récent
            cache.set(index, hit);
            return Promise.resolve(hit);
        }
        return new Promise(function (resolve, reject) {
            var img = new Image();
            img.onload = function () {
                var entry = { photo: photos[index], img: img, w: img.naturalWidth, h: img.naturalHeight };
                cache.set(index, entry);
                while (cache.size > CACHE_SIZE) {
                    cache.delete(cache.keys().next().value);
                }
                resolve(entry);
            };
            img.onerror = function () { reject(new Error('load')); };
            img.src = photos[index].url;
        });
    }

    function preloadAround(index) {
        [1, -1].forEach(function (d) {
            var i = L.wrapIndex(index, photos.length, d, true);
            if (i !== index && !cache.has(i)) { load(i).catch(function () { /* ignoré */ }); }
        });
    }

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
        updateHash(photo);
        load(index).then(function (entry) {
            if (token !== state.token) { return; }
            state.current = entry;
            setImage(entry);
            render();
            el.stage.removeAttribute('aria-busy');
            if (announce && !state.playing) { say(el.live, position + ', ' + photo.alt); }
            preloadAround(index);
            schedule();
        }, function () {
            if (token !== state.token) { return; }
            el.stage.removeAttribute('aria-busy');
            el.error.textContent = t.load_error;
            el.error.hidden = false;
            say(el.status, t.load_error);
            schedule();
        });
    }

    function go(step) {
        show(L.wrapIndex(state.index, photos.length, step, true), true);
    }

    // ---------------------------------------------------------------- diaporama

    function schedule() {
        window.clearTimeout(playTimer);
        if (state.playing) {
            playTimer = window.setTimeout(function () { go(1); }, intervalSeconds() * 1000);
        }
    }

    function updatePlayButton() {
        el.play.setAttribute('aria-label', state.playing ? pauseLabel : labels.play);
        el.playIcon.textContent = state.playing ? '❚❚' : '▶';
        el.live.setAttribute('aria-live', state.playing ? 'off' : 'polite'); // APG : pas d'annonce en lecture
    }

    function setPlaying(on, announce) {
        state.playing = on;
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
        el.interval.textContent = fmt(t.interval, speedParams());
    }

    function changeSpeed(faster) {
        var next = L.stepInterval(state.intervalIndex, faster ? -1 : 1);
        if (next === state.intervalIndex) {
            say(el.status, fmt(t.interval_set, speedParams()));
            return;
        }
        state.intervalIndex = next;
        updateInterval();
        savePrefs();
        schedule();
        say(el.status, fmt(t.interval_set, speedParams()));
    }

    // ---------------------------------------------------------------- modes d'affichage

    function setMode(mode, announce) {
        state.mode = mode;
        el.mode.value = mode;
        render();
        savePrefs();
        if (announce) { say(el.status, fmt(t.mode_set, { mode: modeLabels[mode] })); }
    }

    function cycleMode() {
        var ids = Array.prototype.map.call(el.mode.options, function (o) { return o.value; });
        setMode(ids[(ids.indexOf(state.mode) + 1) % ids.length], true);
    }

    // ---------------------------------------------------------------- plein écran

    function fullscreenElement() {
        return document.fullscreenElement || document.webkitFullscreenElement || null;
    }

    function toggleFullscreen() {
        var exit = document.exitFullscreen || document.webkitExitFullscreen;
        // Un <dialog> modal ne peut pas passer en plein écran (Chrome : « Dialog elements are invalid ») ;
        // on met la page entière en plein écran, la boîte restant au-dessus (couche supérieure).
        var root = document.documentElement;
        var request = root.requestFullscreen || root.webkitRequestFullscreen;
        try {
            if (fullscreenElement()) {
                if (exit) { exit.call(document); }
            } else if (request) {
                var result = request.call(root);
                if (result && result.catch) { result.catch(function () { /* refusé : sans effet */ }); }
            }
        } catch (e) { /* ignoré */ }
    }

    // La page passe en plein écran APRÈS l'ouverture de la boîte : elle se retrouve alors au-dessus
    // d'elle dans la couche supérieure. On rouvre la boîte (sans la « fermer » pour le reste du
    // code) pour qu'elle repasse devant.
    function raiseDialog() {
        if (!dialog.open) { return; }
        var focused = document.activeElement;
        state.reopening++;
        dialog.close();
        dialog.showModal();
        if (focused && dialog.contains(focused)) { focused.focus(); } else { dialog.focus(); }
    }

    function updateFullscreenButton() {
        var on = !!fullscreenElement();
        if (on) { raiseDialog(); }
        el.fullscreen.textContent = on ? el.fullscreen.getAttribute('data-exit') : labels.fullscreen;
        window.setTimeout(render, 50);
    }

    // ---------------------------------------------------------------- contrôles qui se masquent

    function controlsHaveFocus() {
        var a = document.activeElement;
        return !!a && (el.top.contains(a) || el.bottom.contains(a));
    }

    function wake(kind) {
        state.lastInput = kind;
        dialog.classList.remove('is-idle');
        window.clearTimeout(idleTimer);
        idleTimer = window.setTimeout(onIdle, IDLE_MS);
    }

    function onIdle() {
        if (state.selectOpen) { wake(state.lastInput); return; }
        if (controlsHaveFocus()) {
            if (state.lastInput === 'keyboard') { wake('keyboard'); return; } // jamais de focus clavier masqué
            dialog.focus(); // focus souris : on le ramène sur la boîte avant de masquer
        }
        dialog.classList.add('is-idle');
    }

    // ---------------------------------------------------------------- historique et ouverture

    function hashFor(photo) { return '#photo=' + encodeURIComponent(photo.path); }

    function updateHash(photo) {
        if (!dialog.open) { return; }
        try { history.replaceState(history.state, '', hashFor(photo)); } catch (e) { /* ignoré */ }
    }

    function openAt(index, pushState, kind) {
        if (!dialog.open) {
            dialog.showModal();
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
    }

    function onClosed() {
        if (state.reopening > 0) { state.reopening--; return; }
        window.clearTimeout(playTimer);
        window.clearTimeout(idleTimer);
        state.playing = false;
        state.token++;
        if (fullscreenElement()) { toggleFullscreen(); }
        if (state.pushed) {
            state.pushed = false;
            try { history.back(); } catch (e) { /* ignoré */ }
        } else if (location.hash.indexOf('#photo=') === 0) {
            try { history.replaceState(null, '', location.pathname + location.search); } catch (e) { /* ignoré */ }
        }
    }

    function indexFromHash() {
        if (location.hash.indexOf('#photo=') !== 0) { return -1; }
        var path = decodeURIComponent(location.hash.slice(7));
        for (var i = 0; i < photos.length; i++) { if (photos[i].path === path) { return i; } }
        return -1;
    }

    // ---------------------------------------------------------------- événements

    function isTextTarget(target) {
        return target && (target.tagName === 'SELECT' || target.tagName === 'INPUT' || target.tagName === 'TEXTAREA');
    }

    function onKeydown(event) {
        if (event.ctrlKey || event.altKey || event.metaKey) { return; }
        wake('keyboard');
        var key = event.key;
        var target = event.target;
        var handled = true;
        if ((key === 'ArrowLeft' || key === 'ArrowRight') && !isTextTarget(target)) {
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
            setPlaying(!state.playing, true);
        } else if ((key === 'f' || key === 'F') && !isTextTarget(target)) {
            toggleFullscreen();
        } else if ((key === 'm' || key === 'M') && !isTextTarget(target)) {
            cycleMode();
        } else {
            handled = false;
        }
        if (handled) { event.preventDefault(); }
    }

    var started = false;

    function init() {
        if (started) { return; }
        started = true;
        loadPrefs();
        pauseLabel = el.play.getAttribute('data-pause');
        buildScene();
        updateInterval();

        // Vignettes : un clic ouvre la visionneuse (sans JavaScript, le lien ouvre l'image d'origine).
        Array.prototype.forEach.call(document.querySelectorAll('a.thumb[data-index]'), function (a) {
            a.addEventListener('click', function (event) {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) { return; }
                event.preventDefault();
                // event.detail === 0 : clic synthétisé par le clavier (Entrée) -> contrôles gardés au clavier
                openAt(parseInt(a.getAttribute('data-index'), 10), true, event.detail === 0 ? 'keyboard' : 'mouse');
            });
        });

        el.close.addEventListener('click', function () { dialog.close(); });
        el.prev.addEventListener('click', function () { go(-1); });
        el.next.addEventListener('click', function () { go(1); });
        el.play.addEventListener('click', function () { setPlaying(!state.playing, true); });
        el.slower.addEventListener('click', function () { changeSpeed(false); });
        el.faster.addEventListener('click', function () { changeSpeed(true); });
        el.fullscreen.addEventListener('click', toggleFullscreen);
        el.mode.addEventListener('change', function () {
            setMode(el.mode.value, true);
            state.selectOpen = false;
            if (state.lastInput === 'mouse') { dialog.focus(); }
        });
        el.mode.addEventListener('pointerdown', function () { state.selectOpen = true; });
        el.mode.addEventListener('blur', function () { state.selectOpen = false; });
        el.swap.addEventListener('change', function () {
            state.swap = el.swap.checked;
            render();
            savePrefs();
            say(el.status, state.swap ? t.swap_on : t.swap_off);
        });

        dialog.addEventListener('keydown', onKeydown);
        dialog.addEventListener('close', onClosed);
        dialog.addEventListener('pointermove', function () { wake('mouse'); });
        dialog.addEventListener('pointerdown', function (event) {
            wake(event.pointerType === 'touch' ? 'touch' : 'mouse');
            swipe.start(event);
        });
        dialog.addEventListener('pointerup', swipe.end);
        dialog.addEventListener('focusin', function () {
            if (state.lastInput === 'keyboard') { wake('keyboard'); }
        });
        document.addEventListener('fullscreenchange', updateFullscreenButton);
        document.addEventListener('webkitfullscreenchange', updateFullscreenButton);
        window.addEventListener('popstate', function () {
            if (dialog.open) { state.pushed = false; dialog.close(); return; }
            var i = indexFromHash();
            if (i >= 0) { openAt(i, false); }
        });
        if (typeof ResizeObserver === 'function') {
            new ResizeObserver(render).observe(el.stage);
        } else {
            window.addEventListener('resize', render);
        }

        var initial = indexFromHash();
        if (initial >= 0) { openAt(initial, false); }
    }

    // Balayage tactile gauche/droite pour changer de photo.
    var swipe = (function () {
        var origin = null;
        return {
            start: function (event) {
                origin = event.pointerType === 'mouse' ? null : { x: event.clientX, y: event.clientY };
            },
            end: function (event) {
                if (!origin) { return; }
                var dx = event.clientX - origin.x;
                var dy = event.clientY - origin.y;
                origin = null;
                if (Math.abs(dx) > 60 && Math.abs(dy) < 60) { go(dx < 0 ? 1 : -1); }
            }
        };
    })();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
