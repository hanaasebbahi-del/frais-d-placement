<?php
/**
 * auth/register.php
 * Inscription d'un nouvel utilisateur.
 * Le rôle est TOUJOURS "employe" : il n'est jamais lu depuis le formulaire,
 * sinon un visiteur pourrait se déclarer administrateur.
 */
require_once __DIR__ . '/../includes/auth.php';

if (utilisateur_courant() !== null) {
    rediriger('index.php');
}

$erreurs = [];
$nom     = '';
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $nom          = trim($_POST['nom'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';
    $confirmation = $_POST['confirmation'] ?? '';

    // --- Validation des champs côté serveur ---
    if ($nom === '' || mb_strlen($nom) > 100) {
        $erreurs[] = 'Le nom est obligatoire (100 caractères maximum).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $erreurs[] = 'L\'adresse email n\'est pas valide.';
    }
    if (mb_strlen($mot_de_passe) < 8) {
        $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    }
    if ($mot_de_passe !== $confirmation) {
        $erreurs[] = 'La confirmation ne correspond pas au mot de passe.';
    }

    // --- Vérification que l'email n'est pas déjà utilisé ---
    if (empty($erreurs)) {
        $requete = $pdo->prepare('SELECT id FROM utilisateurs WHERE email = :email');
        $requete->execute([':email' => $email]);
        if ($requete->fetch()) {
            $erreurs[] = 'Cette adresse email est déjà utilisée.';
        }
    }

    // --- Création du compte ---
    if (empty($erreurs)) {
        try {
            $insertion = $pdo->prepare(
                'INSERT INTO utilisateurs (nom, email, mot_de_passe, role)
                 VALUES (:nom, :email, :hash, :role)'
            );
            $insertion->execute([
                ':nom'   => $nom,
                ':email' => $email,
                // On ne stocke JAMAIS le mot de passe en clair : seulement son hash
                ':hash'  => password_hash($mot_de_passe, PASSWORD_DEFAULT),
                ':role'  => 'employe',
            ]);

            definir_message('success', 'Compte créé avec succès. Vous pouvez maintenant vous connecter.');
            rediriger('auth/login.php');
        } catch (PDOException $ex) {
            // Code 23000 = violation de contrainte (email créé entre-temps par quelqu'un d'autre)
            $erreurs[] = ($ex->getCode() === '23000')
                ? 'Cette adresse email est déjà utilisée.'
                : 'Une erreur est survenue, veuillez réessayer.';
        }
    }
}

$titre_page = 'Inscription';
require __DIR__ . '/../includes/header.php';
?>

<div class="formulaire-centre">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <div class="auth-emblem"><i class="bi bi-person-plus-fill"></i></div>
            <h1 class="h3 mb-1 text-center">Créer un compte</h1>
            <p class="text-center text-muted mb-4">Rejoignez votre équipe en quelques secondes</p>

            <?php foreach ($erreurs as $erreur): ?>
                <div class="alert alert-danger"><?= e($erreur) ?></div>
            <?php endforeach; ?>

            <form method="post" class="needs-validation" novalidate>
                <?= csrf_champ() ?>

                <div class="mb-3">
                    <label for="nom" class="form-label">Nom complet</label>
                    <input type="text" class="form-control" id="nom" name="nom"
                           value="<?= e($nom) ?>" maxlength="100" required autofocus>
                    <div class="invalid-feedback">Le nom est obligatoire.</div>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label">Adresse email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= e($email) ?>" maxlength="150" required>
                    <div class="invalid-feedback">Veuillez saisir une adresse email valide.</div>
                </div>

                <div class="mb-3">
                    <label for="mot_de_passe" class="form-label">Mot de passe</label>
                    <input type="password" class="form-control" id="mot_de_passe"
                           name="mot_de_passe" minlength="8" required>
                    <div class="form-text">8 caractères minimum.</div>
                    <div class="invalid-feedback">Le mot de passe doit contenir au moins 8 caractères.</div>
                </div>

                <div class="mb-3">
                    <label for="confirmation" class="form-label">Confirmer le mot de passe</label>
                    <input type="password" class="form-control" id="confirmation"
                           name="confirmation" minlength="8" required>
                    <div class="invalid-feedback">Veuillez confirmer le mot de passe.</div>
                </div>

                <button type="submit" class="btn btn-primary w-100">S'inscrire</button>
            </form>

            <p class="text-center mt-3 mb-0">
                Déjà inscrit ?
                <a href="<?= e(url('auth/login.php')) ?>">Se connecter</a>
            </p>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>