<?php
/**
 * includes/fonctions_employe.php
 * Fonctions utilisées par l'espace employé :
 *  - validation de dates
 *  - récupération sécurisée des missions / frais de l'employé connecté
 *  - gestion des justificatifs (analyse, enregistrement, suppression)
 */

/* ------------------------------------------------------------------
 * Types de fichiers autorisés pour les justificatifs :
 * extension => types MIME acceptés pour cette extension.
 * On vérifie l'extension ET le vrai type du fichier (lu dans son contenu),
 * car l'extension seule est facile à falsifier.
 * ------------------------------------------------------------------ */
const TYPES_AUTORISES = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];

/**
 * Vérifie qu'une chaîne est une vraie date au format AAAA-MM-JJ
 * (refuse par exemple 2026-02-31).
 */
function date_valide(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

/**
 * Formate une taille en octets : 2457600 => "2,3 Mo".
 */
function formater_taille(int $octets): string
{
    if ($octets >= 1024 * 1024) {
        return number_format($octets / (1024 * 1024), 1, ',', ' ') . ' Mo';
    }
    return number_format($octets / 1024, 0, ',', ' ') . ' Ko';
}

/**
 * Retourne une mission SEULEMENT si elle appartient à l'employé indiqué.
 * La condition "id_utilisateur" empêche d'accéder à la mission d'un autre.
 */
function recuperer_mission_employe(PDO $pdo, int $id_mission, int $id_utilisateur): ?array
{
    $requete = $pdo->prepare(
        'SELECT * FROM missions WHERE id = :id AND id_utilisateur = :utilisateur'
    );
    $requete->execute([':id' => $id_mission, ':utilisateur' => $id_utilisateur]);
    return $requete->fetch() ?: null;
}

/**
 * Retourne un frais (avec mission, catégorie et validateur) SEULEMENT s'il
 * appartient à l'employé. Le propriétaire d'un frais est celui de sa mission.
 */
function recuperer_frais_employe(PDO $pdo, int $id_frais, int $id_utilisateur): ?array
{
    $requete = $pdo->prepare(
        'SELECT f.*, m.destination, m.date_debut, m.date_fin,
                c.nom AS categorie, v.nom AS nom_validateur
         FROM frais f
         JOIN missions m ON m.id = f.id_mission
         JOIN categories c ON c.id = f.id_categorie
         LEFT JOIN utilisateurs v ON v.id = f.id_validateur
         WHERE f.id = :id AND m.id_utilisateur = :utilisateur'
    );
    $requete->execute([':id' => $id_frais, ':utilisateur' => $id_utilisateur]);
    return $requete->fetch() ?: null;
}

/**
 * Liste les justificatifs d'un frais.
 * ATTENTION : cette fonction ne vérifie pas le propriétaire ; il faut l'appeler
 * uniquement après recuperer_frais_employe() qui, lui, le vérifie.
 */
function liste_justificatifs(PDO $pdo, int $id_frais): array
{
    $requete = $pdo->prepare(
        'SELECT id, nom_original, type_mime, taille, date_upload
         FROM justificatifs WHERE id_frais = :id ORDER BY id'
    );
    $requete->execute([':id' => $id_frais]);
    return $requete->fetchAll();
}

/**
 * Analyse un fichier reçu par le formulaire SANS le déplacer.
 * Retourne un tableau :
 *   'present' => true si un fichier a été envoyé
 *   'erreur'  => message d'erreur (null si tout est correct)
 *   'nom_original', 'extension', 'mime', 'taille' => infos du fichier valide
 */
function analyser_justificatif(?array $fichier): array
{
    $resultat = ['present' => false, 'erreur' => null];

    // Aucun fichier choisi : ce n'est pas une erreur (le justificatif est facultatif)
    if ($fichier === null || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return $resultat;
    }
    $resultat['present'] = true;

    // 1) Erreur renvoyée par PHP pendant l'upload
    if ($fichier['error'] === UPLOAD_ERR_INI_SIZE || $fichier['error'] === UPLOAD_ERR_FORM_SIZE) {
        $resultat['erreur'] = 'Le fichier est trop volumineux (5 Mo maximum).';
        return $resultat;
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK) {
        $resultat['erreur'] = 'Le fichier n\'a pas pu être envoyé, veuillez réessayer.';
        return $resultat;
    }

    // 2) Le fichier doit vraiment provenir d'un upload HTTP
    if (!is_uploaded_file($fichier['tmp_name'])) {
        $resultat['erreur'] = 'Fichier invalide.';
        return $resultat;
    }

    // 3) Taille : non vide et 5 Mo maximum
    if ($fichier['size'] <= 0) {
        $resultat['erreur'] = 'Le fichier est vide.';
        return $resultat;
    }
    if ($fichier['size'] > TAILLE_MAX_UPLOAD) {
        $resultat['erreur'] = 'Le fichier est trop volumineux (5 Mo maximum).';
        return $resultat;
    }

    // 4) Extension autorisée (basename retire tout chemin éventuel du nom)
    $nom_original = basename((string) $fichier['name']);
    $extension    = strtolower(pathinfo($nom_original, PATHINFO_EXTENSION));
    if (!isset(TYPES_AUTORISES[$extension])) {
        $resultat['erreur'] = 'Format non autorisé : seuls les fichiers PDF, JPG et PNG sont acceptés.';
        return $resultat;
    }

    // 5) Vrai type MIME, lu dans le contenu du fichier (pas dans son nom)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($fichier['tmp_name']);
    if (!in_array($mime, TYPES_AUTORISES[$extension], true)) {
        $resultat['erreur'] = 'Le contenu du fichier ne correspond pas à son extension.';
        return $resultat;
    }

    // Nettoyage du nom d'origine (caractères de contrôle) et limite de longueur
    $nom_propre = preg_replace('/[\x00-\x1F\x7F]/u', '', $nom_original) ?? '';
    $nom_propre = mb_substr($nom_propre, 0, 255);
    if ($nom_propre === '') {
        $nom_propre = 'justificatif.' . $extension;
    }

    $resultat['nom_original'] = $nom_propre;
    $resultat['extension']    = $extension;
    $resultat['mime']         = $mime;
    $resultat['taille']       = (int) $fichier['size'];
    return $resultat;
}

/**
 * Déplace le fichier (déjà validé) dans /uploads/ sous un nom unique aléatoire
 * et enregistre le justificatif en base. Retourne le nom du fichier sur le disque.
 * En cas d'échec, lève une exception.
 */
function enregistrer_justificatif(PDO $pdo, int $id_frais, array $fichier, array $analyse): string
{
    if (!is_dir(DOSSIER_UPLOADS) || !is_writable(DOSSIER_UPLOADS)) {
        throw new RuntimeException('Le dossier uploads est introuvable ou non accessible en écriture.');
    }

    // Nom unique : 32 caractères hexadécimaux aléatoires + extension validée.
    // Le nom d'origine envoyé par l'utilisateur n'est donc jamais utilisé sur le disque.
    $nom_disque  = bin2hex(random_bytes(16)) . '.' . $analyse['extension'];
    $destination = DOSSIER_UPLOADS . $nom_disque;

    if (!move_uploaded_file($fichier['tmp_name'], $destination)) {
        throw new RuntimeException('Impossible d\'enregistrer le fichier sur le serveur.');
    }

    try {
        $insertion = $pdo->prepare(
            'INSERT INTO justificatifs (id_frais, nom_original, nom_fichier, type_mime, taille)
             VALUES (:frais, :original, :fichier, :mime, :taille)'
        );
        $insertion->execute([
            ':frais'    => $id_frais,
            ':original' => $analyse['nom_original'],
            ':fichier'  => $nom_disque,
            ':mime'     => $analyse['mime'],
            ':taille'   => $analyse['taille'],
        ]);
    } catch (Throwable $ex) {
        // Si l'insertion échoue, on ne laisse pas un fichier orphelin sur le disque
        @unlink($destination);
        throw $ex;
    }

    return $nom_disque;
}

/**
 * Supprime du disque une liste de fichiers du dossier uploads.
 * basename() garantit qu'on ne sort jamais du dossier uploads.
 */
function supprimer_fichiers(array $noms_fichiers): void
{
    foreach ($noms_fichiers as $nom) {
        $chemin = DOSSIER_UPLOADS . basename((string) $nom);
        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }
}