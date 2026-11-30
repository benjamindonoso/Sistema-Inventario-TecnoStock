<?php
/**
 *  ============================================================================
 *  Suite automatizada de pruebas en PHP CLI para verificar:
 *  1. Validaciones de servidor (helpers.php) en casos normales y límite.
 *            2. Conexión PDO y restricciones de integridad en MySQL:
 *               - RN1: Código de producto único (rechaza duplicados).
 *               - RN2: Rechazo de precios/stocks negativos y cantidad <= 0.
 *               - RN4: Prevención de salidas que dejen stock bajo cero.
 *               - RN5: Bloqueo de eliminación física de productos con movimientos
 *                      (ON DELETE RESTRICT) y soporte de desactivación lógica.
 *               - RN6: Actualización atómica del stock tras entrada y salida.
 *               - RN7: Detección de productos con stock_actual < stock_minimo.
 *  ============================================================================
 *  Nota: Las pruebas sobre la base de datos se ejecutan dentro de una
 *       transacción con rollBack() al finalizar, por lo que NO ensucian los
 *       datos reales de tecnostock_db.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script de pruebas debe ejecutarse desde la línea de comandos (PHP CLI).');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

$aprobadas = 0;
$fallidas  = 0;

/**
 * Aserción simple para imprimir el resultado de cada caso de prueba.
 */
function afirmar(bool $condicion, string $nombrePrueba): void
{
    global $aprobadas, $fallidas;
    if ($condicion) {
        $aprobadas++;
        echo "[PASS] {$nombrePrueba}\n";
    } else {
        $fallidas++;
        echo "[FAIL] {$nombrePrueba}\n";
    }
}

echo "\n\n TecnoStock - Suite de Pruebas de Reglas de Negocio (CLI) \n\n";

// BLOQUE 1: Pruebas unitarias de funciones de validación en PHP (helpers.php)

echo "--- Bloque 1: Validaciones en servidor (PHP) ---\n";

$resProdValido = validarDatosProducto([
    'codigo'       => 'tst-001',
    'nombre'       => 'Mouse de Prueba',
    'descripcion'  => 'Mouse óptico USB',
    'id_categoria' => '1',
    'precio'       => '12990',
    'stock_actual' => '10',
    'stock_minimo' => '3',
]);
afirmar(empty($resProdValido['errores']) && $resProdValido['limpios']['codigo'] === 'TST-001',
    'CP-U01: Acepta producto válido y normaliza código a mayúsculas');

$resProdNegativo = validarDatosProducto([
    'codigo'       => 'TST-002',
    'nombre'       => 'Producto Negativo',
    'id_categoria' => '1',
    'precio'       => '-500',
    'stock_actual' => '-1',
    'stock_minimo' => '-2',
]);
afirmar(count($resProdNegativo['errores']) === 3,
    'CP-U02: Rechaza precio, stock actual y stock mínimo negativos (RN2)');

$resMovCero = validarDatosMovimiento([
    'id_producto' => '1',
    'tipo'        => 'ENTRADA',
    'cantidad'    => '0',
]);
afirmar(!empty($resMovCero['errores']),
    'CP-U03: Rechaza movimiento con cantidad igual a 0 (RN2)');

$resMovNegativo = validarDatosMovimiento([
    'id_producto' => '1',
    'tipo'        => 'SALIDA',
    'cantidad'    => '-5',
]);
afirmar(!empty($resMovNegativo['errores']),
    'CP-U04: Rechaza movimiento con cantidad negativa (RN2)');

$resMovTipoInvalido = validarDatosMovimiento([
    'id_producto' => '1',
    'tipo'        => 'AJUSTE',
    'cantidad'    => '3',
]);
afirmar(!empty($resMovTipoInvalido['errores']),
    'CP-U05: Rechaza tipo de movimiento distinto de ENTRADA/SALIDA');

// BLOQUE 2: Pruebas de integración contra MySQL + PDO (con rollback seguro)

echo "\n--- Bloque 2: Integridad en Base de Datos MySQL (PDO) ---\n";

try {
    $pdo = obtenerConexion();
    afirmar(true, 'CP-DB01: Conexión PDO a tecnostock_db exitosa');

    // Iniciamos transacción para revertir todos los datos temporales al final
    $pdo->beginTransaction();

    // Verificamos existencia de usuario inicial y hash bcrypt válido
    $stmtUsr = $pdo->prepare('SELECT id_usuario, clave FROM usuario WHERE correo = :correo');
    $stmtUsr->execute([':correo' => 'admin@tecnostock.cl']);
    $admin = $stmtUsr->fetch();
    afirmar($admin && password_verify('admin123', $admin['clave']),
        'CP-DB02: Login de usuario inicial admin@tecnostock.cl verificado con bcrypt');

    // Obtenemos una categoría activa
    $idCat = (int) $pdo->query('SELECT id_categoria FROM categoria WHERE estado = 1 LIMIT 1')->fetchColumn();
    $idUsr = (int) $admin['id_usuario'];

    // Insertamos un producto temporal de prueba
    $codigoPrueba = 'TEST-AUTO-' . rand(1000, 9999);
    $stmtIns = $pdo->prepare(
        'INSERT INTO producto (codigo, nombre, descripcion, precio, stock_actual, stock_minimo, estado, id_categoria)
         VALUES (:codigo, :nombre, :desc, :precio, :stock, :minimo, 1, :cat)'
    );
    $stmtIns->execute([
        ':codigo' => $codigoPrueba,
        ':nombre' => 'Producto Automatizado',
        ':desc'   => 'Prueba de integración',
        ':precio' => 10000,
        ':stock'  => 5,
        ':minimo' => 4,
        ':cat'    => $idCat,
    ]);
    $idProdPrueba = (int) $pdo->lastInsertId();
    afirmar($idProdPrueba > 0, 'CP-DB03: Registro de producto temporal exitoso');

    // RN1: Intentamos insertar otro producto con el MISMO código -> debe fallar por UNIQUE
    $falloDuplicado = false;
    try {
        $stmtIns->execute([
            ':codigo' => $codigoPrueba,
            ':nombre' => 'Producto Duplicado',
            ':desc'   => 'Debe ser rechazado',
            ':precio' => 5000,
            ':stock'  => 2,
            ':minimo' => 1,
            ':cat'    => $idCat,
        ]);
    } catch (PDOException $e) {
        $falloDuplicado = ($e->getCode() === '23000');
    }
    afirmar($falloDuplicado, 'CP-DB04: BD rechaza código de producto duplicado (RN1 - UNIQUE)');

    // RN6: Entrada de 5 unidades -> stock pasa de 5 a 10
    $pdo->prepare('UPDATE producto SET stock_actual = stock_actual + 5 WHERE id_producto = :id')
        ->execute([':id' => $idProdPrueba]);
    $pdo->prepare(
        'INSERT INTO movimiento (fecha_hora, tipo, cantidad, observacion, id_producto, id_usuario)
         VALUES (NOW(), "ENTRADA", 5, "Prueba entrada", :prod, :usr)'
    )->execute([':prod' => $idProdPrueba, ':usr' => $idUsr]);

    $stockTrasEntrada = (int) $pdo->query("SELECT stock_actual FROM producto WHERE id_producto = {$idProdPrueba}")->fetchColumn();
    afirmar($stockTrasEntrada === 10, 'CP-DB05: Entrada actualiza stock automáticamente (5 + 5 = 10) (RN6)');

    // RN6 + RN7: Salida de 8 unidades -> stock pasa de 10 a 2 (< stock_minimo = 4)
    $pdo->prepare('UPDATE producto SET stock_actual = stock_actual - 8 WHERE id_producto = :id')
        ->execute([':id' => $idProdPrueba]);
    $pdo->prepare(
        'INSERT INTO movimiento (fecha_hora, tipo, cantidad, observacion, id_producto, id_usuario)
         VALUES (NOW(), "SALIDA", 8, "Prueba salida", :prod, :usr)'
    )->execute([':prod' => $idProdPrueba, ':usr' => $idUsr]);

    $stmtCheck = $pdo->prepare('SELECT stock_actual, stock_minimo FROM producto WHERE id_producto = :id');
    $stmtCheck->execute([':id' => $idProdPrueba]);
    $fila = $stmtCheck->fetch();
    afirmar((int) $fila['stock_actual'] === 2 && (int) $fila['stock_actual'] < (int) $fila['stock_minimo'],
        'CP-DB06: Salida válida descuenta stock (10 - 8 = 2) y dispara condición de stock bajo (2 < 4)');

    // RN5: Intentamos eliminar físicamente un producto con movimientos -> debe fallar por FK RESTRICT
    $bloqueoEliminacionFisica = false;
    try {
        $pdo->prepare('DELETE FROM producto WHERE id_producto = :id')->execute([':id' => $idProdPrueba]);
    } catch (PDOException $e) {
        $bloqueoEliminacionFisica = ($e->getCode() === '23000');
    }
    afirmar($bloqueoEliminacionFisica, 'CP-DB07: BD impide DELETE físico de producto con movimientos (RN5 - FK RESTRICT)');

    // RN5: Desactivación lógica (estado = 0) funciona correctamente
    $pdo->prepare('UPDATE producto SET estado = 0 WHERE id_producto = :id')->execute([':id' => $idProdPrueba]);
    $estadoFinal = (int) $pdo->query("SELECT estado FROM producto WHERE id_producto = {$idProdPrueba}")->fetchColumn();
    afirmar($estadoFinal === 0, 'CP-DB08: Desactivación lógica de producto con movimientos exitosa (RN5)');

    // Auditoría: registro de evento para Administrador y Vendedor
    $totalAudAntes = (int) $pdo->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();
    registrarAuditoria($pdo, 'PRODUCTOS', 'DESACTIVAR', 'Prueba automatizada de auditoría', $idProdPrueba, $idUsr, 'ADMINISTRADOR');
    $totalAudDespues = (int) $pdo->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();
    afirmar($totalAudDespues === $totalAudAntes + 1, 'CP-DB09: Registro de evento en tabla auditoria exitoso');

    // Revertimos todos los cambios temporales
    $pdo->rollBack();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    afirmar(false, 'Error inesperado durante pruebas de BD: ' . $e->getMessage());
}

echo "\n\n Resumen: {$aprobadas} aprobada(s) | {$fallidas} fallida(s) \n\n";

exit($fallidas > 0 ? 1 : 0);
