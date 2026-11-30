<?php
/**
 * ============================================================================
 * Archivo: auditoria/api.php
 * Propósito: Endpoint JSON autenticado que entrega los eventos de la tabla
 *            `auditoria` para actualizar la vista en tiempo real mediante
 *            `fetch()` sin recargar la página completa.
 * ============================================================================
 * Filtros soportados por GET:
 *   - rol     : 'ADMINISTRADOR' | 'VENDEDOR' | ''
 *   - modulo  : 'AUTENTICACION' | 'PRODUCTOS' | 'CATEGORIAS' | 'MOVIMIENTOS' | ''
 *   - accion  : 'LOGIN' | 'LOGOUT' | 'CREAR' | 'EDITAR' | 'DESACTIVAR' | 'REACTIVAR' | 'ENTRADA' | 'SALIDA' | ''
 *   - usuario : ID entero del usuario (opcional)
 *   - q       : Búsqueda libre en detalle o nombre de usuario
 *   - limite  : Cantidad máxima de filas (por defecto 100, máx. 250)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// Protegemos el endpoint: solo usuarios con sesión activa pueden consultar la auditoría
if (!estaAutenticado()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no autenticada.']);
    exit;
}

try {
    $pdo = obtenerConexion();

    // ------------------------------------------------------------------------
    // 1. Lectura y saneamiento de filtros GET
    // ------------------------------------------------------------------------
    $rol     = strtoupper(trim((string) ($_GET['rol'] ?? '')));
    $modulo  = strtoupper(trim((string) ($_GET['modulo'] ?? '')));
    $accion  = strtoupper(trim((string) ($_GET['accion'] ?? '')));
    $uid     = filter_var($_GET['usuario'] ?? '', FILTER_VALIDATE_INT);
    $q       = trim((string) ($_GET['q'] ?? ''));
    $limite  = filter_var($_GET['limite'] ?? 100, FILTER_VALIDATE_INT);
    $limite  = ($limite !== false && $limite > 0) ? min($limite, 250) : 100;

    $condiciones = [];
    $parametros  = [];

    if (in_array($rol, ['ADMINISTRADOR', 'VENDEDOR'], true)) {
        $condiciones[]       = 'a.rol_usuario = :rol';
        $parametros[':rol']  = $rol;
    }

    if (in_array($modulo, ['AUTENTICACION', 'PRODUCTOS', 'CATEGORIAS', 'MOVIMIENTOS'], true)) {
        $condiciones[]          = 'a.modulo = :modulo';
        $parametros[':modulo']  = $modulo;
    }

    $accionesValidas = ['LOGIN', 'LOGOUT', 'CREAR', 'EDITAR', 'DESACTIVAR', 'REACTIVAR', 'ENTRADA', 'SALIDA'];
    if (in_array($accion, $accionesValidas, true)) {
        $condiciones[]          = 'a.accion = :accion';
        $parametros[':accion']  = $accion;
    }

    if ($uid !== false && $uid > 0) {
        $condiciones[]           = 'a.id_usuario = :uid';
        $parametros[':uid']      = $uid;
    }

    if ($q !== '') {
        $condiciones[]         = '(a.detalle LIKE :q_det OR u.nombre LIKE :q_usr OR a.modulo LIKE :q_mod)';
        $patron                = '%' . $q . '%';
        $parametros[':q_det']  = $patron;
        $parametros[':q_usr']  = $patron;
        $parametros[':q_mod']  = $patron;
    }

    // ------------------------------------------------------------------------
    // 2. Consulta preparada con JOIN a `usuario`
    // ------------------------------------------------------------------------
    $sql = 'SELECT
                a.id_auditoria,
                a.fecha_hora,
                a.rol_usuario,
                a.modulo,
                a.accion,
                a.registro_id,
                a.detalle,
                a.ip_cliente,
                u.nombre AS usuario_nombre,
                u.correo AS usuario_correo
            FROM auditoria a
            INNER JOIN usuario u ON u.id_usuario = a.id_usuario';

    if (!empty($condiciones)) {
        $sql .= ' WHERE ' . implode(' AND ', $condiciones);
    }

    // Limitamos resultados de forma segura usando entero ya validado
    $sql .= ' ORDER BY a.id_auditoria DESC LIMIT ' . (int) $limite;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);
    $registros = $stmt->fetchAll();

    // Formateamos fecha_hora para lectura inmediata en el navegador
    foreach ($registros as &$reg) {
        $reg['id_auditoria'] = (int) $reg['id_auditoria'];
        $reg['fecha_formateada'] = formatearFechaHora($reg['fecha_hora']);
    }
    unset($reg);

    // ------------------------------------------------------------------------
    // 3. Contadores resumen globales (hoy, por rol) para las tarjetas en vivo
    // ------------------------------------------------------------------------
    $resumen = $pdo->query(
        "SELECT
             COUNT(*) AS total_eventos,
             SUM(CASE WHEN DATE(fecha_hora) = CURDATE() THEN 1 ELSE 0 END) AS eventos_hoy,
             SUM(CASE WHEN rol_usuario = 'ADMINISTRADOR' THEN 1 ELSE 0 END) AS total_admin,
             SUM(CASE WHEN rol_usuario = 'VENDEDOR' THEN 1 ELSE 0 END) AS total_vendedor
         FROM auditoria"
    )->fetch();

    echo json_encode([
        'ok'            => true,
        'servidor_hora' => date('H:i:s'),
        'resumen'       => [
            'total_eventos'  => (int) ($resumen['total_eventos'] ?? 0),
            'eventos_hoy'    => (int) ($resumen['eventos_hoy'] ?? 0),
            'total_admin'    => (int) ($resumen['total_admin'] ?? 0),
            'total_vendedor' => (int) ($resumen['total_vendedor'] ?? 0),
        ],
        'registros'     => $registros,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[TecnoStock][Auditoria API] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error al consultar la bitácora de auditoría.']);
}
