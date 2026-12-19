/*
 * Panneau latéral : sélection de photos (cases à cocher), diaporamas enregistrés (créer, mettre à jour,
 * supprimer, charger), copie du lien de partage. La sélection est gardée dans sessionStorage, ce qui
 * permet de la construire en parcourant plusieurs dossiers ou périodes.
 * Les modifications passent par ?api=save|delete (réservé à l'éditeur, contrôlé côté serveur).
 */
(function () {
    'use strict';

    var dataEl = document.getElementById('gallery-data');
    var L = window.Stereo3DLayout;
    if (!dataEl) { return; }
    var data = JSON.parse(dataEl.textContent);
    var t = data.i18n;
    var KEY = 'stereo3d-selection';
    var MARKER = 'stereo3d-selection-from';
    var $ = function (id) { return document.getElementById(id); };

    document.documentElement.classList.add('js-select');

    function fmt(text, vars) {
        return text.replace(/\{(\w+)\}/g, function (m, k) { return k in vars ? String(vars[k]) : m; });
    }

    // ---------------------------------------------------------------- partage (éditeur ou visiteur)

    function shareUrl(id) {
        return location.origin + location.pathname + '?show=' + encodeURIComponent(id);
    }

    function copyLink(id, button, statusEl) {
        var url = shareUrl(id);
        var original = button.textContent;
        function done(ok) {
            var text = fmt(ok ? t.share_copied : t.share_failed, { url: url });
            if (statusEl) { statusEl.textContent = ''; window.setTimeout(function () { statusEl.textContent = text; }, 40); }
            if (ok) {
                button.textContent = t.share_copied.split(' :')[0];
                window.setTimeout(function () { button.textContent = original; }, 2000);
            }
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url).then(function () { done(true); }, function () { done(false); });
        } else {
            done(false);
        }
    }

    var viewerShare = $('viewer-share');
    if (viewerShare && data.slideshow) {
        viewerShare.addEventListener('click', function () { copyLink(data.slideshow.id, viewerShare, $('viewer-status')); });
    }

    var playBtn = $('slideshow-play');
    if (playBtn) {
        playBtn.hidden = false;
        playBtn.addEventListener('click', function () {
            if (window.Stereo3DViewer) { window.Stereo3DViewer.open(0, true); }
        });
    }

    // Les dates affichées se réappliquent dès qu'on coche ou décoche (le bouton ne sert qu'sans JavaScript).
    var daysForm = $('days-form');
    if (daysForm) {
        var apply = $('days-apply');
        if (apply) { apply.hidden = true; }
        var timer = null;
        daysForm.addEventListener('change', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                if (typeof daysForm.requestSubmit === 'function') { daysForm.requestSubmit(); } else { daysForm.submit(); }
            }, 700);
        });
    }

    if (!data.editor) { return; }

    // ---------------------------------------------------------------- sélection

    var selected = [];
    try {
        var stored = JSON.parse(sessionStorage.getItem(KEY) || '[]');
        selected = Array.isArray(stored) ? stored.filter(function (p) { return typeof p === 'string'; }) : [];
    } catch (e) { selected = []; }

    var pagePaths = data.photos.map(function (p) { return p.path; });

    // Un diaporama chargé devient la sélection (une seule fois par visite, pour ne pas écraser les retouches).
    try {
        if (data.slideshow) {
            var marker = 'show:' + data.slideshow.id;
            if (sessionStorage.getItem(MARKER) !== marker) {
                selected = pagePaths.slice();
                sessionStorage.setItem(MARKER, marker);
            }
        } else {
            sessionStorage.removeItem(MARKER);
        }
    } catch (e) { /* stockage indisponible */ }

    var boxes = Array.prototype.slice.call(document.querySelectorAll('.pick input[data-path]'));
    var countEl = $('sel-count');

    function persist() {
        try { sessionStorage.setItem(KEY, JSON.stringify(selected)); } catch (e) { /* ignoré */ }
    }

    function sync() {
        var set = {};
        selected.forEach(function (p) { set[p] = true; });
        boxes.forEach(function (box) { box.checked = !!set[box.getAttribute('data-path')]; });
        countEl.textContent = fmt(t.selected, { n: selected.length });
    }

    boxes.forEach(function (box) {
        box.addEventListener('change', function () {
            var path = box.getAttribute('data-path');
            var at = selected.indexOf(path);
            if (box.checked && at < 0) { selected.push(path); }
            if (!box.checked && at >= 0) { selected.splice(at, 1); }
            persist();
            sync();
        });
    });
    $('sel-all').addEventListener('click', function () {
        pagePaths.forEach(function (p) { if (selected.indexOf(p) < 0) { selected.push(p); } });
        persist();
        sync();
    });
    $('sel-none').addEventListener('click', function () {
        selected = [];
        persist();
        sync();
    });

    // ---------------------------------------------------------------- enregistrement

    var titleEl = $('ss-title');
    var speedEl = $('ss-speed');
    var messageEl = $('ss-message');
    var listEl = $('ss-list');
    var saveBtn = $('ss-save');
    var updateBtn = $('ss-update');

    var intervals = L ? L.INTERVALS : [1, 2, 3, 5, 8, 12, 20, 30];
    var wanted = data.slideshow ? data.slideshow.interval : 5;
    intervals.forEach(function (n) {
        var option = document.createElement('option');
        option.value = String(n);
        option.textContent = fmt(speedEl.getAttribute('data-label'), { n: n });
        if (n === wanted) { option.selected = true; }
        speedEl.appendChild(option);
    });

    function message(text) {
        messageEl.textContent = '';
        window.setTimeout(function () { messageEl.textContent = text; }, 40);
    }

    function request(api, body) {
        return fetch('?api=' + api, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Stereo3D': '1' },
            body: JSON.stringify(body),
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().then(function (json) { return { ok: response.ok, json: json }; });
        });
    }

    function failure(result) {
        var code = result && result.json && result.json.error;
        message(t['error_' + code] || t.error_network);
    }

    function ordered() {
        return selected.slice().sort(function (a, b) { return a < b ? -1 : (a > b ? 1 : 0); });
    }

    function payload(id) {
        var from = null;
        var to = null;
        var excluded = [];
        if (data.range) {
            from = data.range.from || null;
            to = data.range.to || null;
            excluded = data.range.excluded;
        } else if (data.slideshow) {
            from = data.slideshow.from;
            to = data.slideshow.to;
            excluded = data.slideshow.excluded || [];
        }
        var body = {
            title: titleEl.value.trim(), from: from, to: to, excluded: excluded,
            interval: parseInt(speedEl.value, 10), photos: ordered()
        };
        if (id) { body.id = id; }
        return body;
    }

    function save(id) {
        if (titleEl.value.trim() === '') { titleEl.focus(); message(t.error_invalid); return; }
        if (selected.length === 0) { message(t.error_empty); return; }
        request('save', payload(id)).then(function (result) {
            if (!result.ok) { failure(result); return; }
            data.slideshows = result.json.slideshows;
            renderList();
            var title = titleEl.value.trim();
            if (id && data.slideshow) { // le titre est modifiable : la page suit (le nom du fichier ne change pas)
                data.slideshow.title = title;
                var heading = document.getElementById('h-photos');
                if (heading && heading.firstChild) { heading.firstChild.nodeValue = title + ' '; }
                if (updateBtn) { updateBtn.textContent = fmt(updateBtn.getAttribute('data-label'), { title: title }); }
                document.title = title + document.title.slice(document.title.indexOf(' – '));
            }
            message(fmt(id ? t.updated : t.saved, { title: title }));
        }, function () { message(t.error_network); });
    }

    // Aide : musique de fond
    var helpDialog = $('music-help');
    $('music-help-btn').addEventListener('click', function () { helpDialog.showModal(); });
    $('music-help-close').addEventListener('click', function () { helpDialog.close(); });

    saveBtn.addEventListener('click', function () { save(null); });
    if (updateBtn && data.slideshow) {
        updateBtn.addEventListener('click', function () { save(data.slideshow.id); });
    }

    // ---------------------------------------------------------------- liste des diaporamas

    function renderList() {
        listEl.textContent = '';
        if (!data.slideshows.length) {
            var none = document.createElement('li');
            none.textContent = t.slideshow_none;
            listEl.appendChild(none);
            return;
        }
        data.slideshows.forEach(function (show) {
            var li = document.createElement('li');
            var link = document.createElement('a');
            link.href = '?show=' + encodeURIComponent(show.id);
            link.textContent = fmt(t.open_slideshow, { title: show.title, n: show.count });
            li.appendChild(link);
            var actions = document.createElement('span');
            actions.className = 'slideshows__actions';
            if (data.share) {
                var copy = document.createElement('button');
                copy.type = 'button';
                copy.className = 'btn';
                copy.textContent = t.copy_link;
                copy.addEventListener('click', function () { copyLink(show.id, copy, messageEl); });
                actions.appendChild(copy);
            }
            actions.appendChild(deleteButton(show));
            li.appendChild(actions);
            listEl.appendChild(li);
        });
    }

    // Suppression en deux temps : un premier clic demande confirmation, sans boîte de dialogue bloquante.
    function deleteButton(show) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn';
        var armed = false;
        var timer = null;
        function label(text) {
            button.textContent = text;
            button.setAttribute('aria-label', text + ' : ' + show.title); // le nom accessible suit le texte affiché
        }
        label(t.delete);
        button.addEventListener('click', function () {
            if (!armed) {
                armed = true;
                label(t.confirm_delete);
                timer = window.setTimeout(function () { armed = false; label(t.delete); }, 4000);
                return;
            }
            window.clearTimeout(timer);
            request('delete', { id: show.id }).then(function (result) {
                if (!result.ok) { failure(result); return; }
                data.slideshows = result.json.slideshows;
                if (data.slideshow && data.slideshow.id === show.id) { location.href = location.pathname; return; }
                renderList();
                message(t.deleted);
            }, function () { message(t.error_network); });
        });
        return button;
    }

    // ---------------------------------------------------------------- tailles des images

    var profSave = $('prof-save');
    var profPurge = $('prof-purge');
    var profMessage = $('prof-message');
    function profileNote(text) {
        profMessage.textContent = '';
        window.setTimeout(function () { profMessage.textContent = text; }, 40);
    }
    if (profSave && profPurge && profMessage) {
        profSave.addEventListener('click', function () {
            var body = { thumb: {}, view: {} };
            Array.prototype.forEach.call(document.querySelectorAll('[data-profile]'), function (input) {
                body[input.getAttribute('data-profile')][input.getAttribute('data-field')] = parseInt(input.value, 10);
            });
            request('profiles', body).then(function (result) {
                if (!result.ok) {
                    var code = result.json && result.json.error;
                    profileNote(code === 'not_writable' ? t.error_not_writable_profiles : (t['error_' + code] || t.error_network));
                    return;
                }
                // Les valeurs sont ramenées dans les bornes par le serveur : on affiche ce qui a été retenu.
                var saved = result.json.profiles;
                Array.prototype.forEach.call(document.querySelectorAll('[data-profile]'), function (input) {
                    input.value = saved[input.getAttribute('data-profile')][input.getAttribute('data-field')];
                });
                profileNote(t.profiles_saved);
            }, function () { profileNote(t.error_network); });
        });
        profPurge.addEventListener('click', function () {
            request('purge', {}).then(function (result) {
                profileNote(result.ok ? fmt(t.profiles_purged, { n: result.json.removed }) : (t.error_network));
            }, function () { profileNote(t.error_network); });
        });
    }

    renderList();
    sync();
})();
