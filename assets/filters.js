/**
 * Filtres de la grille (Photos / Vidéos, 2D / 3D). Affichage seulement : rien n'est modifié sur le serveur.
 * La visionneuse ne parcourt que les médias affichés, « Tout sélectionner » ne prend que les vignettes visibles,
 * et une sélection déjà faite reste intacte (elle peut donc se construire filtre après filtre).
 */
(function () {
    'use strict';
    var box = document.getElementById('filters-box');
    var holder = document.getElementById('gallery-data');
    if (!box || !holder) { return; }
    var data;
    try { data = JSON.parse(holder.textContent); } catch (e) { return; }
    var t = (data.i18n || {});
    var status = document.getElementById('filter-status');
    function announce(text) {
        if (!status) { return; }
        status.textContent = '';
        window.setTimeout(function () { status.textContent = text; }, 40);
    }

    // Éditeur d'un diaporama : les filtres s'appliquent à la liste de lecture (playlist.js), pas à une grille.
    // Les deux scripts se parlent par événements, donc quel que soit l'ordre de chargement.
    if (document.getElementById('pl-photos')) {
        var plInputs = Array.prototype.slice.call(box.querySelectorAll('input[data-filter]'));
        var plReset = document.getElementById('filter-reset');
        var plEmpty = document.getElementById('filter-empty');
        var plWanted = function (name) {
            var on = {};
            plInputs.forEach(function (i) { if (i.getAttribute('data-filter') === name && i.checked) { on[i.value] = true; } });
            return on;
        };
        var plApply = function (quiet) {
            var all = plInputs.every(function (i) { return i.checked; });
            if (plReset) { plReset.hidden = all; }
            document.dispatchEvent(new CustomEvent('stereo3d:filter', { detail: { kinds: plWanted('kind'), dims: plWanted('dim'), quiet: !!quiet } }));
        };
        document.addEventListener('stereo3d:filter-counts', function (event) {
            var d = event.detail || {};
            Object.keys(d.counts || {}).forEach(function (k) {
                var span = box.querySelector('[data-count="' + k + '"]');
                if (span) { span.textContent = '(' + d.counts[k] + ')'; }
            });
            if (!d.quiet && t['js.filter_shown']) {
                announce(t['js.filter_shown'].replace('{n}', String(d.shown)).replace('{total}', String(d.total)));
            }
        });
        plInputs.forEach(function (i) { i.addEventListener('change', function () { plApply(false); }); });
        if (plReset) {
            plReset.addEventListener('click', function () { plInputs.forEach(function (i) { i.checked = true; }); plApply(false); plInputs[0].focus(); });
        }
        box.hidden = false;
        if (plEmpty) { plEmpty.hidden = true; }
        plApply(true);
        return;
    }

    var photoOf = typeof WeakMap === 'function' ? new WeakMap() : null;
    var anchors = Array.prototype.slice.call(document.querySelectorAll('a.thumb[data-index]'));
    if (!photoOf || !anchors.length) { return; }
    anchors.forEach(function (a) { photoOf.set(a, data.photos[parseInt(a.getAttribute('data-index'), 10)]); });
    box.hidden = false;

    var inputs = Array.prototype.slice.call(box.querySelectorAll('input[data-filter]'));
    var reset = document.getElementById('filter-reset');
    var empty = document.getElementById('filter-empty');

    function dimOf(photo) { return photo.stereo ? '3d' : '2d'; }
    function wanted(name) {
        var on = {};
        inputs.forEach(function (i) { if (i.getAttribute('data-filter') === name && i.checked) { on[i.value] = true; } });
        return on;
    }

    function apply(quiet) {
        var kinds = wanted('kind');
        var dims = wanted('dim');
        var current = Array.prototype.slice.call(document.querySelectorAll('a.thumb[data-index]'));
        var total = 0;
        var counts = { image: 0, video: 0, '2d': 0, '3d': 0 };
        var shown = [];
        var shownAnchors = [];
        current.forEach(function (a) {
            var photo = photoOf.get(a);
            if (!photo) { return; }
            total++;
            var kind = photo.kind === 'video' ? 'video' : 'image';
            var dim = dimOf(photo);
            // Chaque compteur tient compte de l'autre groupe de filtres, pour dire ce que l'on obtiendrait en cochant.
            if (dims[dim]) { counts[kind]++; }
            if (kinds[kind]) { counts[dim]++; }
            var ok = !!(kinds[kind] && dims[dim]);
            var li = a.closest('li');
            if (li) { li.hidden = !ok; }
            if (ok) { shown.push(photo); shownAnchors.push(a); }
        });
        // En diaporama, les messages et changements de lieu (sans vignette) restent dans la liste de la visionneuse.
        var shownSet = new Set(shown);
        var view = data.slideshow ? data.photos.filter(function (p) { return p.kind === 'message' || p.kind === 'place' || shownSet.has(p); }) : shown;
        shownAnchors.forEach(function (a) { a.setAttribute('data-index', String(view.indexOf(photoOf.get(a)))); });
        // Un jour sans vignette visible perd son titre.
        Array.prototype.forEach.call(document.querySelectorAll('#grid-fallback ul.grid'), function (ul) {
            var any = Array.prototype.some.call(ul.children, function (li) { return !li.hidden; });
            ul.hidden = !any;
            var prev = ul.previousElementSibling;
            if (prev && prev.classList.contains('day-heading')) { prev.hidden = !any; }
        });
        Object.keys(counts).forEach(function (k) {
            var span = box.querySelector('[data-count="' + k + '"]');
            if (span) { span.textContent = '(' + counts[k] + ')'; }
        });
        var filtered = shown.length !== total;
        if (reset) { reset.hidden = !filtered && inputs.every(function (i) { return i.checked; }); }
        if (empty) { empty.hidden = shown.length > 0 || total === 0; }
        var count = document.querySelector('#h-photos .count');
        if (count) { count.textContent = count.textContent.replace(/\d+/, String(shown.length)); }
        // La visionneuse (et les lecteurs d'écran) ne voient que ce qui est affiché.
        if (window.Stereo3DViewer && window.Stereo3DViewer.update) { window.Stereo3DViewer.update({ photos: view }); }
        if (!quiet && t['js.filter_shown']) {
            announce(t['js.filter_shown'].replace('{n}', String(shown.length)).replace('{total}', String(total)));
        }
    }

    inputs.forEach(function (i) { i.addEventListener('change', function () { apply(false); }); });
    if (reset) {
        reset.addEventListener('click', function () {
            inputs.forEach(function (i) { i.checked = true; });
            apply(false);
            inputs[0].focus();
        });
    }
    window.S3DFilters = { refresh: function () { apply(true); } };
})();
