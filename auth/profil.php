<?php
/**
 * auth/profil.php
 * Gestion du profil : modification du nom / de l'email, et changement de mot de passe.
 * Accessible à tout utilisateur connecté (quel que soit son rôle),
 * mais chacun ne peut modifier QUE son propre compte (id pris dans la session).
 */
require_once __DIR__ . '/../includes/auth.php';

$utilisateur = exiger_connexion();   // redirige vers la connexion si non connecté

$erreurs_profil = [];
$erreurs_mdp    = [];

// Valeurs affichées dans le formulaire (celles de la base par défaut)
$nom   = $utilisateur['nom'];
$email = $utilisateur['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    // Un champ caché "action" indique lequel des deux formulaires a été envoyé
    $action = $_POST['action'] ?? '';

    /* ============================================================
     * FORMULAIRE 1 : modification du nom et de l'email
     * ============================================================ */
    if ($action === 'profil') {
        $nom   = trim($_POST['nom'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($nom === '' || mb_strlen($nom) > 100) {
            $erreurs_profil[] = 'Le nom est obligatoire (100 caractères maximum).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            $erreurs_profil[] = 'L\'adresse email n\'est pas valide.';
        }

        // L'email doit rester unique : on exclut notre propre compte de la recherche
        if (empty($erreurs_profil)) {
            $requete = $pdo->prepare(
                'SELECT id FROM utilisateurs WHERE email = :email AND id <> :id'
            );
            $requete->execute([':email' => $email, ':id' => $utilisateur['id']]);
            if ($requete->fetch()) {
                $erreurs_profil[] = 'Cette adresse email est déjà utilisée par un autre compte.';
            }
        }

        if (empty($erreurs_profil)) {
            try {
                $maj = $pdo->prepare(
                    'UPDATE utilisateurs SET nom = :nom, email = :email WHERE id = :id'
                );
                $maj->execute([
                    ':nom'   => $nom,
                    ':email' => $email,
                    ':id'    => $utilisateur['id'],
                ]);
                definir_message('success', 'Votre profil a été mis à jour.');
                rediriger('auth/profil.php');
            } catch (PDOException $ex) {
                $erreurs_profil[] = ($ex->getCode() === '23000')
                    ? 'Cette adresse email est déjà utilisée par un autre compte.'
                    : 'Une erreur est survenue, veuillez réessayer.';
            }
        }
    }

    /* ============================================================
     * FORMULAIRE 2 : changement de mot de passe
     * ============================================================ */
    if ($action === 'mot_de_passe') {
        $actuel       = $_POST['mot_de_passe_actuel'] ?? '';
        $nouveau      = $_POST['nouveau_mot_de_passe'] ?? '';
        $confirmation = $_POST['confirmation'] ?? '';

        // On relit le hash actuel en base (il n'est pas stocké dans la session)
        $requete = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = :id');
        $requete->execute([':id' => $utilisateur['id']]);
        $hash_actuel = (string) $requete->fetchColumn();

        // L'ancien mot de passe est exigé : protège si quelqu'un utilise une session ouverte
        if (!password_verify($actuel, $hash_actuel)) {
            $erreurs_mdp[] = 'Le mot de passe actuel est incorrect.';
        }
        if (mb_strlen($nouveau) < 8) {
            $erreurs_mdp[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        }
        if ($nouveau !== $confirmation) {
            $erreurs_mdp[] = 'La confirmation ne correspond pas au nouveau mot de passe.';
        }

        if (empty($erreurs_mdp)) {
            $maj = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = :hash WHERE id = :id');
            $maj->execute([
                ':hash' => password_hash($nouveau, PASSWORD_DEFAULT),
                ':id'   => $utilisateur['id'],
            ]);

            // Après un changement de mot de passe, on renouvelle l'identifiant de session
            session_regenerate_id(true);

            definir_message('success', 'Votre mot de passe a été modifié.');
            rediriger('auth/profil.php');
        }
    }
}

$titre_page = 'Mon profil';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page">Mon profil</h1>

<div class="row g-4">

    <!-- ===================== Informations personnelles ===================== -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header">Informations personnelles</div>
            <div class="card-body">

                <?php foreach ($erreurs_profil as $erreur): ?>
                    <div class="alert alert-danger"><?= e($erreur) ?></div>
                <?php endforeach; ?>

                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_champ() ?>
                    <input type="hidden" name="action" value="profil">

                    <div class="mb-3">
                        <label for="nom" class="form-label">Nom complet</label>
                        <input type="text" class="form-control" id="nom" name="nom"
                               value="<?= e($nom) ?>" maxlength="100" required>
                        <div class="invalid-feedback">Le nom est obligatoire.</div>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Adresse email</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?= e($email) ?>" maxlength="150" required>
                        <div class="invalid-feedback">Veuillez saisir une adresse email valide.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Rôle</label>
                        <?php // Le rôle est affiché mais non modifiable (seul l'admin peut le changer) ?>
                        <input type="text" class="form-control" disabled
                               value="<?= e(libelle_role($utilisateur['role'])) ?>">
                    </div>

                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </form>
            </div>
        </div>
    </div>

    <!-- ===================== Changement de mot de passe ===================== -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header">Changer le mot de passe</div>
            <div class="card-body">

                <?php foreach ($erreurs_mdp as $erreur): ?>
                    <div class="alert alert-danger"><?= e($erreur) ?></div>
                <?php endforeach; ?>

                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_champ() ?>
                    <input type="hidden" name="action" value="mot_de_passe">

                    <div class="mb-3">
                        <label for="mot_de_passe_actuel" class="form-label">Mot de passe actuel</label>
                        <input type="password" class="form-control" id="mot_de_passe_actuel"
                               name="mot_de_passe_actuel" required>
                        <div class="invalid-feedback">Saisissez votre mot de passe actuel.</div>
                    </div>

                    <div class="mb-3">
                        <label for="nouveau_mot_de_passe" class="form-label">Nouveau mot de passe</label>
                        <input type="password" class="form-control" id="nouveau_mot_de_passe"
                               name="nouveau_mot_de_passe" minlength="8" required>
                        <div class="form-text">8 caractères minimum.</div>
                        <div class="invalid-feedback">Au moins 8 caractères.</div>
                    </div>

                    <div class="mb-3">
                        <label for="confirmation" class="form-label">Confirmer le nouveau mot de passe</label>
                        <input type="password" class="form-control" id="confirmation"
                               name="confirmation" minlength="8" required>
                        <div class="invalid-feedback">Veuillez confirmer le mot de passe.</div>
                    </div>

                    <button type="submit" class="btn btn-warning">Modifier le mot de passe</button>
                </form>
            </div>
        </div>
    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>