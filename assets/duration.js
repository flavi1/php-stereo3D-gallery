/**
 * Durée d'une vidéo lue dans ses métadonnées (navigateur). Sert quand le serveur ne sait pas la donner (pas de ffprobe,
 * conteneur autre que MP4). Deux lectures de métadonnées au plus en même temps ; résultat mémorisé par adresse.
 */
(function () {
    'use strict';
    var cache = {};
    var waiting = [];
    var running = 0;
    var LIMIT = 2;

    function next() {
        while (running < LIMIT && waiting.length) { run(waiting.shift()); }
    }

    function run(job) {
        running++;
        var probe = document.createElement('video');
        var done = function (value) {
            window.clearTimeout(timer);
            probe.removeAttribute('src');
            try { probe.load(); } catch (e) { /* ignoré */ }
            cache[job.url] = value;
            running--;
            job.resolve(value);
            next();
        };
        var timer = window.setTimeout(function () { done(0); }, 15000);
        probe.preload = 'metadata';
        probe.muted = true;
        probe.addEventListener('loadedmetadata', function () { done(isFinite(probe.duration) && probe.duration > 0 ? probe.duration : 0); });
        probe.addEventListener('error', function () { done(0); });
        probe.src = job.url;
    }

    /** @returns {Promise<number>} durée en secondes (0 si inconnue) */
    function measure(url) {
        if (!url) { return Promise.resolve(0); }
        if (url in cache) { return Promise.resolve(cache[url]); }
        return new Promise(function (resolve) { waiting.push({ url: url, resolve: resolve }); next(); });
    }

    window.S3DDuration = { measure: measure };
})();
