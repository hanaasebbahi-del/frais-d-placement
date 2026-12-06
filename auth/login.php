<?php
/**
 * auth/login.php
 * Page de connexion : vérifie l'email et le mot de passe, puis ouvre la session.
 */
require_once __DIR__ . '/../includes/auth.php';

// Un utilisateur déjà connecté n'a rien à faire ici : retour à son tableau de bord
if (utilisateur_courant() !== null) {
    rediriger('index.php');
}

$erreurs = [];   // liste des messages d'erreur à afficher
$email   = '';   // pour réafficher l'email saisi en cas d'erreur

// --- Traitement du formulaire (méthode POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();   // refuse la requête si le jeton CSRF est invalide

    $email        = trim($_POST['email'] ?? '');
    $mot_de_passe = $_POST['mot_de_passe'] ?? '';

    if ($email === '' || $mot_de_passe === '') {
        $erreurs[] = 'Veuillez saisir votre email et votre mot de passe.';
    } else {
        // Requête préparée : l'email n'est jamais concaténé dans le SQL
        $requete = $pdo->prepare(
            'SELECT id, nom, mot_de_passe FROM utilisateurs WHERE email = :email'
        );
        $requete->execute([':email' => $email]);
        $compte = $requete->fetch();

        // password_verify compare le mot de passe saisi avec le hash stocké en base
        if ($compte && password_verify($mot_de_passe, $compte['mot_de_passe'])) {

            // Si l'algorithme de hachage par défaut a évolué, on met le hash à jour
            if (password_needs_rehash($compte['mot_de_passe'], PASSWORD_DEFAULT)) {
                $maj = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = :hash WHERE id = :id');
                $maj->execute([
                    ':hash' => password_hash($mot_de_passe, PASSWORD_DEFAULT),
                    ':id'   => $compte['id'],
                ]);
            }

            connecter_utilisateur($compte);   // régénère l'id de session et mémorise l'utilisateur
            unset($_SESSION['csrf_token']);   // nouveau jeton CSRF pour la nouvelle session

            definir_message('success', 'Bienvenue ' . $compte['nom'] . ' !');
            rediriger('index.php');           // index.php redirige selon le rôle
        } else {
            // Message volontairement vague : on ne révèle pas si l'email existe
            $erreurs[] = 'Email ou mot de passe incorrect.';
        }
    }
}

$titre_page = 'Connexion';
require __DIR__ . '/../includes/header.php';
?>

<div class="formulaire-centre">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <div class="auth-emblem"><i class="bi bi-shield-lock-fill"></i></div>
            <h1 class="h3 mb-1 text-center">Connexion</h1>
            <p class="text-center text-muted mb-4">Accédez à vos notes de frais</p>

            <?php // Affichage des erreurs de validation ?>
            <?php foreach ($erreurs as $erreur): ?>
                <div class="alert alert-danger"><?= e($erreur) ?></div>
            <?php endforeach; ?>

            <form method="post" class="needs-validation" novalidate>
                <?= csrf_champ() ?>

                <div class="mb-3">
                    <label for="email" class="form-label">Adresse email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= e($email) ?>" required autofocus>
                    <div class="invalid-feedback">Veuillez saisir une adresse email valide.</div>
                </div>

                <div class="mb-3">
                    <label for="mot_de_passe" class="form-label">Mot de passe</label>
                    <input type="password" class="form-control" id="mot_de_passe" name="mot_de_passe"
                           required>
                    <div class="invalid-feedback">Veuillez saisir votre mot de passe.</div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Se connecter</button>
            </form>
        </div>
    </div>
</div>

<?php
require __DIR__ . '/../includes/footer.php';