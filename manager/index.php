<?php
/**
 * manager/index.php
 * Tableau de bord du manager : synthèse des frais de son équipe par statut
 * et demandes les plus anciennes à traiter.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_manager.php';

$utilisateur = exiger_role(['manager']);   // seuls les managers entrent ici
$id_manager  = (int) $utilisateur['id'];

// --- Équipe du manager ---
$equipe = liste_equipe($pdo, $id_manager);

// --- Nombre et total des frais de l'équipe pour chaque statut ---
$stats = [];
foreach (STATUTS as $code => $info) {
    $stats[$code] = ['nombre' => 0, 'total' => 0];   // valeurs par défaut
}
$requete = $pdo->prepare(
    'SELECT f.statut, COUNT(*) AS nombre, SUM(f.montant) AS total
     FROM frais f
     JOIN missions m ON m.id = f.id_mission
     JOIN utilisateurs u ON u.id = m.id_utilisateur
     WHERE u.id_manager = :manager
     GROUP BY f.statut'
);
$requete->execute([':manager' => $id_manager]);
foreach ($requete->fetchAll() as $ligne) {
    $stats[$ligne['statut']] = ['nombre' => (int) $ligne['nombre'], 'total' => (float) $ligne['total']];
}

// --- Les 5 demandes en attente les plus anciennes (à traiter en priorité) ---
$requete = $pdo->prepare(
    "SELECT f.id, f.date_frais, f.montant, f.description,
            u.nom AS nom_employe, m.destination, c.nom AS categorie
     FROM frais f
     JOIN missions m ON m.id = f.id_mission
     JOIN utilisateurs u ON u.id = m.id_utilisateur
     JOIN categories c ON c.id = f.id_categorie
     WHERE u.id_manager = :manager AND f.statut = 'en_attente'
     ORDER BY f.date_creation ASC, f.id ASC
     LIMIT 5"
);
$requete->execute([':manager' => $id_manager]);
$a_traiter = $requete->fetchAll();

$titre_page = 'Tableau de bord';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page">Bonjour <?= e($utilisateur['nom']) ?></h1>

<?php if (empty($equipe)): ?>
    <div class="alert alert-warning">
        Aucun employé ne vous est encore affecté. L'administrateur doit vous rattacher des employés
        pour que vous puissiez traiter leurs frais.
    </div>
<?php else: ?>
    <p class="text-muted">
        Votre équipe : <strong><?= count($equipe) ?></strong> employé(s) -
        <?= e(implode(', ', array_column($equipe, 'nom'))) ?>
    </p>
<?php endif; ?>

<!-- Une carte par statut : nombre de frais et montant total de l'équipe -->
<div class="row g-3 mb-4">
    <?php foreach (STATUTS as $code => $info): ?>
        <div class="col-6 col-lg-3">
            <a href="<?= e(url('manager/frais_equipe.php?statut=' . $code)) ?>" class="text-decoration-none text-dark">
                <div class="card carte-stat border-start border-4 border-<?= e($info['classe']) ?> h-100">
                    <div class="card-body">
                        <span class="carte-icone <?= e($info['ico']) ?>"><i class="bi <?= e($info['icone']) ?>"></i></span>
                        <div class="text-muted small"><?= e($info['libelle']) ?></div>
                        <div class="fs-4 fw-bold"><?= e(formater_montant($stats[$code]['total'])) ?></div>
                        <div class="small"><?= (int) $stats[$code]['nombre'] ?> frais</div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<!-- Demandes à traiter -->
<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Demandes en attente de traitement</span>
        <a class="btn btn-sm btn-outline-secondary"
           href="<?= e(url('manager/frais_equipe.php?statut=en_attente')) ?>">Tout voir</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Employé</th><th>Date</th><th>Mission</th><th>Catégorie</th>
                    <th>Description</th><th class="text-end">Montant</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($a_traiter)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Aucune demande en attente.</td></tr>
            <?php endif; ?>
            <?php foreach ($a_traiter as $f): ?>
                <tr>
                    <td class="fw-semibold"><?= e($f['nom_employe']) ?></td>
                    <td><?= e(formater_date($f['date_frais'])) ?></td>
                    <td><?= e($f['destination']) ?></td>
                    <td><?= e($f['categorie']) ?></td>
                    <td><?= e($f['description']) ?></td>
                    <td class="text-end"><?= e(formater_montant($f['montant'])) ?></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-primary"
                           href="<?= e(url('manager/validation.php?id=' . (int) $f['id'])) ?>">Traiter</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>