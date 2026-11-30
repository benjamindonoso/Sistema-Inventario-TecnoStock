<?php
/**
 * ============================================================================
 * Archivo: login.php
 * Propósito: Autenticar al Encargado de Inventario contra la tabla `usuario`.
 * ============================================================================
 * Seguridad aplicada:
 * - Consulta preparada PDO por correo electrónico (previene SQL Injection).
 * - Verificación de contraseña cifrada con password_verify() (bcrypt).
 * - Verificación de que el usuario se encuentre activo (estado = 1).
 * - Token CSRF para evitar envíos falsificados.
 * - Mensajes de error genéricos para no revelar si el correo existe o no.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// Si el usuario ya tiene sesión activa, no necesita volver a iniciar sesión
if (estaAutenticado()) {
    redirigir('/dashboard.php');
}

$error = '';
$correoIngresado = '';

// Procesamiento del formulario al recibir una petición POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correoIngresado = trim((string) ($_POST['correo'] ?? ''));
    $claveIngresada  = (string) ($_POST['clave'] ?? '');
    $tokenCsrf       = $_POST['csrf_token'] ?? null;

    // 1. Verificación del token CSRF
    if (!validarCsrf($tokenCsrf)) {
        $error = 'La sesión del formulario expiró. Por favor, intente nuevamente.';
    }
    // 2. Validación de campos obligatorios en servidor (replica la validación JS)
    elseif ($correoIngresado === '' || $claveIngresada === '') {
        $error = 'Debe ingresar su correo electrónico y contraseña.';
    } elseif (!filter_var($correoIngresado, FILTER_VALIDATE_EMAIL)) {
        $error = 'El formato del correo electrónico no es válido.';
    } else {
        try {
            $pdo = obtenerConexion();

            // 3. Consulta preparada: busca el usuario por correo (incluyendo su rol)
            $sql = 'SELECT id_usuario, nombre, correo, clave, rol, estado
                    FROM usuario
                    WHERE correo = :correo
                    LIMIT 1';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':correo' => $correoIngresado]);
            $usuario = $stmt->fetch();

            // 4. Verificamos existencia, estado activo y coincidencia del hash bcrypt
            if ($usuario && (int) $usuario['estado'] === 1 && password_verify($claveIngresada, $usuario['clave'])) {
                autenticarUsuarioEnSesion($usuario);

                // Registramos el inicio de sesión en la bitácora de auditoría
                registrarAuditoria(
                    $pdo,
                    'AUTENTICACION',
                    'LOGIN',
                    sprintf('Inició sesión en el sistema (%s).', $usuario['correo']),
                    (int) $usuario['id_usuario'],
                    (int) $usuario['id_usuario'],
                    (string) $usuario['rol']
                );

                establecerFlash('success', 'Bienvenido/a, ' . $usuario['nombre'] . '.');
                redirigir('/dashboard.php');
            } elseif ($usuario && (int) $usuario['estado'] === 0) {
                $error = 'Esta cuenta de usuario se encuentra desactivada.';
            } else {
                $error = 'Credenciales incorrectas. Verifique su correo y contraseña.';
            }
        } catch (Throwable $ex) {
            $error = $ex->getMessage();
        }
    }
}

$flash = obtenerFlash();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión | <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('/assets/css/styles.css')) ?>" rel="stylesheet">
</head>
<body class="login-page d-flex align-items-center justify-content-center min-vh-100">

<div class="container">
    <div class="row justify-content-center">
        <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
            <div class="card border-0 shadow-lg rounded-4">
                <div class="card-body p-4 p-md-5">
                    <!-- Encabezado de marca -->
                    <div class="text-center mb-4">
                        <div class="login-icon bg-dark text-info rounded-circle d-inline-flex align-items-center justify-content-center mb-3">
                            <i class="bi bi-box-seam-fill fs-2"></i>
                        </div>
                        <h1 class="h3 fw-bold mb-1"><?= e(APP_NAME) ?></h1>
                        <p class="text-muted small mb-0"><?= e(APP_SUBTITLE) ?></p>
                    </div>

                    <?php if ($flash): ?>
                        <div class="alert alert-<?= e($flash['tipo']) ?> py-2 small" role="alert">
                            <?= e($flash['mensaje']) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger py-2 small" role="alert">
                            <i class="bi bi-exclamation-circle-fill me-1"></i>
                            <?= e($error) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Formulario de inicio de sesión con validación JS + PHP -->
                    <form method="POST" action="<?= e(url('/login.php')) ?>" id="formLogin" novalidate>
                        <?= campoCsrf() ?>

                        <div class="mb-3">
                            <label for="correo" class="form-label fw-semibold">Correo electrónico</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                <input type="email"
                                       class="form-control"
                                       id="correo"
                                       name="correo"
                                       value="<?= e($correoIngresado) ?>"
                                       placeholder="admin@tecnostock.cl"
                                       required
                                       autofocus>
                                <div class="invalid-feedback">Ingrese un correo electrónico válido.</div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="clave" class="form-label fw-semibold">Contraseña</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                <input type="password"
                                       class="form-control"
                                       id="clave"
                                       name="clave"
                                       placeholder="Ingrese su contraseña"
                                       required>
                                <div class="invalid-feedback">Ingrese su contraseña.</div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-dark w-100 py-2 fw-semibold">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Ingresar al sistema
                        </button>
                    </form>

                    <!-- Ayuda de credenciales iniciales para pruebas -->
                    <div class="mt-4 pt-3 border-top text-center">
                        <p class="text-muted small mb-1">Credenciales de prueba:</p>
                        <div class="small">
                            <strong>Admin:</strong> <code>admin@tecnostock.cl</code> / <code>admin123</code>
                        </div>
                        <div class="small mt-1">
                            <strong>Vendedor:</strong> <code>encargado@tecnostock.cl</code> / <code>encargado123</code>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('/assets/js/validaciones.js')) ?>"></script>
</body>
</html>
