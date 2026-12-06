<?php
/**
 * manager/frais_equipe.php
 * Liste des frais des employés de l'équipe du manager.
 * Filtres (GET) : employé, statut, période (du ... au ...).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_manager.php';

$utilisateur = exiger_role(['manager']);
$id_manager  = (int) $utilisateur['id'];

$equipe = liste_equipe($pdo, $id_manager);

/* ==================================================================
 * LECTURE ET VALIDATION DES FILTRES
 * On n'utilise jamais une valeur GET telle quelle : chaque filtre est vérifié.
 * ================================================================== */

// Filtre employé : doit faire partie de l'équipe (sinon on l'ignore)
$filtre_employe = (int) ($_GET['employe'] ?? 0);
$ids_equipe     = array_map('intval', array_column($equipe, 'id'));
if (!in_array($filtre_employe, $ids_equipe, true)) {
    $filtre_employe = 0;
}

// Filtre statut : doit être un des 4 statuts connus
$filtre_statut = $_GET['statut'] ?? '';
if (!is_string($filtre_statut) || !isset(STATUTS[$filtre_statut])) {
    $filtre_statut = '';
}

// Filtres de période : dates valides au format AAAA-MM-JJ
$brut_du = $_GET['du'] ?? '';
$brut_au = $_GET['au'] ?? '';
$filtre_du = (is_string($brut_du) && date_valide(trim($brut_du))) ? trim($brut_du) : '';
$filtre_au = (is_string($brut_au) && date_valide(trim($brut_au))) ? trim($brut_au) : '';

// Si les deux dates sont inversées, on les remet dans l'ordre
if ($filtre_du !== '' && $filtre_au !== '' && $filtre_du > $filtre_au) {
    [$filtre_du, $filtre_au] = [$filtre_au, $filtre_du];
}

/* ==================================================================
 * CONSTRUCTION DE LA REQUÊTE
 * Seules des conditions FIXES (écrites par nous) sont assemblées ;
 * toutes les valeurs passent par des paramètres liés.
 * La première condition limite TOUJOURS aux employés de ce manager.
 * ================================================================== */
$conditions = ['u.id_manager = :manager'];
$parametres = [':manager' => $id_manager];

if ($filtre_employe > 0) {
    $conditions[] = 'u.id = :employe';
    $parametres[':employe'] = $filtre_employe;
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
            u.nom AS nom_employe, m.destination, c.nom AS categorie,
            (SELECT COUNT(*) FROM justificatifs j WHERE j.id_frais = f.id) AS nb_justificatifs
     FROM frais f
     JOIN missions m ON m.id = f.id_mission
     JOIN utilisateurs u ON u.id = m.id_utilisateur
     JOIN categories c ON c.id = f.id_categorie
     WHERE ' . implode(' AND ', $conditions) . '
     ORDER BY (f.statut = \'en_attente\') DESC, f.date_frais DESC, f.id DESC'
);
$requete->execute($parametres);
$liste_frais = $requete->fetchAll();

// Total des frais affichés
$total_affiche = 0;
foreach ($liste_frais as $f) {
    $total_affiche += (float) $f['montant'];
}

$titre_page = 'Frais de l\'équipe';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page">Frais de l'équipe</h1>

<!-- Formulaire de filtres (méthode GET : les filtres apparaissent dans l'URL) -->
<form method="get" class="card card-body shadow-sm mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label for="employe" class="form-label mb-1">Employé</label>
            <select class="form-select" id="employe" name="employe">
                <option value="0">Toute l'équipe</option>
                <?php foreach ($equipe as $membre): ?>
                    <option value="<?= (int) $membre['id'] ?>"
                        <?= $filtre_employe === (int) $membre['id'] ? 'selected' : '' ?>>
                        <?= e($membre['nom']) ?>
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
            <a href="<?= e(url('manager/frais_equipe.php')) ?>" class="btn btn-outline-secondary">Réinit.</a>
        </div>
    </div>
</form>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Employé</th><th>Date</th><th>Mission</th><th>Catégorie</th><th>Description</th>
                    <th class="text-end">Montant</th><th>Statut</th><th class="text-center">Pièces</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($liste_frais)): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">Aucun frais ne correspond à votre recherche.</td></tr>
            <?php endif; ?>

            <?php foreach ($liste_frais as $f): ?>
                <tr>
                    <td class="fw-semibold"><?= e($f['nom_employe']) ?></td>
                    <td><?= e(formater_date($f['date_frais'])) ?></td>
                    <td><?= e($f['destination']) ?></td>
                    <td><?= e($f['categorie']) ?></td>
                    <td><?= e($f['description']) ?></td>
                    <td class="text-end"><?= e(formater_montant($f['montant'])) ?></td>
                    <td><?= badge_statut($f['statut']) ?></td>
                    <td class="text-center"><?= (int) $f['nb_justificatifs'] ?></td>
                    <td class="text-end text-nowrap">
                        <?php // Le bouton change selon le statut : "Traiter" si en attente, sinon "Modifier" ?>
                        <?php if ($f['statut'] === 'en_attente'): ?>
                            <a class="btn btn-sm btn-primary"
                               href="<?= e(url('manager/validation.php?id=' . (int) $f['id'])) ?>">Traiter</a>
                        <?php else: ?>
                            <a class="btn btn-sm btn-outline-secondary"
                               href="<?= e(url('manager/validation.php?id=' . (int) $f['id'])) ?>">Détail / statut</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if (!empty($liste_frais)): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="5" class="text-end">Total affiché</td>
                        <td class="text-end"><?= e(formater_montant($total_affiche)) ?></td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>