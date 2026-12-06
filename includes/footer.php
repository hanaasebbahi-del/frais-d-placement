<?php
/**
 * includes/footer.php
 * Pied de page commun : ferme le <main>, charge les scripts JavaScript.
 *
 * Variable optionnelle à définir AVANT l'inclusion :
 *   $scripts_supplementaires : tableau d'URL de scripts à charger (ex. Chart.js)
 */
?>
</main> <!-- fin du contenu principal ouvert dans header.php -->

<footer class="pied py-3 mt-auto">
    <div class="container text-center small">
        <i class="bi bi-suit-heart-fill me-1"></i> &copy; <?= date('Y') ?> Gestion des frais de déplacement - Projet de développement web
    </div>
</footer>

<!-- Bootstrap 5 : JavaScript (menus déroulants, alertes, menu mobile) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<?php // Scripts supplémentaires propres à la page (ex. Chart.js pour les rapports) ?>
<?php foreach (($scripts_supplementaires ?? []) as $script): ?>
    <script src="<?= e($script) ?>"></script>
<?php endforeach; ?>

<!-- Thème : icônes automatiques, compteurs animés -->
<script src="<?= e(url('assets/js/theme.js')) ?>"></script>

<!-- Notre script : confirmations de suppression et validation des formulaires -->
<script src="<?= e(url('assets/js/script.js')) ?>"></script>
</body>
</html>