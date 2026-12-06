<?php
/**
 * includes/header.php
 * En-tête commun : <head>, barre de navigation adaptée au rôle, messages flash.
 *
 * Variable optionnelle à définir AVANT l'inclusion :
 *   $titre_page : titre de l'onglet et de la page
 *
 * Ce fichier suppose que includes/auth.php a déjà été inclus.
 */

$titre_page   = $titre_page ?? 'Gestion des frais de déplacement';
$utilisateur_nav = utilisateur_courant();     // null si visiteur non connecté
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre_page) ?> - Frais de déplacement</title>
    <!-- Bootstrap 5 (CDN) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Polices : Cormorant Garamond (titres) + Manrope (texte) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap">
    <!-- Bootstrap Icons (icônes animées par style.css) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Notre feuille de style personnalisée -->
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="d-flex flex-column min-vh-100">

<!-- ===================== BARRE DE NAVIGATION ===================== -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="<?= e(url('index.php')) ?>"><span class="marque-ico"><i class="bi bi-airplane-fill"></i></span>Frais de déplacement</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#menuPrincipal" aria-controls="menuPrincipal"
                aria-expanded="false" aria-label="Afficher le menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menuPrincipal">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if ($utilisateur_nav): ?>

                    <?php // Menu de l'employé ?>
                    <?php if ($utilisateur_nav['role'] === 'employe'): ?>
                        <?= lien_nav('employe/index.php', 'Tableau de bord') ?>
                        <?= lien_nav('employe/missions.php', 'Mes missions') ?>
                        <?= lien_nav('employe/frais.php', 'Mes frais') ?>

                    <?php // Menu du manager ?>
                    <?php elseif ($utilisateur_nav['role'] === 'manager'): ?>
                        <?= lien_nav('manager/index.php', 'Tableau de bord') ?>
                        <?= lien_nav('manager/frais_equipe.php', 'Frais de l\'équipe') ?>

                    <?php // Menu de l'administrateur ?>
                    <?php elseif ($utilisateur_nav['role'] === 'admin'): ?>
                        <?= lien_nav('admin/index.php', 'Tableau de bord') ?>
                        <?= lien_nav('admin/utilisateurs.php', 'Utilisateurs') ?>
                        <?= lien_nav('admin/categories.php', 'Catégories') ?>
                        <?= lien_nav('admin/rapports.php', 'Rapports') ?>
                    <?php endif; ?>

                <?php endif; ?>
            </ul>

            <ul class="navbar-nav">
                <?php if ($utilisateur_nav): ?>
                    <!-- Menu déroulant de l'utilisateur connecté -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="avatar"><?= e(mb_strtoupper(mb_substr($utilisateur_nav['nom'], 0, 1))) ?></span>
                            <?= e($utilisateur_nav['nom']) ?>
                            <span class="badge text-bg-secondary"><?= e(libelle_role($utilisateur_nav['role'])) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="<?= e(url('auth/profil.php')) ?>"><i class="bi bi-person-circle"></i>Mon profil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= e(url('auth/logout.php')) ?>"><i class="bi bi-box-arrow-right"></i>Déconnexion</a></li>
                        </ul>
                    </li>
                <?php else: ?>
                    <?= lien_nav('auth/login.php', 'Connexion') ?>
                    <?= lien_nav('auth/register.php', 'Inscription') ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<!-- ===================== CONTENU PRINCIPAL ===================== -->
<main class="container my-4 flex-grow-1">

    <?php // Affichage des messages de succès / d'erreur (messages flash) ?>
    <?php foreach (recuperer_messages() as $message): ?>
        <div class="alert alert-<?= e($message['type']) ?> alert-dismissible fade show" role="alert">
            <i class="bi <?= e(icone_alerte($message['type'])) ?> alert-ico"></i>
            <span><?= e($message['texte']) ?></span>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    <?php endforeach; ?>