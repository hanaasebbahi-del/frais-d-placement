<?php
/**
 * employe/mission_form.php
 * Création (sans paramètre) ou modification (?id=...) d'une mission.
 * Un employé ne peut modifier que SES missions.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_employe.php';

$utilisateur = exiger_role(['employe']);
$id_employe  = (int) $utilisateur['id'];

$id_mission   = (int) ($_GET['id'] ?? 0);
$mode_edition = $id_mission > 0;

// En modification : la mission doit exister ET appartenir à l'employé connecté
$mission = null;
if ($mode_edition) {
    $mission = recuperer_mission_employe($pdo, $id_mission, $id_employe);
    if ($mission === null) {
        definir_message('danger', 'Mission introuvable.');
        rediriger('employe/missions.php');
    }
}

// Valeurs affichées dans le formulaire
$valeurs = [
    'destination' => $mission['destination'] ?? '',
    'date_debut'  => $mission['date_debut']  ?? date('Y-m-d'),
    'date_fin'    => $mission['date_fin']    ?? date('Y-m-d'),
    'objectif'    => $mission['objectif']    ?? '',
];
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $valeurs['destination'] = trim($_POST['destination'] ?? '');
    $valeurs['date_debut']  = trim($_POST['date_debut'] ?? '');
    $valeurs['date_fin']    = trim($_POST['date_fin'] ?? '');
    $valeurs['objectif']    = trim($_POST['objectif'] ?? '');

    // --- Validation côté serveur ---
    if ($valeurs['destination'] === '' || mb_strlen($valeurs['destination']) > 150) {
        $erreurs[] = 'La destination est obligatoire (150 caractères maximum).';
    }
    if (!date_valide($valeurs['date_debut'])) {
        $erreurs[] = 'La date de début n\'est pas valide.';
    }
    if (!date_valide($valeurs['date_fin'])) {
        $erreurs[] = 'La date de fin n\'est pas valide.';
    }
    if (empty($erreurs) && $valeurs['date_fin'] < $valeurs['date_debut']) {
        $erreurs[] = 'La date de fin ne peut pas être antérieure à la date de début.';
    }
    if ($valeurs['objectif'] === '' || mb_strlen($valeurs['objectif']) > 2000) {
        $erreurs[] = 'L\'objectif de la mission est obligatoire (2000 caractères maximum).';
    }

    // --- Enregistrement ---
    if (empty($erreurs)) {
        try {
            if ($mode_edition) {
                $requete = $pdo->prepare(
                    'UPDATE missions
                     SET destination = :destination, date_debut = :debut, date_fin = :fin, objectif = :objectif
                     WHERE id = :id AND id_utilisateur = :utilisateur'
                );
                $requete->execute([
                    ':destination' => $valeurs['destination'],
                    ':debut'       => $valeurs['date_debut'],
                    ':fin'         => $valeurs['date_fin'],
                    ':objectif'    => $valeurs['objectif'],
                    ':id'          => $id_mission,
                    ':utilisateur' => $id_employe,
                ]);
                definir_message('success', 'La mission a été modifiée.');
            } else {
                $requete = $pdo->prepare(
                    'INSERT INTO missions (id_utilisateur, destination, date_debut, date_fin, objectif)
                     VALUES (:utilisateur, :destination, :debut, :fin, :objectif)'
                );
                $requete->execute([
                    ':utilisateur' => $id_employe,
                    ':destination' => $valeurs['destination'],
                    ':debut'       => $valeurs['date_debut'],
                    ':fin'         => $valeurs['date_fin'],
                    ':objectif'    => $valeurs['objectif'],
                ]);
                definir_message('success', 'La mission a été créée. Vous pouvez maintenant y déclarer des frais.');
            }
            rediriger('employe/missions.php');
        } catch (PDOException $ex) {
            $erreurs[] = 'Une erreur est survenue, veuillez réessayer.';
        }
    }
}

$titre_page = $mode_edition ? 'Modifier la mission' : 'Nouvelle mission';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="titre-page mb-0"><?= e($titre_page) ?></h1>
    <a href="<?= e(url('employe/missions.php')) ?>" class="btn btn-outline-secondary">&larr; Retour aux missions</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header">Informations de la mission</div>
            <div class="card-body p-4">

                <?php foreach ($erreurs as $erreur): ?>
                    <div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill alert-ico"></i><span><?= e($erreur) ?></span></div>
                <?php endforeach; ?>

                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_champ() ?>

                    <div class="mb-3">
                        <label for="destination" class="form-label">Destination</label>
                        <input type="text" class="form-control" id="destination" name="destination"
                               maxlength="150" value="<?= e($valeurs['destination']) ?>" required autofocus>
                        <div class="invalid-feedback">Veuillez indiquer la destination.</div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="date_debut" class="form-label">Date de début</label>
                            <input type="date" class="form-control" id="date_debut" name="date_debut"
                                   value="<?= e($valeurs['date_debut']) ?>" required>
                            <div class="invalid-feedback">Veuillez choisir une date de début.</div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="date_fin" class="form-label">Date de fin</label>
                            <input type="date" class="form-control" id="date_fin" name="date_fin"
                                   value="<?= e($valeurs['date_fin']) ?>" required>
                            <div class="invalid-feedback">Veuillez choisir une date de fin.</div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="objectif" class="form-label">Objectif de la mission</label>
                        <textarea class="form-control" id="objectif" name="objectif" rows="4"
                                  maxlength="2000" required><?= e($valeurs['objectif']) ?></textarea>
                        <div class="form-text">Ex. : rendez-vous client, salon professionnel, formation...</div>
                        <div class="invalid-feedback">Veuillez décrire l'objectif de la mission.</div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                        <a href="<?= e(url('employe/missions.php')) ?>" class="btn btn-outline-secondary">Annuler</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
