<?php
/**
 * config/db.php
 * Configuration de l'application et connexion à MySQL via PDO.
 * Ce fichier est inclus par includes/auth.php, donc par toutes les pages.
 */

// --- Paramètres de connexion (port 3307 utilisé par MariaDB XAMPP ici) ---
define('DB_HOTE', '127.0.0.1');
define('DB_PORT', '3307');
define('DB_NOM', 'frais_deplacement');
define('DB_UTILISATEUR', 'root');
define('DB_MOT_DE_PASSE', '');          // vide par défaut sous XAMPP

// --- Paramètres généraux de l'application ---
define('URL_BASE', '/frais_deplacement');                 // URL du projet dans Apache
define('DOSSIER_UPLOADS', dirname(__DIR__) . '/uploads/'); // chemin disque du dossier d'upload
define('DEVISE', 'DH');                                    // devise affichée (modifiable)
define('TAILLE_MAX_UPLOAD', 5 * 1024 * 1024);              // 5 Mo en octets

// Fuseau horaire utilisé par PHP pour les dates
date_default_timezone_set('Africa/Casablanca');

// --- Connexion PDO ---
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOTE . ';port=' . DB_PORT . ';dbname=' . DB_NOM . ';charset=utf8mb4',
        DB_UTILISATEUR,
        DB_MOT_DE_PASSE,
        [
            // Lance une exception en cas d'erreur SQL (plus facile à gérer)
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // Les résultats sont retournés sous forme de tableaux associatifs
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Désactive l'émulation : de vraies requêtes préparées côté MySQL
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    // On n'affiche pas le détail de l'erreur (il pourrait révéler des infos sensibles)
    http_response_code(500);
    die('Erreur : impossible de se connecter à la base de données. '
      . 'Vérifiez que MySQL est démarré et que database.sql a été importé.');
}