<?php
/**
 * ============================================================================
 * Archivo: categorias/editar.php
 * Propósito: Modificar el nombre y descripción de una categoría existente.
 * ============================================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

$idCategoria = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($idCategoria === false || $idCategoria <= 0) {
    establecerFlash('danger', 'Identificador de categoría inválido.');
    redirigir('/categorias/index.php');
}

$stmtCat = $pdo->prepare('SELECT * FROM categoria WHERE id_categoria = :id LIMIT 1');
$stmtCat->execute([':id' => $idCategoria]);
$categoria = $stmtCat->fetch();

if (!$categoria) {
    establecerFlash('danger', 'La categoría solicitada no existe.');
    redirigir('/categorias/index.php');
}

$nombre      = $categoria['nombre'];
$descripcion = (string) ($categoria['descripcion'] ?? '');
$errores     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf($_POST['csrf_token'] ?? null)) {
        $errores[] = 'Token de seguridad inválido.';
    } else {
        $nombre      = trim((string) ($_POST['nombre'] ?? ''));
        $descripcion = trim((string) ($_POST['descripcion'] ?? ''));

        if ($nombre === '') {
            $errores[] = 'El nombre de la categoría es obligatorio.';
        } elseif (mb_strlen($nombre) > 80) {
            $errores[] = 'El nombre no puede superar los 80 caracteres.';
        }

        if (mb_strlen($descripcion) > 255) {
            $errores[] = 'La descripción no puede superar los 255 caracteres.';
        }

        if (empty($errores)) {
            $stmtDup = $pdo->prepare(
                'SELECT COUNT(*) FROM categoria WHERE nombre = :nombre AND id_categoria <> :id'
            );
            $stmtDup->execute([':nombre' => $nombre, ':id' => $idCategoria]);
            if ((int) $stmtDup->fetchColumn() > 0) {
                $errores[] = 'Ya existe otra categoría con el nombre "' . $nombre . '".';
            } else {
                try {
                    $stmt = $pdo->prepare(
                        'UPDATE categoria SET nombre = :nombre, descripcion = :descripcion WHERE id_categoria = :id'
                    );
                    $stmt->execute([
                        ':nombre'      => $nombre,
                        ':descripcion' => $descripcion !== '' ? $descripcion : null,
                        ':id'          => $idCategoria,
                    ]);

                    registrarAuditoria(
                        $pdo,
                        'CATEGORIAS',
                        'EDITAR',
                        sprintf('Editó la categoría "%s" -> "%s".', $categoria['nombre'], $nombre),
                        $idCategoria
                    );

                    establecerFlash('success', 'Categoría actualizada correctamente.');
                    redirigir('/categorias/index.php');
                } catch (PDOException $e) {
                    error_log('[TecnoStock][Editar Categoría] ' . $e->getMessage());
                    $errores[] = 'No se pudo actualizar la categoría.';
                }
            }
        }
    }
}

$tituloPagina = 'Editar Categoría';
$moduloActivo = 'categorias';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h1 class="h3 fw-bold mb-0">Editar Categoría</h1>
            <a href="<?= e(url('/categorias/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Volver
            </a>
        </div>

        <?php if (!empty($errores)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach ($errores as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <form method="POST" action="<?= e(url('/categorias/editar.php?id=' . $idCategoria)) ?>" id="formCategoria" novalidate>
                    <?= campoCsrf() ?>

                    <div class="mb-3">
                        <label for="nombre" class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
                        <input type="text"
                               class="form-control"
                               id="nombre"
                               name="nombre"
                               maxlength="80"
                               value="<?= e($nombre) ?>"
                               required>
                        <div class="invalid-feedback">El nombre de la categoría es obligatorio.</div>
                    </div>

                    <div class="mb-4">
                        <label for="descripcion" class="form-label fw-semibold">Descripción</label>
                        <textarea class="form-control"
                                  id="descripcion"
                                  name="descripcion"
                                  maxlength="255"
                                  rows="3"><?= e($descripcion) ?></textarea>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="<?= e(url('/categorias/index.php')) ?>" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i>Guardar cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
