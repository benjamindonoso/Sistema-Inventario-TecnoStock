<?php
/**
 * ============================================================================
 * Archivo: productos/cambiar_estado.php
 * Propósito: Desactivar (estado = 0) o reactivar (estado = 1) un producto.
 * ============================================================================
 * Cumplimiento de la Regla de Negocio 5 (RN5):
 * "Un producto con movimientos registrados debe desactivarse; no se elimina
 * físicamente."
 * Por diseño e integridad histórica, TecnoStock implementa borrado lógico en
 * lugar de DELETE físico, y además la base de datos bloquea el borrado físico
 * mediante ON DELETE RESTRICT en `movimiento`.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

// Solo aceptamos solicitudes POST para operaciones que modifican datos
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('/productos/index.php');
}

// Validación del token CSRF
if (!validarCsrf($_POST['csrf_token'] ?? null)) {
    establecerFlash('danger', 'Solicitud rechazada por token de seguridad inválido.');
    redirigir('/productos/index.php');
}

$idProducto  = filter_var($_POST['id_producto'] ?? null, FILTER_VALIDATE_INT);
$nuevoEstado = filter_var($_POST['nuevo_estado'] ?? null, FILTER_VALIDATE_INT);

if ($idProducto === false || $idProducto <= 0 || !in_array($nuevoEstado, [0, 1], true)) {
    establecerFlash('danger', 'Parámetros inválidos para cambiar el estado del producto.');
    redirigir('/productos/index.php');
}

try {
    $pdo = obtenerConexion();

    // Obtenemos código y nombre antes de actualizar para dejar detalle claro en auditoría
    $stmtInfo = $pdo->prepare('SELECT codigo, nombre FROM producto WHERE id_producto = :id LIMIT 1');
    $stmtInfo->execute([':id' => $idProducto]);
    $infoProd = $stmtInfo->fetch();

    // Actualizamos únicamente la columna `estado` (borrado lógico)
    $stmt = $pdo->prepare(
        'UPDATE producto SET estado = :estado WHERE id_producto = :id'
    );
    $stmt->execute([
        ':estado' => $nuevoEstado,
        ':id'     => $idProducto,
    ]);

    if ($stmt->rowCount() > 0) {
        $accion       = $nuevoEstado === 0 ? 'desactivado' : 'reactivado';
        $accionAud    = $nuevoEstado === 0 ? 'DESACTIVAR' : 'REACTIVAR';
        $etiquetaProd = $infoProd ? "{$infoProd['codigo']} ({$infoProd['nombre']})" : "ID #{$idProducto}";

        registrarAuditoria(
            $pdo,
            'PRODUCTOS',
            $accionAud,
            sprintf('Producto %s fue %s.', $etiquetaProd, $accion),
            $idProducto
        );

        establecerFlash('success', "El producto fue {$accion} correctamente.");
    } else {
        establecerFlash('info', 'No se realizaron cambios en el estado del producto.');
    }
} catch (Throwable $e) {
    error_log('[TecnoStock][Cambiar Estado Producto] ' . $e->getMessage());
    establecerFlash('danger', 'Ocurrió un error al actualizar el estado del producto.');
}

redirigir('/productos/index.php');
