<?php
/**
 * employe/index.php
 * Tableau de bord de l'employé : résumé de ses frais par statut
 * (suivi des remboursements) et derniers frais déclarés.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_employe.php';

$utilisateur = exiger_role(['employe']);   // seuls les employés entrent ici
$id_employe  = (int) $utilisateur['id'];

// --- Nombre et total des frais pour chaque statut ---
$stats = [];
foreach (STATUTS as $code => $info) {
    $stats[$code] = ['nombre' => 0, 'total' => 0];   // valeurs par défaut (statut absent = 0)
}
$requete = $pdo->prepare(
    'SELECT f.statut, COUNT(*) AS nombre, SUM(f.montant) AS total
     FROM frais f
     JOIN missions m ON m.id = f.id_mission
     WHERE m.id_utilisateur = :id
     GROUP BY f.statut'
);
$requete->execute([':id' => $id_employe]);
foreach ($requete->fetchAll() as $ligne) {
    $stats[$ligne['statut']] = ['nombre' => (int) $ligne['nombre'], 'total' => (float) $ligne['total']];
}

// --- Nombre de missions ---
$requete = $pdo->prepare('SELECT COUNT(*) FROM missions WHERE id_utilisateur = :id');
$requete->execute([':id' => $id_employe]);
$nb_missions = (int) $requete->fetchColumn();

// --- Les 5 derniers frais déclarés ---
$requete = $pdo->prepare(
    'SELECT f.id, f.date_frais, f.montant, f.statut, f.description,
            m.destination, c.nom AS categorie
     FROM frais f
     JOIN missions m ON m.id = f.id_mission
     JOIN categories c ON c.id = f.id_categorie
     WHERE m.id_utilisateur = :id
     ORDER BY f.date_creation DESC, f.id DESC
     LIMIT 5'
);
$requete->execute([':id' => $id_employe]);
$derniers_frais = $requete->fetchAll();

// --- Nom du manager (pour avertir l'employé s'il n'en a pas) ---
$nom_manager = null;
if (!empty($utilisateur['id_manager'])) {
    $requete = $pdo->prepare('SELECT nom FROM utilisateurs WHERE id = :id');
    $requete->execute([':id' => $utilisateur['id_manager']]);
    $nom_manager = $requete->fetchColumn() ?: null;
}

$titre_page = 'Tableau de bord';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page">Bonjour <?= e($utilisateur['nom']) ?></h1>

<?php if ($nom_manager === null): ?>
    <div class="alert alert-warning">
        Aucun manager ne vous est encore affecté : vos frais ne pourront pas être validés
        tant que l'administrateur ne vous en aura pas attribué un.
    </div>
<?php else: ?>
    <p class="text-muted">Votre manager : <strong><?= e($nom_manager) ?></strong></p>
<?php endif; ?>

<!-- Une carte par statut : nombre de frais et montant total -->
<div class="row g-3 mb-4">
    <?php foreach (STATUTS as $code => $info): ?>
        <div class="col-6 col-lg-3">
            <a href="<?= e(url('employe/frais.php?statut=' . $code)) ?>" class="text-decoration-none text-dark">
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

<!-- Actions rapides -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="<?= e(url('employe/mission_form.php')) ?>" class="btn btn-outline-primary">Nouvelle mission</a>
    <a href="<?= e(url('employe/frais_form.php')) ?>" class="btn btn-primary">Déclarer un frais</a>
    <a href="<?= e(url('employe/missions.php')) ?>" class="btn btn-outline-secondary">
        Mes missions <span class="badge text-bg-secondary"><?= $nb_missions ?></span>
    </a>
</div>

<!-- Derniers frais -->
<div class="card shadow-sm">
    <div class="card-header">Mes derniers frais</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Date</th><th>Mission</th><th>Catégorie</th>
                    <th>Description</th><th class="text-end">Montant</th><th>Statut</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($derniers_frais)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Aucun frais déclaré pour le moment.</td></tr>
            <?php endif; ?>
            <?php foreach ($derniers_frais as $f): ?>
                <tr>
                    <td><?= e(formater_date($f['date_frais'])) ?></td>
                    <td><?= e($f['destination']) ?></td>
                    <td><?= e($f['categorie']) ?></td>
                    <td><?= e($f['description']) ?></td>
                    <td class="text-end"><?= e(formater_montant($f['montant'])) ?></td>
                    <td><?= badge_statut($f['statut']) ?></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= e(url('employe/frais_detail.php?id=' . (int) $f['id'])) ?>">Détail</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>