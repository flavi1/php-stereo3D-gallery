/*
 * Page de galerie : lien de partage, lecture, et pour l'éditeur la sélection de photos (cases à cocher, plage avec
 * Maj), le menu ⋮ de chaque vignette (ajouter à un diaporama, supprimer le fichier), la barre d'actions groupées,
 * la liste des diaporamas et les réglages de tailles d'images. La sélection est gardée dans sessionStorage, ce qui
 * permet de la construire en parcourant plusieurs dossiers ou périodes. Les écritures passent par ?api=… (réservé
 * à l'éditeur, contrôlé côté serveur).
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

    // Le lien reporte le mode d'affichage choisi par la personne qui le copie (?viewmode=2d, sbs, ana-rc…).
    function currentMode() {
        try {
            var mode = JSON.parse(localStorage.getItem('stereo3d-gallery') || '{}').mode;
            return typeof mode === 'string' && /^[a-z0-9-]{1,16}$/.test(mode) ? mode : '';
        } catch (e) { return ''; }
    }

    function shareUrl(id) {
        var mode = currentMode();
        return location.origin + location.pathname + '?show=' + encodeURIComponent(id) + (mode ? '&viewmode=' + encodeURIComponent(mode) : '');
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

    // Visiteurs : la liste des diaporamas est écrite par le serveur ; on y ajoute « Copier le lien ».
    if (!data.editor && data.share) {
        var plainList = $('ss-list');
        Array.prototype.forEach.call(plainList ? plainList.querySelectorAll('li') : [], function (li) {
            var a = li.querySelector('a');
            var id = a ? decodeURIComponent((a.getAttribute('href') || '').replace(/^\?show=/, '')) : '';
            if (!id) { return; }
            var copy = document.createElement('button');
            copy.type = 'button';
            copy.className = 'btn';
            copy.textContent = t.copy_link;
            copy.setAttribute('aria-label', t.copy_link + ' : ' + a.textContent);
            copy.addEventListener('click', function () { copyLink(id, copy, $('ss-message')); });
            var box = document.createElement('span');
            box.className = 'slideshows__actions';
            box.appendChild(copy);
            li.appendChild(box);
        });
    }

    if (!data.editor || !window.S3D) { return; }
    var S = window.S3D;
    var request = S.request;

    // ---------------------------------------------------------------- sélection

    var selected = [];
    try {
        var stored = JSON.parse(sessionStorage.getItem(KEY) || '[]');
        selected = Array.isArray(stored) ? stored.filter(function (p) { return typeof p === 'string'; }) : [];
    } catch (e) { selected = []; }

    var boxes = Array.prototype.slice.call(document.querySelectorAll('.pick input[data-path]'));
    var bar = $('selbar');
    var lastBox = -1;

    function persist() {
        try { sessionStorage.setItem(KEY, JSON.stringify(selected)); } catch (e) { /* ignoré */ }
    }

    function sync() {
        var set = {};
        selected.forEach(function (p) { set[p] = true; });
        boxes.forEach(function (box) {
            var on = !!set[box.getAttribute('data-path')];
            box.checked = on;
            var li = box.closest('li');
            if (li) { li.classList.toggle('is-selected', on); }
        });
        $('sel-count').textContent = fmt(t.selected, { n: selected.length });
        bar.hidden = selected.length === 0;
        document.body.classList.toggle('has-selbar', selected.length > 0);
    }

    function setSelected(path, on) {
        var at = selected.indexOf(path);
        if (on && at < 0) { selected.push(path); }
        if (!on && at >= 0) { selected.splice(at, 1); }
    }

    function isHidden(box) { var li = box.closest('li'); return !!(li && li.hidden); } // masquée par un filtre

    // Au clavier, Espace sur une vignette (lien) la coche ou la décoche, comme dans une liste de fichiers ;
    // Maj + Espace étend la sélection jusqu'à la dernière vignette cochée. Entrée l'ouvre toujours dans la visionneuse.
    document.addEventListener('keydown', function (event) {
        if (event.key !== ' ' || event.ctrlKey || event.metaKey || event.altKey) { return; }
        var link = event.target.closest && event.target.closest('a.thumb');
        var li = link && link.closest('li');
        var box = li && li.querySelector('.pick input[data-path]');
        if (!box || isHidden(box)) { return; }
        event.preventDefault(); // pas de défilement de la page
        box.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, shiftKey: event.shiftKey }));
    });

    boxes.forEach(function (box, index) {
        box.addEventListener('click', function (event) {
            var path = box.getAttribute('data-path');
            if (event.shiftKey && lastBox >= 0 && lastBox !== index) { // plage entre la dernière case cochée et celle-ci
                var lo = Math.min(lastBox, index);
                var hi = Math.max(lastBox, index);
                for (var i = lo; i <= hi; i++) { if (!isHidden(boxes[i])) { setSelected(boxes[i].getAttribute('data-path'), box.checked); } } // filtrées : ignorées
            } else {
                setSelected(path, box.checked);
            }
            lastBox = index;
            persist();
            sync();
        });
    });
    $('sel-all').addEventListener('click', function () {
        boxes.forEach(function (box) { if (!isHidden(box)) { setSelected(box.getAttribute('data-path'), true); } }); // seulement les vignettes affichées
        persist();
        sync();
    });
    function clearSelection() {
        selected = [];
        persist();
        sync();
    }
    $('sel-none').addEventListener('click', clearSelection);
    $('bar-clear').addEventListener('click', clearSelection);

    function chronological(paths) {
        return paths.slice().sort(function (a, b) { return a < b ? -1 : (a > b ? 1 : 0); });
    }

    function titleOf(path) {
        var photo = data.photos.filter(function (p) { return p.path === path; })[0];
        return photo ? photo.title : path;
    }

    // ---------------------------------------------------------------- diaporamas : créer, ajouter

    var listEl = $('ss-list');
    var messageEl = $('ss-message');

    function renderList() {
        listEl.textContent = '';
        if (!data.slideshows.length) {
            listEl.appendChild(S.el('li', '', t.slideshow_none));
            return;
        }
        data.slideshows.forEach(function (show) {
            var li = S.el('li', 'slideshows__item');
            var link = S.el('a', '', fmt(t.open_slideshow, { title: show.title, n: show.count }));
            link.href = '?show=' + encodeURIComponent(show.id);
            li.appendChild(link);
            var actions = S.el('span', 'slideshows__actions');
            if (data.share) {
                var copy = S.el('button', 'btn', t.copy_link);
                copy.type = 'button';
                copy.setAttribute('aria-label', t.copy_link + ' : ' + show.title);
                copy.addEventListener('click', function () { copyLink(show.id, copy, messageEl); });
                actions.appendChild(copy);
            }
            var dup = S.el('button', 'iconbtn');
            dup.type = 'button';
            dup.setAttribute('aria-label', fmt(t.dup_aria, { title: show.title }));
            dup.title = t.dup;
            dup.appendChild(S.icon('copy'));
            dup.addEventListener('click', function () {
                dup.setAttribute('aria-busy', 'true');
                request('duplicate', { id: show.id, title: fmt(t.dup_title, { title: show.title }) }).then(function (result) {
                    dup.removeAttribute('aria-busy');
                    if (!result.ok) { S.toast(S.errorText(result)); return; }
                    afterChange(result.json.slideshows, fmt(t.dup_done, { title: fmt(t.dup_title, { title: show.title }) }), result.json.id);
                }, function () { dup.removeAttribute('aria-busy'); S.toast(t.error_network); });
            });
            actions.appendChild(dup);
            var del = S.el('button', 'iconbtn iconbtn--danger');
            del.type = 'button';
            del.setAttribute('aria-label', fmt(t.sdel_aria, { title: show.title }));
            del.appendChild(S.icon('trash'));
            del.addEventListener('click', function () {
                S.deleteSlideshow(show.id, show.title).then(function (list) {
                    if (!list) { return; }
                    data.slideshows = list;
                    renderList();
                    S.toast(t.deleted);
                });
            });
            actions.appendChild(del);
            li.appendChild(actions);
            listEl.appendChild(li);
        });
    }

    function afterChange(list, text, id) {
        if (list) { data.slideshows = list; renderList(); }
        S.toast(text, { actions: [{ label: t.open, onClick: function () { location.href = '?show=' + encodeURIComponent(id); } }] });
    }

    function createSlideshow(paths) {
        var field = S.el('div', 'dlg__field');
        var label = S.el('label', '', t.create_name);
        label.setAttribute('for', 'create-title');
        var input = S.el('input');
        input.type = 'text';
        input.id = 'create-title';
        input.maxLength = 120;
        input.autocomplete = 'off';
        input.value = fmt(t.create_default, { date: new Date().toLocaleDateString(document.documentElement.lang || undefined) });
        field.appendChild(label);
        field.appendChild(input);
        var loopField = S.el('label', 'panel__check');
        var loopInput = S.el('input');
        loopInput.type = 'checkbox';
        loopInput.checked = true;
        loopField.appendChild(loopInput);
        loopField.appendChild(document.createTextNode(' ' + t.loop));
        field.appendChild(loopField);
        var form = S.el('p', 'dlg__error');
        form.setAttribute('role', 'alert');
        return S.modal({
            title: t.create_title, text: fmt(t.create_text, { n: paths.length }), body: (function () { var box = S.el('div'); box.appendChild(field); box.appendChild(form); return box; })(),
            buttons: [{ label: t.cancel, value: false }, { label: t.create_confirm, value: true, kind: 'primary', icon: 'playlist-add' }],
            onOpen: function (dialog) {
                input.focus();
                input.select();
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') { event.preventDefault(); dialog.querySelector('.btn--primary').click(); }
                });
                dialog.addEventListener('click', function (event) { // titre vide : on reste dans la boîte
                    if (event.target.closest && event.target.closest('.btn--primary') && input.value.trim() === '') {
                        event.stopImmediatePropagation();
                        form.textContent = t.error_invalid;
                        input.focus();
                    }
                }, true);
            }
        }).then(function (ok) {
            if (!ok) { return; }
            var title = input.value.trim();
            return request('create', { title: title, interval: 5, loop: loopInput.checked, photos: chronological(paths) }).then(function (result) {
                if (!result.ok) { S.toast(S.errorText(result)); return; }
                clearSelection();
                afterChange(result.json.slideshows, fmt(t.create_done, { title: title }), result.json.id);
            }, function () { S.toast(t.error_network); });
        });
    }

    function addToSlideshow(paths) {
        var box = S.el('div');
        var list = S.el('ul', 'dlg__list');
        var dialogRef = null;
        function choose(value) { if (dialogRef) { dialogRef.s3dResult = value; dialogRef.close(); } }
        data.slideshows.forEach(function (show) {
            var li = S.el('li');
            var b = S.el('button', 'dlg__choice');
            b.type = 'button';
            b.appendChild(S.icon('playlist'));
            b.appendChild(S.el('span', 'dlg__choice-name', show.title));
            b.appendChild(S.el('span', 'count', fmt(t.photos_n, { n: show.count })));
            b.addEventListener('click', function () { choose({ id: show.id, title: show.title }); });
            li.appendChild(b);
            list.appendChild(li);
        });
        var fresh = S.el('li');
        var nb = S.el('button', 'dlg__choice dlg__choice--new');
        nb.type = 'button';
        nb.appendChild(S.icon('plus'));
        nb.appendChild(S.el('span', 'dlg__choice-name', t.add_new));
        nb.addEventListener('click', function () { choose('new'); });
        fresh.appendChild(nb);
        list.appendChild(fresh);
        if (!data.slideshows.length) { box.appendChild(S.el('p', 'dlg__text', t.slideshow_none)); }
        box.appendChild(list);
        return S.modal({
            title: paths.length === 1 ? t.add_title_one : fmt(t.add_title_n, { n: paths.length }), body: box,
            buttons: [{ label: t.cancel, value: null }],
            onOpen: function (dialog) { dialogRef = dialog; var first = dialog.querySelector('.dlg__choice'); if (first) { first.focus(); } }
        }).then(function (choice) {
            if (choice === 'new') { return createSlideshow(paths); }
            if (!choice) { return; }
            return request('add', { id: choice.id, paths: chronological(paths) }).then(function (result) {
                if (!result.ok) { S.toast(S.errorText(result)); return; }
                data.slideshows = result.json.slideshows;
                renderList();
                var text = result.json.added === 0
                    ? fmt(t.add_dup, { title: choice.title })
                    : fmt(t.add_done, { n: result.json.added, title: choice.title }) + (result.json.skipped ? ' ' + fmt(t.add_skipped, { n: result.json.skipped }) : '');
                S.toast(text, { actions: [{ label: t.open, onClick: function () { location.href = '?show=' + encodeURIComponent(choice.id); } }] });
            }, function () { S.toast(t.error_network); });
        });
    }

    // ---------------------------------------------------------------- suppression de fichiers

    function removeFromPage(paths) {
        var gone = {};
        paths.forEach(function (p) { gone[p] = true; });
        var focusLi = null;
        boxes = boxes.filter(function (box) {
            if (!gone[box.getAttribute('data-path')]) { return true; }
            var li = box.closest('li');
            if (li) {
                focusLi = li.nextElementSibling || li.previousElementSibling || null;
                var ul = li.parentNode;
                li.parentNode.removeChild(li);
                if (ul && ul.tagName === 'UL' && !ul.children.length) { // plus aucune vignette ce jour-là : titre et liste disparaissent
                    var prev = ul.previousElementSibling;
                    if (prev && prev.classList.contains('day-heading')) { prev.parentNode.removeChild(prev); }
                    ul.parentNode.removeChild(ul);
                }
            }
            return false;
        });
        selected = selected.filter(function (p) { return !gone[p]; });
        data.photos = data.photos.filter(function (p) { return !gone[p.path]; });
        Array.prototype.forEach.call(document.querySelectorAll('a.thumb[data-index]'), function (a, i) { a.setAttribute('data-index', String(i)); });
        if (window.Stereo3DViewer && window.Stereo3DViewer.update) { window.Stereo3DViewer.update({ photos: data.photos }); }
        var count = document.querySelector('#h-photos .count');
        if (count) { count.textContent = count.textContent.replace(/\d+/, String(data.photos.length)); }
        persist();
        sync();
        if (window.S3DFilters) { window.S3DFilters.refresh(); } // renumérote la visionneuse selon les filtres
        var target = focusLi && focusLi.querySelector('a.thumb, button');
        (target || $('h-photos') || document.body).focus && (target || $('h-photos') || document.body).focus();
    }

    function deleteFiles(paths) {
        var one = paths.length === 1;
        return S.confirm({
            title: one ? fmt(t.del_title_one, { name: titleOf(paths[0]) }) : fmt(t.del_title_n, { n: paths.length }),
            text: t.del_text, danger: true, icon: 'trash',
            confirmLabel: one ? t.del_confirm_one : fmt(t.del_confirm_n, { n: paths.length })
        }).then(function (yes) {
            if (!yes) { return; }
            return request('files-delete', { paths: paths }).then(function (result) {
                if (!result.ok) { S.toast(S.errorText(result)); return; }
                var moved = result.json.moved || [];
                var failed = result.json.failed || [];
                removeFromPage(moved);
                S.toast(failed.length ? fmt(t.del_partial, { n: moved.length, f: failed.length }) : fmt(t.del_done, { n: moved.length }));
            }, function () { S.toast(t.error_network); });
        });
    }

    // ---------------------------------------------------------------- menu ⋮ et barre d'actions

    document.addEventListener('click', function (event) {
        var kebab = event.target.closest && event.target.closest('button.kebab');
        if (!kebab) { return; }
        var path = kebab.getAttribute('data-path');
        if (kebab.getAttribute('aria-expanded') === 'true') { S.closeMenu(true); return; }
        S.openMenu(kebab, [
            { label: t.act_add, icon: 'playlist-add', onSelect: function () { addToSlideshow([path]); } },
            { label: t.act_caption, icon: 'pencil', onSelect: function () { editCaption(path); } },
            { label: t.act_download, icon: 'download', onSelect: function () { downloadOriginal(path); } },
            { label: t.act_delete, icon: 'trash', danger: true, separatorBefore: true, onSelect: function () { deleteFiles([path]); } }
        ]);
    });

    // Description de l'image (texte alternatif), enregistrée dans un fichier XMP à côté de l'original.
    function editCaption(path) {
        var photo = data.photos.filter(function (p) { return p.path === path; })[0];
        if (!photo) { return; }
        var field = S.el('div', 'dlg__field');
        var label = S.el('label', '', t.cap_label);
        label.setAttribute('for', 'caption-text');
        var area = S.el('textarea');
        area.id = 'caption-text';
        area.rows = 4;
        area.maxLength = 500;
        area.value = photo.caption || '';
        area.setAttribute('aria-describedby', 'caption-help');
        var help = S.el('p', 'dlg__hint', t.cap_help);
        help.id = 'caption-help';
        field.appendChild(label);
        field.appendChild(area);
        field.appendChild(help);
        return S.modal({
            title: fmt(t.cap_title, { name: photo.title }), body: field,
            buttons: [{ label: t.cancel, value: false }, { label: t.cap_save, value: true, kind: 'primary', icon: 'check' }],
            onOpen: function () { area.focus(); area.setSelectionRange(area.value.length, area.value.length); }
        }).then(function (ok) {
            if (!ok) { return; }
            var text = area.value.replace(/\s+/g, ' ').trim();
            if (text === (photo.caption || '')) { return; }
            return request('caption', { path: path, text: text }).then(function (result) {
                if (!result.ok) { S.toast(S.errorText(result)); return; }
                var caption = result.json.caption || '';
                photo.caption = caption;
                photo.alt = caption ? caption + ' · ' + photo.altBase : photo.altBase;
                var thumb = document.querySelector('a.thumb[data-index="' + data.photos.indexOf(photo) + '"]');
                var media = thumb && (thumb.querySelector('img') || thumb.querySelector('video'));
                if (media) { media.setAttribute(media.tagName === 'IMG' ? 'alt' : 'aria-label', photo.alt); }
                if (window.Stereo3DViewer && window.Stereo3DViewer.setAlt) { window.Stereo3DViewer.setAlt(path, photo.alt, caption); }
                S.toast(caption ? t.cap_saved : t.cap_removed);
            }, function () { S.toast(t.error_network); });
        });
    }

    var viewerCaption = $('viewer-caption');
    if (viewerCaption) {
        viewerCaption.addEventListener('click', function () {
            var photo = window.Stereo3DViewer && window.Stereo3DViewer.current();
            if (photo) { editCaption(photo.path); }
        });
    }

    // Téléchargement de l'original (jamais redimensionné), nommé comme dans la visionneuse : « 2026-11-30_10_00_00.jpg ».
    function downloadOriginal(path) {
        var photo = data.photos.filter(function (p) { return p.path === path; })[0];
        if (!photo) { return; }
        var m = /^(\d{4})\/(\d{2})\/(\d{2})\/([^/]+)$/.exec(photo.path);
        var link = document.createElement('a');
        link.href = photo.url;
        link.setAttribute('download', m ? m[1] + '-' + m[2] + '-' + m[3] + '_' + m[4] : photo.name);
        link.hidden = true;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }

    // Visionneuse : « Ajouter à un diaporama » pour la photo affichée.
    var viewerAdd = $('viewer-add');
    if (viewerAdd) {
        viewerAdd.addEventListener('click', function () {
            var photo = window.Stereo3DViewer && window.Stereo3DViewer.current();
            if (photo) { addToSlideshow([photo.path]); }
        });
    }

    // Paramètres de la galerie (tailles des images), séparés des diaporamas.
    var settings = $('gallery-settings');
    if (settings) {
        $('gallery-settings-btn').addEventListener('click', function () { settings.showModal(); });
        $('gs-close').addEventListener('click', function () { settings.close(); });
    }

    $('bar-create').addEventListener('click', function () { createSlideshow(selected.slice()); });
    $('bar-add').addEventListener('click', function () { addToSlideshow(selected.slice()); });
    $('bar-delete').addEventListener('click', function () { deleteFiles(selected.slice()); });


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
