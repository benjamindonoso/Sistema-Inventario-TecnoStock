<?php
/**
 * ============================================================================
 * Archivo: categorias/index.php
 * Propósito: Listar y administrar las categorías de productos de TecnoStock.
 * ============================================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

// Consultamos las categorías junto con la cantidad de productos asociados a cada una
$sql = 'SELECT
            c.id_categoria,
            c.nombre,
            c.descripcion,
            c.estado,
            COUNT(p.id_producto) AS total_productos
        FROM categoria c
        LEFT JOIN producto p ON p.id_categoria = c.id_categoria
        GROUP BY c.id_categoria, c.nombre, c.descripcion, c.estado
        ORDER BY c.estado DESC, c.nombre ASC';
$categorias = $pdo->query($sql)->fetchAll();

$tituloPagina = 'Categorías';
$moduloActivo = 'categorias';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">
            <i class="bi bi-tags text-primary me-2"></i>Categorías de Productos
        </h1>
        <p class="text-muted mb-0">
            Organiza los accesorios tecnológicos en categorías claras para facilitar la búsqueda y el control.
        </p>
    </div>
    <a href="<?= e(url('/categorias/crear.php')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-circle me-1"></i>Nueva categoría
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Nombre</th>
                    <th>Descripción</th>
                    <th class="text-center">Productos asociados</th>
                    <th class="text-center">Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($categorias)): ?>
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted">
                            No hay categorías registradas todavía.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($categorias as $cat): ?>
                        <?php $activa = (int) $cat['estado'] === 1; ?>
                        <tr class="<?= !$activa ? 'table-secondary text-muted' : '' ?>">
                            <td class="fw-semibold"><?= e($cat['nombre']) ?></td>
                            <td><?= e($cat['descripcion'] ?: 'Sin descripción') ?></td>
                            <td class="text-center">
                                <a href="<?= e(url('/productos/index.php?categoria=' . (int) $cat['id_categoria'] . '&estado=todos')) ?>"
                                   class="badge text-bg-light border text-decoration-none">
                                    <?= (int) $cat['total_productos'] ?> producto(s)
                                </a>
                            </td>
                            <td class="text-center">
                                <?php if ($activa): ?>
                                    <span class="badge text-bg-success">Activa</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Inactiva</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= e(url('/categorias/editar.php?id=' . (int) $cat['id_categoria'])) ?>"
                                       class="btn btn-outline-primary"
                                       title="Editar categoría">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST"
                                          action="<?= e(url('/categorias/cambiar_estado.php')) ?>"
                                          class="d-inline form-confirmar"
                                          data-mensaje="<?= $activa
                                              ? '¿Desea desactivar la categoría ' . e($cat['nombre']) . '?'
                                              : '¿Desea reactivar la categoría ' . e($cat['nombre']) . '?' ?>">
                                        <?= campoCsrf() ?>
                                        <input type="hidden" name="id_categoria" value="<?= (int) $cat['id_categoria'] ?>">
                                        <input type="hidden" name="nuevo_estado" value="<?= $activa ? 0 : 1 ?>">
                                        <button type="submit"
                                                class="btn <?= $activa ? 'btn-outline-danger' : 'btn-outline-warning' ?>"
                                                title="<?= $activa ? 'Desactivar' : 'Reactivar' ?>">
                                            <i class="bi <?= $activa ? 'bi-slash-circle' : 'bi-arrow-counterclockwise' ?>"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
