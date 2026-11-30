<?php
/**
 * ============================================================================
 * Archivo: productos/crear.php
 * Propósito: Registrar un nuevo producto en el catálogo de TecnoStock.
 * ============================================================================
 * Reglas de negocio aplicadas:
 * - RN1: Verifica que el código de producto no esté repetido antes de insertar
 *        (y además maneja la restricción UNIQUE de MySQL).
 * - RN2: Precio, stock actual y stock mínimo no pueden ser negativos.
 * - Doble validación: inmediata en JavaScript y obligatoria en PHP.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

// Obtenemos únicamente las categorías activas para asociar al nuevo producto
$categorias = $pdo->query(
    'SELECT id_categoria, nombre FROM categoria WHERE estado = 1 ORDER BY nombre ASC'
)->fetchAll();

// Valores por defecto para repoblar el formulario si ocurre un error de validación
$datos = [
    'codigo'       => '',
    'nombre'       => '',
    'descripcion'  => '',
    'id_categoria' => '',
    'precio'       => '',
    'stock_actual' => '0',
    'stock_minimo' => '5',
];
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Validación de token CSRF
    if (!validarCsrf($_POST['csrf_token'] ?? null)) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
    } else {
        // 2. Validación de reglas de negocio en servidor (helper centralizado)
        $validacion = validarDatosProducto($_POST);
        $errores    = $validacion['errores'];
        $limpios    = $validacion['limpios'];

        // Conservamos los valores ingresados para no hacer perder tiempo al usuario
        $datos = [
            'codigo'       => $limpios['codigo'],
            'nombre'       => $limpios['nombre'],
            'descripcion'  => $limpios['descripcion'],
            'id_categoria' => (string) $limpios['id_categoria'],
            'precio'       => (string) ($_POST['precio'] ?? ''),
            'stock_actual' => (string) ($_POST['stock_actual'] ?? '0'),
            'stock_minimo' => (string) ($_POST['stock_minimo'] ?? '0'),
        ];

        // 3. Validaciones contra la base de datos (categoría existente y código único)
        if (empty($errores)) {
            // Verificamos que la categoría seleccionada exista y esté activa
            $stmtCat = $pdo->prepare('SELECT COUNT(*) FROM categoria WHERE id_categoria = :id AND estado = 1');
            $stmtCat->execute([':id' => $limpios['id_categoria']]);
            if ((int) $stmtCat->fetchColumn() === 0) {
                $errores[] = 'La categoría seleccionada no existe o se encuentra inactiva.';
            }

            // RN1: Verificamos explícitamente si ya existe otro producto con el mismo código
            $stmtCod = $pdo->prepare('SELECT COUNT(*) FROM producto WHERE codigo = :codigo');
            $stmtCod->execute([':codigo' => $limpios['codigo']]);
            if ((int) $stmtCod->fetchColumn() > 0) {
                $errores[] = 'Ya existe un producto registrado con el código "' . $limpios['codigo'] . '".';
            }
        }

        // 4. Inserción segura con consulta preparada PDO
        if (empty($errores)) {
            try {
                $sql = 'INSERT INTO producto
                            (codigo, nombre, descripcion, precio, stock_actual, stock_minimo, estado, id_categoria)
                        VALUES
                            (:codigo, :nombre, :descripcion, :precio, :stock_actual, :stock_minimo, 1, :id_categoria)';
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':codigo'       => $limpios['codigo'],
                    ':nombre'       => $limpios['nombre'],
                    ':descripcion'  => $limpios['descripcion'] !== '' ? $limpios['descripcion'] : null,
                    ':precio'       => $limpios['precio'],
                    ':stock_actual' => $limpios['stock_actual'],
                    ':stock_minimo' => $limpios['stock_minimo'],
                    ':id_categoria' => $limpios['id_categoria'],
                ]);

                $nuevoId = (int) $pdo->lastInsertId();

                // Registro en la bitácora de auditoría en tiempo real
                registrarAuditoria(
                    $pdo,
                    'PRODUCTOS',
                    'CREAR',
                    sprintf(
                        'Registró producto %s (%s) con precio %s, stock %d y mínimo %d.',
                        $limpios['codigo'],
                        $limpios['nombre'],
                        formatearPrecio($limpios['precio']),
                        $limpios['stock_actual'],
                        $limpios['stock_minimo']
                    ),
                    $nuevoId
                );

                establecerFlash('success', 'Producto "' . $limpios['nombre'] . '" registrado correctamente.');
                redirigir('/productos/index.php');
            } catch (PDOException $e) {
                // Código SQLSTATE 23000 indica violación de restricción de integridad (ej. UNIQUE)
                if ($e->getCode() === '23000') {
                    $errores[] = 'No se pudo registrar: el código de producto ya existe en la base de datos.';
                } else {
                    error_log('[TecnoStock][Crear Producto] ' . $e->getMessage());
                    $errores[] = 'Ocurrió un error al guardar el producto. Intente nuevamente.';
                }
            }
        }
    }
}

$tituloPagina = 'Nuevo Producto';
$moduloActivo = 'productos';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1 class="h3 fw-bold mb-1">Registrar Nuevo Producto</h1>
                <p class="text-muted small mb-0">Complete los datos del accesorio tecnológico para incorporarlo al inventario.</p>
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

        <?php if (empty($categorias)): ?>
            <div class="alert alert-warning">
                No existen categorías activas. <a href="<?= e(url('/categorias/crear.php')) ?>" class="alert-link">Cree una categoría primero</a>.
            </div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <form method="POST" action="<?= e(url('/productos/crear.php')) ?>" id="formProducto" novalidate>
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
                                   placeholder="Ej. AUD-005"
                                   required>
                            <div class="form-text">Único por producto (letras, números y guiones).</div>
                            <div class="invalid-feedback">Ingrese un código válido (solo letras, números, - o _).</div>
                        </div>

                        <div class="col-12 col-md-8">
                            <label for="nombre" class="form-label fw-semibold">Nombre del producto <span class="text-danger">*</span></label>
                            <input type="text"
                                   class="form-control"
                                   id="nombre"
                                   name="nombre"
                                   maxlength="120"
                                   value="<?= e($datos['nombre']) ?>"
                                   placeholder="Ej. Cargador Inalámbrico MagSafe 15W"
                                   required>
                            <div class="invalid-feedback">El nombre del producto es obligatorio.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="id_categoria" class="form-label fw-semibold">Categoría <span class="text-danger">*</span></label>
                            <select class="form-select" id="id_categoria" name="id_categoria" required>
                                <option value="">Seleccione una categoría...</option>
                                <?php foreach ($categorias as $cat): ?>
                                    <option value="<?= (int) $cat['id_categoria'] ?>"
                                        <?= ((string) $cat['id_categoria'] === (string) $datos['id_categoria']) ? 'selected' : '' ?>>
                                        <?= e($cat['nombre']) ?>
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
                                       placeholder="19990"
                                       required>
                                <div class="invalid-feedback">El precio debe ser un número mayor o igual a 0.</div>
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
                            <div class="invalid-feedback">El stock actual debe ser un entero mayor o igual a 0.</div>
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
                            <div class="form-text">El sistema alertará cuando el stock actual sea menor a este valor.</div>
                            <div class="invalid-feedback">El stock mínimo debe ser un entero mayor o igual a 0.</div>
                        </div>

                        <div class="col-12">
                            <label for="descripcion" class="form-label fw-semibold">Descripción</label>
                            <textarea class="form-control"
                                      id="descripcion"
                                      name="descripcion"
                                      rows="3"
                                      placeholder="Características técnicas, compatibilidad, color, garantía..."><?= e($datos['descripcion']) ?></textarea>
                        </div>
                    </div>

                    <hr class="my-4">

                    <div class="d-flex justify-content-end gap-2">
                        <a href="<?= e(url('/productos/index.php')) ?>" class="btn btn-outline-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary" <?= empty($categorias) ? 'disabled' : '' ?>>
                            <i class="bi bi-save me-1"></i>Guardar producto
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
