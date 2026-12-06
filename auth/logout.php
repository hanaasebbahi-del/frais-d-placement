<?php
/**
 * auth/logout.php
 * Déconnexion : détruit la session puis renvoie vers la page de connexion.
 */
require_once __DIR__ . '/../includes/auth.php';

// Détruit la session et supprime le cookie de session
deconnecter_utilisateur();

// La session précédente est détruite : on en démarre une nouvelle
// uniquement pour pouvoir afficher le message de confirmation.
session_start();
definir_message('success', 'Vous avez été déconnecté.');

rediriger('auth/login.php');