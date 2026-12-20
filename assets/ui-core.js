/*
 * Outils communs de l'interface d'édition : requêtes (?api=…), annonces pour lecteurs d'écran, messages (toasts),
 * boîtes de dialogue modales (<dialog> natif : focus piégé, Échap, fond inerte) et menus d'actions.
 * Exposé dans window.S3D ; chargé seulement pour l'éditeur.
 */
(function () {
    'use strict';

    var dataEl = document.getElementById('gallery-data');
    if (!dataEl) { return; }
    var data = JSON.parse(dataEl.textContent);
    var t = data.i18n;
    var SVG_NS = 'http://www.w3.org/2000/svg';

    function fmt(text, vars) {
        return String(text).replace(/\{(\w+)\}/g, function (m, k) { return vars && k in vars ? String(vars[k]) : m; });
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function icon(name) {
        var svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('class', 'ic');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        var use = document.createElementNS(SVG_NS, 'use');
        use.setAttribute('href', '#i-' + name);
        svg.appendChild(use);
        return svg;
    }

    function request(api, body) {
        return fetch('?api=' + api, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Stereo3D': '1' },
            body: JSON.stringify(body),
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().then(function (json) { return { ok: response.ok, status: response.status, json: json }; });
        });
    }

    // Signal de présence : tant que la page d'édition est ouverte, la session éditeur est prolongée.
    // Si elle a quand même expiré (403), on le dit tout de suite plutôt qu'au prochain enregistrement.
    var warned = false;
    function heartbeat() {
        request('ping', {}).then(function (result) {
            if (result.status === 403 && !warned) { warned = true; toast(t.error_forbidden); }
            if (result.ok) { warned = false; }
        }, function () { /* réseau coupé : on réessaiera */ });
    }
    window.setInterval(heartbeat, 240000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { heartbeat(); } });

    function errorText(result) {
        var code = result && result.json && result.json.error;
        return t['error_' + code] || t.error_network;
    }

    // ---------------------------------------------------------------- annonces (lecteurs d'écran)

    var live = el('div', 'sr-only');
    live.setAttribute('role', 'status');
    live.setAttribute('aria-live', 'polite');
    live.setAttribute('aria-atomic', 'true');
    document.body.appendChild(live);

    function announce(text) {
        live.textContent = '';
        window.setTimeout(function () { live.textContent = text; }, 40);
    }

    // ---------------------------------------------------------------- toasts

    function toast(text, options) {
        options = options || {};
        var host = document.getElementById('toasts');
        if (!host) { announce(text); return; }
        var box = el('div', 'toast');
        box.appendChild(el('span', 'toast__text', text));
        var timer = null;
        function close() { window.clearTimeout(timer); if (box.parentNode) { box.parentNode.removeChild(box); } }
        (options.actions || []).forEach(function (action) {
            var b = el('button', 'toast__btn', action.label);
            b.type = 'button';
            b.addEventListener('click', function () { close(); action.onClick(); });
            box.appendChild(b);
        });
        var x = el('button', 'toast__close');
        x.type = 'button';
        x.setAttribute('aria-label', t.toast_close);
        x.appendChild(icon('x'));
        x.addEventListener('click', close);
        box.appendChild(x);
        host.appendChild(box);
        announce(text);
        timer = window.setTimeout(close, options.timeout || 8000);
        return close;
    }

    // ---------------------------------------------------------------- boîte de dialogue

    /**
     * Ouvre une boîte modale. options : { title, text, body (Node), buttons: [{label, value, kind, autofocus, icon}], onOpen(dialog) }
     * Résout avec la valeur du bouton choisi, ou null (Échap).
     */
    function modal(options) {
        return new Promise(function (resolve) {
            var dialog = el('dialog', 'dlg');
            var titleId = 'dlg-title-' + Math.random().toString(36).slice(2, 8);
            dialog.setAttribute('aria-labelledby', titleId);
            var h = el('h2', 'dlg__title', options.title);
            h.id = titleId;
            dialog.appendChild(h);
            if (options.text) { dialog.appendChild(el('p', 'dlg__text', options.text)); }
            if (options.body) { dialog.appendChild(options.body); }
            var row = el('div', 'dlg__buttons');
            var result = null;
            var focusTarget = null;
            (options.buttons || []).forEach(function (spec) {
                var b = el('button', 'btn' + (spec.kind === 'primary' ? ' btn--primary' : '') + (spec.kind === 'danger' ? ' btn--danger' : ''));
                b.type = 'button';
                if (spec.icon) { b.appendChild(icon(spec.icon)); b.appendChild(document.createTextNode(' ')); }
                b.appendChild(document.createTextNode(spec.label));
                b.addEventListener('click', function () { result = spec.value; dialog.close(); });
                if (spec.autofocus) { focusTarget = b; }
                row.appendChild(b);
            });
            dialog.appendChild(row);
            var opener = document.activeElement;
            dialog.addEventListener('close', function () {
                if (dialog.parentNode) { dialog.parentNode.removeChild(dialog); }
                if (opener && document.contains(opener) && typeof opener.focus === 'function') { opener.focus(); }
                resolve('s3dResult' in dialog ? dialog.s3dResult : result);
            });
            dialog.addEventListener('click', function (event) { if (event.target === dialog) { dialog.close(); } }); // clic sur le fond
            (document.querySelector('#viewer:not([hidden])') || document.body).appendChild(dialog); // dans la visionneuse (plein écran) si elle est ouverte
            dialog.showModal();
            if (options.onOpen) { options.onOpen(dialog); }
            var auto = focusTarget || dialog.querySelector('[data-autofocus]');
            if (auto) { auto.focus(); }
        });
    }

    function confirmDialog(options) {
        return modal({
            title: options.title, text: options.text,
            buttons: [
                { label: t.cancel, value: false, autofocus: true },
                { label: options.confirmLabel, value: true, kind: options.danger ? 'danger' : 'primary', icon: options.icon }
            ]
        }).then(function (value) { return value === true; });
    }

    /** Suppression d'un diaporama (le fichier .diaporama.json, jamais les photos) après confirmation. Résout avec la liste à jour, ou null. */
    function deleteSlideshow(id, title) {
        return confirmDialog({
            title: fmt(t.sdel_title, { title: title }), text: t.sdel_text, confirmLabel: t.sdel_confirm, danger: true, icon: 'trash'
        }).then(function (yes) {
            if (!yes) { return null; }
            return request('delete', { id: id }).then(function (result) {
                if (!result.ok) { toast(errorText(result)); return null; }
                return result.json.slideshows;
            }, function () { toast(t.error_network); return null; });
        });
    }

    // ---------------------------------------------------------------- menu d'actions

    var openMenuState = null;

    function closeMenu(returnFocus) {
        if (!openMenuState) { return; }
        var state = openMenuState;
        openMenuState = null;
        document.removeEventListener('pointerdown', state.outside, true);
        document.removeEventListener('keydown', state.keys, true);
        window.removeEventListener('resize', state.dismiss);
        window.removeEventListener('scroll', state.dismiss, true);
        if (state.menu.parentNode) { state.menu.parentNode.removeChild(state.menu); }
        state.anchor.setAttribute('aria-expanded', 'false');
        if (returnFocus) { state.anchor.focus(); }
    }

    /** Menu (role=menu) sous le bouton $anchor. items : [{label, icon, danger, separatorBefore, onSelect}] */
    function openMenu(anchor, items) {
        closeMenu(false);
        var menu = el('div', 'menu');
        menu.setAttribute('role', 'menu');
        var buttons = [];
        items.forEach(function (item) {
            if (item.separatorBefore) { var sep = el('div', 'menu__sep'); sep.setAttribute('role', 'separator'); menu.appendChild(sep); }
            var b = el('button', 'menu__item' + (item.danger ? ' menu__item--danger' : ''));
            b.type = 'button';
            b.setAttribute('role', 'menuitem');
            b.tabIndex = -1;
            b.appendChild(icon(item.icon));
            b.appendChild(el('span', '', item.label));
            b.addEventListener('click', function () { closeMenu(false); item.onSelect(); });
            buttons.push(b);
            menu.appendChild(b);
        });
        (document.getElementById("main") || document.body).appendChild(menu);
        var rect = anchor.getBoundingClientRect();
        var width = menu.offsetWidth;
        var height = menu.offsetHeight;
        var left = Math.max(8, Math.min(window.innerWidth - width - 8, rect.right - width));
        var top = rect.bottom + 6;
        if (top + height > window.innerHeight - 8) { top = Math.max(8, rect.top - height - 6); }
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
        anchor.setAttribute('aria-expanded', 'true');
        function focusAt(i) { var n = buttons.length; buttons[(i + n) % n].focus(); }
        var state = {
            menu: menu, anchor: anchor,
            outside: function (event) { if (!menu.contains(event.target) && event.target !== anchor && !anchor.contains(event.target)) { closeMenu(false); } },
            dismiss: function () { closeMenu(false); },
            keys: function (event) {
                var at = buttons.indexOf(document.activeElement);
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeMenu(true); }
                else if (event.key === 'ArrowDown') { event.preventDefault(); focusAt(at + 1); }
                else if (event.key === 'ArrowUp') { event.preventDefault(); focusAt(at < 0 ? -1 : at - 1); }
                else if (event.key === 'Home') { event.preventDefault(); focusAt(0); }
                else if (event.key === 'End') { event.preventDefault(); focusAt(-1); }
                else if (event.key === 'Tab') { closeMenu(false); }
            }
        };
        openMenuState = state;
        document.addEventListener('pointerdown', state.outside, true);
        document.addEventListener('keydown', state.keys, true);
        window.addEventListener('resize', state.dismiss);
        window.addEventListener('scroll', state.dismiss, true);
        buttons[0].focus();
    }

    window.S3D = {
        data: data, t: t, fmt: fmt, el: el, icon: icon, request: request, errorText: errorText,
        announce: announce, toast: toast, modal: modal, confirm: confirmDialog, openMenu: openMenu, closeMenu: closeMenu, deleteSlideshow: deleteSlideshow
    };
})();
