<?php
/**
 * includes/auth.php
 * Sessions, authentification et contrôle d'accès par rôle.
 * À inclure en TOUT PREMIER dans chaque page, avant tout affichage HTML.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/fonctions.php';

// --- Démarrage sécurisé de la session ---
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,          // le cookie disparaît à la fermeture du navigateur
        'path'     => '/',
        'httponly' => true,       // inaccessible en JavaScript (protège contre le vol par XSS)
        'samesite' => 'Lax',      // limite l'envoi du cookie depuis d'autres sites
    ]);
    session_start();
}

/**
 * Indique si un utilisateur est connecté.
 */
function est_connecte(): bool
{
    return !empty($_SESSION['id_utilisateur']);
}

/**
 * Retourne l'utilisateur connecté (tableau) ou null.
 * Les infos sont relues dans la base : si l'admin change le rôle d'un
 * utilisateur ou le supprime, cela s'applique immédiatement.
 */
function utilisateur_courant(): ?array
{
    global $pdo;
    static $utilisateur = null;
    static $charge = false;

    if ($charge) {
        return $utilisateur;
    }
    $charge = true;

    if (!est_connecte()) {
        return null;
    }

    $requete = $pdo->prepare(
        'SELECT id, nom, email, role, id_manager FROM utilisateurs WHERE id = :id'
    );
    $requete->execute([':id' => $_SESSION['id_utilisateur']]);
    $utilisateur = $requete->fetch() ?: null;

    // Compte supprimé entre-temps : on invalide la session
    if ($utilisateur === null) {
        unset($_SESSION['id_utilisateur']);
    }
    return $utilisateur;
}

/**
 * Ouvre la session d'un utilisateur après une connexion réussie.
 */
function connecter_utilisateur(array $utilisateur): void
{
    // Nouvel identifiant de session : protège contre la "fixation de session"
    session_regenerate_id(true);
    $_SESSION['id_utilisateur'] = (int) $utilisateur['id'];
}

/**
 * Déconnecte l'utilisateur et détruit complètement la session.
 */
function deconnecter_utilisateur(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Exige qu'un utilisateur soit connecté, sinon redirige vers la connexion.
 * Retourne l'utilisateur courant.
 */
function exiger_connexion(): array
{
    $utilisateur = utilisateur_courant();
    if ($utilisateur === null) {
        definir_message('warning', 'Veuillez vous connecter pour accéder à cette page.');
        rediriger('auth/login.php');
    }
    return $utilisateur;
}

/**
 * Exige que l'utilisateur ait l'un des rôles autorisés.
 * Exemple : exiger_role(['manager', 'admin']);
 * Sinon : message d'erreur et redirection vers SON propre tableau de bord.
 */
function exiger_role(array $roles_autorises): array
{
    $utilisateur = exiger_connexion();

    if (!in_array($utilisateur['role'], $roles_autorises, true)) {
        definir_message('danger', 'Accès refusé : vous n\'avez pas les droits pour cette page.');
        rediriger(tableau_de_bord_url($utilisateur['role']));
    }
    return $utilisateur;
}