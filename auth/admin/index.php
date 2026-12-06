<?php
/**
 * admin/index.php
 * Tableau de bord de l'administrateur : vue d'ensemble de l'application
 * (utilisateurs par rôle, frais par statut, alertes de configuration).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_admin.php';

$utilisateur = exiger_role(['admin']);   // seuls les administrateurs entrent ici

// --- Nombre d'utilisateurs pour chaque rôle ---
$nb_par_role = array_fill_keys(ROLES_VALIDES, 0);   // valeurs par défaut : 0
$lignes = $pdo->query('SELECT role, COUNT(*) AS nombre FROM utilisateurs GROUP BY role')->fetchAll();
foreach ($lignes as $ligne) {
    $nb_par_role[$ligne['role']] = (int) $ligne['nombre'];
}

// --- Employés sans manager : leurs frais ne peuvent être validés par personne ---
$nb_sans_manager = (int) $pdo->query(
    "SELECT COUNT(*) FROM utilisateurs WHERE role = 'employe' AND id_manager IS NULL"
)->fetchColumn();

// --- Compteurs généraux ---
$nb_missions   = (int) $pdo->query('SELECT COUNT(*) FROM missions')->fetchColumn();
$nb_categories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();

// --- Nombre et total des frais pour chaque statut (toute l'entreprise) ---
$stats = [];
foreach (STATUTS as $code => $info) {
    $stats[$code] = ['nombre' => 0, 'total' => 0];
}
$lignes = $pdo->query(
    'SELECT statut, COUNT(*) AS nombre, SUM(montant) AS total FROM frais GROUP BY statut'
)->fetchAll();
foreach ($lignes as $ligne) {
    $stats[$ligne['statut']] = ['nombre' => (int) $ligne['nombre'], 'total' => (float) $ligne['total']];
}

$titre_page = 'Tableau de bord';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page">Bonjour <?= e($utilisateur['nom']) ?></h1>

<?php if ($nb_sans_manager > 0): ?>
    <div class="alert alert-warning">
        <strong><?= $nb_sans_manager ?></strong> employé(s) n'ont pas de manager : leurs frais ne
        peuvent être traités par personne.
        <a href="<?= e(url('admin/utilisateurs.php?role=employe')) ?>" class="alert-link">Affecter un manager</a>
    </div>
<?php endif; ?>

<!-- Utilisateurs par rôle -->
<h2 class="h5 mb-3">Utilisateurs</h2>
<div class="row g-3 mb-4">
    <?php foreach (ROLES_VALIDES as $role): ?>
        <div class="col-6 col-lg-3">
            <a href="<?= e(url('admin/utilisateurs.php?role=' . $role)) ?>" class="text-decoration-none text-dark">
                <div class="card carte-stat h-100">
                    <div class="card-body">
                        <div class="text-muted small"><?= e(libelle_role($role)) ?>s</div>
                        <div class="fs-3 fw-bold"><?= $nb_par_role[$role] ?></div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
    <div class="col-6 col-lg-3">
        <a href="<?= e(url('admin/categories.php')) ?>" class="text-decoration-none text-dark">
            <div class="card carte-stat h-100">
                <div class="card-body">
                    <div class="text-muted small">Catégories de frais</div>
                    <div class="fs-3 fw-bold"><?= $nb_categories ?></div>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Frais de toute l'entreprise par statut -->
<h2 class="h5 mb-3">Frais de l'entreprise (<?= $nb_missions ?> missions)</h2>
<div class="row g-3 mb-4">
    <?php foreach (STATUTS as $code => $info): ?>
        <div class="col-6 col-lg-3">
            <div class="card border-start border-4 border-<?= e($info['classe']) ?> h-100">
                <div class="card-body">
                    <span class="carte-icone <?= e($info['ico']) ?>"><i class="bi <?= e($info['icone']) ?>"></i></span>
                    <div class="text-muted small"><?= e($info['libelle']) ?></div>
                    <div class="fs-4 fw-bold"><?= e(formater_montant($stats[$code]['total'])) ?></div>
                    <div class="small"><?= (int) $stats[$code]['nombre'] ?> frais</div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Actions rapides -->
<div class="d-flex flex-wrap gap-2">
    <a href="<?= e(url('admin/utilisateur_form.php')) ?>" class="btn btn-primary">Créer un utilisateur</a>
    <a href="<?= e(url('admin/utilisateurs.php')) ?>" class="btn btn-outline-secondary">Gérer les utilisateurs</a>
    <a href="<?= e(url('admin/categories.php')) ?>" class="btn btn-outline-secondary">Gérer les catégories</a>
    <a href="<?= e(url('admin/rapports.php')) ?>" class="btn btn-outline-secondary">Rapports</a>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>