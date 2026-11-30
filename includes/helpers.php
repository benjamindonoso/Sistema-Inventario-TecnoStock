<?php
/**
 * ============================================================================
 * Archivo: includes/helpers.php
 * Propósito: Funciones utilitarias reutilizables en toda la aplicación:
 *            - Construcción de URLs relativas al proyecto
 *            - Escapado seguro contra XSS (Cross-Site Scripting)
 *            - Protección CSRF (Cross-Site Request Forgery) en formularios POST
 *            - Mensajes flash (notificaciones entre redirecciones)
 *            - Formato de precios y fechas
 *            - Validaciones de reglas de negocio en el servidor (PHP)
 * ============================================================================
 */

require_once __DIR__ . '/../config/config.php';

/**
 * Construye una URL completa relativa a la carpeta raíz del proyecto.
 * Ejemplo: url('/productos/index.php') -> '/tecnostock/productos/index.php'
 *
 * @param string $ruta Ruta relativa comenzando con '/'
 * @return string URL lista para usar en href, action o header('Location: ...')
 */
function url(string $ruta = '/'): string
{
    $ruta = '/' . ltrim($ruta, '/');
    return BASE_URL . $ruta;
}

/**
 * Redirige al navegador hacia otra ruta del sistema y detiene la ejecución.
 *
 * @param string $ruta Ruta relativa interna (ej. '/dashboard.php')
 * @return never
 */
function redirigir(string $ruta): never
{
    header('Location: ' . url($ruta));
    exit;
}

/**
 * Escapa texto antes de imprimirlo en HTML para prevenir ataques XSS.
 * Siempre debe usarse al mostrar datos provenientes de la BD o del usuario.
 *
 * @param mixed $valor Texto o número a imprimir de forma segura.
 * @return string Cadena escapada con htmlspecialchars en UTF-8.
 */
function e(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Formatea un valor numérico como precio en pesos chilenos (ej. $34.990).
 * Si posee decimales distintos de cero, los muestra con coma decimal.
 *
 * @param float|string $precio Monto numérico.
 * @return string Precio formateado para lectura humana.
 */
function formatearPrecio(float|string $precio): string
{
    $numero = (float) $precio;
    // Si tiene centavos distintos de cero, muestra 2 decimales; si no, entero limpio
    $decimales = (floor($numero) != $numero) ? 2 : 0;
    return '$' . number_format($numero, $decimales, ',', '.');
}

/**
 * Formatea una fecha/hora de MySQL (YYYY-MM-DD HH:MM:SS) al formato chileno
 * legible (DD/MM/YYYY HH:MM).
 *
 * @param string|null $fechaHora Fecha en formato SQL.
 * @return string Fecha formateada o '-' si es nula.
 */
function formatearFechaHora(?string $fechaHora): string
{
    if (empty($fechaHora)) {
        return '-';
    }
    $timestamp = strtotime($fechaHora);
    return $timestamp ? date('d/m/Y H:i', $timestamp) : e($fechaHora);
}

/**
 * Guarda un mensaje temporal ("flash") en la sesión para mostrarlo una sola vez
 * en la siguiente pantalla (patrón Post/Redirect/Get).
 *
 * @param string $tipo    Tipo de alerta Bootstrap: 'success', 'danger', 'warning', 'info'.
 * @param string $mensaje Texto descriptivo para el usuario.
 */
function establecerFlash(string $tipo, string $mensaje): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['flash'] = [
        'tipo'    => $tipo,
        'mensaje' => $mensaje,
    ];
}

/**
 * Obtiene y elimina el mensaje flash pendiente en la sesión.
 *
 * @return array{tipo: string, mensaje: string}|null Mensaje flash o null si no hay.
 */
function obtenerFlash(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Genera (o devuelve) el token CSRF de la sesión actual.
 * Protege los formularios POST contra solicitudes falsificadas desde sitios externos.
 *
 * @return string Token hexadecimal aleatorio de 64 caracteres.
 */
function obtenerTokenCsrf(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Imprime el campo oculto HTML con el token CSRF para incluirlo en formularios POST.
 */
function campoCsrf(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(obtenerTokenCsrf()) . '">';
}

/**
 * Verifica que el token CSRF recibido por POST coincida de forma segura
 * (en tiempo constante con hash_equals) con el almacenado en la sesión.
 *
 * @param string|null $token Token recibido desde $_POST['csrf_token'].
 * @return bool true si es válido, false en caso contrario.
 */
function validarCsrf(?string $token): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Valida los datos de un producto en el servidor (PHP) aplicando las reglas de negocio:
 * - Código obligatorio, alfanumérico/guiones, máx. 30 caracteres.
 * - Nombre obligatorio, máx. 120 caracteres.
 * - Categoría obligatoria (entero positivo).
 * - Precio numérico >= 0 (RN2).
 * - Stock actual entero >= 0 (RN2).
 * - Stock mínimo entero >= 0 (RN2).
 *
 * @param array $datos Datos provenientes de $_POST.
 * @return array{errores: string[], limpios: array} Lista de errores y valores sanitizados.
 */
function validarDatosProducto(array $datos): array
{
    $errores = [];

    $codigo       = strtoupper(trim((string) ($datos['codigo'] ?? '')));
    $nombre       = trim((string) ($datos['nombre'] ?? ''));
    $descripcion  = trim((string) ($datos['descripcion'] ?? ''));
    $idCategoria  = filter_var($datos['id_categoria'] ?? null, FILTER_VALIDATE_INT);
    $precioRaw    = trim((string) ($datos['precio'] ?? ''));
    $stockActRaw  = trim((string) ($datos['stock_actual'] ?? ''));
    $stockMinRaw  = trim((string) ($datos['stock_minimo'] ?? ''));

    // Validación del código de producto
    if ($codigo === '') {
        $errores[] = 'El código del producto es obligatorio.';
    } elseif (mb_strlen($codigo) > 30) {
        $errores[] = 'El código no puede superar los 30 caracteres.';
    } elseif (!preg_match('/^[A-Z0-9\-_]+$/', $codigo)) {
        $errores[] = 'El código solo puede contener letras, números, guiones (-) o guiones bajos (_).';
    }

    // Validación del nombre
    if ($nombre === '') {
        $errores[] = 'El nombre del producto es obligatorio.';
    } elseif (mb_strlen($nombre) > 120) {
        $errores[] = 'El nombre no puede superar los 120 caracteres.';
    }

    // Validación de la categoría
    if ($idCategoria === false || $idCategoria <= 0) {
        $errores[] = 'Debe seleccionar una categoría válida.';
    }

    // Regla de negocio 2: precio no puede ser negativo
    if ($precioRaw === '' || !is_numeric($precioRaw)) {
        $errores[] = 'El precio debe ser un valor numérico válido.';
        $precio = 0.0;
    } else {
        $precio = (float) $precioRaw;
        if ($precio < 0) {
            $errores[] = 'El precio no puede ser negativo.';
        }
    }

    // Regla de negocio 2: stock actual debe ser entero y no negativo
    $stockActual = filter_var($stockActRaw, FILTER_VALIDATE_INT);
    if ($stockActual === false || $stockActual < 0) {
        $errores[] = 'El stock actual debe ser un número entero mayor o igual a 0.';
        $stockActual = 0;
    }

    // Regla de negocio 2: stock mínimo debe ser entero y no negativo
    $stockMinimo = filter_var($stockMinRaw, FILTER_VALIDATE_INT);
    if ($stockMinimo === false || $stockMinimo < 0) {
        $errores[] = 'El stock mínimo debe ser un número entero mayor o igual a 0.';
        $stockMinimo = 0;
    }

    return [
        'errores' => $errores,
        'limpios' => [
            'codigo'       => $codigo,
            'nombre'       => $nombre,
            'descripcion'  => $descripcion,
            'id_categoria' => (int) ($idCategoria ?: 0),
            'precio'       => $precio,
            'stock_actual' => (int) $stockActual,
            'stock_minimo' => (int) $stockMinimo,
        ],
    ];
}

/**
 * Valida los datos de un movimiento de inventario (entrada o salida) en el servidor.
 * - Producto obligatorio (entero > 0).
 * - Tipo debe ser estrictamente 'ENTRADA' o 'SALIDA'.
 * - Cantidad debe ser entero positivo > 0 (RN2).
 * - Observación opcional, máx. 255 caracteres.
 *
 * @param array $datos Datos provenientes de $_POST.
 * @return array{errores: string[], limpios: array}
 */
function validarDatosMovimiento(array $datos): array
{
    $errores = [];

    $idProducto  = filter_var($datos['id_producto'] ?? null, FILTER_VALIDATE_INT);
    $tipo        = strtoupper(trim((string) ($datos['tipo'] ?? '')));
    $cantidad    = filter_var($datos['cantidad'] ?? null, FILTER_VALIDATE_INT);
    $observacion = trim((string) ($datos['observacion'] ?? ''));

    if ($idProducto === false || $idProducto <= 0) {
        $errores[] = 'Debe seleccionar un producto válido.';
    }

    if (!in_array($tipo, ['ENTRADA', 'SALIDA'], true)) {
        $errores[] = 'El tipo de movimiento debe ser ENTRADA o SALIDA.';
    }

    // Regla de negocio 2: cantidad no puede ser negativa ni cero
    if ($cantidad === false || $cantidad <= 0) {
        $errores[] = 'La cantidad del movimiento debe ser un número entero mayor que 0.';
    }

    if (mb_strlen($observacion) > 255) {
        $errores[] = 'La observación no puede superar los 255 caracteres.';
    }

    return [
        'errores' => $errores,
        'limpios' => [
            'id_producto' => (int) ($idProducto ?: 0),
            'tipo'        => $tipo,
            'cantidad'    => (int) ($cantidad ?: 0),
            'observacion' => $observacion,
        ],
    ];
}

/**
 * Consulta cuántos productos activos tienen actualmente stock_actual < stock_minimo.
 * Se utiliza para mostrar la insignia (badge) de alerta en la barra de navegación.
 *
 * @param PDO $pdo Conexión activa a la base de datos.
 * @return int Cantidad de productos activos en alerta de bajo stock.
 */
function contarProductosStockBajo(PDO $pdo): int
{
    $stmt = $pdo->query(
        'SELECT COUNT(*) FROM producto WHERE estado = 1 AND stock_actual < stock_minimo'
    );
    return (int) $stmt->fetchColumn();
}

/**
 * Registra un evento en la tabla `auditoria` para mantener trazabilidad en
 * tiempo real de todas las acciones realizadas por administradores y vendedores.
 *
 * @param PDO         $pdo        Conexión activa a la base de datos.
 * @param string      $modulo     Módulo afectado ('AUTENTICACION', 'PRODUCTOS', 'CATEGORIAS', 'MOVIMIENTOS').
 * @param string      $accion     Acción ejecutada ('LOGIN', 'LOGOUT', 'CREAR', 'EDITAR', 'DESACTIVAR', 'REACTIVAR', 'ENTRADA', 'SALIDA').
 * @param string      $detalle    Descripción legible de lo ocurrido o de los valores modificados.
 * @param int|null    $registroId ID del registro afectado (opcional).
 * @param int|null    $idUsuario  ID del usuario responsable (si es null, se obtiene desde la sesión).
 * @param string|null $rolUsuario Rol del usuario ('ADMINISTRADOR' o 'VENDEDOR'; si es null, se toma de la sesión).
 */
function registrarAuditoria(
    PDO $pdo,
    string $modulo,
    string $accion,
    string $detalle,
    ?int $registroId = null,
    ?int $idUsuario = null,
    ?string $rolUsuario = null
): void {
    try {
        // Solo iniciamos sesión si necesitamos leer datos desde $_SESSION y el entorno lo permite
        if (($idUsuario === null || $rolUsuario === null) && session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }

        $uid = $idUsuario ?? (int) ($_SESSION['usuario_id'] ?? 0);
        if ($uid <= 0) {
            return;
        }

        $rol = strtoupper((string) ($rolUsuario ?? ($_SESSION['usuario_rol'] ?? 'VENDEDOR')));
        if (!in_array($rol, ['ADMINISTRADOR', 'VENDEDOR'], true)) {
            $rol = 'VENDEDOR';
        }

        // Capturamos la IP del cliente (en local será 127.0.0.1 o ::1)
        $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : 'CLI';

        // Recortamos el detalle a 500 caracteres para respetar el tamaño de la columna
        $detalleSeguro = mb_substr(trim($detalle), 0, 500);

        $stmt = $pdo->prepare(
            'INSERT INTO auditoria (fecha_hora, id_usuario, rol_usuario, modulo, accion, registro_id, detalle, ip_cliente)
             VALUES (NOW(), :id_usuario, :rol_usuario, :modulo, :accion, :registro_id, :detalle, :ip_cliente)'
        );
        $stmt->execute([
            ':id_usuario'  => $uid,
            ':rol_usuario' => $rol,
            ':modulo'      => strtoupper($modulo),
            ':accion'      => strtoupper($accion),
            ':registro_id' => $registroId,
            ':detalle'     => $detalleSeguro,
            ':ip_cliente'  => $ip,
        ]);
    } catch (Throwable $ex) {
        // Nunca interrumpimos la operación principal del negocio si falla el log;
        // registramos el detalle en el log interno de PHP.
        error_log('[TecnoStock][Auditoria] ' . $ex->getMessage());
    }
}
