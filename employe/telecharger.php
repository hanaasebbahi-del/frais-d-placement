<?php
/**
 * employe/telecharger.php
 * Envoie un justificatif au navigateur (?id=...  &mode=voir pour l'afficher).
 * Le dossier uploads/ est fermé par .htaccess : c'est la SEULE porte d'accès.
 * Droits : l'employé propriétaire du frais, ou son manager.
 */
require_once __DIR__ . '/../includes/auth.php';

$utilisateur = exiger_role(['employe', 'manager']);
$id_justificatif = (int) ($_GET['id'] ?? 0);

// La condition sur le propriétaire (employé) ou sur l'équipe (manager) est dans la requête
if ($utilisateur['role'] === 'manager') {
    $requete = $pdo->prepare(
        'SELECT j.nom_original, j.nom_fichier, j.type_mime
         FROM justificatifs j
         JOIN frais f ON f.id = j.id_frais
         JOIN missions m ON m.id = f.id_mission
         JOIN utilisateurs u ON u.id = m.id_utilisateur
         WHERE j.id = :id AND u.id_manager = :utilisateur'
    );
} else {
    $requete = $pdo->prepare(
        'SELECT j.nom_original, j.nom_fichier, j.type_mime
         FROM justificatifs j
         JOIN frais f ON f.id = j.id_frais
         JOIN missions m ON m.id = f.id_mission
         WHERE j.id = :id AND m.id_utilisateur = :utilisateur'
    );
}
$requete->execute([':id' => $id_justificatif, ':utilisateur' => (int) $utilisateur['id']]);
$fichier = $requete->fetch();

// basename() : on ne sort jamais du dossier uploads
$chemin = $fichier ? DOSSIER_UPLOADS . basename($fichier['nom_fichier']) : '';

if (!$fichier || !is_file($chemin)) {
    http_response_code(404);
    die('Justificatif introuvable.');
}

$mode   = (($_GET['mode'] ?? '') === 'voir') ? 'inline' : 'attachment';
$nom    = str_replace(['"', '\\', "\r", "\n"], '', $fichier['nom_original']);

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . $fichier['type_mime']);
header('Content-Length: ' . filesize($chemin));
header("Content-Disposition: $mode; filename=\"" . addcslashes($nom, '"\\') . "\"; filename*=UTF-8''" . rawurlencode($nom));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');
readfile($chemin);
exit;
