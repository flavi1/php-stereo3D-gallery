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

    // Messages et changements de lieu : des éléments de la liste qui ne sont pas des fichiers (kind « message » ou « place »).
    function isSpecial(p) { return p.kind === 'message' || p.kind === 'place'; }
    function toSave(p) {
        if (p.kind === 'message') { return { type: 'message', title: p.headline || '', text: p.text || '', seconds: p.seconds, bg: p.bg }; }
        if (p.kind === 'place') { var out = { type: 'place', from: p.from, to: p.to, seconds: p.seconds }; if (p.caption) { out.caption = p.caption; } return out; }
        return p.path;
    }
    function messageItem(headline, text, seconds, bg) {
        var title = headline || text;
        return { kind: 'message', headline: headline, text: text, seconds: seconds, bg: bg, title: title, alt: (headline && text) ? headline + '. ' + text : title, name: '' };
    }
    function placeItem(from, to, seconds, caption) {
        var alt = fmt(t.place_alt, { from: from.name, to: to.name });
        return { kind: 'place', from: from, to: to, seconds: seconds, caption: caption || '', title: fmt(t.place_label, { from: from.name, to: to.name }), alt: caption ? alt + '. ' + caption : alt, name: '' };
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
            S.request('save', { id: show.id, version: version, title: $('pl-title').value.trim() || show.title, interval: interval, loop: loop, photos: photos.map(toSave) })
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
        photos.forEach(function (p) {
            if (p.kind === 'video') { movies += p.duration || 0; } else if (isSpecial(p)) { movies += p.seconds || 0; } else { stills++; } // « movies » : durées propres (vidéos, messages, lieux)
        });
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
        // Filtre d'affichage : une ligne masquée reste dans la liste ; les déplacements « sautent » par-dessus les lignes masquées.
        function isShown(item) { return !list.visible || list.visible(item); }
        function stepFrom(i, dir) {
            var items = list.items();
            for (var k = i + dir; k >= 0 && k < items.length; k += dir) { if (isShown(items[k])) { return k; } }
            return -1;
        }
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
                selected = items.slice(Math.min(a, i), Math.max(a, i) + 1).filter(isShown);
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
                if (!isShown(item)) { li.hidden = true; }
                ul.appendChild(li);

                up.addEventListener('click', function () { var j = stepFrom(i, -1); if (j >= 0) { move(i, j, 'up', up); } });
                down.addEventListener('click', function () { var j = stepFrom(i, 1); if (j >= 0) { move(i, j, 'down', down); } });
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
                        var to = stepFrom(i, up1 ? -1 : 1);
                        if (to >= 0) { move(i, to, up1 ? 'up' : 'down', null, true); }
                    }
                });
            });
            if (focus) { focus(ul.children); }
            if (list.afterRender) { list.afterRender(); }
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
            var edge = dir < 0 ? stepFrom(first, -1) : stepFrom(idx[idx.length - 1], 1);
            if (edge < 0) { return; }
            var at = Math.max(0, Math.min(before.length - idx.length, dir < 0 ? edge : first + (edge - idx[idx.length - 1])));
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
                others.forEach(function (r, k) {
                    if (r.hidden) { return; }
                    var box = r.getBoundingClientRect();
                    if (lastY > box.top + box.height / 2) { index = k + 1; }
                });
                target = index;
                var shownOthers = others.filter(function (r) { return !r.hidden; });
                var next = others.slice(index).filter(function (r) { return !r.hidden; })[0];
                if (next) { next.classList.add('ins-before'); } else if (shownOthers.length) { shownOthers[shownOthers.length - 1].classList.add('ins-after'); }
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

        return { render: render, clearSelectionOf: function (test) { selected = selected.filter(function (it) { return !test(it); }); }, selection: function () { return selected.slice(); }, removeItem: function (item) { var i = list.items().indexOf(item); if (i >= 0) { removeAt(i, true); } return i; } };
    }

    // ---------------------------------------------------------------- photos

    function specialNodes(item) {
        var mark = S.el('span', 'pl__thumb pl__thumb--icon');
        mark.appendChild(S.icon(item.kind === 'place' ? 'map-pin' : 'message'));
        var text = S.el('span', 'pl__text');
        text.appendChild(S.el('span', 'pl__name', item.title));
        text.appendChild(S.el('span', 'pl__sub', (item.kind === 'place' ? t.item_place : t.item_message) + ' · ' + fmt(t.seconds_short, { n: item.seconds })));
        var edit = S.el('button', 'iconbtn pl__edit');
        edit.type = 'button';
        edit.setAttribute('aria-label', fmt(t.item_edit_aria, { name: item.title }));
        edit.title = t.item_edit;
        edit.appendChild(S.icon('pencil'));
        edit.addEventListener('click', function () { editItem(item); });
        mark.addEventListener('click', function () { if (window.Stereo3DViewer) { window.Stereo3DViewer.open(photos.indexOf(item), false); } });
        return [mark, text, edit];
    }

    function photoNodes(photo) {
        if (isSpecial(photo)) { return specialNodes(photo); }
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

    // Filtre de la liste (panneau latéral : Photos / Vidéos, 2D / 3D). Affichage seulement : rien n'est modifié ni enregistré.
    // Quand un filtre est actif, les messages et changements de lieu (ni photo ni vidéo) sont masqués.
    var filter = null;
    function filterActive() { return !!filter && !(filter.kinds.image && filter.kinds.video && filter.dims['2d'] && filter.dims['3d']); }
    function itemKind(p) { return p.kind === 'video' ? 'video' : 'image'; }
    function itemDim(p) { return p.stereo ? '3d' : '2d'; }
    function itemVisible(p) {
        if (!filterActive()) { return true; }
        if (isSpecial(p)) { return false; }
        return !!(filter.kinds[itemKind(p)] && filter.dims[itemDim(p)]);
    }
    var filterQuiet = true;
    function reportFilter() {
        var counts = { image: 0, video: 0, '2d': 0, '3d': 0 };
        var shown = 0;
        photos.forEach(function (p) {
            if (isSpecial(p)) { return; }
            var kind = itemKind(p);
            var dim = itemDim(p);
            if (!filter || filter.dims[dim]) { counts[kind]++; }
            if (!filter || filter.kinds[kind]) { counts[dim]++; }
        });
        photos.forEach(function (p) { if (itemVisible(p)) { shown++; } });
        var none = $('pl-filter-empty');
        if (none) { none.hidden = !(filterActive() && photos.length > 0 && shown === 0); }
        document.dispatchEvent(new CustomEvent('stereo3d:filter-counts', { detail: { counts: counts, shown: shown, total: photos.length, quiet: filterQuiet } }));
        filterQuiet = true;
    }
    document.addEventListener('stereo3d:filter', function (event) {
        var d = event.detail || {};
        filter = { kinds: d.kinds || {}, dims: d.dims || {} };
        filterQuiet = !!d.quiet;
        photoList.clearSelectionOf(function (p) { return !itemVisible(p); }); // une ligne masquée ne reste pas sélectionnée
        photoList.render();
    });

    var photoList = makeList({
        ul: $('pl-photos'),
        visible: itemVisible,
        afterRender: reportFilter,
        items: function () { return photos; },
        set: function (items) { photos = items; schedule('show'); summary(); },
        build: photoNodes,
        playFrom: function (i) { if (window.Stereo3DViewer) { window.Stereo3DViewer.open(i, true); } },
        emptyFocus: $('pl-title'),
        name: function (p) { return p.title; }
    });


    // ---------------------------------------------------------------- insérer un message, un changement de lieu ; trier par date

    function labelled(id, text, input, hint) {
        var field = S.el('div', 'dlg__field');
        var label = S.el('label', '', text);
        label.setAttribute('for', id);
        input.id = id;
        field.appendChild(label);
        field.appendChild(input);
        if (hint) { field.appendChild(S.el('p', 'dlg__hint', hint)); }
        return field;
    }

    function numberInput(value, min, max) {
        var input = S.el('input');
        input.type = 'number';
        input.min = String(min);
        input.max = String(max);
        input.step = '1';
        input.value = String(value);
        return input;
    }

    function parseSeconds(input) {
        var n = parseFloat(String(input.value).replace(',', '.'));
        return isFinite(n) ? Math.max(1, Math.min(120, Math.round(n * 10) / 10)) : NaN;
    }

    // Ouvre la boîte tant que les valeurs saisies sont refusées par spec.read() (qui rend { error } ou { item }).
    function editDialog(spec) {
        return S.modal({
            title: spec.title, body: spec.body,
            buttons: [{ label: t.cancel, value: false }, { label: spec.confirm, value: true, kind: 'primary', icon: 'check' }],
            onOpen: function (dialog) {
                if (spec.focus) { spec.focus.focus(); }
                if (spec.enter) {
                    dialog.addEventListener('keydown', function (event) {
                        if (event.key === 'Enter' && event.target.tagName === 'INPUT' && event.target.type !== 'button') {
                            event.preventDefault();
                            var ok = dialog.querySelector('.btn--primary');
                            if (ok) { ok.click(); }
                        }
                    });
                }
            }
        }).then(function (ok) {
            if (!ok) { return null; }
            var res = spec.read();
            if (res.error) { S.toast(res.error); return editDialog(spec); }
            return res.item;
        });
    }

    // Position d'un nouvel élément : numéro de ligne final, 1 à (longueur + 1). Rend { node, value() } ou null en modification.
    function positionField(current, at) {
        if (current) { return null; }
        var max = photos.length + 1;
        var input = numberInput(Math.min(at, photos.length) + 1, 1, max);
        return {
            node: labelled('item-position', t.item_position, input, fmt(t.item_position_hint, { n: max })),
            value: function () { var n = parseInt(input.value, 10); return isFinite(n) ? Math.max(1, Math.min(max, n)) - 1 : Math.min(at, photos.length); }
        };
    }

    function askMessage(current, at, out) {
        var body = S.el('div');
        var title = S.el('input');
        title.type = 'text';
        title.maxLength = 120;
        title.value = current ? current.headline : '';
        var text = S.el('textarea');
        text.rows = 4;
        text.maxLength = 600;
        text.value = current ? current.text : '';
        var seconds = numberInput(current ? current.seconds : 6, 1, 120);
        var bg = S.el('select');
        ['dark', 'light', 'black', 'white'].forEach(function (name) {
            var option = S.el('option', '', t['bg_' + name]);
            option.value = name;
            bg.appendChild(option);
        });
        bg.value = current ? current.bg : 'dark';
        body.appendChild(labelled('msg-title', t.msg_title, title));
        body.appendChild(labelled('msg-text', t.msg_text, text));
        body.appendChild(labelled('msg-seconds', t.msg_seconds, seconds));
        body.appendChild(labelled('msg-bg', t.msg_bg, bg));
        var pos = positionField(current, at);
        if (pos) { body.appendChild(pos.node); }
        return editDialog({
            title: current ? t.msg_title_edit : t.msg_title_new, confirm: current ? t.msg_save : t.msg_add, body: body, focus: title, enter: true,
            read: function () {
                var headline = title.value.replace(/\s+/g, ' ').trim();
                var description = text.value.replace(/\r\n/g, '\n').trim();
                var s = parseSeconds(seconds);
                if (!headline && !description) { return { error: t.msg_empty }; }
                if (!isFinite(s)) { return { error: t.msg_seconds }; }
                if (pos) { out.at = pos.value(); }
                return { item: messageItem(headline, description, s, bg.value) };
            }
        });
    }

    // Un lieu : nom + latitude/longitude. « Rechercher » interroge le serveur (OpenStreetMap) ; sans réponse, on saisit à la main.
    function pointFields(prefix, legend, point) {
        var set = S.el('fieldset', 'dlg__group');
        set.appendChild(S.el('legend', '', legend));
        var name = S.el('input');
        name.type = 'text';
        name.maxLength = 80;
        name.value = point ? point.name : '';
        var lat = S.el('input');
        lat.type = 'text';
        lat.setAttribute('inputmode', 'decimal');
        lat.value = point ? String(point.lat) : '';
        var lon = S.el('input');
        lon.type = 'text';
        lon.setAttribute('inputmode', 'decimal');
        lon.value = point ? String(point.lon) : '';
        var row = S.el('div', 'dlg__row');
        row.appendChild(labelled(prefix + '-name', t.place_name, name));
        var search = S.el('button', 'btn');
        search.type = 'button';
        search.textContent = t.place_search;
        row.appendChild(search);
        set.appendChild(row);
        var pick = S.el('select');
        pick.setAttribute('aria-label', t.place_pick);
        pick.hidden = true;
        var status = S.el('p', 'dlg__hint');
        status.setAttribute('role', 'status');
        set.appendChild(pick);
        set.appendChild(status);
        var coords = S.el('div', 'dlg__row dlg__row--2');
        coords.appendChild(labelled(prefix + '-lat', t.place_lat, lat));
        coords.appendChild(labelled(prefix + '-lon', t.place_lon, lon));
        set.appendChild(coords);
        var found = [];
        function choose() {
            var hit = found[pick.selectedIndex];
            if (!hit) { return; }
            name.value = hit.name;
            lat.value = String(hit.lat);
            lon.value = String(hit.lon);
        }
        pick.addEventListener('change', choose);
        function run() {
            var q = name.value.trim();
            if (!q) { name.focus(); return; }
            status.textContent = t.place_searching;
            pick.hidden = true;
            S.request('geocode', { q: q }).then(function (result) {
                if (!result.ok) { status.textContent = result.json && result.json.error === 'unavailable' ? t.place_unavailable : S.errorText(result); return; }
                found = result.json.places || [];
                pick.textContent = '';
                if (!found.length) { status.textContent = t.place_none; return; }
                found.forEach(function (hit) { var o = S.el('option', '', hit.label); pick.appendChild(o); });
                pick.hidden = false;
                choose();
                status.textContent = fmt(t.place_found, { n: found.length });
            }, function () { status.textContent = t.error_network; });
        }
        search.addEventListener('click', run);
        name.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); run(); } });
        return {
            node: set, focus: name,
            read: function () {
                var la = parseFloat(String(lat.value).replace(',', '.'));
                var lo = parseFloat(String(lon.value).replace(',', '.'));
                var n = name.value.replace(/\s+/g, ' ').trim();
                if (!n || !isFinite(la) || !isFinite(lo) || la < -90 || la > 90 || lo < -180 || lo > 180) { return null; }
                return { name: n, lat: Math.round(la * 10000) / 10000, lon: Math.round(lo * 10000) / 10000 };
            }
        };
    }

    function askPlace(current, defaultFrom, at, out) {
        var body = S.el('div');
        var from = pointFields('place-from', t.place_from, current ? current.from : defaultFrom);
        var to = pointFields('place-to', t.place_to, current ? current.to : null);
        var seconds = numberInput(current ? current.seconds : 8, 1, 120);
        body.appendChild(from.node);
        body.appendChild(to.node);
        body.appendChild(labelled('place-seconds', t.msg_seconds, seconds));
        var caption = S.el('input');
        caption.type = 'text';
        caption.maxLength = 120;
        caption.value = current && current.caption ? current.caption : '';
        body.appendChild(labelled('place-caption', t.place_caption, caption, t.place_caption_hint));
        var pos = positionField(current, at);
        if (pos) { body.appendChild(pos.node); }
        return editDialog({
            title: current ? t.place_title_edit : t.place_title_new, confirm: current ? t.msg_save : t.msg_add, body: body, focus: current || defaultFrom ? to.focus : from.focus,
            read: function () {
                var a = from.read();
                var b = to.read();
                var s = parseSeconds(seconds);
                if (!a || !b) { return { error: t.place_invalid }; }
                if (!isFinite(s)) { return { error: t.msg_seconds }; }
                if (pos) { out.at = pos.value(); }
                return { item: placeItem(a, b, s, caption.value.replace(/\s+/g, ' ').trim()) };
            }
        });
    }

    function insertAt() { // après la dernière ligne sélectionnée, sinon à la fin
        var sel = photoList.selection();
        var last = -1;
        sel.forEach(function (it) { last = Math.max(last, photos.indexOf(it)); });
        return last >= 0 ? last + 1 : photos.length;
    }

    function insertItem(item, index) {
        photos = photos.slice();
        photos.splice(index, 0, item);
        schedule('show');
        summary();
        photoList.render(function (rows) { var edit = rows[index] && rows[index].querySelector('.pl__edit'); if (edit) { edit.focus(); } });
        S.announce(t.item_added);
    }

    function editItem(item) {
        var at = photos.indexOf(item);
        if (at < 0) { return; }
        var asked = item.kind === 'place' ? askPlace(item, null, 0, {}) : askMessage(item, 0, {});
        asked.then(function (changed) {
            if (!changed) { return; }
            var now = photos.indexOf(item);
            if (now < 0) { return; }
            photos = photos.slice();
            photos[now] = changed;
            schedule('show');
            summary();
            photoList.render(function (rows) { var edit = rows[now] && rows[now].querySelector('.pl__edit'); if (edit) { edit.focus(); } });
        });
    }

    $('pl-add-message').addEventListener('click', function () {
        var at = insertAt();
        var out = { at: at };
        askMessage(null, at, out).then(function (item) { if (item) { insertItem(item, Math.min(out.at, photos.length)); } });
    });

    $('pl-add-place').addEventListener('click', function () {
        var at = insertAt();
        var from = null; // le départ reprend l'arrivée du dernier changement de lieu qui précède
        for (var i = Math.min(at, photos.length) - 1; i >= 0; i--) {
            if (photos[i].kind === 'place') { from = photos[i].to; break; }
        }
        var out = { at: at };
        askPlace(null, from, at, out).then(function (item) { if (item) { insertItem(item, Math.min(out.at, photos.length)); } });
    });

    // ---------------------------------------------------------------- importer une photo ou une vidéo (rangée dans AAAA/MM/JJ, ajoutée à la liste)

    function pad2(n) { return (n < 10 ? '0' : '') + n; }
    function localStamp(date) {
        return date.getFullYear() + '-' + pad2(date.getMonth() + 1) + '-' + pad2(date.getDate()) + 'T' + pad2(date.getHours()) + ':' + pad2(date.getMinutes()) + ':' + pad2(date.getSeconds());
    }
    // « AAAA-MM-JJTHH:MM:SS » lu dans un chemin de la bibliothèque (AAAA/MM/JJ/HH_MM_SS…), sans passer par un fuseau.
    function stampFromPath(path) {
        var m = /(?:^|\/)(\d{4})\/(\d{2})\/(\d{2})\/(\d{2})_(\d{2})_(\d{2})(?:_\d+)?[.]/.exec(path || '');
        return m ? m[1] + '-' + m[2] + '-' + m[3] + 'T' + m[4] + ':' + m[5] + ':' + m[6] : null;
    }
    function plusSecond(stamp) {
        var d = new Date(stamp);
        if (isNaN(d.getTime())) { return stamp; }
        d.setSeconds(d.getSeconds() + 1);
        return localStamp(d);
    }
    function sizeText(bytes) { return fmt(t.size_mb, { n: Math.max(0.1, Math.round(bytes / 104857.6) / 10) }); }
    function layoutFromName(name) {
        if (!/(^|[^a-z0-9])3d([^a-z0-9]|$)/i.test(name)) { return '2d'; }
        var m = /(^|[^a-z0-9])([hf]?)(sbs|tab|ou)([^a-z0-9]|$)/i.exec(name);
        if (!m) { return '2d'; }
        return (m[2].toLowerCase() === 'f' ? 'f' : 'h') + (m[3].toLowerCase() === 'sbs' ? 'sbs' : 'tab');
    }

    function askMedia(file, replaced, at) {
        var body = S.el('div');
        body.appendChild(S.el('p', 'dlg__note', fmt(t.media_file, { name: file.name, size: sizeText(file.size) })));

        // Date et heure : lues dans le fichier, ou choisies (c'est elles qui nomment le fichier et décident du tri).
        var group = S.el('fieldset', 'dlg__group');
        group.appendChild(S.el('legend', '', t.media_date));
        var modified = new Date(file.lastModified || Date.now());
        function radio(id, value, label, checked) {
            var row = S.el('div', 'dlg__option');
            var input = S.el('input');
            input.type = 'radio';
            input.name = 'media-date-mode';
            input.id = id;
            input.value = value;
            input.checked = checked;
            var lab = S.el('label', '', label);
            lab.setAttribute('for', id);
            row.appendChild(input);
            row.appendChild(lab);
            group.appendChild(row);
            return input;
        }
        var replacedStamp = replaced ? stampFromPath(replaced.path) : null;
        var before = at > 0 ? photos[at - 1] : null;
        var neighbour = before && !isSpecial(before) ? stampFromPath(before.path) : null;
        var initial = replacedStamp || (neighbour ? plusSecond(neighbour) : localStamp(modified));
        var auto = radio('media-date-auto', 'auto', fmt(t.media_date_auto, { modified: modified.toLocaleString() }), !replacedStamp);
        var manual = radio('media-date-manual', 'manual', t.media_date_manual, !!replacedStamp);
        var taken = S.el('input');
        taken.type = 'datetime-local';
        taken.step = '1';
        taken.id = 'media-taken';
        taken.value = initial;
        taken.setAttribute('aria-label', t.media_date_manual);
        group.appendChild(taken);
        group.appendChild(S.el('p', 'dlg__hint', t.media_date_hint));
        function syncDate() { taken.disabled = !manual.checked; }
        auto.addEventListener('change', syncDate);
        manual.addEventListener('change', syncDate);
        syncDate();
        body.appendChild(group);

        // Format stéréo : d'après le nom du fichier, ou imposé (un montage exporté perd souvent le « .3D.HSBS » du nom).
        var layout = S.el('select');
        [['auto', t.media_layout_auto], ['2d', t.media_layout_2d], ['hsbs', t.media_layout_hsbs], ['fsbs', t.media_layout_fsbs], ['htab', t.media_layout_htab], ['ftab', t.media_layout_ftab]].forEach(function (o) {
            var option = S.el('option', '', o[1]);
            option.value = o[0];
            layout.appendChild(option);
        });
        var fromName = layoutFromName(file.name);
        layout.value = fromName === '2d' && replaced && replaced.stereo && replaced.layout ? replaced.layout : 'auto';
        body.appendChild(labelled('media-layout', t.media_layout, layout));

        var pos = replaced ? null : positionField(null, at);
        if (pos) { body.appendChild(pos.node); }
        var trash = null;
        if (replaced) {
            var rep = S.el('div', 'dlg__option');
            var repInput = S.el('input');
            repInput.type = 'checkbox';
            repInput.id = 'media-replace';
            repInput.checked = true;
            var repLabel = S.el('label', '', fmt(t.media_replace, { name: replaced.title }));
            repLabel.setAttribute('for', 'media-replace');
            rep.appendChild(repInput);
            rep.appendChild(repLabel);
            body.appendChild(rep);
            var tr = S.el('div', 'dlg__option');
            trash = S.el('input');
            trash.type = 'checkbox';
            trash.id = 'media-trash';
            var trLabel = S.el('label', '', t.media_trash);
            trLabel.setAttribute('for', 'media-trash');
            tr.appendChild(trash);
            tr.appendChild(trLabel);
            body.appendChild(tr);
            repInput.addEventListener('change', function () { trash.disabled = !repInput.checked; if (!repInput.checked) { trash.checked = false; } });
            body.__replace = repInput;
        }
        return editDialog({
            title: t.media_title, confirm: t.media_import, body: body, focus: manual.checked ? taken : auto, enter: true,
            read: function () {
                var stamp = null;
                if (manual.checked) {
                    stamp = String(taken.value || '');
                    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(stamp)) { stamp += ':00'; }
                    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/.test(stamp)) { return { error: t.media_bad_date }; }
                }
                var replace = !!(replaced && body.__replace && body.__replace.checked);
                return { item: { taken: stamp, layout: layout.value, replace: replace, trash: replace && !!(trash && trash.checked), at: pos ? pos.value() : at } };
            }
        });
    }

    function sendMedia(file, options, onProgress) {
        return new Promise(function (resolve) {
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '?api=upload-media');
            xhr.withCredentials = true;
            xhr.setRequestHeader('Content-Type', 'application/octet-stream');
            xhr.setRequestHeader('X-Stereo3D', '1');
            xhr.setRequestHeader('X-Filename', encodeURIComponent(file.name));
            xhr.setRequestHeader('X-Layout', options.layout);
            if (options.taken) { xhr.setRequestHeader('X-Taken', encodeURIComponent(options.taken)); }
            xhr.setRequestHeader('X-Fallback-Taken', encodeURIComponent(localStamp(new Date(file.lastModified || Date.now()))));
            xhr.upload.onprogress = function (e) { if (e.lengthComputable) { onProgress(Math.min(100, Math.round(100 * e.loaded / e.total))); } };
            xhr.onload = function () {
                var json = null;
                try { json = JSON.parse(xhr.responseText); } catch (e) { json = null; }
                resolve({ ok: xhr.status >= 200 && xhr.status < 300, status: xhr.status, json: json || {} });
            };
            xhr.onerror = function () { resolve({ ok: false, status: 0, json: {} }); };
            xhr.send(file);
        });
    }

    var importing = false;
    function importMedia(file) {
        var maxBytes = audio.mediaMaxBytes || 0;
        if (maxBytes && file.size > maxBytes) { S.toast(fmt(t.media_too_large, { name: file.name, mb: Math.round(maxBytes / 1048576) })); return; }
        // Une seule photo ou vidéo cochée : on propose de la remplacer, à sa place, par le fichier importé.
        var picked = photoList.selection().filter(function (p) { return !isSpecial(p); });
        var replaced = picked.length === 1 && photoList.selection().length === 1 ? picked[0] : null;
        var at = replaced ? photos.indexOf(replaced) : insertAt();
        askMedia(file, replaced, at).then(function (options) {
            if (!options || importing) { return; }
            importing = true;
            $('pl-add-media').disabled = true;
            setState(fmt(t.media_uploading, { name: file.name, pct: 0 }));
            sendMedia(file, options, function (pct) { setState(fmt(t.media_uploading, { name: file.name, pct: pct })); }).then(function (result) {
                importing = false;
                $('pl-add-media').disabled = false;
                if (!result.ok || !result.json.photo) {
                    setState('');
                    S.toast(result.status === 413 ? fmt(t.media_too_large, { name: file.name, mb: Math.round((maxBytes || 0) / 1048576) })
                        : result.status === 400 ? fmt(t.media_invalid, { name: file.name })
                            : result.status === 403 ? t.error_forbidden : fmt(t.media_failed, { name: file.name }));
                    return;
                }
                setState('');
                var photo = result.json.photo;
                if (options.replace && replaced && photos.indexOf(replaced) >= 0) {
                    var index = photos.indexOf(replaced);
                    photos = photos.slice();
                    photos.splice(index, 1, photo);
                    photoList.clearSelectionOf(function () { return true; });
                    schedule('show');
                    summary();
                    photoList.render(function (rows) { var open = rows[index] && rows[index].querySelector('.pl__thumb'); if (open) { open.focus(); } });
                    if (options.trash) {
                        S.request('files-delete', { paths: [replaced.path] }).then(function (res) { if (res.ok) { S.toast(t.media_replaced_trash); } });
                    }
                } else {
                    insertItem(photo, Math.min(options.at, photos.length));
                }
                S.toast(fmt(t.media_done, { name: file.name, path: result.json.path }));
            });
        });
    }

    $('pl-add-media').addEventListener('click', function () { $('pl-media-file').click(); });
    $('pl-media-file').addEventListener('change', function (event) {
        var file = event.target.files && event.target.files[0];
        event.target.value = '';
        if (file) { importMedia(file); }
    });

    // Tri chronologique : chaque photo ou vidéo emporte avec elle les messages et lieux qui la suivent ; ceux qui ouvrent la liste restent en tête.
    function sortedByDate(list) {
        var head = [];
        var groups = [];
        list.forEach(function (p, i) {
            if (isSpecial(p)) { (groups.length ? groups[groups.length - 1].items : head).push(p); return; }
            groups.push({ ts: p.ts || 0, at: i, items: [p] });
        });
        groups.sort(function (a, b) { return a.ts - b.ts || a.at - b.at; });
        return groups.reduce(function (acc, g) { return acc.concat(g.items); }, head);
    }

    $('pl-sort-date').addEventListener('click', function () {
        var before = photos.slice();
        var after = sortedByDate(before);
        if (after.every(function (p, i) { return p === before[i]; })) { S.toast(t.sort_already); return; }
        S.confirm({ title: t.sort_title, text: t.sort_text, confirmLabel: t.sort_confirm, icon: 'sort' }).then(function (yes) {
            if (!yes) { return; }
            photos = after;
            schedule('show');
            summary();
            photoList.render();
            S.toast(t.sort_done, { actions: [{ label: t.pl_undo, onClick: function () { photos = before; schedule('show'); summary(); photoList.render(); } }] });
        });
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
