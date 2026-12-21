/**
 * Habillage de la page : publie la hauteur des éléments collants (--header-h, --stack-h) pour que les barres de la liste
 * de lecture se collent juste en dessous de l'en-tête, et pilote le bouton « haut de page ».
 */
(function () {
    'use strict';
    var root = document.documentElement;
    var header = document.getElementById('site-header');
    var top = document.getElementById('to-top');

    function measure() {
        var h = header ? header.getBoundingClientRect().height : 0;
        var bar = document.querySelector('.pl__sticky:not([hidden])');
        var stuck = 0;
        if (bar && getComputedStyle(bar).position === 'sticky') { stuck = bar.getBoundingClientRect().height; } else {
            var small = document.querySelector('.pl__sticky .pl__bar, .pl__bar--sticky');
            if (small && small.offsetParent !== null) { stuck = small.getBoundingClientRect().height; }
        }
        root.style.setProperty('--header-h', h + 'px');
        root.style.setProperty('--stack-h', (h + stuck) + 'px');
    }
    measure();
    window.addEventListener('resize', measure);
    window.addEventListener('load', measure);
    if (typeof ResizeObserver === 'function') {
        var ro = new ResizeObserver(measure);
        if (header) { ro.observe(header); }
        var sticky = document.getElementById('pl-sticky');
        if (sticky) { ro.observe(sticky); }
    }

    // Durée sur les vignettes de vidéo : le serveur la donne s'il le peut, sinon on la lit dans les métadonnées (à l'approche de l'écran).
    (function () {
        var holder = document.getElementById('gallery-data');
        var data = null;
        try { data = holder ? JSON.parse(holder.textContent) : null; } catch (e) { data = null; }
        if (!data || !window.S3DDuration) { return; }
        var empty = Array.prototype.filter.call(document.querySelectorAll('a.thumb[data-index]'), function (a) {
            var time = a.querySelector('.badge--video .badge__time');
            return time && !time.textContent;
        });
        if (!empty.length) { return; }
        function fill(a) {
            var photo = data.photos[parseInt(a.getAttribute('data-index'), 10)];
            var time = a.querySelector('.badge__time');
            if (!photo || !time) { return; }
            window.S3DDuration.measure(photo.url).then(function (d) {
                if (d > 0) { var sec = Math.round(d); time.textContent = Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2); }
            });
        }
        if (typeof IntersectionObserver !== 'function') { empty.forEach(fill); return; }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) { if (entry.isIntersecting) { io.unobserve(entry.target); fill(entry.target); } });
        }, { rootMargin: '300px' });
        empty.forEach(function (a) { io.observe(a); });
    })();

    if (!top) { return; }
    var shown = false;
    function update() {
        var show = window.scrollY > Math.max(400, window.innerHeight * 0.6);
        if (show !== shown) { shown = show; top.hidden = !show; }
    }
    window.addEventListener('scroll', update, { passive: true });
    update();
    top.addEventListener('click', function () {
        var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: calm ? 'auto' : 'smooth' });
        var title = document.getElementById('page-title');
        if (title) { title.focus({ preventScroll: true }); } // le focus ne reste pas sur un bouton qui disparaît
    });
})();
