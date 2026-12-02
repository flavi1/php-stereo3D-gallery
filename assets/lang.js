/* Sélecteur de langue : envoie le formulaire dès que le choix change (le bouton reste pour les clients sans JavaScript). */
(function () {
    'use strict';
    var form = document.getElementById('lang-form');
    var select = document.getElementById('lang-select');
    if (!form || !select) { return; }
    form.classList.add('lang--auto');
    select.addEventListener('change', function () { form.submit(); });
}());
