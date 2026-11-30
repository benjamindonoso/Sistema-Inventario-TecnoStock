<?php
/**
 * ============================================================================
 * Archivo: productos/editar.php
 * Propósito: Modificar los datos de un producto existente (código, nombre,
 *            categoría, descripción, precio, stock actual y stock mínimo).
 * ============================================================================
 * Reglas de negocio aplicadas:
 * - RN1: Al editar el código, valida que no pertenezca a OTRO producto distinto.
 * - RN2: Precio, stock actual y stock mínimo no pueden ser negativos.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

// Validamos el ID recibido por GET
$idProducto = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($idProducto === false || $idProducto <= 0) {
    establecerFlash('danger', 'Identificador de producto no válido.');
    redirigir('/productos/index.php');
}

// Buscamos el producto en la base de datos
$stmtProd = $pdo->prepare('SELECT * FROM producto WHERE id_producto = :id LIMIT 1');
$stmtProd->execute([':id' => $idProducto]);
$producto = $stmtProd->fetch();

if (!$producto) {
    establecerFlash('danger', 'El producto solicitado no existe.');
    redirigir('/productos/index.php');
}

// Cargamos categorías activas + la categoría actual del producto (aunque esté inactiva)
$stmtCats = $pdo->prepare(
    'SELECT id_categoria, nombre, estado
     FROM categoria
     WHERE estado = 1 OR id_categoria = :cat_actual
     ORDER BY nombre ASC'
);
$stmtCats->execute([':cat_actual' => (int) $producto['id_categoria']]);
$categorias = $stmtCats->fetchAll();

// Inicializamos los campos con los valores actuales de la base de datos
$datos = [
    'codigo'       => $producto['codigo'],
    'nombre'       => $producto['nombre'],
    'descripcion'  => (string) ($producto['descripcion'] ?? ''),
    'id_categoria' => (string) $producto['id_categoria'],
    'precio'       => (string) $producto['precio'],
    'stock_actual' => (string) $producto['stock_actual'],
    'stock_minimo' => (string) $producto['stock_minimo'],
];
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf($_POST['csrf_token'] ?? null)) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
    } else {
        $validacion = validarDatosProducto($_POST);
        $errores    = $validacion['errores'];
        $limpios    = $validacion['limpios'];

        $datos = [
            'codigo'       => $limpios['codigo'],
            'nombre'       => $limpios['nombre'],
            'descripcion'  => $limpios['descripcion'],
            'id_categoria' => (string) $limpios['id_categoria'],
            'precio'       => (string) ($_POST['precio'] ?? ''),
            'stock_actual' => (string) ($_POST['stock_actual'] ?? ''),
            'stock_minimo' => (string) ($_POST['stock_minimo'] ?? ''),
        ];

        if (empty($errores)) {
            // Verificamos que la categoría exista
            $stmtCat = $pdo->prepare('SELECT COUNT(*) FROM categoria WHERE id_categoria = :id');
            $stmtCat->execute([':id' => $limpios['id_categoria']]);
            if ((int) $stmtCat->fetchColumn() === 0) {
                $errores[] = 'La categoría seleccionada no existe.';
            }

            // RN1: Verificamos que el código no esté repetido en OTRO producto
            $stmtCod = $pdo->prepare(
                'SELECT COUNT(*) FROM producto WHERE codigo = :codigo AND id_producto <> :id'
            );
            $stmtCod->execute([
                ':codigo' => $limpios['codigo'],
                ':id'     => $idProducto,
            ]);
            if ((int) $stmtCod->fetchColumn() > 0) {
                $errores[] = 'El código "' . $limpios['codigo'] . '" ya pertenece a otro producto.';
            }
        }

        if (empty($errores)) {
            try {
                $sql = 'UPDATE producto
                        SET codigo = :codigo,
                            nombre = :nombre,
                            descripcion = :descripcion,
                            precio = :precio,
                            stock_actual = :stock_actual,
                            stock_minimo = :stock_minimo,
                            id_categoria = :id_categoria
                        WHERE id_producto = :id_producto';
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':codigo'       => $limpios['codigo'],
                    ':nombre'       => $limpios['nombre'],
                    ':descripcion'  => $limpios['descripcion'] !== '' ? $limpios['descripcion'] : null,
                    ':precio'       => $limpios['precio'],
                    ':stock_actual' => $limpios['stock_actual'],
                    ':stock_minimo' => $limpios['stock_minimo'],
                    ':id_categoria' => $limpios['id_categoria'],
                    ':id_producto'  => $idProducto,
                ]);

                // Construimos un resumen legible de qué campos cambiaron para auditoría
                $cambios = [];
                if ($producto['codigo'] !== $limpios['codigo']) {
                    $cambios[] = "código {$producto['codigo']} -> {$limpios['codigo']}";
                }
                if ($producto['nombre'] !== $limpios['nombre']) {
                    $cambios[] = "nombre '{$producto['nombre']}' -> '{$limpios['nombre']}'";
                }
                if ((float) $producto['precio'] !== (float) $limpios['precio']) {
                    $cambios[] = 'precio ' . formatearPrecio($producto['precio']) . ' -> ' . formatearPrecio($limpios['precio']);
                }
                if ((int) $producto['stock_actual'] !== (int) $limpios['stock_actual']) {
                    $cambios[] = "stock {$producto['stock_actual']} -> {$limpios['stock_actual']}";
                }
                if ((int) $producto['stock_minimo'] !== (int) $limpios['stock_minimo']) {
                    $cambios[] = "stock mín. {$producto['stock_minimo']} -> {$limpios['stock_minimo']}";
                }
                if ((int) $producto['id_categoria'] !== (int) $limpios['id_categoria']) {
                    $cambios[] = "categoría ID {$producto['id_categoria']} -> {$limpios['id_categoria']}";
                }
                if ((string) ($producto['descripcion'] ?? '') !== $limpios['descripcion']) {
                    $cambios[] = 'descripción actualizada';
                }

                $resumenCambios = !empty($cambios)
                    ? implode(', ', $cambios)
                    : 'guardó sin cambios en los valores';

                registrarAuditoria(
                    $pdo,
                    'PRODUCTOS',
                    'EDITAR',
                    sprintf('Editó producto %s (%s): %s.', $limpios['codigo'], $limpios['nombre'], $resumenCambios),
                    $idProducto
                );

                establecerFlash('success', 'Producto "' . $limpios['nombre'] . '" actualizado correctamente.');
                redirigir('/productos/index.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errores[] = 'El código ingresado ya está en uso por otro producto.';
                } else {
                    error_log('[TecnoStock][Editar Producto] ' . $e->getMessage());
                    $errores[] = 'No se pudo actualizar el producto. Intente nuevamente.';
                }
            }
        }
    }
}

$tituloPagina = 'Editar Producto';
$moduloActivo = 'productos';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1 class="h3 fw-bold mb-1">Editar Producto</h1>
                <p class="text-muted small mb-0">
                    Modificando <span class="fw-semibold font-monospace"><?= e($producto['codigo']) ?></span>
                    <?php if ((int) $producto['estado'] === 0): ?>
                        <span class="badge text-bg-secondary ms-1">Inactivo</span>
                    <?php endif; ?>
                </p>
            </div>
            <a href="<?= e(url('/productos/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Volver al listado
            </a>
        </div>

        <?php if (!empty($errores)): ?>
            <div class="alert alert-danger shadow-sm">
                <strong><i class="bi bi-exclamation-octagon-fill me-1"></i>Corrija los siguientes errores:</strong>
                <ul class="mb-0 mt-2">
                    <?php foreach ($errores as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <form method="POST" action="<?= e(url('/productos/editar.php?id=' . $idProducto)) ?>" id="formProducto" novalidate>
                    <?= campoCsrf() ?>

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label for="codigo" class="form-label fw-semibold">Código <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control text-uppercase"
                                   id="codigo"
                                   name="codigo"
                                   maxlength="30"
                                   value="<?= e($datos['codigo']) ?>"
                                   required>
                            <div class="invalid-feedback">Ingrese un código válido.</div>
                        </div>

                        <div class="col-12 col-md-8">
                            <label for="nombre" class="form-label fw-semibold">Nombre del producto <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control"
                                   id="nombre"
                                   name="nombre"
                                   maxlength="120"
                                   value="<?= e($datos['nombre']) ?>"
                                   required>
                            <div class="invalid-feedback">El nombre es obligatorio.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="id_categoria" class="form-label fw-semibold">Categoría <span class="text-danger">*</span></label>
                            <select class="form-select" id="id_categoria" name="id_categoria" required>
                                <option value="">Seleccione una categoría...</option>
                                <?php foreach ($categorias as $cat): ?>
                                    <option value="<?= (int) $cat['id_categoria'] ?>"
                                        <?= ((string) $cat['id_categoria'] === (string) $datos['id_categoria']) ? 'selected' : '' ?>>
                                        <?= e($cat['nombre']) ?><?= (int) $cat['estado'] === 0 ? ' (Inactiva)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Seleccione una categoría.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="precio" class="form-label fw-semibold">Precio (CLP) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number"
                                       class="form-control"
                                       id="precio"
                                       name="precio"
                                       min="0"
                                       step="0.01"
                                       value="<?= e($datos['precio']) ?>"
                                       required>
                                <div class="invalid-feedback">El precio no puede ser negativo.</div>
                            </div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="stock_actual" class="form-label fw-semibold">Stock actual <span class="text-danger">*</span></label>
                            <input type="number"
                                   class="form-control"
                                   id="stock_actual"
                                   name="stock_actual"
                                   min="0"
                                   step="1"
                                   value="<?= e($datos['stock_actual']) ?>"
                                   required>
                            <div class="form-text">Para dejar trazabilidad de entradas o salidas, prefiera el módulo de Movimientos.</div>
                            <div class="invalid-feedback">El stock actual debe ser entero &ge; 0.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="stock_minimo" class="form-label fw-semibold">Stock mínimo de alerta <span class="text-danger">*</span></label>
                            <input type="number"
                                   class="form-control"
                                   id="stock_minimo"
                                   name="stock_minimo"
                                   min="0"
                                   step="1"
                                   value="<?= e($datos['stock_minimo']) ?>"
                                   required>
                            <div class="invalid-feedback">El stock mínimo debe ser entero &ge; 0.</div>
                        </div>

                        <div class="col-12">
                            <label for="descripcion" class="form-label fw-semibold">Descripción</label>
                            <textarea class="form-control"
                                      id="descripcion"
                                      name="descripcion"
                                      rows="3"><?= e($datos['descripcion']) ?></textarea>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="d-flex justify-content-end gap-2">
                        <a href="<?= e(url('/productos/index.php')) ?>" class="btn btn-outline-secondary">Cancelar</a>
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
