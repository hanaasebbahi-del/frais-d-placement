// assets/js/script.js : JavaScript commun à toutes les pages

document.addEventListener('DOMContentLoaded', function () {

    // 1) Confirmation avant une action dangereuse (ex. suppression).
    //    Utilisation en HTML : <form data-confirm="Supprimer ce frais ?"> ou <a data-confirm="...">
    document.querySelectorAll('[data-confirm]').forEach(function (element) {
        // Sur un formulaire on écoute "submit", sur un lien/bouton on écoute "click"
        const evenement = element.tagName === 'FORM' ? 'submit' : 'click';
        element.addEventListener(evenement, function (e) {
            if (!window.confirm(element.dataset.confirm)) {
                e.preventDefault();   // l'utilisateur a annulé : on bloque l'action
            }
        });
    });

    // 2) Validation côté navigateur des formulaires Bootstrap (class="needs-validation").
    //    Cette validation est un confort : la vraie validation est faite en PHP.
    document.querySelectorAll('.needs-validation').forEach(function (formulaire) {
        formulaire.addEventListener('submit', function (e) {
            if (!formulaire.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();
            }
            formulaire.classList.add('was-validated');
        });
    });
});