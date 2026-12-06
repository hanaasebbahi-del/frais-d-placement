<?php
/**
 * includes/fonctions_manager.php
 * Fonctions utilisées par l'espace manager :
 *  - liste des employés de l'équipe
 *  - récupération d'un frais SEULEMENT s'il appartient à l'équipe du manager
 */

// On réutilise date_valide(), liste_justificatifs(), formater_taille()...
require_once __DIR__ . '/fonctions_employe.php';

/**
 * Retourne les employés rattachés au manager (son équipe).
 */
function liste_equipe(PDO $pdo, int $id_manager): array
{
    $requete = $pdo->prepare(
        'SELECT id, nom, email FROM utilisateurs WHERE id_manager = :manager ORDER BY nom'
    );
    $requete->execute([':manager' => $id_manager]);
    return $requete->fetchAll();
}

/**
 * Retourne un frais (avec employé, mission, catégorie et validateur)
 * SEULEMENT si son auteur fait partie de l'équipe du manager.
 * C'est la condition "u.id_manager" qui empêche un manager de consulter
 * ou de modifier les frais des employés d'un autre manager.
 */
function recuperer_frais_manager(PDO $pdo, int $id_frais, int $id_manager): ?array
{
    $requete = $pdo->prepare(
        'SELECT f.*, m.destination, m.date_debut, m.date_fin, m.objectif,
                u.id AS id_employe, u.nom AS nom_employe, u.email AS email_employe,
                c.nom AS categorie, v.nom AS nom_validateur
         FROM frais f
         JOIN missions m ON m.id = f.id_mission
         JOIN utilisateurs u ON u.id = m.id_utilisateur
         JOIN categories c ON c.id = f.id_categorie
         LEFT JOIN utilisateurs v ON v.id = f.id_validateur
         WHERE f.id = :id AND u.id_manager = :manager'
    );
    $requete->execute([':id' => $id_frais, ':manager' => $id_manager]);
    return $requete->fetch() ?: null;
}