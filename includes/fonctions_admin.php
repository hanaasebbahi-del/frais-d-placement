<?php
/**
 * includes/fonctions_admin.php
 * Fonctions utilisées par l'espace administrateur :
 *  - liste des rôles autorisés
 *  - récupération d'un utilisateur, liste des managers
 *  - liste des fichiers d'un utilisateur (pour les effacer du disque à sa suppression)
 */

// On réutilise supprimer_fichiers() et date_valide() de l'espace employé
require_once __DIR__ . '/fonctions_employe.php';

// Les trois seuls rôles possibles (même liste que le ENUM de la base)
const ROLES_VALIDES = ['admin', 'manager', 'employe'];

/**
 * Retourne un utilisateur (sans son mot de passe) ou null s'il n'existe pas.
 */
function recuperer_utilisateur(PDO $pdo, int $id): ?array
{
    $requete = $pdo->prepare(
        'SELECT id, nom, email, role, id_manager, date_creation
         FROM utilisateurs WHERE id = :id'
    );
    $requete->execute([':id' => $id]);
    return $requete->fetch() ?: null;
}

/**
 * Retourne tous les managers (pour le menu "manager affecté").
 */
function liste_managers(PDO $pdo): array
{
    return $pdo->query(
        "SELECT id, nom FROM utilisateurs WHERE role = 'manager' ORDER BY nom"
    )->fetchAll();
}

/**
 * Retourne les noms de fichiers (sur le disque) de tous les justificatifs
 * rattachés aux frais d'un utilisateur. À appeler AVANT de supprimer
 * l'utilisateur : ses lignes SQL disparaissent en cascade, mais pas les fichiers.
 */
function fichiers_utilisateur(PDO $pdo, int $id_utilisateur): array
{
    $requete = $pdo->prepare(
        'SELECT j.nom_fichier
         FROM justificatifs j
         JOIN frais f ON f.id = j.id_frais
         JOIN missions m ON m.id = f.id_mission
         WHERE m.id_utilisateur = :id'
    );
    $requete->execute([':id' => $id_utilisateur]);
    return $requete->fetchAll(PDO::FETCH_COLUMN);
}