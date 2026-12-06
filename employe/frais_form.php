<?php
/**
 * employe/frais_form.php
 * Déclaration (sans paramètre) ou modification (?id=...) d'un frais,
 * avec envoi d'un justificatif (PDF, JPG, PNG, 5 Mo max).
 * En modification, on peut aussi supprimer un justificatif existant.
 * Un frais n'est modifiable que tant que son statut est "en attente".
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_employe.php';

$utilisateur = exiger_role(['employe']);
$id_employe  = (int) $utilisateur['id'];

$id_frais     = (int) ($_GET['id'] ?? 0);
$mode_edition = $id_frais > 0;

// Adresse de cette page (pour y revenir après une action)
$adresse_page = 'employe/frais_form.php' . ($mode_edition ? '?id=' . $id_frais : '');

/* ------------------------------------------------------------------
 * En modification : on charge le frais en vérifiant qu'il appartient à
 * l'employé ET qu'il est encore "en attente".
 * ------------------------------------------------------------------ */
$frais = null;
if ($mode_edition) {
    $frais = recuperer_frais_employe($pdo, $id_frais, $id_employe);

    if ($frais === null) {
        definir_message('danger', 'Frais introuvable.');
        rediriger('employe/frais.php');
    }
    if ($frais['statut'] !== 'en_attente') {
        definir_message('warning', 'Ce frais n\'est plus modifiable : il a déjà été traité.');
        rediriger('employe/frais_detail.php?id=' . $id_frais);
    }
}

// Missions de l'employé (menu déroulant) et catégories (table partagée)
$requete = $pdo->prepare(
    'SELECT id, destination, date_debut, date_fin
     FROM missions WHERE id_utilisateur = :id ORDER BY date_debut DESC'
);
$requete->execute([':id' => $id_employe]);
$missions = $requete->fetchAll();

$categories = $pdo->query('SELECT id, nom FROM categories ORDER BY nom')->fetchAll();

// Impossible de déclarer un frais sans mission
if (empty($missions)) {
    definir_message('warning', 'Créez d\'abord une mission avant de déclarer un frais.');
    rediriger('employe/mission_form.php');
}

// Valeurs affichées dans le formulaire (base de données, ou ?mission=... pour pré-sélectionner)
$valeurs = [
    'id_mission'   => $frais['id_mission']   ?? (int) ($_GET['mission'] ?? 0),
    'id_categorie' => $frais['id_categorie'] ?? 0,
    'montant'      => $frais['montant']      ?? '',
    'date_frais'   => $frais['date_frais']   ?? date('Y-m-d'),
    'description'  => $frais['description']  ?? '',
];

$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Si le fichier dépasse post_max_size, PHP vide $_POST et $_FILES :
    // on affiche un message clair au lieu d'une erreur CSRF incompréhensible.
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        definir_message('danger', 'Le fichier envoyé dépasse la taille maximale autorisée par le serveur.');
        rediriger($adresse_page);
    }

    verifier_csrf();

    $action = $_POST['action'] ?? 'enregistrer';

    /* ==============================================================
     * ACTION 1 : suppression d'un justificatif existant (édition uniquement)
     * ============================================================== */
    if ($action === 'supprimer_justificatif' && $mode_edition) {
        $id_justificatif = (int) ($_POST['id_justificatif'] ?? 0);

        // Le justificatif doit appartenir à CE frais (déjà vérifié comme étant à l'employé)
        $requete = $pdo->prepare(
            'SELECT nom_fichier FROM justificatifs WHERE id = :id AND id_frais = :frais'
        );
        $requete->execute([':id' => $id_justificatif, ':frais' => $id_frais]);
        $nom_fichier = $requete->fetchColumn();

        if ($nom_fichier === false) {
            definir_message('danger', 'Justificatif introuvable.');
        } else {
            $suppression = $pdo->prepare('DELETE FROM justificatifs WHERE id = :id AND id_frais = :frais');
            $suppression->execute([':id' => $id_justificatif, ':frais' => $id_frais]);
            supprimer_fichiers([$nom_fichier]);
            definir_message('success', 'Le justificatif a été supprimé.');
        }
        rediriger($adresse_page);
    }

    /* ==============================================================
     * ACTION 2 : enregistrement du frais (création ou modification)
     * ============================================================== */
    $valeurs = [
        'id_mission'   => (int) ($_POST['id_mission'] ?? 0),
        'id_categorie' => (int) ($_POST['id_categorie'] ?? 0),
        'montant'      => trim($_POST['montant'] ?? ''),
        'date_frais'   => trim($_POST['date_frais'] ?? ''),
        'description'  => trim($_POST['description'] ?? ''),
    ];

    // --- La mission choisie doit appartenir à l'employé (on ne fait pas confiance au formulaire) ---
    if (recuperer_mission_employe($pdo, $valeurs['id_mission'], $id_employe) === null) {
        $erreurs[] = 'Veuillez choisir une de vos missions.';
    }

    // --- La catégorie doit exister ---
    $requete = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE id = :id');
    $requete->execute([':id' => $valeurs['id_categorie']]);
    if ((int) $requete->fetchColumn() === 0) {
        $erreurs[] = 'Veuillez choisir une catégorie.';
    }

    // --- Montant : nombre positif avec 2 décimales maximum (virgule ou point acceptés) ---
    $montant_normalise = str_replace(',', '.', $valeurs['montant']);
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $montant_normalise) || (float) $montant_normalise <= 0) {
        $erreurs[] = 'Le montant doit être un nombre positif (2 décimales maximum).';
    }

    // --- Date et description ---
    if (!date_valide($valeurs['date_frais'])) {
        $erreurs[] = 'La date du frais n\'est pas valide.';
    }
    if ($valeurs['description'] === '' || mb_strlen($valeurs['description']) > 255) {
        $erreurs[] = 'La description est obligatoire (255 caractères maximum).';
    }

    // --- Justificatif (facultatif) : on le valide AVANT d'écrire quoi que ce soit ---
    $fichier = $_FILES['justificatif'] ?? null;
    $analyse = analyser_justificatif($fichier);
    if ($analyse['erreur'] !== null) {
        $erreurs[] = $analyse['erreur'];
    }

    /* --------------------------------------------------------------
     * Enregistrement en base : transaction = tout ou rien
     * (si l'ajout du justificatif échoue, le frais n'est pas créé / modifié)
     * -------------------------------------------------------------- */
    if (empty($erreurs)) {
        $nom_fichier_cree = null;
        try {
            $pdo->beginTransaction();

            if ($mode_edition) {
                // Le AND statut = 'en_attente' garantit la règle métier jusque dans le SQL
                $requete = $pdo->prepare(
                    "UPDATE frais
                     SET id_mission = :mission, id_categorie = :categorie, montant = :montant,
                         date_frais = :date_frais, description = :description
                     WHERE id = :id AND statut = 'en_attente'"
                );
                $requete->execute([
                    ':mission'     => $valeurs['id_mission'],
                    ':categorie'   => $valeurs['id_categorie'],
                    ':montant'     => $montant_normalise,
                    ':date_frais'  => $valeurs['date_frais'],
                    ':description' => $valeurs['description'],
                    ':id'          => $id_frais,
                ]);
                $id_concerne = $id_frais;
            } else {
                $requete = $pdo->prepare(
                    'INSERT INTO frais (id_mission, id_categorie, montant, date_frais, description)
                     VALUES (:mission, :categorie, :montant, :date_frais, :description)'
                );
                $requete->execute([
                    ':mission'     => $valeurs['id_mission'],
                    ':categorie'   => $valeurs['id_categorie'],
                    ':montant'     => $montant_normalise,
                    ':date_frais'  => $valeurs['date_frais'],
                    ':description' => $valeurs['description'],
                ]);
                $id_concerne = (int) $pdo->lastInsertId();
            }

            // Ajout du justificatif s'il y en a un
            if ($analyse['present']) {
                $nom_fichier_cree = enregistrer_justificatif($pdo, $id_concerne, $fichier, $analyse);
            }

            $pdo->commit();

            definir_message('success', $mode_edition
                ? 'Le frais a été modifié.'
                : 'Le frais a été déclaré. Il est en attente de validation.');
            rediriger('employe/frais.php');

        } catch (Throwable $ex) {
            // Problème : on annule tout, et on efface le fichier s'il a été déplacé
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($nom_fichier_cree !== null) {
                supprimer_fichiers([$nom_fichier_cree]);
            }
            $erreurs[] = 'Une erreur est survenue lors de l\'enregistrement, veuillez réessayer.';
        }
    }
}

// Justificatifs déjà joints (affichés en modification)
$justificatifs = $mode_edition ? liste_justificatifs($pdo, $id_frais) : [];

$titre_page = $mode_edition ? 'Modifier le frais' : 'Déclarer un frais';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page"><?= e($titre_page) ?></h1>

<div class="card shadow-sm mb-4">
    <div class="card-body">

        <?php foreach ($erreurs as $erreur): ?>
            <div class="alert alert-danger"><?= e($erreur) ?></div>
        <?php endforeach; ?>

        <?php // enctype="multipart/form-data" est OBLIGATOIRE pour envoyer un fichier ?>
        <form method="post" enctype="multipart/form-data" class="needs-validation" novalidate>
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="enregistrer">

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="id_mission" class="form-label">Mission</label>
                    <select class="form-select" id="id_mission" name="id_mission" required>
                        <option value="">-- Choisir une mission --</option>
                        <?php foreach ($missions as $m): ?>
                            <option value="<?= (int) $m['id'] ?>"
                                <?= (int) $valeurs['id_mission'] === (int) $m['id'] ? 'selected' : '' ?>>
                                <?= e($m['destination']) ?>
                                (<?= e(formater_date($m['date_debut'])) ?> - <?= e(formater_date($m['date_fin'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback">Choisissez une mission.</div>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="id_categorie" class="form-label">Catégorie</label>
                    <select class="form-select" id="id_categorie" name="id_categorie" required>
                        <option value="">-- Choisir une catégorie --</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"
                                <?= (int) $valeurs['id_categorie'] === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback">Choisissez une catégorie.</div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="montant" class="form-label">Montant (<?= e(DEVISE) ?>)</label>
                    <input type="number" class="form-control" id="montant" name="montant"
                           value="<?= e($valeurs['montant']) ?>" step="0.01" min="0.01" required>
                    <div class="invalid-feedback">Saisissez un montant supérieur à 0.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="date_frais" class="form-label">Date du frais</label>
                    <input type="date" class="form-control" id="date_frais" name="date_frais"
                           value="<?= e($valeurs['date_frais']) ?>" required>
                    <div class="invalid-feedback">Choisissez la date du frais.</div>
                </div>
            </div>

            <div class="mb-3">
                <label for="description" class="form-label">Description</label>
                <input type="text" class="form-control" id="description" name="description"
                       value="<?= e($valeurs['description']) ?>" maxlength="255" required>
                <div class="invalid-feedback">La description est obligatoire.</div>
            </div>

            <div class="mb-3">
                <label for="justificatif" class="form-label">
                    <?= $mode_edition ? 'Ajouter un justificatif' : 'Justificatif (facture)' ?>
                </label>
                <input type="file" class="form-control" id="justificatif" name="justificatif"
                       accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                <div class="form-text">PDF, JPG ou PNG, 5 Mo maximum.</div>
            </div>

            <button type="submit" class="btn btn-primary">
                <?= $mode_edition ? 'Enregistrer les modifications' : 'Déclarer le frais' ?>
            </button>
            <a href="<?= e(url('employe/frais.php')) ?>" class="btn btn-outline-secondary">Annuler</a>
        </form>
    </div>
</div>

<?php // Justificatifs déjà joints : chaque suppression a son propre petit formulaire (hors du formulaire principal) ?>
<?php if ($mode_edition): ?>
    <div class="card shadow-sm">
        <div class="card-header">Justificatifs déjà joints</div>
        <ul class="list-group list-group-flush">
            <?php if (empty($justificatifs)): ?>
                <li class="list-group-item text-muted">Aucun justificatif pour ce frais.</li>
            <?php endif; ?>
            <?php foreach ($justificatifs as $j): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span>
                        <?= e($j['nom_original']) ?>
                        <span class="text-muted small">(<?= e(formater_taille((int) $j['taille'])) ?>)</span>
                    </span>
                    <span class="text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary" target="_blank"
                           href="<?= e(url('employe/telecharger.php?id=' . (int) $j['id'] . '&mode=voir')) ?>">Voir</a>
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= e(url('employe/telecharger.php?id=' . (int) $j['id'])) ?>">Télécharger</a>
                        <form method="post" class="d-inline" data-confirm="Supprimer ce justificatif ?">
                            <?= csrf_champ() ?>
                            <input type="hidden" name="action" value="supprimer_justificatif">
                            <input type="hidden" name="id_justificatif" value="<?= (int) $j['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                        </form>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>