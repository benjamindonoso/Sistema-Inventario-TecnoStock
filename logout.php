<?php
/**
 * ============================================================================
 * Archivo: logout.php
 * Propósito: Cerrar la sesión del usuario actual de forma segura y redirigir
 *            al formulario de inicio de sesión.
 * ============================================================================
 */

require_once __DIR__ . '/includes/auth.php';

cerrarSesion();
establecerFlash('info', 'Has cerrado sesión correctamente.');
redirigir('/login.php');
