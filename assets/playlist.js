/*
 * Éditeur de liste de lecture d'un diaporama (page ?show=…, mode éditeur) : onglets Photos / Audio, réordonner par
 * glisser-déposer ou boutons Monter / Descendre, retirer de la liste, vitesse (dont « automatique » = synchronisée sur
 * la durée de l'audio), enregistrement automatique. Retirer d'une liste ne supprime jamais un fichier.
 */
(function () {
    'use strict';

    var root = document.getElementById('playlist');
    var S = window.S3D;
    if (!root || !S || !S.data.slideshow) { return; }
    var data = S.data;
    var t = S.t;
    var fmt = S.fmt;
    var $ = function (id) { return document.getElementById(id); };
    var show = data.slideshow;
    var audio = data.audio || { tracks: [], library: [] };

    var photos = data.photos.slice();                       // éléments de la liste de lecture, dans l'ordre
    var tracks = audio.tracks.slice();
    var durations = {};                                     // url -> secondes (mesurées par le navigateur)
    var interval = show.interval;
    var loop = show.loop !== false;
    var version = show.version;

    root.hidden = false;
    $('grid-fallback').hidden = true;
    document.documentElement.classList.add('js-playlist');

    // ---------------------------------------------------------------- utilitaires

    function clock(seconds) {
        seconds = Math.round(seconds);
        var m = Math.floor(seconds / 60);
        var s = seconds % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    function measure(url) {
        if (!url || url in durations) { return Promise.resolve(durations[url]); }
        return new Promise(function (resolve) {
            var probe = new Audio();
            var done = function (v) { probe.removeAttribute('src'); durations[url] = v; resolve(v); };
            var timer = window.setTimeout(function () { done(NaN); }, 10000);
            probe.preload = 'metadata';
            probe.addEventListener('loadedmetadata', function () { window.clearTimeout(timer); done(probe.duration); });
            probe.addEventListener('error', function () { window.clearTimeout(timer); done(NaN); });
            probe.src = url;
        });
    }

    function audioTotal() {
        return tracks.reduce(function (sum, tr) { return sum + (isFinite(durations[tr.url]) ? durations[tr.url] : 0); }, 0);
    }

    // ---------------------------------------------------------------- enregistrement automatique

    var stateEl = $('pl-save-state');
    var saving = false;
    var dirty = { show: false, audio: false };
    var timer = null;
    var blocked = false;

    function setState(text, isError) {
        stateEl.textContent = '';
        stateEl.classList.toggle('is-error', !!isError);
        window.setTimeout(function () { stateEl.textContent = text; }, 40);
    }

    function schedule(kind) {
        dirty[kind] = true;
        if (blocked) { return; }
        window.clearTimeout(timer);
        setState(t.pl_saving);
        timer = window.setTimeout(flush, 600);
    }

    function failed(result, retry) {
        var code = result && result.json && result.json.error;
        saving = false;
        if (code === 'conflict') {
            blocked = true;
            setState(t.error_conflict, true);
            return;
        }
        setState(S.errorText(result) + ' ' + t.pl_retry, true);
        window.addEventListener('online', retry, { once: true });
    }

    function flush() {
        if (saving || blocked) { return; }
        if (dirty.show) {
            dirty.show = false;
            saving = true;
            S.request('save', { id: show.id, version: version, title: $('pl-title').value.trim() || show.title, interval: interval, loop: loop, photos: photos.map(function (p) { return p.path; }) })
                .then(function (result) {
                    if (!result.ok) { dirty.show = true; failed(result, flush); return; }
                    version = result.json.version;
                    saving = false;
                    data.slideshows = result.json.slideshows;
                    finish();
                }, function () { dirty.show = true; failed(null, flush); });
        } else if (dirty.audio) {
            dirty.audio = false;
            saving = true;
            S.request('audio-save', { id: show.id, entries: tracks.map(function (tr) { return tr.ref; }) })
                .then(function (result) {
                    if (!result.ok) { dirty.audio = true; failed(result, flush); return; }
                    tracks = result.json.tracks;
                    saving = false;
                    renderTracks();
                    finish();
                }, function () { dirty.audio = true; failed(null, flush); });
        }
    }

    function finish() {
        if (dirty.show || dirty.audio) { flush(); return; }
        setState(t.pl_saved);
        pushToViewer();
    }

    $('pl-title').addEventListener('input', function () { schedule('show'); });
    $('pl-title').addEventListener('change', function () {
        var title = $('pl-title').value.trim();
        if (!title) { $('pl-title').value = show.title; return; }
        show.title = title;
        var heading = $('h-photos');
        if (heading && heading.firstChild) { heading.firstChild.nodeValue = title + ' '; }
        document.title = title + document.title.slice(document.title.indexOf(' – '));
    });
    window.addEventListener('beforeunload', function (event) {
        if (dirty.show || dirty.audio || saving) { event.preventDefault(); event.returnValue = ''; }
    });

    function pushToViewer() {
        data.photos = photos.slice();
        if (window.Stereo3DViewer && window.Stereo3DViewer.update) {
            window.Stereo3DViewer.update({
                photos: photos, tracks: tracks.map(function (tr) { return tr.url; }).filter(Boolean), interval: interval, loop: loop
            });
        }
    }

    // ---------------------------------------------------------------- vitesse et résumé

    var speed = $('pl-speed');
    var autoOption = document.createElement('option');
    autoOption.value = '0';
    autoOption.textContent = t.pl_speed_auto;
    speed.appendChild(autoOption);
    (window.Stereo3DLayout ? window.Stereo3DLayout.INTERVALS : [1, 2, 3, 5, 8, 12, 20, 30]).forEach(function (n) {
        var o = document.createElement('option');
        o.value = String(n);
        o.textContent = fmt(speed.getAttribute('data-label'), { n: n });
        speed.appendChild(o);
    });
    var loopBox = $('pl-loop');
    loopBox.checked = loop;
    loopBox.addEventListener('change', function () {
        loop = loopBox.checked;
        schedule('show');
        if (window.Stereo3DViewer) { window.Stereo3DViewer.update({ loop: loop }); }
    });
    speed.value = String(interval);
    speed.addEventListener('change', function () {
        interval = parseInt(speed.value, 10);
        schedule('show');
        summary();
    });

    // Vidéos dont le serveur n'a pas pu lire la durée : on la demande au navigateur, puis on recalcule.
    var measuring = false;
    function measureMovies() {
        if (measuring || !window.S3DDuration) { return; }
        var unknown = photos.filter(function (p) { return p.kind === 'video' && !(p.duration > 0) && !p.durationTried; });
        if (!unknown.length) { return; }
        measuring = true;
        Promise.all(unknown.map(function (p) {
            return window.S3DDuration.measure(p.url).then(function (d) { p.durationTried = true; if (d > 0) { p.duration = d; } });
        })).then(function () { measuring = false; summary(); photoList.render(); });
    }

    function summary() {
        var n = photos.length;
        var total = audioTotal();
        var text;
        var movies = 0;
        var stills = 0;
        photos.forEach(function (p) { if (p.kind === 'video') { movies += p.duration || 0; } else { stills++; } });
        var each = stills > 0 ? Math.min(600, Math.max(1, Math.round((total - movies) / stills * 10) / 10)) : 0;
        if (interval === 0) {
            text = tracks.length === 0 ? t.pl_auto_needs_audio
                : (total > 0 && n > 0 && stills > 0 ? fmt(t.pl_auto_summary, { n: n, d: clock(total), s: each.toString() }) : fmt(t.pl_count, { n: n }));
        } else {
            // Les photos durent « interval » secondes ; une vidéo est lue en entier.
            text = fmt(t.pl_summary, { n: n, d: clock(stills * interval + movies), s: interval });
        }
        $('pl-summary').textContent = text;
        measureMovies();
        $('pl-count-photos').textContent = '(' + n + ')';
        $('pl-count-audio').textContent = '(' + tracks.length + ')';
        $('pl-photos-empty').hidden = n > 0;
        $('pl-tracks-empty').hidden = tracks.length > 0;
        $('pl-audio-total').textContent = total > 0 ? fmt(t.au_total, { d: clock(total) }) : '';
    }

    // ---------------------------------------------------------------- liste réordonnable (photos et morceaux)

    /**
     * list : { ul, items(), set(newItems, movedIndex), build(item, index) -> Node[], name(item) }
     * Boutons Monter / Descendre / Retirer sur chaque ligne ; poignée pour glisser (Pointer Events, aussi au tactile).
     */
    function makeList(list) {
        var ul = list.ul;
        // Sélection multiple (Maj + clic : plage, Ctrl/⌘ + clic : une à une). Les éléments sont suivis par identité,
        // la sélection survit donc aux déplacements ; glisser une ligne sélectionnée déplace toute la sélection.
        var selected = [];
        var anchor = null;

        function rowsOf() { return Array.prototype.slice.call(ul.children); }
        function paint() {
            var items = list.items();
            rowsOf().forEach(function (row, i) {
                var on = selected.indexOf(items[i]) >= 0;
                row.classList.toggle('is-selected', on);
                var g = row.querySelector('.pl__grip');
                if (g) { g.setAttribute('aria-pressed', on ? 'true' : 'false'); }
            });
        }
        function clearSelection(silent) {
            if (!selected.length) { return; }
            selected = [];
            anchor = null;
            paint();
            if (!silent) { S.announce(t.pl_sel_none); }
        }
        function select(i, event) {
            var items = list.items();
            var item = items[i];
            if (event.shiftKey && anchor !== null && items.indexOf(anchor) >= 0) {
                var a = items.indexOf(anchor);
                selected = items.slice(Math.min(a, i), Math.max(a, i) + 1);
            } else if (event.ctrlKey || event.metaKey || event.shiftKey) {
                var at = selected.indexOf(item);
                if (at >= 0) { selected.splice(at, 1); } else { selected.push(item); }
                anchor = item;
            }
            paint();
            S.announce(fmt(t.pl_sel_count, { n: selected.length }));
        }
        function indicesOfSelection() {
            var items = list.items();
            return selected.map(function (it) { return items.indexOf(it); }).filter(function (k) { return k >= 0; }).sort(function (x, y) { return x - y; });
        }
        // Retire le groupe (indices triés) puis le remet à la position `at` de la liste restante.
        function regroup(indices, at) {
            var items = list.items();
            var group = indices.map(function (k) { return items[k]; });
            var rest = items.filter(function (it, k) { return indices.indexOf(k) < 0; });
            rest.splice.apply(rest, [at, 0].concat(group));
            return rest;
        }
        function sameOrder(a, b) { return a.length === b.length && a.every(function (x, k) { return x === b[k]; }); }

        ul.addEventListener('mousedown', function (event) { if (event.shiftKey) { event.preventDefault(); } }); // pas de texte sélectionné
        ul.addEventListener('click', function (event) {
            var row = event.target.closest('.pl__row');
            if (!row || event.target.closest('button, a, input, select, audio, video')) { return; }
            var i = rowsOf().indexOf(row);
            if (event.shiftKey || event.ctrlKey || event.metaKey) { select(i, event); } else { clearSelection(); }
        });

        function render(focus) {
            ul.textContent = '';
            var items = list.items();
            items.forEach(function (item, i) {
                var li = S.el('li', 'pl__row');
                if (item && item.path) { li.setAttribute('data-path', item.path); }
                var name = list.name(item);

                var grip = S.el('button', 'pl__grip');
                grip.type = 'button';
                grip.setAttribute('aria-label', fmt(t.pl_grip, { name: name }));
                grip.appendChild(S.icon('grip'));
                grip.setAttribute('aria-pressed', selected.indexOf(item) >= 0 ? 'true' : 'false');
                if (selected.indexOf(item) >= 0) { li.classList.add('is-selected'); }
                li.appendChild(grip);
                li.appendChild(S.el('span', 'pl__num', String(i + 1)));
                list.build(item, i).forEach(function (node) { li.appendChild(node); });

                var actions = S.el('span', 'pl__actions');
                var up = S.el('button', 'iconbtn');
                up.type = 'button';
                up.setAttribute('aria-label', fmt(t.pl_up, { name: name }));
                up.title = t.pl_up_short;
                up.appendChild(S.icon('up'));
                var down = S.el('button', 'iconbtn');
                down.type = 'button';
                down.setAttribute('aria-label', fmt(t.pl_down, { name: name }));
                down.title = t.pl_down_short;
                down.appendChild(S.icon('down'));
                if (i === 0) { up.setAttribute('aria-disabled', 'true'); }
                if (i === items.length - 1) { down.setAttribute('aria-disabled', 'true'); }
                var remove = S.el('button', 'pl__remove');
                remove.type = 'button';
                remove.setAttribute('aria-label', fmt(t.pl_remove_aria, { name: name }));
                remove.appendChild(S.icon('playlist-x'));
                remove.appendChild(S.el('span', 'pl__remove-text', t.pl_remove));
                if (list.playFrom) {
                    var play = S.el('button', 'iconbtn');
                    play.type = 'button';
                    play.setAttribute('aria-label', fmt(t.pl_play_from, { name: name }));
                    play.title = t.pl_play_from_short;
                    play.appendChild(S.icon('play'));
                    play.addEventListener('click', function () { list.playFrom(i); });
                    actions.appendChild(play);
                }
                actions.appendChild(up);
                actions.appendChild(down);
                actions.appendChild(remove);
                li.appendChild(actions);
                ul.appendChild(li);

                up.addEventListener('click', function () { if (i > 0) { move(i, i - 1, 'up', up); } });
                down.addEventListener('click', function () { if (i < items.length - 1) { move(i, i + 1, 'down', down); } });
                remove.addEventListener('click', function () { removeAt(i); });
                grip.addEventListener('pointerdown', function (event) {
                    if (event.pointerType === 'mouse' && event.button !== 0) { return; }
                    if (event.shiftKey || event.ctrlKey || event.metaKey) {
                        select(i, event);
                        if (selected.indexOf(item) < 0) { event.preventDefault(); return; } // désélectionnée : pas de glisser
                    } else if (selected.indexOf(item) < 0) {
                        clearSelection(true);
                        anchor = item; // point de départ d'une plage Maj + clic
                    }
                    startDrag(event, li, i, grip);
                });
                grip.addEventListener('keydown', function (event) {
                    if ((event.key === ' ' || event.key === 'Enter') && (event.ctrlKey || event.metaKey || event.shiftKey)) { // sélection au clavier
                        event.preventDefault();
                        select(i, event);
                        return;
                    }
                    if (event.key === 'Escape' && selected.length) { event.preventDefault(); clearSelection(); return; }
                    if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) { // raccourci clavier en plus des boutons
                        event.preventDefault();
                        var up1 = event.key === 'ArrowUp';
                        if (selected.indexOf(item) >= 0 && selected.length > 1) { moveGroup(up1 ? -1 : 1, item); return; }
                        var to = i + (up1 ? -1 : 1);
                        if (to >= 0 && to < items.length) { move(i, to, up1 ? 'up' : 'down', null, true); }
                    }
                });
            });
            if (focus) { focus(ul.children); }
        }

        function move(from, to, dir, button, focusGrip) {
            var items = list.items().slice();
            var item = items.splice(from, 1)[0];
            items.splice(to, 0, item);
            list.set(items);
            render(function (rows) {
                var row = rows[to];
                var target = focusGrip ? row.querySelector('.pl__grip') : row.querySelectorAll('.iconbtn')[dir === 'up' ? 0 : 1];
                if (target) { target.focus(); }
            });
            S.announce(fmt(dir === 'up' ? t.pl_moved_up : t.pl_moved_down, { name: list.name(item) }));
        }

        // Alt + flèche sur une ligne sélectionnée : toute la sélection monte ou descend d'un cran.
        function moveGroup(dir, focusItem) {
            var idx = indicesOfSelection();
            var before = list.items();
            var first = idx[0];
            var at = Math.max(0, Math.min(before.length - idx.length, first + dir));
            var next = regroup(idx, at);
            if (sameOrder(next, before)) { return; }
            list.set(next);
            render(function (rows) { var k = next.indexOf(focusItem); var g = rows[k] && rows[k].querySelector('.pl__grip'); if (g) { g.focus(); } });
            S.announce(fmt(t.pl_dragged_many, { n: idx.length }));
        }

        function removeAt(i, quiet) {
            var items = list.items().slice();
            var item = items.splice(i, 1)[0];
            selected = selected.filter(function (it) { return it !== item; });
            list.set(items);
            render(function (rows) {
                if (quiet) { return; } // retrait depuis la visionneuse : le focus reste dans la visionneuse
                var row = rows[Math.min(i, rows.length - 1)];
                var target = row ? row.querySelector('.pl__remove') : list.emptyFocus;
                if (target) { target.focus(); }
            });
            S.toast(fmt(t.pl_removed, { name: list.name(item) }), {
                actions: [{ label: t.pl_undo, onClick: function () {
                    var back = list.items().slice();
                    back.splice(Math.min(i, back.length), 0, item);
                    list.set(back);
                    render(function (rows) { var row = rows[Math.min(i, rows.length - 1)]; if (row && !quiet) { row.querySelector('.pl__remove').focus(); } });
                    if (quiet) { var v = $('viewer'); if (v && !v.hidden) { v.focus(); } } // le focus revient à la visionneuse
                } }]
            });
        }

        // Glisser-déposer : la ligne (ou toute la sélection) suit le pointeur, un trait indique où elle sera déposée.
        function startDrag(event, li, from, grip) {
            if (event.pointerType === 'mouse' && event.button !== 0) { return; }
            event.preventDefault();
            var rows = rowsOf();
            var indices = selected.indexOf(list.items()[from]) >= 0 ? indicesOfSelection() : [from];
            var moving = indices.map(function (k) { return rows[k]; });
            var startY = event.clientY;
            var target = indices[0];
            var raf = 0;
            var lastY = event.clientY;
            grip.setPointerCapture(event.pointerId);
            moving.forEach(function (r) { r.classList.add('is-dragging'); });
            ul.classList.add('is-sorting');

            function mark() {
                rows.forEach(function (r) { r.classList.remove('ins-before', 'ins-after'); });
                var others = rows.filter(function (r) { return moving.indexOf(r) < 0; });
                var index = 0;
                others.forEach(function (r) {
                    var box = r.getBoundingClientRect();
                    if (lastY > box.top + box.height / 2) { index++; }
                });
                target = index;
                if (others.length) {
                    if (index < others.length) { others[index].classList.add('ins-before'); } else { others[others.length - 1].classList.add('ins-after'); }
                }
            }
            function frame() {
                moving.forEach(function (r) { r.style.setProperty('--drag-y', (lastY - startY) + 'px'); });
                var edge = 70 + (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--stack-h')) || 0); // sous les barres collées
                if (lastY < edge) { window.scrollBy(0, -14); } else if (lastY > window.innerHeight - edge) { window.scrollBy(0, 14); }
                mark();
                raf = window.requestAnimationFrame(frame);
            }
            function end(commit) {
                window.cancelAnimationFrame(raf);
                grip.removeEventListener('pointermove', onMove);
                grip.removeEventListener('pointerup', onUp);
                grip.removeEventListener('pointercancel', onCancel);
                document.removeEventListener('keydown', onKey, true);
                try { grip.releasePointerCapture(event.pointerId); } catch (e) { /* déjà relâché */ }
                moving.forEach(function (r) { r.classList.remove('is-dragging'); r.style.removeProperty('--drag-y'); });
                ul.classList.remove('is-sorting');
                rows.forEach(function (r) { r.classList.remove('ins-before', 'ins-after'); });
                if (!commit) { return; }
                var before = list.items();
                var next = regroup(indices, target);
                if (sameOrder(next, before)) { return; }
                var dragged = before[from];
                list.set(next);
                render(function (r) { var g = r[next.indexOf(dragged)] && r[next.indexOf(dragged)].querySelector('.pl__grip'); if (g) { g.focus(); } });
                S.announce(indices.length > 1 ? fmt(t.pl_dragged_many, { n: indices.length }) : fmt(t.pl_dragged, { name: list.name(dragged) }));
            }
            function onMove(e) { lastY = e.clientY; }
            function onUp(e) { if (e && typeof e.clientY === 'number') { lastY = e.clientY; } mark(); end(true); }
            function onCancel() { end(false); }
            function onKey(e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); end(false); } }
            grip.addEventListener('pointermove', onMove);
            grip.addEventListener('pointerup', onUp);
            grip.addEventListener('pointercancel', onCancel);
            document.addEventListener('keydown', onKey, true);
            frame();
        }

        return { render: render, removeItem: function (item) { var i = list.items().indexOf(item); if (i >= 0) { removeAt(i, true); } return i; } };
    }

    // ---------------------------------------------------------------- photos

    function photoNodes(photo) {
        var index = photos.indexOf(photo);
        var open = S.el('button', 'pl__thumb' + (photo.crop ? ' pl__thumb--crop-' + photo.crop : ''));
        open.type = 'button';
        open.setAttribute('aria-label', fmt(t.pl_open, { name: photo.title }));
        if (photo.thumb) {
            var img = S.el('img');
            img.src = photo.thumb;
            img.alt = '';
            img.loading = 'lazy';
            img.decoding = 'async';
            open.appendChild(img);
        } else {
            open.appendChild(S.icon('video-play'));
        }
        open.addEventListener('click', function () {
            if (window.Stereo3DViewer) { window.Stereo3DViewer.open(photos.indexOf(photo), false); }
        });
        var text = S.el('span', 'pl__text');
        text.appendChild(S.el('span', 'pl__name', photo.title));
        var sub = S.el('span', 'pl__sub', photo.name + (photo.kind === 'video' && photo.duration ? ' · ' + clock(photo.duration) : ''));
        text.appendChild(sub);
        if (photo.stereo) { text.appendChild(S.el('span', 'pl__badge', t.badge_3d)); }
        void index;
        return [open, text];
    }

    var photoList = makeList({
        ul: $('pl-photos'),
        items: function () { return photos; },
        set: function (items) { photos = items; schedule('show'); summary(); },
        build: photoNodes,
        playFrom: function (i) { if (window.Stereo3DViewer) { window.Stereo3DViewer.open(i, true); } },
        emptyFocus: $('pl-title'),
        name: function (p) { return p.title; }
    });

    // ---------------------------------------------------------------- audio

    function trackNodes(track) {
        var mark = S.el('span', 'pl__thumb pl__thumb--icon');
        mark.appendChild(S.icon('music'));
        var text = S.el('span', 'pl__text');
        text.appendChild(S.el('span', 'pl__name', track.name));
        var sub = S.el('span', 'pl__sub', track.url ? '' : t.au_unreadable);
        text.appendChild(sub);
        if (!track.local) { text.appendChild(S.el('span', 'pl__badge', t.au_remote)); }
        if (track.url) {
            measure(track.url).then(function (d) {
                if (isFinite(d)) { sub.textContent = clock(d); }
                summary();
            });
        }
        return [mark, text];
    }

    // Visionneuse : « Retirer du diaporama » pour la photo affichée (annulable depuis la notification).
    var viewerRemove = $('viewer-remove');
    if (viewerRemove) {
        viewerRemove.addEventListener('click', function () {
            var photo = window.Stereo3DViewer && window.Stereo3DViewer.current();
            var i = photo ? photoList.removeItem(photo) : -1;
            if (i >= 0 && window.Stereo3DViewer) { window.Stereo3DViewer.update({ show: i }); }
        });
    }

    var trackList = makeList({
        ul: $('pl-tracks'),
        items: function () { return tracks; },
        set: function (items) { tracks = items; schedule('audio'); summary(); },
        build: trackNodes,
        emptyFocus: $('pl-add-track'),
        name: function (tr) { return tr.name; }
    });

    function renderTracks() {
        trackList.render();
        fillLibrary();
        summary();
    }

    var library = $('pl-library');
    function fillLibrary() {
        var used = {};
        tracks.forEach(function (tr) { used[tr.ref] = true; });
        library.textContent = '';
        var free = audio.library.filter(function (p) { return !used[p]; });
        if (!free.length) {
            var none = document.createElement('option');
            none.value = '';
            none.textContent = t.au_library_empty;
            library.appendChild(none);
            return;
        }
        free.forEach(function (p) {
            var o = document.createElement('option');
            o.value = p;
            o.textContent = p;
            library.appendChild(o);
        });
    }

    function addTrack(path) {
        if (!path || tracks.some(function (tr) { return tr.ref === path; })) { return; }
        tracks = tracks.concat([{ ref: path, name: path.split('/').pop(), url: '', local: true }]);
        schedule('audio');
        trackList.render();
        fillLibrary();
        summary();
        S.announce(fmt(t.au_added, { name: path.split('/').pop() }));
    }

    $('pl-add-track').addEventListener('click', function () { addTrack(library.value); });

    $('pl-upload').addEventListener('change', function (event) {
        var files = Array.prototype.slice.call(event.target.files || []);
        event.target.value = '';
        var chain = Promise.resolve();
        files.forEach(function (file) {
            chain = chain.then(function () {
                if (audio.maxBytes && file.size > audio.maxBytes) {
                    S.toast(fmt(t.au_too_large, { name: file.name, mb: Math.round(audio.maxBytes / 1048576) }));
                    return null;
                }
                setState(fmt(t.au_uploading, { name: file.name }));
                return fetch('?api=upload', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/octet-stream', 'X-Stereo3D': '1', 'X-Filename': encodeURIComponent(file.name) },
                    body: file
                }).then(function (response) {
                    return response.json().then(function (json) { return { ok: response.ok, status: response.status, json: json }; });
                }).then(function (result) {
                    if (!result.ok) { S.toast(result.status === 413 ? fmt(t.au_too_large, { name: file.name, mb: Math.round((audio.maxBytes || 0) / 1048576) }) : fmt(t.au_upload_failed, { name: file.name })); setState(''); return; }
                    audio.library.push(result.json.path);
                    audio.library.sort();
                    addTrack(result.json.path);
                    S.toast(fmt(t.au_uploaded, { name: file.name }));
                }, function () { S.toast(fmt(t.au_upload_failed, { name: file.name })); setState(''); });
            });
        });
    });

    // ---------------------------------------------------------------- onglets (ARIA : flèches, Début, Fin)

    var tabs = [$('pl-tab-photos'), $('pl-tab-audio')];
    var panels = [$('pl-panel-photos'), $('pl-panel-audio')];
    function selectTab(index, focus) {
        tabs.forEach(function (tab, i) {
            tab.setAttribute('aria-selected', i === index ? 'true' : 'false');
            tab.tabIndex = i === index ? 0 : -1;
            panels[i].hidden = i !== index;
        });
        if (focus) { tabs[index].focus(); }
    }
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { selectTab(i, false); });
        tab.addEventListener('keydown', function (event) {
            var next = null;
            if (event.key === 'ArrowRight') { next = (i + 1) % tabs.length; }
            else if (event.key === 'ArrowLeft') { next = (i + tabs.length - 1) % tabs.length; }
            else if (event.key === 'Home') { next = 0; }
            else if (event.key === 'End') { next = tabs.length - 1; }
            if (next !== null) { event.preventDefault(); selectTab(next, true); }
        });
    });

    $('pl-delete').addEventListener('click', function () {
        S.deleteSlideshow(show.id, show.title).then(function (list) { if (list) { location.href = location.pathname; } });
    });

    // ---------------------------------------------------------------- démarrage

    photoList.render();
    renderTracks();
    tracks.forEach(function (tr) { if (tr.url) { measure(tr.url).then(summary); } });
    summary();
})();
