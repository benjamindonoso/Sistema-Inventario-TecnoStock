<?php
/**
 * ============================================================================
 * Archivo: movimientos/crear.php
 * Propósito: Registrar una ENTRADA o SALIDA de inventario actualizando el
 *            stock del producto automáticamente dentro de una transacción PDO.
 * ============================================================================
 * Reglas de negocio garantizadas de forma atómica:
 * - RN2: La cantidad debe ser un entero positivo (> 0).
 * - RN3: Registra fecha_hora, tipo, cantidad, id_producto e id_usuario (sesión).
 * - RN4: Una SALIDA jamás puede dejar el stock bajo cero (validación en JS y
 *        bloqueo transaccional SELECT ... FOR UPDATE en MySQL/PHP).
 * - RN6: Actualiza `producto.stock_actual` automáticamente en la misma
 *        transacción: si falla el UPDATE o el INSERT, se hace rollBack().
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

// Solo permitimos registrar movimientos sobre productos ACTIVOS
$productosActivos = $pdo->query(
    'SELECT id_producto, codigo, nombre, stock_actual, stock_minimo
     FROM producto
     WHERE estado = 1
     ORDER BY nombre ASC'
)->fetchAll();

// Valores iniciales (permite preseleccionar un producto si viene desde el listado)
$datos = [
    'id_producto' => (string) (filter_var($_GET['id_producto'] ?? '', FILTER_VALIDATE_INT) ?: ''),
    'tipo'        => 'ENTRADA',
    'cantidad'    => '1',
    'observacion' => '',
];
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf($_POST['csrf_token'] ?? null)) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
    } else {
        // 1. Validación en servidor de tipo, producto y cantidad > 0
        $validacion = validarDatosMovimiento($_POST);
        $errores    = $validacion['errores'];
        $limpios    = $validacion['limpios'];

        $datos = [
            'id_producto' => (string) $limpios['id_producto'],
            'tipo'        => $limpios['tipo'] ?: 'ENTRADA',
            'cantidad'    => (string) ($_POST['cantidad'] ?? '1'),
            'observacion' => $limpios['observacion'],
        ];

        // 2. Transacción atómica para garantizar integridad del stock (RN4 y RN6)
        if (empty($errores)) {
            try {
                $pdo->beginTransaction();

                // Bloqueamos la fila del producto con FOR UPDATE para evitar
                // condiciones de carrera si dos movimientos ocurren al mismo tiempo.
                $stmtProd = $pdo->prepare(
                    'SELECT id_producto, codigo, nombre, stock_actual, stock_minimo, estado
                     FROM producto
                     WHERE id_producto = :id
                     FOR UPDATE'
                );
                $stmtProd->execute([':id' => $limpios['id_producto']]);
                $prod = $stmtProd->fetch();

                if (!$prod) {
                    $pdo->rollBack();
                    $errores[] = 'El producto seleccionado no existe.';
                } elseif ((int) $prod['estado'] !== 1) {
                    $pdo->rollBack();
                    $errores[] = 'No se pueden registrar movimientos para un producto desactivado.';
                } else {
                    $stockAnterior = (int) $prod['stock_actual'];
                    $cantidad      = $limpios['cantidad'];

                    // Calculamos el nuevo stock según el tipo de movimiento
                    if ($limpios['tipo'] === 'ENTRADA') {
                        $nuevoStock = $stockAnterior + $cantidad;
                    } else {
                        // RN4: Verificamos que una salida nunca deje stock negativo
                        if ($cantidad > $stockAnterior) {
                            $pdo->rollBack();
                            $errores[] = sprintf(
                                'Stock insuficiente para "%s". Stock actual: %d unidad(es); intentó retirar %d.',
                                $prod['nombre'],
                                $stockAnterior,
                                $cantidad
                            );
                        }
                        $nuevoStock = $stockAnterior - $cantidad;
                    }

                    if (empty($errores)) {
                        // Paso A: Actualizar automáticamente el stock en `producto` (RN6)
                        $stmtUpd = $pdo->prepare(
                            'UPDATE producto SET stock_actual = :nuevo_stock WHERE id_producto = :id'
                        );
                        $stmtUpd->execute([
                            ':nuevo_stock' => $nuevoStock,
                            ':id'          => (int) $prod['id_producto'],
                        ]);

                        // Paso B: Insertar el registro del movimiento con fecha, tipo,
                        // cantidad, producto y usuario responsable de la sesión (RN3)
                        $stmtIns = $pdo->prepare(
                            'INSERT INTO movimiento (fecha_hora, tipo, cantidad, observacion, id_producto, id_usuario)
                             VALUES (NOW(), :tipo, :cantidad, :observacion, :id_producto, :id_usuario)'
                        );
                        $stmtIns->execute([
                            ':tipo'        => $limpios['tipo'],
                            ':cantidad'    => $cantidad,
                            ':observacion' => $limpios['observacion'] !== '' ? $limpios['observacion'] : null,
                            ':id_producto' => (int) $prod['id_producto'],
                            ':id_usuario'  => obtenerUsuarioActualId(),
                        ]);
                        $idMovimientoNuevo = (int) $pdo->lastInsertId();

                        // Paso C: Registrar en la bitácora de auditoría dentro de la misma transacción
                        $detalleAud = sprintf(
                            'Registró %s de %d u. en %s (%s). Stock: %d -> %d.%s',
                            $limpios['tipo'],
                            $cantidad,
                            $prod['codigo'],
                            $prod['nombre'],
                            $stockAnterior,
                            $nuevoStock,
                            $limpios['observacion'] !== '' ? ' Obs: ' . $limpios['observacion'] : ''
                        );
                        registrarAuditoria($pdo, 'MOVIMIENTOS', $limpios['tipo'], $detalleAud, $idMovimientoNuevo);

                        // Confirmamos todas las operaciones juntas
                        $pdo->commit();

                        // Informamos claramente el nuevo stock y si quedó en alerta de stock bajo
                        $mensaje = sprintf(
                            'Movimiento de %s (%d u.) registrado para "%s". Nuevo stock: %d.',
                            $limpios['tipo'],
                            $cantidad,
                            $prod['nombre'],
                            $nuevoStock
                        );
                        if ($nuevoStock < (int) $prod['stock_minimo']) {
                            establecerFlash(
                                'warning',
                                $mensaje . ' ¡Atención! El stock quedó bajo el mínimo definido (' . (int) $prod['stock_minimo'] . ').'
                            );
                        } else {
                            establecerFlash('success', $mensaje);
                        }

                        redirigir('/movimientos/index.php');
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[TecnoStock][Crear Movimiento] ' . $e->getMessage());
                $errores[] = 'Ocurrió un error al registrar el movimiento. No se modificó el stock.';
            }
        }
    }
}

$tituloPagina = 'Registrar Movimiento';
$moduloActivo = 'movimientos';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1 class="h3 fw-bold mb-1">Registrar Entrada o Salida</h1>
                <p class="text-muted small mb-0">
                    El stock del producto se actualizará automáticamente y quedará asociado a tu usuario
                    (<strong><?= e(obtenerUsuarioActualNombre()) ?></strong>).
                </p>
            </div>
            <a href="<?= e(url('/movimientos/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Ver historial
            </a>
        </div>

        <?php if (!empty($errores)): ?>
            <div class="alert alert-danger shadow-sm">
                <strong><i class="bi bi-exclamation-octagon-fill me-1"></i>No se pudo registrar el movimiento:</strong>
                <ul class="mb-0 mt-2">
                    <?php foreach ($errores as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (empty($productosActivos)): ?>
            <div class="alert alert-warning">
                No existen productos activos disponibles.
                <a href="<?= e(url('/productos/crear.php')) ?>" class="alert-link">Registre un producto primero</a>.
            </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <form method="POST" action="<?= e(url('/movimientos/crear.php')) ?>" id="formMovimiento" novalidate>
                    <?= campoCsrf() ?>

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="id_producto" class="form-label fw-semibold">Producto <span class="text-danger">*</span></label>
                            <select class="form-select" id="id_producto" name="id_producto" required>
                                <option value="" data-stock="" data-minimo="">Seleccione un producto activo...</option>
                                <?php foreach ($productosActivos as $p): ?>
                                    <option value="<?= (int) $p['id_producto'] ?>"
                                            data-stock="<?= (int) $p['stock_actual'] ?>"
                                            data-minimo="<?= (int) $p['stock_minimo'] ?>"
                                        <?= ((string) $p['id_producto'] === $datos['id_producto']) ? 'selected' : '' ?>>
                                        <?= e($p['codigo']) ?> - <?= e($p['nombre']) ?> (Stock actual: <?= (int) $p['stock_actual'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Seleccione un producto.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="tipo" class="form-label fw-semibold">Tipo de movimiento <span class="text-danger">*</span></label>
                            <select class="form-select" id="tipo" name="tipo" required>
                                <option value="ENTRADA" <?= $datos['tipo'] === 'ENTRADA' ? 'selected' : '' ?>>
                                    ENTRADA (Suma existencias)
                                </option>
                                <option value="SALIDA" <?= $datos['tipo'] === 'SALIDA' ? 'selected' : '' ?>>
                                    SALIDA (Descuenta existencias)
                                </option>
                            </select>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="cantidad" class="form-label fw-semibold">Cantidad <span class="text-danger">*</span></label>
                            <input type="number"
                                   class="form-control"
                                   id="cantidad"
                                   name="cantidad"
                                   min="1"
                                   step="1"
                                   value="<?= e($datos['cantidad']) ?>"
                                   required>
                            <div class="invalid-feedback" id="cantidadFeedback">
                                La cantidad debe ser un entero mayor que 0 y no superar el stock disponible en salidas.
                            </div>
                        </div>

                        <!-- Panel dinámico actualizado por JS con el stock actual y proyectado -->
                        <div class="col-12">
                            <div id="resumenStockBox" class="alert alert-light border d-none mb-0 small">
                                <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
                                    <div>
                                        Stock actual: <strong id="lblStockActual">0</strong> &middot;
                                        Stock mínimo: <strong id="lblStockMinimo">0</strong>
                                    </div>
                                    <div>
                                        Stock resultante estimado: <strong id="lblStockProyectado" class="fs-6">0</strong>
                                    </div>
                                </div>
                                <div id="alertaStockProyectado" class="mt-2 fw-semibold"></div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="observacion" class="form-label fw-semibold">Observación</label>
                            <input type="text"
                                   class="form-control"
                                   id="observacion"
                                   name="observacion"
                                   maxlength="255"
                                   value="<?= e($datos['observacion']) ?>"
                                   placeholder="Ej. Compra factura #451, Venta cliente local, Ajuste de bodega...">
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="d-flex justify-content-end gap-2">
                        <a href="<?= e(url('/movimientos/index.php')) ?>" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary" <?= empty($productosActivos) ? 'disabled' : '' ?>>
                            <i class="bi bi-check2-circle me-1"></i>Registrar movimiento
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
