/**
 * ============================================================================
 * Archivo: assets/js/validaciones.js
 * Propósito: Validaciones inmediatas en el navegador (cliente) para mejorar
 *            la experiencia de usuario y prevenir errores antes de enviar
 *            datos al servidor.
 * ============================================================================
 * IMPORTANTE (Seguridad):
 * Todas estas validaciones se repiten obligatoriamente en PHP en el servidor,
 * ya que JavaScript solo mejora la usabilidad y nunca reemplaza la validación
 * del backend.
 */

document.addEventListener('DOMContentLoaded', () => {
    inicializarConfirmaciones();
    inicializarValidacionLogin();
    inicializarValidacionProducto();
    inicializarValidacionCategoria();
    inicializarValidacionMovimiento();
});

/**
 * Muestra un cuadro de confirmación antes de ejecutar acciones sensibles
 * como desactivar o reactivar un producto o categoría.
 */
function inicializarConfirmaciones() {
    const formularios = document.querySelectorAll('.form-confirmar');
    formularios.forEach((form) => {
        form.addEventListener('submit', (evento) => {
            const mensaje = form.dataset.mensaje || '¿Está seguro de realizar esta acción?';
            if (!window.confirm(mensaje)) {
                evento.preventDefault();
            }
        });
    });
}

/**
 * Valida en cliente el formulario de inicio de sesión (#formLogin).
 */
function inicializarValidacionLogin() {
    const form = document.getElementById('formLogin');
    if (!form) return;

    form.addEventListener('submit', (evento) => {
        const correo = document.getElementById('correo');
        const clave  = document.getElementById('clave');
        let valido   = true;

        // Validación básica de formato de correo
        const regexCorreo = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!correo.value.trim() || !regexCorreo.test(correo.value.trim())) {
            marcarInvalido(correo);
            valido = false;
        } else {
            marcarValido(correo);
        }

        if (!clave.value) {
            marcarInvalido(clave);
            valido = false;
        } else {
            marcarValido(clave);
        }

        if (!valido) {
            evento.preventDefault();
        }
    });
}

/**
 * Valida en cliente los formularios de creación y edición de productos (#formProducto):
 * - Código con formato alfanumérico / guiones (se normaliza a mayúsculas).
 * - Nombre y categoría obligatorios.
 * - RN2: Precio, stock actual y stock mínimo no pueden ser negativos.
 */
function inicializarValidacionProducto() {
    const form = document.getElementById('formProducto');
    if (!form) return;

    const codigo      = document.getElementById('codigo');
    const nombre      = document.getElementById('nombre');
    const categoria   = document.getElementById('id_categoria');
    const precio      = document.getElementById('precio');
    const stockActual = document.getElementById('stock_actual');
    const stockMinimo = document.getElementById('stock_minimo');

    // Convierte el código a mayúsculas mientras el usuario escribe
    if (codigo) {
        codigo.addEventListener('input', () => {
            codigo.value = codigo.value.toUpperCase();
        });
    }

    form.addEventListener('submit', (evento) => {
        let valido = true;

        // Código obligatorio y alfanumérico con guiones
        const regexCodigo = /^[A-Z0-9\-_]{1,30}$/;
        if (!regexCodigo.test(codigo.value.trim())) {
            marcarInvalido(codigo);
            valido = false;
        } else {
            marcarValido(codigo);
        }

        // Nombre obligatorio
        if (!nombre.value.trim()) {
            marcarInvalido(nombre);
            valido = false;
        } else {
            marcarValido(nombre);
        }

        // Categoría obligatoria
        if (!categoria.value) {
            marcarInvalido(categoria);
            valido = false;
        } else {
            marcarValido(categoria);
        }

        // RN2: Precio >= 0
        const valorPrecio = Number(precio.value);
        if (precio.value.trim() === '' || Number.isNaN(valorPrecio) || valorPrecio < 0) {
            marcarInvalido(precio);
            valido = false;
        } else {
            marcarValido(precio);
        }

        // RN2: Stock actual entero >= 0
        if (!esEnteroNoNegativo(stockActual.value)) {
            marcarInvalido(stockActual);
            valido = false;
        } else {
            marcarValido(stockActual);
        }

        // RN2: Stock mínimo entero >= 0
        if (!esEnteroNoNegativo(stockMinimo.value)) {
            marcarInvalido(stockMinimo);
            valido = false;
        } else {
            marcarValido(stockMinimo);
        }

        if (!valido) {
            evento.preventDefault();
        }
    });
}

/**
 * Valida en cliente los formularios de categorías (#formCategoria).
 */
function inicializarValidacionCategoria() {
    const form = document.getElementById('formCategoria');
    if (!form) return;

    form.addEventListener('submit', (evento) => {
        const nombre = document.getElementById('nombre');
        if (!nombre.value.trim()) {
            marcarInvalido(nombre);
            evento.preventDefault();
        } else {
            marcarValido(nombre);
        }
    });
}

/**
 * Valida en cliente el formulario de movimientos (#formMovimiento) y calcula
 * en tiempo real el stock proyectado:
 * - RN2: Cantidad debe ser entero > 0.
 * - RN4: Si es SALIDA, impide enviar si cantidad > stock_actual disponible.
 * - RN7: Advierte visualmente si el stock resultante quedará bajo el stock mínimo.
 */
function inicializarValidacionMovimiento() {
    const form = document.getElementById('formMovimiento');
    if (!form) return;

    const selectProducto = document.getElementById('id_producto');
    const selectTipo     = document.getElementById('tipo');
    const inputCantidad  = document.getElementById('cantidad');
    const feedbackCant   = document.getElementById('cantidadFeedback');

    const boxResumen     = document.getElementById('resumenStockBox');
    const lblActual      = document.getElementById('lblStockActual');
    const lblMinimo      = document.getElementById('lblStockMinimo');
    const lblProyectado  = document.getElementById('lblStockProyectado');
    const alertaProy     = document.getElementById('alertaStockProyectado');

    /**
     * Recalcula y muestra en pantalla el stock resultante estimado cada vez
     * que cambia el producto, el tipo (ENTRADA/SALIDA) o la cantidad.
     */
    const actualizarResumenStock = () => {
        const opcion = selectProducto.options[selectProducto.selectedIndex];
        if (!opcion || !opcion.value) {
            boxResumen.classList.add('d-none');
            return;
        }

        const stockActual = parseInt(opcion.dataset.stock || '0', 10);
        const stockMinimo = parseInt(opcion.dataset.minimo || '0', 10);
        const cantidad    = parseInt(inputCantidad.value || '0', 10);
        const tipo        = selectTipo.value;

        const proyectado = Number.isNaN(cantidad) || cantidad <= 0
            ? stockActual
            : (tipo === 'ENTRADA' ? stockActual + cantidad : stockActual - cantidad);

        boxResumen.classList.remove('d-none');
        lblActual.textContent     = stockActual;
        lblMinimo.textContent     = stockMinimo;
        lblProyectado.textContent = proyectado;

        // Limpiamos clases previas de estado
        boxResumen.classList.remove('alert-light', 'alert-danger', 'alert-warning', 'alert-success');
        alertaProy.textContent = '';

        if (tipo === 'SALIDA' && proyectado < 0) {
            boxResumen.classList.add('alert-danger');
            alertaProy.textContent = 'Error (RN4): La salida supera el stock disponible. El stock no puede quedar bajo cero.';
        } else if (proyectado < stockMinimo) {
            boxResumen.classList.add('alert-warning');
            alertaProy.textContent = 'Aviso: El stock resultante quedará por debajo del stock mínimo (' + stockMinimo + ').';
        } else {
            boxResumen.classList.add('alert-success');
            alertaProy.textContent = 'Movimiento válido: el stock resultante se mantiene sobre el mínimo.';
        }
    };

    selectProducto.addEventListener('change', actualizarResumenStock);
    selectTipo.addEventListener('change', actualizarResumenStock);
    inputCantidad.addEventListener('input', actualizarResumenStock);

    // Ejecutamos una vez al cargar por si el producto venía preseleccionado por GET
    actualizarResumenStock();

    form.addEventListener('submit', (evento) => {
        let valido = true;

        if (!selectProducto.value) {
            marcarInvalido(selectProducto);
            valido = false;
        } else {
            marcarValido(selectProducto);
        }

        const opcion      = selectProducto.options[selectProducto.selectedIndex];
        const stockActual = opcion && opcion.value ? parseInt(opcion.dataset.stock || '0', 10) : 0;
        const cantidad    = Number(inputCantidad.value);

        if (!Number.isInteger(cantidad) || cantidad <= 0) {
            if (feedbackCant) {
                feedbackCant.textContent = 'La cantidad debe ser un número entero mayor que 0.';
            }
            marcarInvalido(inputCantidad);
            valido = false;
        } else if (selectTipo.value === 'SALIDA' && cantidad > stockActual) {
            if (feedbackCant) {
                feedbackCant.textContent = `Stock insuficiente: solo hay ${stockActual} unidad(es) disponible(s).`;
            }
            marcarInvalido(inputCantidad);
            valido = false;
        } else {
            marcarValido(inputCantidad);
        }

        if (!valido) {
            evento.preventDefault();
        }
    });
}

/**
 * Verifica que una cadena represente un número entero mayor o igual a 0.
 * @param {string} valor
 * @returns {boolean}
 */
function esEnteroNoNegativo(valor) {
    if (valor.trim() === '') return false;
    const numero = Number(valor);
    return Number.isInteger(numero) && numero >= 0;
}

/**
 * Aplica la clase visual de error de Bootstrap a un campo.
 * @param {HTMLElement} campo
 */
function marcarInvalido(campo) {
    campo.classList.remove('is-valid');
    campo.classList.add('is-invalid');
}

/**
 * Aplica la clase visual de éxito de Bootstrap a un campo.
 * @param {HTMLElement} campo
 */
function marcarValido(campo) {
    campo.classList.remove('is-invalid');
    campo.classList.add('is-valid');
}
