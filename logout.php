<?php
/**
 * ============================================================================
 * Archivo: logout.php
 * Propósito: Registrar el cierre de sesión en auditoría, destruir la sesión
 *            actual de forma segura y redirigir a login.php.
 * ============================================================================
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

if (estaAutenticado()) {
    try {
        $pdo = obtenerConexion();
        registrarAuditoria(
            $pdo,
            'AUTENTICACION',
            'LOGOUT',
            sprintf('Cerró sesión (%s).', $_SESSION['usuario_correo'] ?? obtenerUsuarioActualNombre()),
            obtenerUsuarioActualId()
        );
    } catch (Throwable $e) {
        error_log('[TecnoStock][Logout Auditoria] ' . $e->getMessage());
    }
}

cerrarSesion();
establecerFlash('info', 'Has cerrado sesión correctamente.');
redirigir('/login.php');
