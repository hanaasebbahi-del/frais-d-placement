<?php
/**
 * admin/utilisateur_form.php
 * Création (sans paramètre) ou modification (?id=...) d'un utilisateur :
 * nom, email, mot de passe, rôle, et manager affecté (pour un employé).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_admin.php';

$admin    = exiger_role(['admin']);
$id_admin = (int) $admin['id'];

$id_modif     = (int) ($_GET['id'] ?? 0);
$mode_edition = $id_modif > 0;
$est_moi      = $mode_edition && $id_modif === $id_admin;   // l'admin modifie son propre compte

// En modification : on charge l'utilisateur
$cible = null;
if ($mode_edition) {
    $cible = recuperer_utilisateur($pdo, $id_modif);
    if ($cible === null) {
        definir_message('danger', 'Utilisateur introuvable.');
        rediriger('admin/utilisateurs.php');
    }
}

// Managers disponibles pour l'affectation
$managers     = liste_managers($pdo);
$ids_managers = array_map('intval', array_column($managers, 'id'));

// Valeurs affichées dans le formulaire
$valeurs = [
    'nom'        => $cible['nom']        ?? '',
    'email'      => $cible['email']      ?? '',
    'role'       => $cible['role']       ?? 'employe',
    'id_manager' => (int) ($cible['id_manager'] ?? 0),
];

$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $valeurs['nom']        = trim($_POST['nom'] ?? '');
    $valeurs['email']      = trim($_POST['email'] ?? '');
    $valeurs['role']       = $_POST['role'] ?? '';
    $valeurs['id_manager'] = (int) ($_POST['id_manager'] ?? 0);
    $mot_de_passe          = $_POST['mot_de_passe'] ?? '';

    // Un admin ne peut pas changer son propre rôle (il se retirerait ses droits) :
    // on ignore la valeur reçue et on garde le rôle actuel.
    if ($est_moi) {
        $valeurs['role'] = $cible['role'];
    }

    // --- Validation côté serveur ---
    if ($valeurs['nom'] === '' || mb_strlen($valeurs['nom']) > 100) {
        $erreurs[] = 'Le nom est obligatoire (100 caractères maximum).';
    }
    if (!filter_var($valeurs['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($valeurs['email']) > 150) {
        $erreurs[] = 'L\'adresse email n\'est pas valide.';
    }
    // Le rôle doit être un des trois rôles connus (on ne fait pas confiance au formulaire)
    if (!is_string($valeurs['role']) || !in_array($valeurs['role'], ROLES_VALIDES, true)) {
        $erreurs[] = 'Le rôle choisi n\'est pas valide.';
        $valeurs['role'] = 'employe';
    }
    // Mot de passe : obligatoire à la création, facultatif en modification (vide = inchangé)
    if (!$mode_edition && $mot_de_passe === '') {
        $erreurs[] = 'Le mot de passe est obligatoire pour un nouvel utilisateur.';
    } elseif ($mot_de_passe !== '' && mb_strlen($mot_de_passe) < 8) {
        $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    }

    // Le manager n'a de sens que pour un employé, et doit être un vrai manager
    if ($valeurs['role'] === 'employe') {
        if ($valeurs['id_manager'] > 0 && !in_array($valeurs['id_manager'], $ids_managers, true)) {
            $erreurs[] = 'Le manager choisi n\'est pas valide.';
        }
    } else {
        $valeurs['id_manager'] = 0;   // admin et manager n'ont pas de manager
    }

    // L'email doit rester unique : on exclut le compte modifié de la recherche
    if (empty($erreurs)) {
        $requete = $pdo->prepare('SELECT id FROM utilisateurs WHERE email = :email AND id <> :id');
        $requete->execute([':email' => $valeurs['email'], ':id' => $id_modif]);   // 0 à la création
        if ($requete->fetch()) {
            $erreurs[] = 'Cette adresse email est déjà utilisée par un autre compte.';
        }
    }

    /* --------------------------------------------------------------
     * Enregistrement (transaction : tout ou rien)
     * -------------------------------------------------------------- */
    if (empty($erreurs)) {
        // 0 => NULL en base (pas de manager)
        $manager_sql = $valeurs['id_manager'] > 0 ? $valeurs['id_manager'] : null;

        try {
            $pdo->beginTransaction();

            if ($mode_edition) {
                // Le mot de passe n'est modifié que s'il a été saisi
                $sql = 'UPDATE utilisateurs
                        SET nom = :nom, email = :email, role = :role, id_manager = :manager';
                $parametres = [
                    ':nom'     => $valeurs['nom'],
                    ':email'   => $valeurs['email'],
                    ':role'    => $valeurs['role'],
                    ':manager' => $manager_sql,
                    ':id'      => $id_modif,
                ];
                if ($mot_de_passe !== '') {
                    $sql .= ', mot_de_passe = :hash';
                    $parametres[':hash'] = password_hash($mot_de_passe, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id = :id';
                $pdo->prepare($sql)->execute($parametres);

                // Si cet utilisateur n'est plus manager, ses employés perdent leur manager
                // (sinon ils resteraient rattachés à quelqu'un qui ne peut plus valider)
                if ($cible['role'] === 'manager' && $valeurs['role'] !== 'manager') {
                    $liberation = $pdo->prepare(
                        'UPDATE utilisateurs SET id_manager = NULL WHERE id_manager = :id'
                    );
                    $liberation->execute([':id' => $id_modif]);
                }

                $message = 'L\'utilisateur a été modifié.';
            } else {
                $insertion = $pdo->prepare(
                    'INSERT INTO utilisateurs (nom, email, mot_de_passe, role, id_manager)
                     VALUES (:nom, :email, :hash, :role, :manager)'
                );
                $insertion->execute([
                    ':nom'     => $valeurs['nom'],
                    ':email'   => $valeurs['email'],
                    ':hash'    => password_hash($mot_de_passe, PASSWORD_DEFAULT),   // jamais en clair
                    ':role'    => $valeurs['role'],
                    ':manager' => $manager_sql,
                ]);
                $message = 'L\'utilisateur a été créé.';
            }

            $pdo->commit();
            definir_message('success', $message);
            rediriger('admin/utilisateurs.php');

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // 23000 = violation de contrainte (email déjà pris entre-temps)
            $erreurs[] = ($ex->getCode() === '23000')
                ? 'Cette adresse email est déjà utilisée par un autre compte.'
                : 'Une erreur est survenue, veuillez réessayer.';
        }
    }
}

$titre_page = $mode_edition ? 'Modifier l\'utilisateur' : 'Nouvel utilisateur';
// Petit script qui affiche le choix du manager seulement pour le rôle "employé"
$scripts_supplementaires = [url('assets/js/utilisateur_form.js')];
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page"><?= e($titre_page) ?></h1>

<div class="card shadow-sm">
    <div class="card-body">

        <?php foreach ($erreurs as $erreur): ?>
            <div class="alert alert-danger"><?= e($erreur) ?></div>
        <?php endforeach; ?>

        <form method="post" class="needs-validation" novalidate>
            <?= csrf_champ() ?>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="nom" class="form-label">Nom complet</label>
                    <input type="text" class="form-control" id="nom" name="nom"
                           value="<?= e($valeurs['nom']) ?>" maxlength="100" required>
                    <div class="invalid-feedback">Le nom est obligatoire.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="email" class="form-label">Adresse email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= e($valeurs['email']) ?>" maxlength="150" required>
                    <div class="invalid-feedback">Veuillez saisir une adresse email valide.</div>
                </div>
            </div>

            <div class="mb-3">
                <label for="mot_de_passe" class="form-label">
                    <?= $mode_edition ? 'Nouveau mot de passe (facultatif)' : 'Mot de passe' ?>
                </label>
                <input type="password" class="form-control" id="mot_de_passe" name="mot_de_passe"
                       minlength="8" autocomplete="new-password" <?= $mode_edition ? '' : 'required' ?>>
                <div class="form-text">
                    8 caractères minimum.
                    <?= $mode_edition ? 'Laissez vide pour conserver le mot de passe actuel.' : '' ?>
                </div>
                <div class="invalid-feedback">Au moins 8 caractères.</div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="role" class="form-label">Rôle</label>
                    <?php // Un admin ne peut pas modifier son propre rôle : le champ est désactivé ?>
                    <select class="form-select" id="role" name="role" required <?= $est_moi ? 'disabled' : '' ?>>
                        <?php foreach (ROLES_VALIDES as $role): ?>
                            <option value="<?= e($role) ?>" <?= $valeurs['role'] === $role ? 'selected' : '' ?>>
                                <?= e(libelle_role($role)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($est_moi): ?>
                        <div class="form-text">Vous ne pouvez pas modifier votre propre rôle.</div>
                    <?php endif; ?>
                </div>

                <?php // Affiché seulement si le rôle choisi est "employé" (géré par utilisateur_form.js) ?>
                <div class="col-md-6 mb-3" id="bloc_manager">
                    <label for="id_manager" class="form-label">Manager affecté</label>
                    <select class="form-select" id="id_manager" name="id_manager">
                        <option value="0">-- Aucun manager --</option>
                        <?php foreach ($managers as $m): ?>
                            <option value="<?= (int) $m['id'] ?>"
                                <?= $valeurs['id_manager'] === (int) $m['id'] ? 'selected' : '' ?>>
                                <?= e($m['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Ce manager validera les frais de l'employé.</div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">
                <?= $mode_edition ? 'Enregistrer les modifications' : 'Créer l\'utilisateur' ?>
            </button>
            <a href="<?= e(url('admin/utilisateurs.php')) ?>" class="btn btn-outline-secondary">Annuler</a>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>