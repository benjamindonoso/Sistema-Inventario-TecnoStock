<?php
/**
 * ============================================================================
 * Archivo: movimientos/index.php
 * Propósito: Consultar el historial de entradas y salidas de inventario con
 *            filtros por producto, tipo de movimiento y rango de fechas.
 * ============================================================================
 * Evidencia directa de RN3:
 * Cada fila muestra fecha y hora, tipo (ENTRADA/SALIDA), producto, cantidad,
 * observación y usuario responsable.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

// Lectura de filtros desde GET
$productoId = filter_var($_GET['id_producto'] ?? '', FILTER_VALIDATE_INT);
$tipoFiltro = strtoupper(trim((string) ($_GET['tipo'] ?? '')));
$fechaDesde = trim((string) ($_GET['desde'] ?? ''));
$fechaHasta = trim((string) ($_GET['hasta'] ?? ''));

// Lista de productos para el filtro desplegable
$productos = $pdo->query(
    'SELECT id_producto, codigo, nombre, estado FROM producto ORDER BY nombre ASC'
)->fetchAll();

// Construcción segura de la consulta con parámetros preparados
$condiciones = [];
$parametros  = [];

if ($productoId !== false && $productoId > 0) {
    $condiciones[] = 'm.id_producto = :id_producto';
    $parametros[':id_producto'] = $productoId;
}

if (in_array($tipoFiltro, ['ENTRADA', 'SALIDA'], true)) {
    $condiciones[] = 'm.tipo = :tipo';
    $parametros[':tipo'] = $tipoFiltro;
}

if ($fechaDesde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesde)) {
    $condiciones[] = 'DATE(m.fecha_hora) >= :desde';
    $parametros[':desde'] = $fechaDesde;
}

if ($fechaHasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)) {
    $condiciones[] = 'DATE(m.fecha_hora) <= :hasta';
    $parametros[':hasta'] = $fechaHasta;
}

$sql = 'SELECT
            m.id_movimiento,
            m.fecha_hora,
            m.tipo,
            m.cantidad,
            m.observacion,
            p.codigo AS producto_codigo,
            p.nombre AS producto_nombre,
            u.nombre AS usuario_nombre
        FROM movimiento m
        INNER JOIN producto p ON p.id_producto = m.id_producto
        INNER JOIN usuario u  ON u.id_usuario  = m.id_usuario';

if (!empty($condiciones)) {
    $sql .= ' WHERE ' . implode(' AND ', $condiciones);
}

$sql .= ' ORDER BY m.fecha_hora DESC, m.id_movimiento DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);
$movimientos = $stmt->fetchAll();

$tituloPagina = 'Movimientos de Inventario';
$moduloActivo = 'movimientos';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">
            <i class="bi bi-arrow-left-right text-primary me-2"></i>Historial de Movimientos
        </h1>
        <p class="text-muted mb-0">
            Registro trazable de todas las entradas y salidas de existencias con fecha, cantidad y usuario responsable.
        </p>
    </div>
    <a href="<?= e(url('/movimientos/crear.php')) ?>" class="btn btn-primary">
        <i class="bi bi-plus-circle me-1"></i>Registrar movimiento
    </a>
</div>

<!-- Filtros de historial -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="<?= e(url('/movimientos/index.php')) ?>" class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
                <label for="id_producto" class="form-label small fw-semibold">Producto</label>
                <select class="form-select" id="id_producto" name="id_producto">
                    <option value="">Todos los productos</option>
                    <?php foreach ($productos as $p): ?>
                        <option value="<?= (int) $p['id_producto'] ?>"
                            <?= ($productoId === (int) $p['id_producto']) ? 'selected' : '' ?>>
                            <?= e($p['codigo']) ?> - <?= e($p['nombre']) ?><?= (int) $p['estado'] === 0 ? ' (Inactivo)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="tipo" class="form-label small fw-semibold">Tipo</label>
                <select class="form-select" id="tipo" name="tipo">
                    <option value="">Todos</option>
                    <option value="ENTRADA" <?= $tipoFiltro === 'ENTRADA' ? 'selected' : '' ?>>Entrada</option>
                    <option value="SALIDA" <?= $tipoFiltro === 'SALIDA' ? 'selected' : '' ?>>Salida</option>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="desde" class="form-label small fw-semibold">Desde</label>
                <input type="date" class="form-control" id="desde" name="desde" value="<?= e($fechaDesde) ?>">
            </div>

            <div class="col-6 col-md-2">
                <label for="hasta" class="form-label small fw-semibold">Hasta</label>
                <input type="date" class="form-control" id="hasta" name="hasta" value="<?= e($fechaHasta) ?>">
            </div>

            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-dark btn-sm flex-grow-1">Filtrar</button>
                <a href="<?= e(url('/movimientos/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpiar</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabla de movimientos -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3">
        <span class="fw-semibold">
            Movimientos registrados: <span class="badge bg-secondary"><?= count($movimientos) ?></span>
        </span>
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
                    <th>Usuario responsable</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($movimientos)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            No se encontraron movimientos para los filtros seleccionados.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($movimientos as $mov): ?>
                        <?php $esEntrada = $mov['tipo'] === 'ENTRADA'; ?>
                        <tr>
                            <td class="text-nowrap small"><?= formatearFechaHora($mov['fecha_hora']) ?></td>
                            <td class="text-center">
                                <?php if ($esEntrada): ?>
                                    <span class="badge text-bg-success">
                                        <i class="bi bi-arrow-down-left me-1"></i>ENTRADA
                                    </span>
                                <?php else: ?>
                                    <span class="badge text-bg-danger">
                                        <i class="bi bi-arrow-up-right me-1"></i>SALIDA
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="font-monospace small text-muted me-1"><?= e($mov['producto_codigo']) ?></span>
                                <span class="fw-semibold"><?= e($mov['producto_nombre']) ?></span>
                            </td>
                            <td class="text-center fw-bold <?= $esEntrada ? 'text-success' : 'text-danger' ?>">
                                <?= $esEntrada ? '+' : '-' ?><?= (int) $mov['cantidad'] ?>
                            </td>
                            <td class="small"><?= e($mov['observacion'] ?: '—') ?></td>
                            <td class="small">
                                <i class="bi bi-person me-1 text-muted"></i><?= e($mov['usuario_nombre']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
