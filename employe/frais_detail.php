<?php
/**
 * employe/frais_detail.php
 * Consultation d'un frais : informations, décision du manager,
 * justificatifs (voir / télécharger).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_employe.php';

$utilisateur = exiger_role(['employe']);
$id_frais    = (int) ($_GET['id'] ?? 0);

// Récupération avec contrôle du propriétaire : impossible de voir le frais d'un autre
$frais = recuperer_frais_employe($pdo, $id_frais, (int) $utilisateur['id']);
if ($frais === null) {
    definir_message('danger', 'Frais introuvable.');
    rediriger('employe/frais.php');
}

$justificatifs = liste_justificatifs($pdo, $id_frais);

$titre_page = 'Détail du frais';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="titre-page mb-0">Détail du frais</h1>
    <a href="<?= e(url('employe/frais.php')) ?>" class="btn btn-outline-secondary">&larr; Retour à la liste</a>
</div>

<div class="row g-4">

    <!-- Informations du frais -->
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Informations</span>
                <?= badge_statut($frais['statut']) ?>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Mission</dt>
                    <dd class="col-sm-8">
                        <?= e($frais['destination']) ?>
                        <span class="text-muted">(<?= e(formater_date($frais['date_debut'])) ?>
                        - <?= e(formater_date($frais['date_fin'])) ?>)</span>
                    </dd>

                    <dt class="col-sm-4">Catégorie</dt>
                    <dd class="col-sm-8"><?= e($frais['categorie']) ?></dd>

                    <dt class="col-sm-4">Montant</dt>
                    <dd class="col-sm-8 fw-bold"><?= e(formater_montant($frais['montant'])) ?></dd>

                    <dt class="col-sm-4">Date du frais</dt>
                    <dd class="col-sm-8"><?= e(formater_date($frais['date_frais'])) ?></dd>

                    <dt class="col-sm-4">Description</dt>
                    <dd class="col-sm-8"><?= e($frais['description']) ?></dd>

                    <dt class="col-sm-4">Déclaré le</dt>
                    <dd class="col-sm-8 mb-0"><?= e(formater_date_heure($frais['date_creation'])) ?></dd>
                </dl>
            </div>
            <?php if ($frais['statut'] === 'en_attente'): ?>
                <div class="card-footer d-flex gap-2">
                    <a class="btn btn-primary btn-sm"
                       href="<?= e(url('employe/frais_form.php?id=' . $id_frais)) ?>">Modifier</a>
                    <?php // La suppression est traitée par frais.php (POST + CSRF) ?>
                    <form method="post" action="<?= e(url('employe/frais.php')) ?>"
                          data-confirm="Supprimer ce frais ?">
                        <?= csrf_champ() ?>
                        <input type="hidden" name="id_frais" value="<?= $id_frais ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm">Supprimer</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">

        <!-- Décision du manager (suivi du remboursement) -->
        <div class="card shadow-sm mb-4">
            <div class="card-header">Décision du manager</div>
            <div class="card-body">
                <?php if ($frais['statut'] === 'en_attente'): ?>
                    <p class="text-muted mb-0">Votre demande est en attente de traitement.</p>
                <?php else: ?>
                    <p class="mb-1">Statut : <?= badge_statut($frais['statut']) ?></p>
                    <p class="mb-1">Traité par : <strong><?= e($frais['nom_validateur'] ?? 'Non renseigné') ?></strong></p>
                    <p class="mb-1">Le : <?= e(formater_date_heure($frais['date_decision'])) ?></p>
                    <p class="mb-0">Commentaire :
                        <?= $frais['commentaire_manager'] !== null && $frais['commentaire_manager'] !== ''
                            ? e($frais['commentaire_manager'])
                            : '<span class="text-muted">aucun</span>' ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Justificatifs -->
        <div class="card shadow-sm">
            <div class="card-header">Justificatifs</div>
            <ul class="list-group list-group-flush">
                <?php if (empty($justificatifs)): ?>
                    <li class="list-group-item text-muted">Aucun justificatif joint.</li>
                <?php endif; ?>
                <?php foreach ($justificatifs as $j): ?>
                    <li class="list-group-item">
                        <div><?= e($j['nom_original']) ?></div>
                        <div class="text-muted small mb-1">
                            <?= e(formater_taille((int) $j['taille'])) ?> -
                            ajouté le <?= e(formater_date_heure($j['date_upload'])) ?>
                        </div>
                        <a class="btn btn-sm btn-outline-secondary" target="_blank"
                           href="<?= e(url('employe/telecharger.php?id=' . (int) $j['id'] . '&mode=voir')) ?>">Voir</a>
                        <a class="btn btn-sm btn-outline-secondary"
                           href="<?= e(url('employe/telecharger.php?id=' . (int) $j['id'])) ?>">Télécharger</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>