<?php
/**
 * ============================================================================
 * Archivo: config/database.php
 * Propósito: Proveer una conexión única y segura a MySQL mediante PHP PDO.
 * ============================================================================
 * ¿Por qué PDO?
 * - Soporta consultas preparadas nativas, previniendo inyección SQL (SQLi).
 * - Maneja errores mediante excepciones controladas (PDOException).
 * - Permite transacciones atómicas (beginTransaction / commit / rollBack),
 *   fundamentales para garantizar la integridad del stock en movimientos.
 */

require_once __DIR__ . '/config.php';

/**
 * Obtiene (o crea si aún no existe) la instancia única de conexión PDO.
 * Patrón Singleton simple para evitar abrir múltiples conexiones por petición.
 *
 * @return PDO Instancia configurada y lista para ejecutar consultas preparadas.
 * @throws RuntimeException Si no es posible conectar con el servidor MySQL.
 */
function obtenerConexion(): PDO
{
    // Variable estática: conserva la misma conexión durante toda la ejecución del script
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    // Cadena DSN (Data Source Name) con host, puerto, base de datos y charset
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    // Opciones de seguridad y comportamiento recomendadas para PDO
    $opciones = [
        // Lanza excepciones PDOException ante cualquier error SQL (facilita try/catch)
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        // Devuelve los resultados como arreglos asociativos (['nombre' => '...'])
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Desactiva la emulación de consultas preparadas para usar las nativas de MySQL
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);
        return $pdo;
    } catch (PDOException $e) {
        // Registramos el detalle técnico en el log del servidor, sin exponer
        // credenciales ni trazas internas al usuario final.
        error_log('[TecnoStock][DB Error] ' . $e->getMessage());
        throw new RuntimeException(
            'No fue posible conectar con la base de datos. Verifique que MySQL en XAMPP esté activo y que el script sql/tecnostock.sql haya sido importado.'
        );
    }
}
