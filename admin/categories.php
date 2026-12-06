<?php
/**
 * admin/categories.php
 * Gestion des catégories de frais : liste, ajout, modification, suppression.
 * Tout se fait sur une seule page :
 *  - le formulaire du haut sert à ajouter, ou à modifier si on arrive avec ?modifier=ID
 *  - la suppression est refusée si la catégorie est utilisée par des frais
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_admin.php';

$admin = exiger_role(['admin']);

$erreurs    = [];
$id_edition = (int) ($_GET['modifier'] ?? 0);   // 0 = mode ajout
$valeurs    = ['nom' => '', 'description' => ''];

// Mode modification : on charge la catégorie à modifier
if ($id_edition > 0) {
    $requete = $pdo->prepare('SELECT id, nom, description FROM categories WHERE id = :id');
    $requete->execute([':id' => $id_edition]);
    $categorie = $requete->fetch();

    if (!$categorie) {
        definir_message('danger', 'Catégorie introuvable.');
        rediriger('admin/categories.php');
    }
    $valeurs = ['nom' => $categorie['nom'], 'description' => (string) $categorie['description']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $action = $_POST['action'] ?? '';

    /* ==============================================================
     * SUPPRESSION
     * ============================================================== */
    if ($action === 'supprimer') {
        $id_categorie = (int) ($_POST['id_categorie'] ?? 0);

        // On compte les frais qui utilisent cette catégorie
        $requete = $pdo->prepare('SELECT COUNT(*) FROM frais WHERE id_categorie = :id');
        $requete->execute([':id' => $id_categorie]);

        if ((int) $requete->fetchColumn() > 0) {
            definir_message('danger', 'Cette catégorie est utilisée par des frais : elle ne peut pas être supprimée.');
        } else {
            try {
                $suppression = $pdo->prepare('DELETE FROM categories WHERE id = :id');
                $suppression->execute([':id' => $id_categorie]);

                definir_message(
                    $suppression->rowCount() === 1 ? 'success' : 'danger',
                    $suppression->rowCount() === 1 ? 'La catégorie a été supprimée.' : 'Catégorie introuvable.'
                );
            } catch (PDOException $ex) {
                // Filet de sécurité : la clé étrangère (RESTRICT) refuse aussi la suppression
                definir_message('danger', 'Cette catégorie est utilisée par des frais : elle ne peut pas être supprimée.');
            }
        }
        rediriger('admin/categories.php');
    }

    /* ==============================================================
     * AJOUT ou MODIFICATION
     * ============================================================== */
    if ($action === 'ajouter' || $action === 'modifier') {
        $id_cible = ($action === 'modifier') ? (int) ($_POST['id_categorie'] ?? 0) : 0;
        $id_edition = $id_cible;   // en cas d'erreur, on réaffiche le formulaire dans le bon mode

        $valeurs = [
            'nom'         => trim($_POST['nom'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
        ];

        // --- Validation côté serveur ---
        if ($valeurs['nom'] === '' || mb_strlen($valeurs['nom']) > 80) {
            $erreurs[] = 'Le nom est obligatoire (80 caractères maximum).';
        }
        if (mb_strlen($valeurs['description']) > 255) {
            $erreurs[] = 'La description ne doit pas dépasser 255 caractères.';
        }

        // En modification, la catégorie doit exister
        if ($action === 'modifier' && empty($erreurs)) {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE id = :id');
            $requete->execute([':id' => $id_cible]);
            if ((int) $requete->fetchColumn() === 0) {
                definir_message('danger', 'Catégorie introuvable.');
                rediriger('admin/categories.php');
            }
        }

        // Le nom doit rester unique (on exclut la catégorie modifiée)
        if (empty($erreurs)) {
            $requete = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE nom = :nom AND id <> :id');
            $requete->execute([':nom' => $valeurs['nom'], ':id' => $id_cible]);
            if ((int) $requete->fetchColumn() > 0) {
                $erreurs[] = 'Une catégorie porte déjà ce nom.';
            }
        }

        if (empty($erreurs)) {
            // Une description vide est enregistrée comme NULL
            $description = ($valeurs['description'] === '') ? null : $valeurs['description'];

            try {
                if ($action === 'modifier') {
                    $requete = $pdo->prepare(
                        'UPDATE categories SET nom = :nom, description = :description WHERE id = :id'
                    );
                    $requete->execute([
                        ':nom' => $valeurs['nom'], ':description' => $description, ':id' => $id_cible,
                    ]);
                    definir_message('success', 'La catégorie a été modifiée.');
                } else {
                    $requete = $pdo->prepare(
                        'INSERT INTO categories (nom, description) VALUES (:nom, :description)'
                    );
                    $requete->execute([':nom' => $valeurs['nom'], ':description' => $description]);
                    definir_message('success', 'La catégorie a été ajoutée.');
                }
                rediriger('admin/categories.php');
            } catch (PDOException $ex) {
                $erreurs[] = ($ex->getCode() === '23000')
                    ? 'Une catégorie porte déjà ce nom.'
                    : 'Une erreur est survenue, veuillez réessayer.';
            }
        }
    }
}

/* ==================================================================
 * LISTE DES CATÉGORIES avec le nombre de frais associés
 * ================================================================== */
$categories = $pdo->query(
    'SELECT c.id, c.nom, c.description, COUNT(f.id) AS nb_frais
     FROM categories c
     LEFT JOIN frais f ON f.id_categorie = c.id
     GROUP BY c.id, c.nom, c.description
     ORDER BY c.nom'
)->fetchAll();

$titre_page = 'Catégories';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page">Catégories de frais</h1>

<div class="row g-4">

    <!-- ===================== Formulaire d'ajout / de modification ===================== -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header">
                <?= $id_edition > 0 ? 'Modifier la catégorie' : 'Ajouter une catégorie' ?>
            </div>
            <div class="card-body">

                <?php foreach ($erreurs as $erreur): ?>
                    <div class="alert alert-danger"><?= e($erreur) ?></div>
                <?php endforeach; ?>

                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_champ() ?>
                    <input type="hidden" name="action" value="<?= $id_edition > 0 ? 'modifier' : 'ajouter' ?>">
                    <?php if ($id_edition > 0): ?>
                        <input type="hidden" name="id_categorie" value="<?= $id_edition ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="nom" class="form-label">Nom</label>
                        <input type="text" class="form-control" id="nom" name="nom"
                               value="<?= e($valeurs['nom']) ?>" maxlength="80" required>
                        <div class="invalid-feedback">Le nom est obligatoire.</div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Description (facultative)</label>
                        <input type="text" class="form-control" id="description" name="description"
                               value="<?= e($valeurs['description']) ?>" maxlength="255">
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <?= $id_edition > 0 ? 'Enregistrer' : 'Ajouter' ?>
                    </button>
                    <?php if ($id_edition > 0): ?>
                        <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-outline-secondary">Annuler</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- ===================== Liste ===================== -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr><th>Nom</th><th>Description</th><th class="text-center">Frais</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($categories)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">Aucune catégorie.</td></tr>
                    <?php endif; ?>

                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($c['nom']) ?></td>
                            <td><?= e($c['description'] ?? '') ?></td>
                            <td class="text-center"><?= (int) $c['nb_frais'] ?></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-secondary"
                                   href="<?= e(url('admin/categories.php?modifier=' . (int) $c['id'])) ?>">Modifier</a>

                                <?php if ((int) $c['nb_frais'] > 0): ?>
                                    <?php // Catégorie utilisée : suppression impossible (bouton désactivé) ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" disabled
                                            title="Catégorie utilisée par des frais">Supprimer</button>
                                <?php else: ?>
                                    <form method="post" class="d-inline"
                                          data-confirm="Supprimer la catégorie « <?= e($c['nom']) ?> » ?">
                                        <?= csrf_champ() ?>
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="id_categorie" value="<?= (int) $c['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>