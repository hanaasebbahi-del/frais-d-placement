<?php
/**
 * index.php
 * Point d'entrée : redirige vers le tableau de bord selon le rôle,
 * ou vers la page de connexion si personne n'est connecté.
 */
require_once __DIR__ . '/includes/auth.php';

$utilisateur = utilisateur_courant();

if ($utilisateur === null) {
    rediriger('auth/login.php');
}

rediriger(tableau_de_bord_url($utilisateur['role']));