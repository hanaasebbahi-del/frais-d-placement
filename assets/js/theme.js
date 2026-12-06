// assets/js/theme.js : finitions visuelles (icônes automatiques, compteurs animés)
document.addEventListener('DOMContentLoaded', function () {

    // 1) Icône dans chaque bouton, d'après son libellé (sans toucher au HTML des pages)
    const iconesBoutons = [
        [/^\+?\s*frais/i, 'bi-plus-circle-fill'],
        [/nouvelle mission|ajouter|créer/i, 'bi-plus-lg'],
        [/déclarer/i, 'bi-receipt-cutoff'],
        [/mes missions/i, 'bi-suitcase-lg-fill'],
        [/détail|voir/i, 'bi-eye-fill'],
        [/tout voir/i, 'bi-arrow-right-circle'],
        [/traiter/i, 'bi-clipboard2-check-fill'],
        [/modifier le mot de passe/i, 'bi-key-fill'],
        [/modifier/i, 'bi-pencil-square'],
        [/télécharger/i, 'bi-cloud-arrow-down-fill'],
        [/décision/i, 'bi-check2-circle'],
        [/enregistrer/i, 'bi-check-lg'],
        [/filtrer/i, 'bi-funnel-fill'],
        [/s'inscrire/i, 'bi-person-plus-fill'],
        [/se connecter/i, 'bi-box-arrow-in-right'],
        [/supprimer/i, 'bi-trash3-fill'],
        [/gérer les utilisateurs/i, 'bi-person-gear'],
        [/gérer les catégories/i, 'bi-tags-fill'],
        [/rapports/i, 'bi-bar-chart-line-fill'],
        [/annuler|retour/i, 'bi-arrow-left'],
        [/valider/i, 'bi-check-circle-fill'],
        [/refuser/i, 'bi-x-circle-fill']
    ];
    document.querySelectorAll('.btn').forEach(function (btn) {
        if (btn.querySelector('.bi') || btn.classList.contains('btn-close')) { return; }
        const texte = (btn.textContent || '').trim();
        const trouve = iconesBoutons.find(function (r) { return r[0].test(texte); });
        if (!trouve) { return; }
        const i = document.createElement('i');
        i.className = 'bi ' + trouve[1];
        i.setAttribute('aria-hidden', 'true');
        btn.insertBefore(i, btn.firstChild);
    });

    // 2) Icône devant le titre de la page, selon la page affichée
    const iconesPages = {
        'index': 'bi-speedometer2', 'missions': 'bi-suitcase-lg-fill', 'mission_form': 'bi-signpost-split-fill',
        'frais': 'bi-receipt', 'frais_form': 'bi-receipt-cutoff', 'frais_detail': 'bi-file-earmark-text-fill',
        'frais_equipe': 'bi-people-fill', 'validation': 'bi-clipboard2-check-fill',
        'utilisateurs': 'bi-person-gear', 'utilisateur_form': 'bi-person-vcard-fill',
        'categories': 'bi-tags-fill', 'rapports': 'bi-bar-chart-line-fill', 'profil': 'bi-person-circle',
        'register': 'bi-person-plus-fill'
    };
    const page = (location.pathname.split('/').pop() || 'index').replace('.php', '') || 'index';
    const titre = document.querySelector('h1.titre-page');
    if (titre && iconesPages[page]) {
        const span = document.createElement('span');
        span.className = 'titre-ico';
        span.innerHTML = '<i class="bi ' + iconesPages[page] + '" aria-hidden="true"></i>';
        titre.insertBefore(span, titre.firstChild);
    }

    // 3) Icône dans les en-têtes de cartes et cartes de chiffres sans icône (admin)
    const iconesEntetes = [
        [/derniers frais|frais/i, 'bi-receipt'], [/demandes/i, 'bi-inbox-fill'],
        [/mission/i, 'bi-suitcase-lg-fill'], [/justificatif/i, 'bi-paperclip'],
        [/décision|validation/i, 'bi-patch-check-fill'], [/mot de passe/i, 'bi-key-fill'],
        [/profil|informations/i, 'bi-person-vcard-fill'], [/cat[ée]gor/i, 'bi-tags-fill'],
        [/utilisateur/i, 'bi-people-fill'], [/graphique|répartition|par /i, 'bi-pie-chart-fill']
    ];
    document.querySelectorAll('.card-header').forEach(function (h) {
        if (h.querySelector('.bi')) { return; }
        const t = h.textContent.trim();
        const trouve = iconesEntetes.find(function (r) { return r[0].test(t); });
        if (!trouve) { return; }
        const i = document.createElement('i');
        i.className = 'bi ' + trouve[1];
        i.setAttribute('aria-hidden', 'true');
        h.insertBefore(i, h.firstChild);
    });

    const iconesRoles = { 'administrateur': 'bi-shield-lock-fill', 'manager': 'bi-briefcase-fill',
                          'employé': 'bi-person-badge-fill', 'catégorie': 'bi-tags-fill' };
    document.querySelectorAll('.carte-stat').forEach(function (c) {
        if (c.querySelector('.carte-icone')) { return; }
        const libelle = (c.querySelector('.text-muted') || {}).textContent || '';
        const cle = Object.keys(iconesRoles).find(function (k) { return libelle.toLowerCase().indexOf(k) === 0; });
        const span = document.createElement('span');
        span.className = 'carte-icone ico-bordeaux';
        span.innerHTML = '<i class="bi ' + (iconesRoles[cle] || 'bi-grid-fill') + '"></i>';
        c.querySelector('.card-body').prepend(span);
    });

    // 4) Compteurs animés sur les montants des cartes (« 1 234,50 DH »)
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.querySelectorAll('.carte-stat .fs-4, .carte-stat .fs-3').forEach(function (el) {
            const brut = el.textContent.trim();
            const m = brut.match(/^([\d\s\u00a0\u202f]+(?:,\d+)?)(.*)$/);
            if (!m) { return; }
            const cible = parseFloat(m[1].replace(/[\s\u00a0\u202f]/g, '').replace(',', '.'));
            if (!isFinite(cible) || cible === 0) { return; }
            const decimales = m[1].indexOf(',') >= 0 ? 2 : 0;
            const suffixe = m[2];
            const debut = performance.now(), duree = 900;
            (function pas(t) {
                const p = Math.min((t - debut) / duree, 1), v = cible * (1 - Math.pow(1 - p, 3));
                el.textContent = v.toLocaleString('fr-FR', { minimumFractionDigits: decimales, maximumFractionDigits: decimales }) + suffixe;
                if (p < 1) { requestAnimationFrame(pas); } else { el.textContent = brut; }
            })(debut);
        });
    }
});
