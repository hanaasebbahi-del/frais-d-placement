<?php
/**
 * employe/frais.php
 * Liste des frais de l'employé connecté (filtres : statut, mission, période)
 * + suppression d'un frais encore « en attente » (POST protégé par CSRF).
 * Un employé ne voit et ne supprime que SES frais.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_employe.php';

$utilisateur = exiger_role(['employe']);
$id_employe  = (int) $utilisateur['id'];

/* ==================================================================
 * SUPPRESSION D'UN FRAIS (envoyée par frais_detail.php)
 * ================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $id_frais = (int) ($_POST['id_frais'] ?? 0);
    $frais    = recuperer_frais_employe($pdo, $id_frais, $id_employe);

    if ($frais === null) {
        definir_message('danger', 'Frais introuvable.');
    } elseif ($frais['statut'] !== 'en_attente') {
        definir_message('danger', 'Ce frais ne peut pas être supprimé : il a déjà été traité.');
    } else {
        // On note les fichiers à effacer du disque (les lignes SQL partent en cascade)
        $requete = $pdo->prepare('SELECT nom_fichier FROM justificatifs WHERE id_frais = :id');
        $requete->execute([':id' => $id_frais]);
        $fichiers = $requete->fetchAll(PDO::FETCH_COLUMN);

        $suppression = $pdo->prepare(
            "DELETE FROM frais WHERE id = :id AND statut = 'en_attente'"
        );
        $suppression->execute([':id' => $id_frais]);

        if ($suppression->rowCount() === 1) {
            supprimer_fichiers($fichiers);
            definir_message('success', 'Le frais a été supprimé.');
        }
    }
    rediriger('employe/frais.php');
}

/* ==================================================================
 * FILTRES (GET) : chaque valeur est vérifiée avant usage
 * ================================================================== */
$requete = $pdo->prepare(
    'SELECT id, destination, date_debut FROM missions
     WHERE id_utilisateur = :id ORDER BY date_debut DESC'
);
$requete->execute([':id' => $id_employe]);
$missions = $requete->fetchAll();

$filtre_mission = (int) ($_GET['mission'] ?? 0);
if (!in_array($filtre_mission, array_map('intval', array_column($missions, 'id')), true)) {
    $filtre_mission = 0;
}

$filtre_statut = $_GET['statut'] ?? '';
if (!is_string($filtre_statut) || !isset(STATUTS[$filtre_statut])) {
    $filtre_statut = '';
}

$brut_du = $_GET['du'] ?? '';
$brut_au = $_GET['au'] ?? '';
$filtre_du = (is_string($brut_du) && date_valide(trim($brut_du))) ? trim($brut_du) : '';
$filtre_au = (is_string($brut_au) && date_valide(trim($brut_au))) ? trim($brut_au) : '';
if ($filtre_du !== '' && $filtre_au !== '' && $filtre_du > $filtre_au) {
    [$filtre_du, $filtre_au] = [$filtre_au, $filtre_du];
}

// Conditions fixes + paramètres liés ; la première limite TOUJOURS à l'employé connecté
$conditions = ['m.id_utilisateur = :utilisateur'];
$parametres = [':utilisateur' => $id_employe];

if ($filtre_mission > 0) {
    $conditions[] = 'm.id = :mission';
    $parametres[':mission'] = $filtre_mission;
}
if ($filtre_statut !== '') {
    $conditions[] = 'f.statut = :statut';
    $parametres[':statut'] = $filtre_statut;
}
if ($filtre_du !== '') {
    $conditions[] = 'f.date_frais >= :du';
    $parametres[':du'] = $filtre_du;
}
if ($filtre_au !== '') {
    $conditions[] = 'f.date_frais <= :au';
    $parametres[':au'] = $filtre_au;
}

$requete = $pdo->prepare(
    'SELECT f.id, f.date_frais, f.montant, f.description, f.statut,
            m.destination, c.nom AS categorie,
            (SELECT COUNT(*) FROM justificatifs j WHERE j.id_frais = f.id) AS nb_justificatifs
     FROM frais f
     JOIN missions m ON m.id = f.id_mission
     JOIN categories c ON c.id = f.id_categorie
     WHERE ' . implode(' AND ', $conditions) . '
     ORDER BY f.date_frais DESC, f.id DESC'
);
$requete->execute($parametres);
$liste_frais = $requete->fetchAll();

$total_affiche = 0;
foreach ($liste_frais as $f) {
    $total_affiche += (float) $f['montant'];
}

$titre_page = 'Mes frais';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="titre-page mb-0">Mes frais</h1>
    <a href="<?= e(url('employe/frais_form.php')) ?>" class="btn btn-primary">Déclarer un frais</a>
</div>

<!-- Filtres (méthode GET : ils apparaissent dans l'URL) -->
<form method="get" class="card card-body shadow-sm mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label for="mission" class="form-label mb-1">Mission</label>
            <select class="form-select" id="mission" name="mission">
                <option value="0">Toutes les missions</option>
                <?php foreach ($missions as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $filtre_mission === (int) $m['id'] ? 'selected' : '' ?>>
                        <?= e($m['destination']) ?> (<?= e(formater_date($m['date_debut'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="statut" class="form-label mb-1">Statut</label>
            <select class="form-select" id="statut" name="statut">
                <option value="">Tous les statuts</option>
                <?php foreach (STATUTS as $code => $info): ?>
                    <option value="<?= e($code) ?>" <?= $filtre_statut === $code ? 'selected' : '' ?>>
                        <?= e($info['libelle']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="du" class="form-label mb-1">Du</label>
            <input type="date" class="form-control" id="du" name="du" value="<?= e($filtre_du) ?>">
        </div>
        <div class="col-md-2">
            <label for="au" class="form-label mb-1">Au</label>
            <input type="date" class="form-control" id="au" name="au" value="<?= e($filtre_au) ?>">
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-secondary flex-fill">Filtrer</button>
            <a href="<?= e(url('employe/frais.php')) ?>" class="btn btn-outline-secondary">Réinit.</a>
        </div>
    </div>
</form>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Date</th><th>Mission</th><th>Catégorie</th><th>Description</th>
                    <th class="text-end">Montant</th><th>Statut</th><th class="text-center">Pièces</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($liste_frais)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">Aucun frais ne correspond à votre recherche.</td></tr>
            <?php endif; ?>

            <?php foreach ($liste_frais as $f): ?>
                <tr>
                    <td><?= e(formater_date($f['date_frais'])) ?></td>
                    <td><?= e($f['destination']) ?></td>
                    <td><?= e($f['categorie']) ?></td>
                    <td><?= e($f['description']) ?></td>
                    <td class="text-end"><?= e(formater_montant($f['montant'])) ?></td>
                    <td><?= badge_statut($f['statut']) ?></td>
                    <td class="text-center"><?= (int) $f['nb_justificatifs'] ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= e(url('employe/frais_detail.php?id=' . (int) $f['id'])) ?>">Détail</a>
                        <?php if ($f['statut'] === 'en_attente'): ?>
                            <a class="btn btn-sm btn-outline-primary"
                               href="<?= e(url('employe/frais_form.php?id=' . (int) $f['id'])) ?>">Modifier</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if (!empty($liste_frais)): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="4" class="text-end">Total affiché</td>
                        <td class="text-end"><?= e(formater_montant($total_affiche)) ?></td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
