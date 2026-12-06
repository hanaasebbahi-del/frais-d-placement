<?php
/**
 * admin/rapports.php
 * Rapports financiers globaux (administrateur) :
 *  - rapport des frais par employé, filtrable par période, statut et employé
 *  - statistiques : total par catégorie, par mois et par statut
 *  - graphiques Chart.js (alimentés par les données calculées ici en PHP)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_admin.php';

$admin = exiger_role(['admin']);   // seuls les administrateurs entrent ici

/* ==================================================================
 * LECTURE ET VALIDATION DES FILTRES (paramètres GET)
 * On n'utilise jamais une valeur GET telle quelle : chaque filtre est vérifié.
 * ================================================================== */

// Liste des employés (menu déroulant + validation du filtre)
$employes     = $pdo->query("SELECT id, nom FROM utilisateurs WHERE role = 'employe' ORDER BY nom")->fetchAll();
$ids_employes = array_map('intval', array_column($employes, 'id'));

// Filtre employé : doit être un employé existant (sinon ignoré)
$filtre_employe = (int) ($_GET['employe'] ?? 0);
if (!in_array($filtre_employe, $ids_employes, true)) {
    $filtre_employe = 0;
}

// Filtre statut : doit être un des 4 statuts connus
$filtre_statut = $_GET['statut'] ?? '';
if (!is_string($filtre_statut) || !isset(STATUTS[$filtre_statut])) {
    $filtre_statut = '';
}

// Filtres de période : dates valides au format AAAA-MM-JJ (portent sur la date du frais)
$brut_du   = $_GET['du'] ?? '';
$brut_au   = $_GET['au'] ?? '';
$filtre_du = (is_string($brut_du) && date_valide(trim($brut_du))) ? trim($brut_du) : '';
$filtre_au = (is_string($brut_au) && date_valide(trim($brut_au))) ? trim($brut_au) : '';

// Dates inversées : on les remet dans l'ordre
if ($filtre_du !== '' && $filtre_au !== '' && $filtre_du > $filtre_au) {
    [$filtre_du, $filtre_au] = [$filtre_au, $filtre_du];
}

/* ==================================================================
 * CONSTRUCTION DU FILTRE SQL
 * Seules des conditions FIXES (écrites par nous) sont assemblées ;
 * toutes les valeurs passent par des paramètres liés.
 * Le même $where et les mêmes $parametres servent aux 4 requêtes ci-dessous.
 * ================================================================== */
$conditions = ['1 = 1'];
$parametres = [];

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
$where = implode(' AND ', $conditions);

// Jointures communes à toutes les requêtes : frais -> mission -> employé, et catégorie
$jointures = 'FROM frais f
              JOIN missions m ON m.id = f.id_mission
              JOIN utilisateurs u ON u.id = m.id_utilisateur
              JOIN categories c ON c.id = f.id_categorie';

/* ==================================================================
 * REQUÊTE 1 : rapport par employé (nombre de frais, total par statut)
 * SUM(CASE WHEN ...) calcule, en une seule requête, le total de chaque statut.
 * ================================================================== */
$requete = $pdo->prepare(
    "SELECT u.id, u.nom,
            COUNT(f.id) AS nb_frais,
            SUM(CASE WHEN f.statut = 'en_attente' THEN f.montant ELSE 0 END) AS total_en_attente,
            SUM(CASE WHEN f.statut = 'valide'     THEN f.montant ELSE 0 END) AS total_valide,
            SUM(CASE WHEN f.statut = 'refuse'     THEN f.montant ELSE 0 END) AS total_refuse,
            SUM(CASE WHEN f.statut = 'rembourse'  THEN f.montant ELSE 0 END) AS total_rembourse,
            SUM(f.montant) AS total
     $jointures
     WHERE $where
     GROUP BY u.id, u.nom
     ORDER BY total DESC"
);
$requete->execute($parametres);
$rapport_employes = $requete->fetchAll();

/* ==================================================================
 * REQUÊTE 2 : total par catégorie
 * ================================================================== */
$requete = $pdo->prepare(
    "SELECT c.nom AS categorie, COUNT(f.id) AS nb_frais, SUM(f.montant) AS total
     $jointures
     WHERE $where
     GROUP BY c.id, c.nom
     ORDER BY total DESC"
);
$requete->execute($parametres);
$stats_categories = $requete->fetchAll();

/* ==================================================================
 * REQUÊTE 3 : total par mois (selon la date du frais)
 * DATE_FORMAT('%Y-%m') donne "2026-09" : l'ordre alphabétique = l'ordre chronologique.
 * ================================================================== */
$requete = $pdo->prepare(
    "SELECT DATE_FORMAT(f.date_frais, '%Y-%m') AS mois, COUNT(f.id) AS nb_frais, SUM(f.montant) AS total
     $jointures
     WHERE $where
     GROUP BY mois
     ORDER BY mois"
);
$requete->execute($parametres);
$stats_mois = $requete->fetchAll();

/* ==================================================================
 * REQUÊTE 4 : total par statut
 * ================================================================== */
$requete = $pdo->prepare(
    "SELECT f.statut, COUNT(f.id) AS nb_frais, SUM(f.montant) AS total
     $jointures
     WHERE $where
     GROUP BY f.statut"
);
$requete->execute($parametres);

// Valeurs par défaut à 0 pour que les 4 statuts apparaissent toujours
$stats_statuts = [];
foreach (STATUTS as $code => $info) {
    $stats_statuts[$code] = ['nb_frais' => 0, 'total' => 0.0];
}
foreach ($requete->fetchAll() as $ligne) {
    $stats_statuts[$ligne['statut']] = [
        'nb_frais' => (int) $ligne['nb_frais'],
        'total'    => (float) $ligne['total'],
    ];
}

/* ==================================================================
 * INDICATEURS GLOBAUX (calculés à partir de la requête par statut)
 * ================================================================== */
$total_general = 0.0;
$nb_total      = 0;
foreach ($stats_statuts as $s) {
    $total_general += $s['total'];
    $nb_total      += $s['nb_frais'];
}
// "Montant accepté" = frais validés + frais déjà remboursés
$montant_accepte = $stats_statuts['valide']['total'] + $stats_statuts['rembourse']['total'];

/**
 * Pourcentage d'une valeur par rapport au total (0 si le total est nul : évite la division par zéro).
 */
function pourcentage(float $valeur, float $total): string
{
    if ($total <= 0) {
        return '0 %';
    }
    return number_format($valeur / $total * 100, 1, ',', ' ') . ' %';
}

/* ==================================================================
 * DONNÉES POUR LES GRAPHIQUES (transmises au JavaScript en JSON)
 * ================================================================== */

// Graphique 1 : répartition par catégorie
$graph_cat_labels  = array_column($stats_categories, 'categorie');
$graph_cat_valeurs = array_map(fn($l) => (float) $l['total'], $stats_categories);

// Graphique 2 : évolution par mois ("2026-09" devient "09/2026")
$graph_mois_labels  = array_map(fn($l) => substr($l['mois'], 5, 2) . '/' . substr($l['mois'], 0, 4), $stats_mois);
$graph_mois_valeurs = array_map(fn($l) => (float) $l['total'], $stats_mois);

// Graphique 3 : montants par statut, avec les couleurs Bootstrap correspondantes
$couleurs_statuts = [
    'en_attente' => '#ffc107',   // warning
    'valide'     => '#198754',   // success
    'refuse'     => '#dc3545',   // danger
    'rembourse'  => '#0d6efd',   // primary
];
$graph_statut_labels  = [];
$graph_statut_valeurs = [];
$graph_statut_couleurs = [];
foreach (STATUTS as $code => $info) {
    $graph_statut_labels[]   = $info['libelle'];
    $graph_statut_valeurs[]  = $stats_statuts[$code]['total'];
    $graph_statut_couleurs[] = $couleurs_statuts[$code];
}

/**
 * Encode un tableau en JSON pour l'insérer dans un attribut HTML data-*.
 * e() échappe les guillemets : le navigateur les restitue tels quels au JavaScript.
 */
function json_attribut(array $donnees): string
{
    return e(json_encode($donnees, JSON_UNESCAPED_UNICODE));
}

$titre_page = 'Rapports';
// Chart.js (CDN) puis notre script qui dessine les graphiques
$scripts_supplementaires = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js',
    url('assets/js/rapports.js'),
];
require __DIR__ . '/../includes/header.php';
?>

<h1 class="titre-page">Rapports et statistiques</h1>

<!-- ===================== Filtres ===================== -->
<form method="get" class="card card-body shadow-sm mb-4">
    <div class="row g-2 align-items-end">
        <div class="col-md-3">
            <label for="employe" class="form-label mb-1">Employé</label>
            <select class="form-select" id="employe" name="employe">
                <option value="0">Tous les employés</option>
                <?php foreach ($employes as $emp): ?>
                    <option value="<?= (int) $emp['id'] ?>" <?= $filtre_employe === (int) $emp['id'] ? 'selected' : '' ?>>
                        <?= e($emp['nom']) ?>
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
            <a href="<?= e(url('admin/rapports.php')) ?>" class="btn btn-outline-secondary">Réinit.</a>
        </div>
    </div>
    <div class="form-text mt-2">La période porte sur la date du frais. Les filtres s'appliquent à tout le rapport.</div>
</form>

<!-- ===================== Indicateurs globaux ===================== -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">Total des frais</div>
            <div class="fs-4 fw-bold"><?= e(formater_montant($total_general)) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">Nombre de frais</div>
            <div class="fs-4 fw-bold"><?= $nb_total ?></div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100 border-start border-4 border-success"><div class="card-body">
            <div class="text-muted small">Montant accepté (validé + remboursé)</div>
            <div class="fs-4 fw-bold"><?= e(formater_montant($montant_accepte)) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card h-100 border-start border-4 border-primary"><div class="card-body">
            <div class="text-muted small">Déjà remboursé</div>
            <div class="fs-4 fw-bold"><?= e(formater_montant($stats_statuts['rembourse']['total'])) ?></div>
        </div></div>
    </div>
</div>

<!-- ===================== Rapport par employé ===================== -->
<div class="card shadow-sm mb-4">
    <div class="card-header">Rapport des frais par employé</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Employé</th>
                    <th class="text-center">Frais</th>
                    <th class="text-end">En attente</th>
                    <th class="text-end">Validé</th>
                    <th class="text-end">Refusé</th>
                    <th class="text-end">Remboursé</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rapport_employes)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Aucun frais ne correspond à ces filtres.</td></tr>
            <?php endif; ?>
            <?php foreach ($rapport_employes as $r): ?>
                <tr>
                    <td class="fw-semibold"><?= e($r['nom']) ?></td>
                    <td class="text-center"><?= (int) $r['nb_frais'] ?></td>
                    <td class="text-end"><?= e(formater_montant($r['total_en_attente'])) ?></td>
                    <td class="text-end"><?= e(formater_montant($r['total_valide'])) ?></td>
                    <td class="text-end"><?= e(formater_montant($r['total_refuse'])) ?></td>
                    <td class="text-end"><?= e(formater_montant($r['total_rembourse'])) ?></td>
                    <td class="text-end fw-bold"><?= e(formater_montant($r['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if (!empty($rapport_employes)): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td>Total</td>
                        <td class="text-center"><?= $nb_total ?></td>
                        <td class="text-end"><?= e(formater_montant($stats_statuts['en_attente']['total'])) ?></td>
                        <td class="text-end"><?= e(formater_montant($stats_statuts['valide']['total'])) ?></td>
                        <td class="text-end"><?= e(formater_montant($stats_statuts['refuse']['total'])) ?></td>
                        <td class="text-end"><?= e(formater_montant($stats_statuts['rembourse']['total'])) ?></td>
                        <td class="text-end"><?= e(formater_montant($total_general)) ?></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- ===================== Graphiques ===================== -->
<?php if ($nb_total > 0): ?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="card shadow-sm h-100">
            <div class="card-header">Dépenses par catégorie</div>
            <div class="card-body">
                <div class="zone-graphique">
                    <canvas data-graphique="camembert"
                            data-devise="<?= e(DEVISE) ?>"
                            data-labels="<?= json_attribut($graph_cat_labels) ?>"
                            data-valeurs="<?= json_attribut($graph_cat_valeurs) ?>"
                            data-couleurs="[]"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header">Dépenses par mois</div>
            <div class="card-body">
                <div class="zone-graphique">
                    <canvas data-graphique="barres"
                            data-devise="<?= e(DEVISE) ?>"
                            data-labels="<?= json_attribut($graph_mois_labels) ?>"
                            data-valeurs="<?= json_attribut($graph_mois_valeurs) ?>"
                            data-couleurs="[]"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-header">Montants par statut</div>
            <div class="card-body">
                <div class="zone-graphique">
                    <canvas data-graphique="barres"
                            data-devise="<?= e(DEVISE) ?>"
                            data-labels="<?= json_attribut($graph_statut_labels) ?>"
                            data-valeurs="<?= json_attribut($graph_statut_valeurs) ?>"
                            data-couleurs="<?= json_attribut($graph_statut_couleurs) ?>"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
    <div class="alert alert-info">Aucune donnée à représenter graphiquement avec ces filtres.</div>
<?php endif; ?>

<!-- ===================== Tableaux de statistiques ===================== -->
<div class="row g-4">

    <!-- Par catégorie -->
    <div class="col-lg-4">
        <div class="card shadow-sm h-100">
            <div class="card-header">Total par catégorie</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Catégorie</th><th class="text-center">Frais</th><th class="text-end">Total</th><th class="text-end">Part</th></tr></thead>
                    <tbody>
                    <?php if (empty($stats_categories)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">Aucune donnée.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($stats_categories as $l): ?>
                        <tr>
                            <td><?= e($l['categorie']) ?></td>
                            <td class="text-center"><?= (int) $l['nb_frais'] ?></td>
                            <td class="text-end"><?= e(formater_montant($l['total'])) ?></td>
                            <td class="text-end"><?= e(pourcentage((float) $l['total'], $total_general)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Par mois -->
    <div class="col-lg-4">
        <div class="card shadow-sm h-100">
            <div class="card-header">Total par mois</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Mois</th><th class="text-center">Frais</th><th class="text-end">Total</th><th class="text-end">Part</th></tr></thead>
                    <tbody>
                    <?php if (empty($stats_mois)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">Aucune donnée.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($stats_mois as $i => $l): ?>
                        <tr>
                            <td><?= e($graph_mois_labels[$i]) ?></td>
                            <td class="text-center"><?= (int) $l['nb_frais'] ?></td>
                            <td class="text-end"><?= e(formater_montant($l['total'])) ?></td>
                            <td class="text-end"><?= e(pourcentage((float) $l['total'], $total_general)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Par statut -->
    <div class="col-lg-4">
        <div class="card shadow-sm h-100">
            <div class="card-header">Total par statut</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Statut</th><th class="text-center">Frais</th><th class="text-end">Total</th><th class="text-end">Part</th></tr></thead>
                    <tbody>
                    <?php foreach ($stats_statuts as $code => $l): ?>
                        <tr>
                            <td><?= badge_statut($code) ?></td>
                            <td class="text-center"><?= (int) $l['nb_frais'] ?></td>
                            <td class="text-end"><?= e(formater_montant($l['total'])) ?></td>
                            <td class="text-end"><?= e(pourcentage($l['total'], $total_general)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>