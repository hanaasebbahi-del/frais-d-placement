// assets/js/utilisateur_form.js
// Affiche le choix du manager seulement quand le rôle sélectionné est "employé".
// (Confort d'affichage : la vraie règle est appliquée côté PHP dans utilisateur_form.php.)

document.addEventListener('DOMContentLoaded', function () {
    const selectRole = document.getElementById('role');
    const blocManager = document.getElementById('bloc_manager');

    if (!selectRole || !blocManager) {
        return;
    }

    function mettreAJour() {
        // Visible uniquement pour un employé
        blocManager.style.display = (selectRole.value === 'employe') ? '' : 'none';
    }

    selectRole.addEventListener('change', mettreAJour);
    mettreAJour();   // état initial au chargement de la page
});