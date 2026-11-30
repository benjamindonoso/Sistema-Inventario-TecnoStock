<?php
/**
 * ============================================================================
 * Archivo: dashboard.php
 * Propósito: Panel principal de TecnoStock tras iniciar sesión.
 * ============================================================================
 * Muestra:
 * 1. Tarjetas resumen (KPIs): productos activos, unidades totales en stock,
 *    productos con alerta de stock bajo y movimientos registrados hoy.
 * 2. Alerta visual destacada con los productos cuyo stock_actual < stock_minimo.
 * 3. Últimos 8 movimientos registrados en el inventario.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

// ----------------------------------------------------------------------------
// 1. Consultas de indicadores principales (KPIs)
// ----------------------------------------------------------------------------
$totalProductosActivos = (int) $pdo->query(
    'SELECT COUNT(*) FROM producto WHERE estado = 1'
)->fetchColumn();

$totalUnidadesStock = (int) $pdo->query(
    'SELECT COALESCE(SUM(stock_actual), 0) FROM producto WHERE estado = 1'
)->fetchColumn();

$totalCategoriasActivas = (int) $pdo->query(
    'SELECT COUNT(*) FROM categoria WHERE estado = 1'
)->fetchColumn();

$movimientosHoy = (int) $pdo->query(
    'SELECT COUNT(*) FROM movimiento WHERE DATE(fecha_hora) = CURDATE()'
)->fetchColumn();

// ----------------------------------------------------------------------------
// 2. Consulta de productos activos con stock bajo el mínimo definido (RN7)
// ----------------------------------------------------------------------------
$productosStockBajo = $pdo->query(
    'SELECT
         p.id_producto,
         p.codigo,
         p.nombre,
         p.stock_actual,
         p.stock_minimo,
         c.nombre AS categoria_nombre
     FROM producto p
     INNER JOIN categoria c ON c.id_categoria = p.id_categoria
     WHERE p.estado = 1 AND p.stock_actual < p.stock_minimo
     ORDER BY (p.stock_minimo - p.stock_actual) DESC, p.nombre ASC'
)->fetchAll();

// ----------------------------------------------------------------------------
// 3. Últimos 8 movimientos registrados
// ----------------------------------------------------------------------------
$ultimosMovimientos = $pdo->query(
    'SELECT
         m.fecha_hora,
         m.tipo,
         m.cantidad,
         m.observacion,
         p.codigo AS producto_codigo,
         p.nombre AS producto_nombre,
         u.nombre AS usuario_nombre
     FROM movimiento m
     INNER JOIN producto p ON p.id_producto = m.id_producto
     INNER JOIN usuario u  ON u.id_usuario  = m.id_usuario
     ORDER BY m.fecha_hora DESC, m.id_movimiento DESC
     LIMIT 8'
)->fetchAll();

$tituloPagina = 'Panel Principal';
$moduloActivo = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Encabezado y accesos rápidos -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Panel de Control de Inventario</h1>
        <p class="text-muted mb-0">
            Resumen en tiempo real del catálogo, existencias y alertas de reposición de TecnoStock.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('/productos/crear.php')) ?>" class="btn btn-primary">
            <i class="bi bi-plus-circle me-1"></i>Nuevo producto
        </a>
        <a href="<?= e(url('/movimientos/crear.php')) ?>" class="btn btn-success">
            <i class="bi bi-arrow-left-right me-1"></i>Registrar entrada / salida
        </a>
    </div>
</div>

<!-- Tarjetas de indicadores (KPIs) -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100 kpi-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Productos activos</div>
                        <div class="fs-2 fw-bold"><?= $totalProductosActivos ?></div>
                    </div>
                    <div class="kpi-icon bg-primary-subtle text-primary">
                        <i class="bi bi-cpu fs-4"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2"><?= $totalCategoriasActivas ?> categorías activas</div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100 kpi-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Unidades en stock</div>
                        <div class="fs-2 fw-bold"><?= $totalUnidadesStock ?></div>
                    </div>
                    <div class="kpi-icon bg-info-subtle text-info">
                        <i class="bi bi-boxes fs-4"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2">Suma de existencias activas</div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100 kpi-card <?= count($productosStockBajo) > 0 ? 'border-start border-danger border-4' : '' ?>">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Alertas de stock bajo</div>
                        <div class="fs-2 fw-bold <?= count($productosStockBajo) > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= count($productosStockBajo) ?>
                        </div>
                    </div>
                    <div class="kpi-icon <?= count($productosStockBajo) > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' ?>">
                        <i class="bi <?= count($productosStockBajo) > 0 ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill' ?> fs-4"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2">Stock actual &lt; stock mínimo</div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100 kpi-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-muted small fw-semibold">Movimientos hoy</div>
                        <div class="fs-2 fw-bold"><?= $movimientosHoy ?></div>
                    </div>
                    <div class="kpi-icon bg-success-subtle text-success">
                        <i class="bi bi-arrow-left-right fs-4"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2">Entradas y salidas del día</div>
            </div>
        </div>
    </div>
</div>

<!-- Sección destacada de ALERTA DE STOCK BAJO -->
<?php if (!empty($productosStockBajo)): ?>
    <div class="card border-danger border-opacity-50 shadow-sm mb-4">
        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                Alerta de reposición: <?= count($productosStockBajo) ?> producto(s) con stock bajo el mínimo
            </span>
            <a href="<?= e(url('/productos/index.php?solo_bajo_stock=1')) ?>" class="btn btn-sm btn-light text-danger fw-semibold">
                Ver todos
            </a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Código</th>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th class="text-center">Stock actual</th>
                        <th class="text-center">Stock mínimo</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($productosStockBajo as $alerta): ?>
                        <tr>
                            <td class="font-monospace fw-semibold"><?= e($alerta['codigo']) ?></td>
                            <td class="fw-semibold"><?= e($alerta['nombre']) ?></td>
                            <td><span class="badge text-bg-light border"><?= e($alerta['categoria_nombre']) ?></span></td>
                            <td class="text-center">
                                <span class="badge bg-danger fs-6"><?= (int) $alerta['stock_actual'] ?></span>
                            </td>
                            <td class="text-center fw-semibold text-muted"><?= (int) $alerta['stock_minimo'] ?></td>
                            <td class="text-end">
                                <a href="<?= e(url('/movimientos/crear.php?id_producto=' . (int) $alerta['id_producto'])) ?>"
                                   class="btn btn-sm btn-outline-success">
                                    <i class="bi bi-plus-lg me-1"></i>Reponer
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-success shadow-sm mb-4">
        <i class="bi bi-check-circle-fill me-2"></i>
        <strong>Inventario saludable:</strong> todos los productos activos se encuentran sobre su stock mínimo.
    </div>
<?php endif; ?>

<!-- Últimos movimientos registrados -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">
            <i class="bi bi-clock-history me-1 text-primary"></i>Últimos movimientos de inventario
        </h2>
        <a href="<?= e(url('/movimientos/index.php')) ?>" class="btn btn-sm btn-outline-primary">
            Ver historial completo
        </a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha y hora</th>
                    <th class="text-center">Tipo</th>
                    <th>Producto</th>
                    <th class="text-center">Cantidad</th>
                    <th>Observación</th>
                    <th>Responsable</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ultimosMovimientos)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">
                            Aún no se han registrado movimientos de inventario.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($ultimosMovimientos as $mov): ?>
                        <?php $esEntrada = $mov['tipo'] === 'ENTRADA'; ?>
                        <tr>
                            <td class="small text-nowrap"><?= formatearFechaHora($mov['fecha_hora']) ?></td>
                            <td class="text-center">
                                <span class="badge <?= $esEntrada ? 'text-bg-success' : 'text-bg-danger' ?>">
                                    <?= e($mov['tipo']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="font-monospace small text-muted me-1"><?= e($mov['producto_codigo']) ?></span>
                                <span class="fw-semibold"><?= e($mov['producto_nombre']) ?></span>
                            </td>
                            <td class="text-center fw-bold <?= $esEntrada ? 'text-success' : 'text-danger' ?>">
                                <?= $esEntrada ? '+' : '-' ?><?= (int) $mov['cantidad'] ?>
                            </td>
                            <td class="small"><?= e($mov['observacion'] ?: '—') ?></td>
                            <td class="small"><?= e($mov['usuario_nombre']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
