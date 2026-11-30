<?php
/**
 * ============================================================================
 * Archivo: auditoria/index.php
 * Propósito: Panel de Auditoría en Tiempo Real que muestra cada cambio
 *            realizado en TecnoStock por administradores y vendedores.
 * ============================================================================
 * Funcionamiento en tiempo real:
 * - Consulta el endpoint JSON `auditoria/api.php` cada 3 segundos con `fetch()`.
 * - Permite filtrar por Rol (Administrador / Vendedor), Módulo, Acción, Usuario
 *   o texto libre sin recargar la página.
 * - Resalta visualmente los eventos nuevos que ingresan mientras el panel está abierto.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requerirAutenticacion();

$pdo = obtenerConexion();

// Cargamos la lista de usuarios para el filtro desplegable
$usuarios = $pdo->query(
    'SELECT id_usuario, nombre, rol FROM usuario ORDER BY nombre ASC'
)->fetchAll();

$tituloPagina = 'Auditoría en Tiempo Real';
$moduloActivo = 'auditoria';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Encabezado con indicador "En vivo" y controles -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="bi bi-activity text-primary"></i>
            <span>Auditoría en Tiempo Real</span>
            <span id="badgeEnVivo" class="badge rounded-pill text-bg-success fs-6 d-inline-flex align-items-center gap-2 ms-1">
                <span class="punto-vivo"></span> En vivo
            </span>
        </h1>
        <p class="text-muted mb-0">
            Monitoreo continuo de todas las acciones realizadas por administradores y vendedores.
        </p>
    </div>

    <div class="d-flex align-items-center gap-2">
        <span class="small text-muted me-1">
            Actualizado: <strong id="horaUltimaAct">--:--:--</strong>
        </span>
        <button type="button" id="btnToggleVivo" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-pause-circle me-1"></i>Pausar
        </button>
        <button type="button" id="btnRefrescarAhora" class="btn btn-dark btn-sm">
            <i class="bi bi-arrow-clockwise me-1"></i>Actualizar
        </button>
    </div>
</div>

<!-- Tarjetas resumen en tiempo real -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold">Total eventos</div>
                <div class="fs-3 fw-bold" id="kpiTotalEventos">0</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold">Eventos hoy</div>
                <div class="fs-3 fw-bold text-success" id="kpiEventosHoy">0</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold">Acciones de Administradores</div>
                <div class="fs-3 fw-bold text-primary" id="kpiTotalAdmin">0</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-muted small fw-semibold">Acciones de Vendedores</div>
                <div class="fs-3 fw-bold text-info" id="kpiTotalVendedor">0</div>
            </div>
        </div>
    </div>
</div>

<!-- Filtros dinámicos (sin recargar la página) -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form id="formFiltrosAuditoria" class="row g-3 align-items-end">
            <div class="col-12 col-md-3">
                <label for="filtroQ" class="form-label small fw-semibold">Buscar en detalle o usuario</label>
                <input type="text" class="form-control form-control-sm" id="filtroQ" placeholder="Ej. AUD-001, precio, Camila...">
            </div>

            <div class="col-6 col-md-2">
                <label for="filtroRol" class="form-label small fw-semibold">Rol</label>
                <select class="form-select form-select-sm" id="filtroRol">
                    <option value="">Todos</option>
                    <option value="ADMINISTRADOR">Administrador</option>
                    <option value="VENDEDOR">Vendedor</option>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="filtroModulo" class="form-label small fw-semibold">Módulo</label>
                <select class="form-select form-select-sm" id="filtroModulo">
                    <option value="">Todos</option>
                    <option value="PRODUCTOS">Productos</option>
                    <option value="MOVIMIENTOS">Movimientos</option>
                    <option value="CATEGORIAS">Categorías</option>
                    <option value="AUTENTICACION">Autenticación</option>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="filtroAccion" class="form-label small fw-semibold">Acción</label>
                <select class="form-select form-select-sm" id="filtroAccion">
                    <option value="">Todas</option>
                    <option value="CREAR">Crear</option>
                    <option value="EDITAR">Editar</option>
                    <option value="DESACTIVAR">Desactivar</option>
                    <option value="REACTIVAR">Reactivar</option>
                    <option value="ENTRADA">Entrada</option>
                    <option value="SALIDA">Salida</option>
                    <option value="LOGIN">Login</option>
                    <option value="LOGOUT">Logout</option>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="filtroUsuario" class="form-label small fw-semibold">Usuario</label>
                <select class="form-select form-select-sm" id="filtroUsuario">
                    <option value="">Todos</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?= (int) $u['id_usuario'] ?>">
                            <?= e($u['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-1">
                <button type="button" id="btnLimpiarFiltros" class="btn btn-outline-secondary btn-sm w-100">
                    Limpiar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Tabla de eventos en tiempo real -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <span class="fw-semibold">
            Eventos mostrados: <span class="badge bg-secondary" id="contadorMostrados">0</span>
        </span>
        <span class="small text-muted">
            Se actualiza automáticamente cada 3 segundos.
        </span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha y hora</th>
                    <th>Usuario</th>
                    <th class="text-center">Rol</th>
                    <th class="text-center">Módulo</th>
                    <th class="text-center">Acción</th>
                    <th>Detalle del cambio</th>
                    <th class="text-center">IP</th>
                </tr>
            </thead>
            <tbody id="tbodyAuditoria">
                <tr>
                    <td colspan="7" class="text-center py-5 text-muted">
                        Cargando bitácora de auditoría...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Script específico del módulo de auditoría en tiempo real -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const URL_API = <?= json_encode(url('/auditoria/api.php')) ?>;

    // Referencias a elementos del DOM
    const tbody          = document.getElementById('tbodyAuditoria');
    const horaAct        = document.getElementById('horaUltimaAct');
    const badgeEnVivo    = document.getElementById('badgeEnVivo');
    const btnToggleVivo  = document.getElementById('btnToggleVivo');
    const btnRefrescar   = document.getElementById('btnRefrescarAhora');
    const btnLimpiar     = document.getElementById('btnLimpiarFiltros');
    const contadorMostr  = document.getElementById('contadorMostrados');

    const kpiTotal       = document.getElementById('kpiTotalEventos');
    const kpiHoy         = document.getElementById('kpiEventosHoy');
    const kpiAdmin       = document.getElementById('kpiTotalAdmin');
    const kpiVendedor    = document.getElementById('kpiTotalVendedor');

    const filtroQ        = document.getElementById('filtroQ');
    const filtroRol      = document.getElementById('filtroRol');
    const filtroModulo   = document.getElementById('filtroModulo');
    const filtroAccion   = document.getElementById('filtroAccion');
    const filtroUsuario  = document.getElementById('filtroUsuario');

    let enVivo           = true;
    let ultimoIdVisto    = 0;
    let primeraCarga     = true;
    let temporizador     = null;

    /**
     * Escapa caracteres HTML para prevenir XSS al construir filas dinámicas con JS.
     */
    function escaparHtml(texto) {
        const div = document.createElement('div');
        div.textContent = texto ?? '';
        return div.innerHTML;
    }

    /**
     * Devuelve la clase de insignia Bootstrap según el tipo de acción registrada.
     */
    function claseBadgeAccion(accion) {
        switch (accion) {
            case 'CREAR':
            case 'ENTRADA':
                return 'text-bg-success';
            case 'EDITAR':
            case 'REACTIVAR':
                return 'text-bg-warning';
            case 'DESACTIVAR':
            case 'SALIDA':
                return 'text-bg-danger';
            case 'LOGIN':
                return 'text-bg-info';
            case 'LOGOUT':
            default:
                return 'text-bg-secondary';
        }
    }

    /**
     * Consulta la API de auditoría con los filtros activos y actualiza la tabla.
     */
    async function cargarAuditoria() {
        const params = new URLSearchParams({
            q:       filtroQ.value.trim(),
            rol:     filtroRol.value,
            modulo:  filtroModulo.value,
            accion:  filtroAccion.value,
            usuario: filtroUsuario.value,
        });

        try {
            const respuesta = await fetch(`${URL_API}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });

            if (!respuesta.ok) {
                throw new Error('Error HTTP ' + respuesta.status);
            }

            const data = await respuesta.json();
            if (!data.ok) {
                throw new Error(data.error || 'Respuesta inválida');
            }

            // Actualizamos KPIs y hora del servidor
            horaAct.textContent     = data.servidor_hora;
            kpiTotal.textContent    = data.resumen.total_eventos;
            kpiHoy.textContent      = data.resumen.eventos_hoy;
            kpiAdmin.textContent    = data.resumen.total_admin;
            kpiVendedor.textContent = data.resumen.total_vendedor;
            contadorMostr.textContent = data.registros.length;

            if (data.registros.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            No se encontraron registros de auditoría para los filtros seleccionados.
                        </td>
                    </tr>`;
                primeraCarga = false;
                return;
            }

            // Detectamos qué registros son nuevos desde la última actualización
            const maxIdActual = Math.max(...data.registros.map(r => r.id_auditoria));
            const filasHtml = data.registros.map((reg) => {
                const esNuevo  = !primeraCarga && reg.id_auditoria > ultimoIdVisto;
                const esAdmin  = reg.rol_usuario === 'ADMINISTRADOR';
                const badgeRol = esAdmin
                    ? '<span class="badge bg-primary">Administrador</span>'
                    : '<span class="badge bg-info text-dark">Vendedor</span>';

                return `
                    <tr class="${esNuevo ? 'fila-auditoria-nueva' : ''}">
                        <td class="small text-nowrap font-monospace">${escaparHtml(reg.fecha_formateada)}</td>
                        <td>
                            <div class="fw-semibold small">${escaparHtml(reg.usuario_nombre)}</div>
                            <div class="text-muted" style="font-size: 0.75rem;">${escaparHtml(reg.usuario_correo)}</div>
                        </td>
                        <td class="text-center">${badgeRol}</td>
                        <td class="text-center">
                            <span class="badge text-bg-light border">${escaparHtml(reg.modulo)}</span>
                        </td>
                        <td class="text-center">
                            <span class="badge ${claseBadgeAccion(reg.accion)}">${escaparHtml(reg.accion)}</span>
                        </td>
                        <td class="small">${escaparHtml(reg.detalle)}</td>
                        <td class="text-center small font-monospace text-muted">${escaparHtml(reg.ip_cliente || '—')}</td>
                    </tr>`;
            }).join('');

            tbody.innerHTML = filasHtml;
            ultimoIdVisto   = Math.max(ultimoIdVisto, maxIdActual);
            primeraCarga    = false;
        } catch (err) {
            console.error('[TecnoStock][Auditoria]', err);
        }
    }

    /**
     * Inicia o detiene el intervalo de consulta automática cada 3 segundos.
     */
    function iniciarIntervalo() {
        if (temporizador) clearInterval(temporizador);
        temporizador = setInterval(() => {
            if (enVivo) cargarAuditoria();
        }, 3000);
    }

    btnToggleVivo.addEventListener('click', () => {
        enVivo = !enVivo;
        if (enVivo) {
            badgeEnVivo.className = 'badge rounded-pill text-bg-success fs-6 d-inline-flex align-items-center gap-2 ms-1';
            badgeEnVivo.innerHTML = '<span class="punto-vivo"></span> En vivo';
            btnToggleVivo.innerHTML = '<i class="bi bi-pause-circle me-1"></i>Pausar';
            cargarAuditoria();
        } else {
            badgeEnVivo.className = 'badge rounded-pill text-bg-secondary fs-6 d-inline-flex align-items-center gap-2 ms-1';
            badgeEnVivo.innerHTML = '<i class="bi bi-pause-fill"></i> Pausado';
            btnToggleVivo.innerHTML = '<i class="bi bi-play-circle me-1"></i>Reanudar';
        }
    });

    btnRefrescar.addEventListener('click', cargarAuditoria);

    btnLimpiar.addEventListener('click', () => {
        filtroQ.value       = '';
        filtroRol.value     = '';
        filtroModulo.value  = '';
        filtroAccion.value  = '';
        filtroUsuario.value = '';
        primeraCarga        = true;
        cargarAuditoria();
    });

    // Al cambiar cualquier filtro, recargamos inmediatamente
    [filtroRol, filtroModulo, filtroAccion, filtroUsuario].forEach((el) => {
        el.addEventListener('change', () => {
            primeraCarga = true;
            cargarAuditoria();
        });
    });

    // Debounce breve para la búsqueda de texto libre
    let debounceTimer = null;
    filtroQ.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            primeraCarga = true;
            cargarAuditoria();
        }, 300);
    });

    // Primera carga inmediata y arranque del polling cada 3 segundos
    cargarAuditoria();
    iniciarIntervalo();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
