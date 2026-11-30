<?php
/**
 * ============================================================================
 * Archivo: config/config.php
 * Propósito: Centralizar las constantes de configuración de la aplicación
 *            (datos de conexión MySQL, zona horaria, nombre y ruta base).
 * ============================================================================
 * Modifique las credenciales de base de datos aquí si su instalación local
 * de XAMPP utiliza una contraseña para el usuario 'root' o un puerto distinto.
 */

// ----------------------------------------------------------------------------
// 1. Configuración de conexión a la base de datos MySQL (XAMPP por defecto)
// ----------------------------------------------------------------------------
define('DB_HOST', '127.0.0.1');       // Dirección del servidor MySQL local
define('DB_PORT', '3306');            // Puerto estándar de MySQL en XAMPP
define('DB_NAME', 'tecnostock_db');   // Nombre de la base de datos del proyecto
define('DB_USER', 'root');            // Usuario por defecto de XAMPP
define('DB_PASS', '');                // Contraseña por defecto en XAMPP (vacía)
define('DB_CHARSET', 'utf8mb4');      // Codificación UTF-8 completa

// ----------------------------------------------------------------------------
// 2. Configuración general de la aplicación
// ----------------------------------------------------------------------------
define('APP_NAME', 'TecnoStock');
define('APP_SUBTITLE', 'Sistema de Control de Inventario');

// Zona horaria de Chile para registrar correctamente fecha_hora en movimientos
date_default_timezone_set('America/Santiago');

// ----------------------------------------------------------------------------
// 3. Detección automática de la URL base del proyecto
//    Permite que el proyecto funcione correctamente sin importar el nombre de
//    la carpeta dentro de htdocs (ej. /tecnostock, /U o servidor PHP en raíz).
// ----------------------------------------------------------------------------
if (!defined('BASE_URL')) {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : '';
    $appRoot = realpath(__DIR__ . '/..');

    $baseUrl = '';
    if ($docRoot && $appRoot && strpos($appRoot, $docRoot) === 0) {
        // Reemplaza separadores de Windows (\) por barras web (/)
        $relativo = str_replace('\\', '/', substr($appRoot, strlen($docRoot)));
        $baseUrl = rtrim($relativo, '/');
    }
    define('BASE_URL', $baseUrl);
}
