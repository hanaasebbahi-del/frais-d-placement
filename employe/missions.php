<?php
/**
 * employe/missions.php
 * Liste des missions de l'employé connecté (consultation) + suppression.
 * Un employé ne voit que SES missions.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_employe.php';

$utilisateur = exiger_role(['employe']);
$id_employe  = (int) $utilisateur['id'];

/* ==================================================================
 * SUPPRESSION D'UNE MISSION (formulaire POST protégé par CSRF)
 * ================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $id_mission = (int) ($_POST['id_mission'] ?? 0);

    // La mission doit exister ET appartenir à l'employé connecté
    $mission = recuperer_mission_employe($pdo, $id_mission, $id_employe);

    if ($mission === null) {
        definir_message('danger', 'Mission introuvable.');
    } else {
        // On refuse la suppression si un frais de la mission a déjà été traité
        // (validé, refusé ou remboursé) : on conserve l'historique financier.
        $requete = $pdo->prepare(
            "SELECT COUNT(*) FROM frais WHERE id_mission = :id AND statut <> 'en_attente'"
        );
        $requete->execute([':id' => $id_mission]);

        if ((int) $requete->fetchColumn() > 0) {
            definir_message('danger', 'Cette mission ne peut pas être supprimée : certains de ses frais ont déjà été traités.');
        } else {
            // On note les fichiers à effacer du disque (les lignes SQL disparaissent en cascade)
            $requete = $pdo->prepare(
                'SELECT j.nom_fichier
                 FROM justificatifs j
                 JOIN frais f ON f.id = j.id_frais
                 WHERE f.id_mission = :id'
            );
            $requete->execute([':id' => $id_mission]);
            $fichiers = $requete->fetchAll(PDO::FETCH_COLUMN);

            $suppression = $pdo->prepare(
                'DELETE FROM missions WHERE id = :id AND id_utilisateur = :utilisateur'
            );
            $suppression->execute([':id' => $id_mission, ':utilisateur' => $id_employe]);

            if ($suppression->rowCount() === 1) {
                supprimer_fichiers($fichiers);
                definir_message('success', 'La mission a été supprimée.');
            }
        }
    }
    rediriger('employe/missions.php');   // évite le renvoi du formulaire au rafraîchissement
}

/* ==================================================================
 * LISTE DES MISSIONS avec le nombre de frais et leur total
 * ================================================================== */
$requete = $pdo->prepare(
    'SELECT m.id, m.destination, m.date_debut, m.date_fin, m.objectif,
            COUNT(f.id) AS nb_frais, COALESCE(SUM(f.montant), 0) AS total_frais
     FROM missions m
     LEFT JOIN frais f ON f.id_mission = m.id
     WHERE m.id_utilisateur = :id
     GROUP BY m.id, m.destination, m.date_debut, m.date_fin, m.objectif
     ORDER BY m.date_debut DESC'
);
$requete->execute([':id' => $id_employe]);
$missions = $requete->fetchAll();

$titre_page = 'Mes missions';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="titre-page mb-0">Mes missions</h1>
    <a href="<?= e(url('employe/mission_form.php')) ?>" class="btn btn-primary">Nouvelle mission</a>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Destination</th><th>Période</th><th>Objectif</th>
                    <th class="text-center">Frais</th><th class="text-end">Total</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($missions)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Aucune mission. Créez votre première mission.</td></tr>
            <?php endif; ?>

            <?php foreach ($missions as $m): ?>
                <tr>
                    <td class="fw-semibold"><?= e($m['destination']) ?></td>
                    <td><?= e(formater_date($m['date_debut'])) ?> &rarr; <?= e(formater_date($m['date_fin'])) ?></td>
                    <td><?= e(mb_strimwidth($m['objectif'], 0, 80, '…')) ?></td>
                    <td class="text-center">
                        <a href="<?= e(url('employe/frais.php?mission=' . (int) $m['id'])) ?>">
                            <?= (int) $m['nb_frais'] ?>
                        </a>
                    </td>
                    <td class="text-end"><?= e(formater_montant($m['total_frais'])) ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= e(url('employe/frais_form.php?mission=' . (int) $m['id'])) ?>">+ Frais</a>
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= e(url('employe/mission_form.php?id=' . (int) $m['id'])) ?>">Modifier</a>
                        <?php // Suppression : formulaire POST + jeton CSRF + confirmation JavaScript ?>
                        <form method="post" class="d-inline"
                              data-confirm="Supprimer cette mission et ses frais en attente ?">
                            <?= csrf_champ() ?>
                            <input type="hidden" name="id_mission" value="<?= (int) $m['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>