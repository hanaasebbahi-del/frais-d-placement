<?php
/**
 * admin/utilisateurs.php
 * Liste des utilisateurs (recherche + filtre par rôle) et suppression.
 * La création et la modification (y compris changement de rôle et affectation
 * du manager) se font dans utilisateur_form.php.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_admin.php';

$admin    = exiger_role(['admin']);
$id_admin = (int) $admin['id'];

/* ==================================================================
 * SUPPRESSION D'UN UTILISATEUR (formulaire POST protégé par CSRF)
 * ================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $id_cible = (int) ($_POST['id_utilisateur'] ?? 0);
    $cible    = recuperer_utilisateur($pdo, $id_cible);

    if ($cible === null) {
        definir_message('danger', 'Utilisateur introuvable.');
    } elseif ($id_cible === $id_admin) {
        // On ne peut pas supprimer son propre compte : cela garantit aussi
        // qu'il reste toujours au moins un administrateur.
        definir_message('danger', 'Vous ne pouvez pas supprimer votre propre compte.');
    } else {
        try {
            // On note les fichiers à effacer AVANT la suppression
            // (missions, frais et justificatifs de l'utilisateur disparaissent en cascade)
            $fichiers = fichiers_utilisateur($pdo, $id_cible);

            $suppression = $pdo->prepare('DELETE FROM utilisateurs WHERE id = :id');
            $suppression->execute([':id' => $id_cible]);

            if ($suppression->rowCount() === 1) {
                supprimer_fichiers($fichiers);   // on nettoie le disque
                definir_message('success', 'L\'utilisateur « ' . $cible['nom'] . ' » a été supprimé.');
            }
        } catch (PDOException $ex) {
            definir_message('danger', 'La suppression a échoué, veuillez réessayer.');
        }
    }
    rediriger('admin/utilisateurs.php');   // évite le renvoi du formulaire au rafraîchissement
}

/* ==================================================================
 * FILTRES (paramètres GET) : rôle et recherche par nom / email
 * ================================================================== */
$filtre_role = $_GET['role'] ?? '';
if (!is_string($filtre_role) || !in_array($filtre_role, ROLES_VALIDES, true)) {
    $filtre_role = '';   // valeur inconnue : on ignore le filtre
}
$recherche = trim((string) ($_GET['q'] ?? ''));

// Seules des conditions FIXES sont assemblées ; les valeurs passent par des paramètres liés
$conditions = ['1 = 1'];
$parametres = [];

if ($filtre_role !== '') {
    $conditions[] = 'u.role = :role';
    $parametres[':role'] = $filtre_role;
}
if ($recherche !== '') {
    // Deux paramètres distincts : un même nom ne peut pas être réutilisé (émulation désactivée)
    $conditions[] = '(u.nom LIKE :q_nom OR u.email LIKE :q_email)';
    $parametres[':q_nom']   = '%' . $recherche . '%';
    $parametres[':q_email'] = '%' . $recherche . '%';
}

$requete = $pdo->prepare(
    'SELECT u.id, u.nom, u.email, u.role, u.date_creation,
            mg.nom AS nom_manager,
            (SELECT COUNT(*) FROM utilisateurs e WHERE e.id_manager = u.id) AS nb_equipe
     FROM utilisateurs u
     LEFT JOIN utilisateurs mg ON mg.id = u.id_manager
     WHERE ' . implode(' AND ', $conditions) . "
     ORDER BY FIELD(u.role, 'admin', 'manager', 'employe'), u.nom"
);
$requete->execute($parametres);
$utilisateurs = $requete->fetchAll();

$titre_page = 'Utilisateurs';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="titre-page mb-0">Utilisateurs</h1>
    <a href="<?= e(url('admin/utilisateur_form.php')) ?>" class="btn btn-primary">Nouvel utilisateur</a>
</div>

<!-- Filtres -->
<form method="get" class="card card-body shadow-sm mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="q" class="form-label mb-1">Recherche (nom ou email)</label>
            <input type="text" class="form-control" id="q" name="q" value="<?= e($recherche) ?>">
        </div>
        <div class="col-md-4">
            <label for="role" class="form-label mb-1">Rôle</label>
            <select class="form-select" id="role" name="role">
                <option value="">Tous les rôles</option>
                <?php foreach (ROLES_VALIDES as $role): ?>
                    <option value="<?= e($role) ?>" <?= $filtre_role === $role ? 'selected' : '' ?>>
                        <?= e(libelle_role($role)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-secondary flex-fill">Filtrer</button>
            <a href="<?= e(url('admin/utilisateurs.php')) ?>" class="btn btn-outline-secondary">Réinit.</a>
        </div>
    </div>
</form>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Nom</th><th>Email</th><th>Rôle</th><th>Manager / équipe</th>
                    <th>Inscrit le</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($utilisateurs)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Aucun utilisateur ne correspond à votre recherche.</td></tr>
            <?php endif; ?>

            <?php foreach ($utilisateurs as $u): ?>
                <tr>
                    <td class="fw-semibold">
                        <?= e($u['nom']) ?>
                        <?php if ((int) $u['id'] === $id_admin): ?>
                            <span class="badge text-bg-info">Vous</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e($u['email']) ?></td>
                    <td><?= e(libelle_role($u['role'])) ?></td>
                    <td>
                        <?php if ($u['role'] === 'employe'): ?>
                            <?= $u['nom_manager'] !== null
                                ? e($u['nom_manager'])
                                : '<span class="badge text-bg-warning">Aucun manager</span>' ?>
                        <?php elseif ($u['role'] === 'manager'): ?>
                            <?= (int) $u['nb_equipe'] ?> employé(s)
                        <?php else: ?>
                            <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e(formater_date($u['date_creation'])) ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= e(url('admin/utilisateur_form.php?id=' . (int) $u['id'])) ?>">Modifier</a>

                        <?php // Pas de bouton de suppression pour son propre compte ?>
                        <?php if ((int) $u['id'] !== $id_admin): ?>
                            <form method="post" class="d-inline"
                                  data-confirm="Supprimer définitivement <?= e($u['nom']) ?> ? Ses missions, ses frais et ses justificatifs seront aussi supprimés.">
                                <?= csrf_champ() ?>
                                <input type="hidden" name="id_utilisateur" value="<?= (int) $u['id'] ?>">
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

<?php require __DIR__ . '/../includes/footer.php'; ?>