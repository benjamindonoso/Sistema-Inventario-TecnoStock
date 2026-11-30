<?php
/**
 * ============================================================================
 * Archivo: categorias/cambiar_estado.php
 * Propósito: Desactivar (estado = 0) o reactivar (estado = 1) una categoría
 *            mediante borrado lógico para conservar la integridad referencial.
 * ============================================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('/categorias/index.php');
}

if (!validarCsrf($_POST['csrf_token'] ?? null)) {
    establecerFlash('danger', 'Token de seguridad inválido.');
    redirigir('/categorias/index.php');
}

$idCategoria = filter_var($_POST['id_categoria'] ?? null, FILTER_VALIDATE_INT);
$nuevoEstado = filter_var($_POST['nuevo_estado'] ?? null, FILTER_VALIDATE_INT);

if ($idCategoria === false || $idCategoria <= 0 || !in_array($nuevoEstado, [0, 1], true)) {
    establecerFlash('danger', 'Parámetros inválidos.');
    redirigir('/categorias/index.php');
}

try {
    $pdo = obtenerConexion();

    $stmtInfo = $pdo->prepare('SELECT nombre FROM categoria WHERE id_categoria = :id LIMIT 1');
    $stmtInfo->execute([':id' => $idCategoria]);
    $nombreCat = (string) ($stmtInfo->fetchColumn() ?: "ID #{$idCategoria}");

    $stmt = $pdo->prepare('UPDATE categoria SET estado = :estado WHERE id_categoria = :id');
    $stmt->execute([
        ':estado' => $nuevoEstado,
        ':id'     => $idCategoria,
    ]);

    $accion    = $nuevoEstado === 0 ? 'desactivada' : 'reactivada';
    $accionAud = $nuevoEstado === 0 ? 'DESACTIVAR' : 'REACTIVAR';

    registrarAuditoria(
        $pdo,
        'CATEGORIAS',
        $accionAud,
        sprintf('La categoría "%s" fue %s.', $nombreCat, $accion),
        $idCategoria
    );

    establecerFlash('success', "La categoría fue {$accion} correctamente.");
} catch (Throwable $e) {
    error_log('[TecnoStock][Cambiar Estado Categoría] ' . $e->getMessage());
    establecerFlash('danger', 'No se pudo actualizar el estado de la categoría.');
}

redirigir('/categorias/index.php');
