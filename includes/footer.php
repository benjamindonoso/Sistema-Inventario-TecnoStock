<?php
/**
 * ============================================================================
 * Archivo: includes/footer.php
 * Propósito: Cierre del contenedor principal, pie de página y carga de scripts
 *            de Bootstrap 5 y validaciones JavaScript del cliente.
 * ============================================================================
 */
?>
</main>

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center text-muted small">
        <div>
            <strong><?= e(APP_NAME) ?></strong> &mdash; <?= e(APP_SUBTITLE) ?>
        </div>
        <div>
            PHP 8 + PDO &middot; MySQL &middot; Bootstrap 5 &middot; Caso 1
        </div>
    </div>
</footer>

<!-- Bootstrap 5 Bundle JS (incluye Popper para dropdowns, alertas y modales) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Validaciones en el navegador (JavaScript) -->
<script src="<?= e(url('/assets/js/validaciones.js')) ?>"></script>
</body>
</html>
