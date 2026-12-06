<?php
/**
 * includes/fonctions.php
 * Fonctions utilitaires communes : échappement, redirections, messages flash,
 * protection CSRF, formatage, statuts.
 */

/* ------------------------------------------------------------------
 * STATUTS DES FRAIS : libellé affiché et couleur Bootstrap associée
 * ------------------------------------------------------------------ */
const STATUTS = [
    'en_attente' => ['libelle' => 'En attente', 'classe' => 'warning', 'icone' => 'bi-hourglass-split', 'ico' => 'ico-attente'],
    'valide'     => ['libelle' => 'Validé',     'classe' => 'success', 'icone' => 'bi-patch-check-fill', 'ico' => 'ico-valide'],
    'refuse'     => ['libelle' => 'Refusé',     'classe' => 'danger',  'icone' => 'bi-x-octagon-fill',   'ico' => 'ico-refuse'],
    'rembourse'  => ['libelle' => 'Remboursé',  'classe' => 'primary', 'icone' => 'bi-cash-coin',        'ico' => 'ico-rembourse'],
];

/**
 * Échappe une valeur avant de l'afficher en HTML (protection contre XSS).
 * À utiliser pour TOUTE donnée affichée venant de la base ou d'un formulaire.
 */
function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

/**
 * Construit une URL absolue à partir d'un chemin relatif au projet.
 * Exemple : url('auth/login.php') => /frais_deplacement/auth/login.php
 */
function url(string $chemin = ''): string
{
    return URL_BASE . '/' . ltrim($chemin, '/');
}

/**
 * Redirige vers une page du projet puis arrête le script.
 */
function rediriger(string $chemin): void
{
    header('Location: ' . url($chemin));
    exit;
}

/**
 * Retourne la page d'accueil (tableau de bord) correspondant à un rôle.
 */
function tableau_de_bord_url(string $role): string
{
    switch ($role) {
        case 'admin':   return 'admin/index.php';
        case 'manager': return 'manager/index.php';
        default:        return 'employe/index.php';
    }
}

/**
 * Libellé lisible d'un rôle.
 */
function libelle_role(string $role): string
{
    $roles = ['admin' => 'Administrateur', 'manager' => 'Manager', 'employe' => 'Employé'];
    return $roles[$role] ?? $role;
}

/* ------------------------------------------------------------------
 * MESSAGES FLASH (succès / erreur affichés une seule fois après une action)
 * Types Bootstrap : success, danger, warning, info
 * ------------------------------------------------------------------ */

/**
 * Enregistre un message en session ; il sera affiché sur la prochaine page.
 */
function definir_message(string $type, string $texte): void
{
    $_SESSION['messages'][] = ['type' => $type, 'texte' => $texte];
}

/**
 * Récupère les messages en attente puis les supprime de la session.
 */
function recuperer_messages(): array
{
    $messages = $_SESSION['messages'] ?? [];
    unset($_SESSION['messages']);
    return $messages;
}

/* ------------------------------------------------------------------
 * PROTECTION CSRF
 * Un jeton aléatoire est stocké en session et ajouté à chaque formulaire.
 * À la réception du formulaire, on vérifie que le jeton correspond.
 * ------------------------------------------------------------------ */

/**
 * Retourne le jeton CSRF de la session (le crée s'il n'existe pas).
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Retourne le champ HTML caché à placer dans chaque formulaire POST.
 */
function csrf_champ(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Vérifie le jeton reçu en POST. Si invalide, on stoppe tout (erreur 403).
 * À appeler au début du traitement de chaque formulaire POST.
 */
function verifier_csrf(): void
{
    $recu = $_POST['csrf_token'] ?? '';
    // hash_equals compare en temps constant (évite les attaques par timing)
    if (!is_string($recu) || !hash_equals($_SESSION['csrf_token'] ?? '', $recu)) {
        http_response_code(403);
        die('Requête refusée : jeton de sécurité (CSRF) invalide. Rechargez la page et réessayez.');
    }
}

/* ------------------------------------------------------------------
 * FORMATAGE POUR L'AFFICHAGE
 * ------------------------------------------------------------------ */

/**
 * Formate une date SQL (AAAA-MM-JJ) en JJ/MM/AAAA.
 */
function formater_date(?string $date): string
{
    if (empty($date)) {
        return '-';
    }
    return date('d/m/Y', strtotime($date));
}

/**
 * Formate une date + heure SQL en JJ/MM/AAAA HH:MM.
 */
function formater_date_heure(?string $date): string
{
    if (empty($date)) {
        return '-';
    }
    return date('d/m/Y H:i', strtotime($date));
}

/**
 * Formate un montant : 1234.5 => "1 234,50 DH".
 */
function formater_montant($montant): string
{
    return number_format((float) $montant, 2, ',', ' ') . ' ' . DEVISE;
}

/**
 * Retourne un badge Bootstrap coloré pour un statut de frais.
 */
function badge_statut(string $statut): string
{
    $info = STATUTS[$statut] ?? ['libelle' => $statut, 'classe' => 'secondary'];
    $icone = $info['icone'] ?? 'bi-circle-fill';
    return '<span class="badge text-bg-' . e($info['classe']) . '"><i class="bi ' . e($icone) . '"></i>' . e($info['libelle']) . '</span>';
}

/**
 * Génère un lien de navigation Bootstrap, avec la classe "active"
 * si le lien correspond à la page affichée.
 */
function lien_nav(string $chemin, string $libelle): string
{
    $page_courante = $_SERVER['SCRIPT_NAME'] ?? '';
    $actif = (url($chemin) === $page_courante) ? ' active' : '';
    // Icône associée à chaque lien du menu
    $icones = [
        'index.php'        => 'bi-speedometer2',
        'missions.php'     => 'bi-suitcase-lg-fill',
        'frais.php'        => 'bi-receipt',
        'frais_equipe.php' => 'bi-people-fill',
        'utilisateurs.php' => 'bi-person-gear',
        'categories.php'   => 'bi-tags-fill',
        'rapports.php'     => 'bi-bar-chart-line-fill',
        'login.php'        => 'bi-box-arrow-in-right',
        'register.php'     => 'bi-person-plus-fill',
    ];
    $icone = $icones[basename($chemin)] ?? 'bi-dot';
    return '<li class="nav-item"><a class="nav-link' . $actif . '" href="'
         . e(url($chemin)) . '"><i class="bi ' . e($icone) . '"></i>' . e($libelle) . '</a></li>';
}


/**
 * Icône Bootstrap Icons associée à un type de message flash.
 */
function icone_alerte(string $type): string
{
    $icones = [
        'success' => 'bi-check-circle-fill',
        'danger'  => 'bi-exclamation-octagon-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'info'    => 'bi-info-circle-fill',
    ];
    return $icones[$type] ?? 'bi-info-circle-fill';
}
