<?php
/**
 * ============================================================================
 * Archivo: includes/header.php
 * Propósito: Plantilla de cabecera HTML5 + Bootstrap 5 + barra de navegación
 *            superior compartida por todas las vistas autenticadas.
 * ============================================================================
 * Variables esperadas antes de incluir este archivo:
 *   - $tituloPagina (string): Título de la pestaña del navegador.
 *   - $moduloActivo (string): 'dashboard', 'productos', 'categorias' o 'movimientos'
 *                             para resaltar el enlace activo en el menú.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

$tituloPagina = $tituloPagina ?? APP_NAME;
$moduloActivo = $moduloActivo ?? '';

// Consultamos la cantidad de productos con stock bajo para mostrar una alerta
// permanente en la barra de navegación (cumplimiento visual continuo de RN7).
$totalAlertasStock = 0;
try {
    $pdoHeader = obtenerConexion();
    $totalAlertasStock = contarProductosStockBajo($pdoHeader);
} catch (Throwable $ex) {
    // Si hay un problema de conexión, evitamos que el header rompa la página
    $totalAlertasStock = 0;
}

// Recuperamos un posible mensaje flash de confirmación o error
$flash = obtenerFlash();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tituloPagina) ?> | <?= e(APP_NAME) ?></title>

    <!-- Bootstrap 5 CSS (CDN oficial para diseño responsivo sin frameworks complejos) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons para señalización visual clara en botones y alertas -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Estilos propios complementarios -->
    <link href="<?= e(url('/assets/css/styles.css')) ?>" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<!-- Barra de navegación principal -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e(url('/dashboard.php')) ?>">
            <i class="bi bi-box-seam-fill text-info"></i>
            <span><?= e(APP_NAME) ?></span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal"
                aria-controls="menuPrincipal" aria-expanded="false" aria-label="Alternar navegación">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menuPrincipal">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $moduloActivo === 'dashboard' ? 'active fw-semibold' : '' ?>"
                       href="<?= e(url('/dashboard.php')) ?>">
                        <i class="bi bi-speedometer2 me-1"></i>Inicio
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $moduloActivo === 'productos' ? 'active fw-semibold' : '' ?>"
                       href="<?= e(url('/productos/index.php')) ?>">
                        <i class="bi bi-cpu me-1"></i>Productos
                        <?php if ($totalAlertasStock > 0): ?>
                            <span class="badge rounded-pill bg-danger ms-1"
                                  title="Productos activos con stock bajo el mínimo">
                                <?= $totalAlertasStock ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $moduloActivo === 'categorias' ? 'active fw-semibold' : '' ?>"
                       href="<?= e(url('/categorias/index.php')) ?>">
                        <i class="bi bi-tags me-1"></i>Categorías
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $moduloActivo === 'movimientos' ? 'active fw-semibold' : '' ?>"
                       href="<?= e(url('/movimientos/index.php')) ?>">
                        <i class="bi bi-arrow-left-right me-1"></i>Movimientos
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $moduloActivo === 'auditoria' ? 'active fw-semibold' : '' ?>"
                       href="<?= e(url('/auditoria/index.php')) ?>">
                        <i class="bi bi-activity me-1"></i>Auditoría
                    </a>
                </li>
            </ul>

            <!-- Información del usuario autenticado y botón de cierre de sesión -->
            <div class="d-flex align-items-center gap-3 text-light">
                <?php if ($totalAlertasStock > 0): ?>
                    <a href="<?= e(url('/productos/index.php?solo_bajo_stock=1')) ?>"
                       class="btn btn-sm btn-outline-warning d-flex align-items-center gap-1"
                       title="Ver productos con stock bajo el mínimo">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span class="d-none d-md-inline">Stock bajo (<?= $totalAlertasStock ?>)</span>
                    </a>
                <?php endif; ?>

                <span class="small text-white usuario-actual d-flex align-items-center gap-1">
                    <i class="bi bi-person-circle text-info"></i>
                    <span><?= e(obtenerUsuarioActualNombre()) ?></span>
                    <span class="badge <?= obtenerUsuarioActualRol() === 'ADMINISTRADOR' ? 'bg-primary' : 'bg-info text-dark' ?>">
                        <?= e(obtenerUsuarioActualRol() === 'ADMINISTRADOR' ? 'Admin' : 'Vendedor') ?>
                    </span>
                </span>

                <a href="<?= e(url('/logout.php')) ?>" class="btn btn-sm btn-outline-light">
                    <i class="bi bi-box-arrow-right me-1"></i>Salir
                </a>
            </div>
        </div>
    </div>
</nav>

<!-- Contenedor principal del contenido -->
<main class="container my-4 flex-grow-1">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['tipo']) ?> alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi <?= $flash['tipo'] === 'success' ? 'bi-check-circle-fill' : ($flash['tipo'] === 'danger' ? 'bi-x-circle-fill' : 'bi-exclamation-triangle-fill') ?> me-2"></i>
            <?= e($flash['mensaje']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>
