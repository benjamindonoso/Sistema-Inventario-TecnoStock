<?php
/**
 * ============================================================================
 * Archivo: index.php
 * Propósito: Punto de entrada principal del proyecto.
 *            Redirige automáticamente al panel (dashboard.php) si el usuario
 *            ya inició sesión, o al formulario de acceso (login.php) si no.
 * ============================================================================
 */

require_once __DIR__ . '/includes/auth.php';

if (estaAutenticado()) {
    redirigir('/dashboard.php');
}

redirigir('/login.php');
