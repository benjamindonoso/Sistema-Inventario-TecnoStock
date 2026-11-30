<?php
/**
 * ============================================================================
 * Archivo: productos/index.php
 * Propósito: Listar, buscar y filtrar los productos del catálogo TecnoStock.
 * ============================================================================
 * Funcionalidades cubiertas:
 * - Consultar el listado completo de productos con su categoría y estado.
 * - Buscar por nombre, código o categoría (combinables).
 * - Filtrar por estado (activos, inactivos o todos) y por stock bajo.
 * - Mostrar indicador visual claro cuando stock_actual < stock_minimo (RN7).
 * - Accesos directos para editar, registrar movimiento y desactivar/reactivar.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Solo usuarios autenticados pueden acceder al inventario
requerirAutenticacion();

$pdo = obtenerConexion();

// ----------------------------------------------------------------------------
// 1. Lectura y saneamiento de parámetros de búsqueda/filtro desde la URL (GET)
// ----------------------------------------------------------------------------
$busqueda       = trim((string) ($_GET['q'] ?? ''));
$categoriaId    = filter_var($_GET['categoria'] ?? '', FILTER_VALIDATE_INT);
$estadoFiltro   = (string) ($_GET['estado'] ?? 'activos'); // 'activos' | 'inactivos' | 'todos'
$soloBajoStock  = isset($_GET['solo_bajo_stock']) && $_GET['solo_bajo_stock'] === '1';

// Cargamos todas las categorías para poblar el selector desplegable de filtro
$categorias = $pdo->query(
    'SELECT id_categoria, nombre, estado FROM categoria ORDER BY nombre ASC'
)->fetchAll();

// ----------------------------------------------------------------------------
// 2. Construcción dinámica de la consulta SQL con parámetros preparados (PDO)
//    Nota: nunca concatenamos texto del usuario directamente al SQL; cada valor
//    viaja ligado en $parametros para garantizar protección contra SQL Injection.
// ----------------------------------------------------------------------------
$condiciones = [];
$parametros  = [];

if ($busqueda !== '') {
    $condiciones[] = '(p.codigo LIKE :q_codigo OR p.nombre LIKE :q_nombre OR c.nombre LIKE :q_cat)';
    $patron = '%' . $busqueda . '%';
    $parametros[':q_codigo'] = $patron;
    $parametros[':q_nombre'] = $patron;
    $parametros[':q_cat']    = $patron;
}

if ($categoriaId !== false && $categoriaId > 0) {
    $condiciones[] = 'p.id_categoria = :id_categoria';
    $parametros[':id_categoria'] = $categoriaId;
}

if ($estadoFiltro === 'activos') {
    $condiciones[] = 'p.estado = 1';
} elseif ($estadoFiltro === 'inactivos') {
    $condiciones[] = 'p.estado = 0';
}

if ($soloBajoStock) {
    $condiciones[] = 'p.estado = 1 AND p.stock_actual < p.stock_minimo';
}

$sql = 'SELECT
            p.id_producto,
            p.codigo,
            p.nombre,
            p.descripcion,
            p.precio,
            p.stock_actual,
            p.stock_minimo,
            p.estado,
            c.nombre AS categoria_nombre,
            (SELECT COUNT(*) FROM movimiento m WHERE m.id_producto = p.id_producto) AS total_movimientos
        FROM producto p
        INNER JOIN categoria c ON c.id_categoria = p.id_categoria';

if (!empty($condiciones)) {
    $sql .= ' WHERE ' . implode(' AND ', $condiciones);
}

// Ordenamos destacando primero los activos con stock bajo y luego por nombre
$sql .= ' ORDER BY p.estado DESC, (p.stock_actual < p.stock_minimo) DESC, p.nombre ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);
$productos = $stmt->fetchAll();

$tituloPagina = 'Productos';
$moduloActivo = 'productos';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Encabezado de página y acción principal -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">
            <i class="bi bi-cpu text-primary me-2"></i>Catálogo de Productos
        </h1>
        <p class="text-muted mb-0">
            Administra los accesorios tecnológicos, controla el stock disponible y desactiva artículos descontinuados.
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/movimientos/crear.php')) ?>" class="btn btn-outline-primary">
            <i class="bi bi-arrow-left-right me-1"></i>Registrar movimiento
        </a>
        <a href="<?= e(url('/productos/crear.php')) ?>" class="btn btn-primary">
            <i class="bi bi-plus-circle me-1"></i>Nuevo producto
        </a>
    </div>
</div>

<!-- Formulario de búsqueda y filtros -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="<?= e(url('/productos/index.php')) ?>" class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
                <label for="q" class="form-label small fw-semibold">Buscar por código, nombre o categoría</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text"
                           class="form-control"
                           id="q"
                           name="q"
                           value="<?= e($busqueda) ?>"
                           placeholder="Ej. AUD-001, Mouse, Audio...">
                </div>
            </div>

            <div class="col-12 col-md-3">
                <label for="categoria" class="form-label small fw-semibold">Categoría</label>
                <select class="form-select" id="categoria" name="categoria">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= (int) $cat['id_categoria'] ?>"
                            <?= ($categoriaId === (int) $cat['id_categoria']) ? 'selected' : '' ?>>
                            <?= e($cat['nombre']) ?><?= (int) $cat['estado'] === 0 ? ' (Inactiva)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="estado" class="form-label small fw-semibold">Estado</label>
                <select class="form-select" id="estado" name="estado">
                    <option value="activos" <?= $estadoFiltro === 'activos' ? 'selected' : '' ?>>Activos</option>
                    <option value="inactivos" <?= $estadoFiltro === 'inactivos' ? 'selected' : '' ?>>Inactivos</option>
                    <option value="todos" <?= $estadoFiltro === 'todos' ? 'selected' : '' ?>>Todos</option>
                </select>
            </div>

            <div class="col-6 col-md-3">
                <div class="form-check mb-2">
                    <input class="form-check-input"
                           type="checkbox"
                           value="1"
                           id="solo_bajo_stock"
                           name="solo_bajo_stock"
                           <?= $soloBajoStock ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold text-danger" for="solo_bajo_stock">
                        Solo stock bajo el mínimo
                    </label>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm flex-grow-1">
                        <i class="bi bi-funnel me-1"></i>Filtrar
                    </button>
                    <a href="<?= e(url('/productos/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
                        Limpiar
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Tabla responsiva de resultados -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <span class="fw-semibold">
            Resultados encontrados: <span class="badge bg-secondary"><?= count($productos) ?></span>
        </span>
        <span class="small text-muted">
            <span class="badge bg-danger me-1">Stock bajo</span> indica que el stock actual es menor al stock mínimo.
        </span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Código</th>
                    <th>Producto</th>
                    <th>Categoría</th>
                    <th class="text-end">Precio</th>
                    <th class="text-center">Stock actual / mín.</th>
                    <th class="text-center">Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($productos)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                            No se encontraron productos con los filtros aplicados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($productos as $prod): ?>
                        <?php
                            $estaActivo = (int) $prod['estado'] === 1;
                            // Regla visual: alerta cuando stock_actual < stock_minimo en productos activos
                            $stockBajo  = $estaActivo && ((int) $prod['stock_actual'] < (int) $prod['stock_minimo']);
                        ?>
                        <tr class="<?= $stockBajo ? 'table-danger-subtle fila-stock-bajo' : (!$estaActivo ? 'table-secondary text-muted' : '') ?>">
                            <td class="fw-semibold font-monospace"><?= e($prod['codigo']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($prod['nombre']) ?></div>
                                <?php if (!empty($prod['descripcion'])): ?>
                                    <div class="small text-muted text-truncate" style="max-width: 280px;"
                                         title="<?= e($prod['descripcion']) ?>">
                                        <?= e($prod['descripcion']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge text-bg-light border"><?= e($prod['categoria_nombre']) ?></span>
                            </td>
                            <td class="text-end fw-semibold"><?= formatearPrecio($prod['precio']) ?></td>
                            <td class="text-center">
                                <span class="fw-bold <?= $stockBajo ? 'text-danger' : '' ?>">
                                    <?= (int) $prod['stock_actual'] ?>
                                </span>
                                <span class="text-muted small">/ <?= (int) $prod['stock_minimo'] ?></span>
                                <?php if ($stockBajo): ?>
                                    <div class="mt-1">
                                        <span class="badge bg-danger">
                                            <i class="bi bi-exclamation-triangle-fill me-1"></i>Stock bajo
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($estaActivo): ?>
                                    <span class="badge text-bg-success">Activo</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm" role="group">
                                    <?php if ($estaActivo): ?>
                                        <a href="<?= e(url('/movimientos/crear.php?id_producto=' . (int) $prod['id_producto'])) ?>"
                                           class="btn btn-outline-success"
                                           title="Registrar entrada o salida">
                                            <i class="bi bi-arrow-left-right"></i>
                                        </a>
                                    <?php endif; ?>

                                    <a href="<?= e(url('/productos/editar.php?id=' . (int) $prod['id_producto'])) ?>"
                                       class="btn btn-outline-primary"
                                       title="Editar producto">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <!-- Formulario POST con CSRF para desactivar o reactivar (borrado lógico RN5) -->
                                    <form method="POST"
                                          action="<?= e(url('/productos/cambiar_estado.php')) ?>"
                                          class="d-inline form-confirmar"
                                          data-mensaje="<?= $estaActivo
                                              ? '¿Desea desactivar el producto ' . e($prod['codigo']) . '? No se eliminará físicamente para conservar el historial de movimientos.'
                                              : '¿Desea reactivar el producto ' . e($prod['codigo']) . ' en el catálogo?' ?>">
                                        <?= campoCsrf() ?>
                                        <input type="hidden" name="id_producto" value="<?= (int) $prod['id_producto'] ?>">
                                        <input type="hidden" name="nuevo_estado" value="<?= $estaActivo ? 0 : 1 ?>">
                                        <button type="submit"
                                                class="btn <?= $estaActivo ? 'btn-outline-danger' : 'btn-outline-warning' ?>"
                                                title="<?= $estaActivo ? 'Desactivar producto' : 'Reactivar producto' ?>">
                                            <i class="bi <?= $estaActivo ? 'bi-slash-circle' : 'bi-arrow-counterclockwise' ?>"></i>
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
