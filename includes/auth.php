<?php
/**
 * ============================================================================
 * Archivo: includes/auth.php
 * Propósito: Administrar la sesión de usuario y proteger todas las páginas
 *            privadas del sistema contra accesos no autenticados.
 * ============================================================================
 */

require_once __DIR__ . '/helpers.php';

/**
 * Inicia la sesión PHP con parámetros de cookies seguros si aún no está activa.
 */
function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // Configura la cookie de sesión como HttpOnly (no accesible desde JS)
        // y SameSite=Lax para reducir riesgos de robo de sesión y CSRF.
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Indica si existe un usuario autenticado actualmente en la sesión.
 *
 * @return bool true si la sesión contiene un id_usuario válido.
 */
function estaAutenticado(): bool
{
    iniciarSesionSegura();
    return isset($_SESSION['usuario_id']) && (int) $_SESSION['usuario_id'] > 0;
}

/**
 * Guardia de ruta: debe incluirse al inicio de toda página protegida.
 * Si el visitante no ha iniciado sesión, lo redirige a login.php con un aviso.
 */
function requerirAutenticacion(): void
{
    if (!estaAutenticado()) {
        establecerFlash('warning', 'Debe iniciar sesión para acceder al sistema.');
        redirigir('/login.php');
    }
}

/**
 * Guarda los datos del usuario autenticado en la sesión y regenera el ID de
 * sesión para prevenir ataques de fijación de sesión (Session Fixation).
 *
 * @param array $usuario Fila obtenida desde la tabla `usuario`.
 */
function autenticarUsuarioEnSesion(array $usuario): void
{
    iniciarSesionSegura();
    session_regenerate_id(true);

    $_SESSION['usuario_id']     = (int) $usuario['id_usuario'];
    $_SESSION['usuario_nombre'] = (string) $usuario['nombre'];
    $_SESSION['usuario_correo'] = (string) $usuario['correo'];
    $_SESSION['usuario_rol']    = (string) ($usuario['rol'] ?? 'VENDEDOR');
}

/**
 * Devuelve el ID del usuario actualmente autenticado (útil para RN3: registrar
 * siempre el usuario responsable de cada movimiento de inventario).
 *
 * @return int ID del usuario autenticado.
 */
function obtenerUsuarioActualId(): int
{
    iniciarSesionSegura();
    return (int) ($_SESSION['usuario_id'] ?? 0);
}

/**
 * Devuelve el nombre del usuario autenticado para mostrarlo en la barra superior.
 *
 * @return string Nombre del usuario o 'Invitado'.
 */
function obtenerUsuarioActualNombre(): string
{
    iniciarSesionSegura();
    return (string) ($_SESSION['usuario_nombre'] ?? 'Invitado');
}

/**
 * Devuelve el rol del usuario autenticado ('ADMINISTRADOR' o 'VENDEDOR').
 * Si una sesión antigua no tenía el rol cargado, retorna 'ADMINISTRADOR' o 'VENDEDOR' por defecto.
 *
 * @return string Rol del usuario actual.
 */
function obtenerUsuarioActualRol(): string
{
    iniciarSesionSegura();
    $rol = strtoupper((string) ($_SESSION['usuario_rol'] ?? 'VENDEDOR'));
    return in_array($rol, ['ADMINISTRADOR', 'VENDEDOR'], true) ? $rol : 'VENDEDOR';
}

/**
 * Cierra la sesión actual de forma completa, limpiando variables y cookie.
 */
function cerrarSesion(): void
{
    iniciarSesionSegura();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
