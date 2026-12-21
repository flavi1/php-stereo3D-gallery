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
