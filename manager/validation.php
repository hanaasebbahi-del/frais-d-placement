<?php
/**
 * manager/validation.php
 * Détail d'une demande de frais + décision du manager :
 *  - valider ou refuser (avec un commentaire)
 *  - modifier le statut (y compris le passer à "remboursé")
 * Le manager ne peut traiter que les frais des employés de SON équipe.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/fonctions_manager.php';

$utilisateur = exiger_role(['manager']);
$id_manager  = (int) $utilisateur['id'];

$id_frais = (int) ($_GET['id'] ?? 0);

// Récupération avec contrôle d'équipe : le frais d'un autre manager est "introuvable"
$frais = recuperer_frais_manager($pdo, $id_frais, $id_manager);
if ($frais === null) {
    definir_message('danger', 'Frais introuvable.');
    rediriger('manager/frais_equipe.php');
}

$erreurs = [];

// Valeurs proposées dans le formulaire : si la demande est en attente,
// on pré-sélectionne "validé" ; sinon on garde le statut actuel.
$statut_choisi = ($frais['statut'] === 'en_attente') ? 'valide' : $frais['statut'];
$commentaire   = (string) ($frais['commentaire_manager'] ?? '');

/* ==================================================================
 * TRAITEMENT DU FORMULAIRE DE DÉCISION
 * ================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifier_csrf();

    $statut_choisi = $_POST['statut'] ?? '';
    $commentaire   = trim($_POST['commentaire'] ?? '');

    // --- Validation côté serveur ---
    // Le statut doit être un des 4 statuts autorisés (on ne fait pas confiance au formulaire)
    if (!is_string($statut_choisi) || !isset(STATUTS[$statut_choisi])) {
        $erreurs[] = 'Le statut choisi n\'est pas valide.';
        $statut_choisi = $frais['statut'];
    }
    if (mb_strlen($commentaire) > 500) {
        $erreurs[] = 'Le commentaire ne doit pas dépasser 500 caractères.';
    }
    // Un refus doit toujours être motivé : l'employé doit savoir pourquoi
    if ($statut_choisi === 'refuse' && $commentaire === '') {
        $erreurs[] = 'Un commentaire est obligatoire pour refuser une demande.';
    }

    if (empty($erreurs)) {
        // Remettre la demande "en attente" annule la décision précédente
        // (l'employé pourra de nouveau modifier son frais). Sinon on enregistre
        // qui a décidé, quand, et le commentaire.
        if ($statut_choisi === 'en_attente') {
            $id_validateur = null;
            $date_decision = null;
            $commentaire_enregistre = null;
        } else {
            $id_validateur = $id_manager;
            $date_decision = date('Y-m-d H:i:s');
            $commentaire_enregistre = ($commentaire === '') ? null : $commentaire;
        }

        // Le JOIN sur utilisateurs avec u.id_manager garantit, jusque dans le SQL,
        // que seul le manager de l'employé peut modifier ce frais.
        $maj = $pdo->prepare(
            'UPDATE frais f
             JOIN missions m ON m.id = f.id_mission
             JOIN utilisateurs u ON u.id = m.id_utilisateur
             SET f.statut = :statut,
                 f.commentaire_manager = :commentaire,
                 f.id_validateur = :validateur,
                 f.date_decision = :date_decision
             WHERE f.id = :id AND u.id_manager = :manager'
        );
        $maj->execute([
            ':statut'        => $statut_choisi,
            ':commentaire'   => $commentaire_enregistre,
            ':validateur'    => $id_validateur,
            ':date_decision' => $date_decision,
            ':id'            => $id_frais,
            ':manager'       => $id_manager,
        ]);

        definir_message('success', 'La demande de ' . $frais['nom_employe']
            . ' est maintenant « ' . STATUTS[$statut_choisi]['libelle'] . ' ».');
        rediriger('manager/frais_equipe.php');
    }
}

// Justificatifs du frais (la propriété du frais a déjà été vérifiée plus haut)
$justificatifs = liste_justificatifs($pdo, $id_frais);

$titre_page = 'Traitement d\'une demande';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="titre-page mb-0">Traitement d'une demande</h1>
    <a href="<?= e(url('manager/frais_equipe.php')) ?>" class="btn btn-outline-secondary">&larr; Retour à la liste</a>
</div>

<div class="row g-4">

    <!-- ===================== Informations de la demande ===================== -->
    <div class="col-lg-7">
        <div class="card shadow-sm mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Demande de frais</span>
                <?= badge_statut($frais['statut']) ?>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Employé</dt>
                    <dd class="col-sm-8">
                        <?= e($frais['nom_employe']) ?>
                        <span class="text-muted">(<?= e($frais['email_employe']) ?>)</span>
                    </dd>

                    <dt class="col-sm-4">Mission</dt>
                    <dd class="col-sm-8">
                        <?= e($frais['destination']) ?>
                        <span class="text-muted">(<?= e(formater_date($frais['date_debut'])) ?>
                        - <?= e(formater_date($frais['date_fin'])) ?>)</span>
                    </dd>

                    <dt class="col-sm-4">Objectif</dt>
                    <dd class="col-sm-8"><?= nl2br(e($frais['objectif'])) ?></dd>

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
        </div>

        <!-- Justificatifs : le manager peut les consulter avant de décider -->
        <div class="card shadow-sm">
            <div class="card-header">Justificatifs</div>
            <ul class="list-group list-group-flush">
                <?php if (empty($justificatifs)): ?>
                    <li class="list-group-item text-muted">Aucun justificatif joint à cette demande.</li>
                <?php endif; ?>
                <?php foreach ($justificatifs as $j): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>
                            <?= e($j['nom_original']) ?>
                            <span class="text-muted small">(<?= e(formater_taille((int) $j['taille'])) ?>)</span>
                        </span>
                        <span class="text-nowrap">
                            <?php // telecharger.php vérifie que le justificatif appartient à l'équipe du manager ?>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank"
                               href="<?= e(url('employe/telecharger.php?id=' . (int) $j['id'] . '&mode=voir')) ?>">Voir</a>
                            <a class="btn btn-sm btn-outline-secondary"
                               href="<?= e(url('employe/telecharger.php?id=' . (int) $j['id'])) ?>">Télécharger</a>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- ===================== Décision ===================== -->
    <div class="col-lg-5">

        <?php // Rappel de la décision précédente, si la demande a déjà été traitée ?>
        <?php if ($frais['statut'] !== 'en_attente'): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header">Dernière décision</div>
                <div class="card-body">
                    <p class="mb-1">Statut : <?= badge_statut($frais['statut']) ?></p>
                    <p class="mb-1">Par : <strong><?= e($frais['nom_validateur'] ?? 'Non renseigné') ?></strong></p>
                    <p class="mb-1">Le : <?= e(formater_date_heure($frais['date_decision'])) ?></p>
                    <p class="mb-0">Commentaire :
                        <?= ($frais['commentaire_manager'] !== null && $frais['commentaire_manager'] !== '')
                            ? e($frais['commentaire_manager'])
                            : '<span class="text-muted">aucun</span>' ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-header">
                <?= $frais['statut'] === 'en_attente' ? 'Prendre une décision' : 'Modifier le statut' ?>
            </div>
            <div class="card-body">

                <?php foreach ($erreurs as $erreur): ?>
                    <div class="alert alert-danger"><?= e($erreur) ?></div>
                <?php endforeach; ?>

                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_champ() ?>

                    <div class="mb-3">
                        <label for="statut" class="form-label">Nouveau statut</label>
                        <select class="form-select" id="statut" name="statut" required>
                            <?php foreach (STATUTS as $code => $info): ?>
                                <option value="<?= e($code) ?>" <?= $statut_choisi === $code ? 'selected' : '' ?>>
                                    <?= e($info['libelle']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            « Remboursé » indique que la somme a été versée à l'employé.
                            « En attente » annule la décision précédente.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="commentaire" class="form-label">Commentaire</label>
                        <textarea class="form-control" id="commentaire" name="commentaire" rows="4"
                                  maxlength="500"><?= e($commentaire) ?></textarea>
                        <div class="form-text">Obligatoire en cas de refus (500 caractères maximum).</div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Enregistrer la décision</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>