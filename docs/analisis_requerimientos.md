# Análisis y Requerimientos — Sistema de Inventario TecnoStock (Caso 1)

## 1. Definición del Problema

El emprendimiento **TecnoStock**, dedicado a la comercialización de accesorios tecnológicos, gestiona actualmente su catálogo mediante planillas manuales. Esta forma de trabajo ha ocasionado:

1. **Códigos duplicados**, generando confusión al identificar productos.
2. **Errores en las cantidades disponibles**, al actualizar manualmente entradas y salidas sin controles automáticos.
3. **Falta de visibilidad del stock real** y ausencia de alertas oportunas antes de quedarse sin unidades de productos críticos.

## 2. Alcance de la Solución (MVP)

Construir una aplicación web local (Apache + PHP 8 + PDO + MySQL/MariaDB + HTML5/Bootstrap 5 + JavaScript, sin frameworks complejos) que centralice el catálogo de productos y automatice el control de existencias mediante entradas y salidas trazables, garantizando la integridad de los datos.

**Dentro del alcance:**
- Autenticación de usuarios registrados (`Encargado de inventario`).
- Administración completa de productos (registrar, consultar, buscar, editar y desactivar/reactivar).
- Administración de categorías de productos.
- Registro de movimientos de inventario (`ENTRADA` y `SALIDA`) con actualización automática del stock y trazabilidad de fecha y usuario responsable.
- Alertas visuales permanentes cuando `stock_actual < stock_minimo`.

**Fuera del alcance del MVP:**
- Facturación electrónica, carrito de compras público o pagos en línea.
- Múltiples bodegas o sucursales.

## 3. Actor y Responsabilidades

| Actor | Responsabilidad principal |
| --- | --- |
| **Encargado de inventario** | Inicia sesión en el sistema, administra categorías y productos del catálogo, registra entradas y salidas de existencias y monitorea alertas de bajo stock para reposición. |

## 4. Requerimientos Funcionales (RF)

| ID | Requerimiento Funcional | Descripción |
| --- | --- | --- |
| **RF-01** | Inicio y cierre de sesión | Permitir autenticar usuarios activos previamente registrados mediante correo y contraseña cifrada, protegiendo las vistas internas. |
| **RF-02** | Registro de productos | Registrar productos con código único, nombre, categoría, descripción, precio, stock actual y stock mínimo. |
| **RF-03** | Consulta de listado | Visualizar el catálogo de productos con su categoría, precio, stock actual/mínimo y estado. |
| **RF-04** | Búsqueda y filtrado | Buscar productos por nombre, código o categoría, además de filtrar por estado (activos/inactivos) y condición de stock bajo. |
| **RF-05** | Modificación de productos | Actualizar código, nombre, precio, descripción, categoría, stock actual y stock mínimo de un producto existente. |
| **RF-06** | Desactivación lógica | Desactivar (y permitir reactivar) productos descontinuados sin eliminarlos físicamente para preservar el historial. |
| **RF-07** | Gestión de categorías | Crear, consultar, editar y desactivar/reactivar categorías de accesorios tecnológicos. |
| **RF-08** | Registro de movimientos | Registrar entradas y salidas de existencias actualizando automáticamente el stock del producto. |
| **RF-09** | Historial de movimientos | Consultar movimientos filtrables por producto, tipo y rango de fechas, mostrando fecha/hora y usuario responsable. |
| **RF-10** | Alerta de stock bajo | Mostrar indicadores visuales claros (panel principal, barra superior y tabla de productos) cuando `stock_actual < stock_minimo`. |

## 5. Requerimientos No Funcionales (RNF)

- **RNF-01 (Restricción tecnológica):** Desarrollado en PHP 8 puro con PDO, MySQL, HTML5, Bootstrap 5 y JavaScript vanilla, ejecutable en XAMPP sin frameworks complejos.
- **RNF-02 (Seguridad):** Consultas preparadas PDO (contra SQL Injection), `htmlspecialchars` (contra XSS), tokens CSRF en formularios POST y `password_hash`/`password_verify` (bcrypt) para contraseñas.
- **RNF-03 (Usabilidad):** Interfaz responsiva, mensajes de confirmación/error claros y doble validación (inmediata en JavaScript y obligatoria en PHP).
- **RNF-04 (Integridad):** Actualización de stock dentro de transacciones PDO (`beginTransaction` + `SELECT ... FOR UPDATE` + `commit`/`rollBack`).

## 6. Reglas de Negocio (RN)

| ID | Regla de Negocio | Implementación técnica |
| --- | --- | --- |
| **RN-01** | El código de producto no puede repetirse. | Restricción `UNIQUE (codigo)` en MySQL + verificación previa en `productos/crear.php` y `productos/editar.php`. |
| **RN-02** | Precio, stock actual, stock mínimo y cantidad de movimiento no pueden ser negativos (cantidad > 0). | Restricciones `CHECK` en MySQL + validación en `assets/js/validaciones.js` + validación en `includes/helpers.php`. |
| **RN-03** | Todo movimiento registra fecha, tipo, cantidad, producto y usuario responsable. | Columnas `NOT NULL` en tabla `movimiento` + asignación automática de `NOW()` y `$_SESSION['usuario_id']` en `movimientos/crear.php`. |
| **RN-04** | Una salida no puede dejar el stock bajo cero. | Validación preventiva en `validaciones.js` + bloqueo transaccional `FOR UPDATE` y verificación `$cantidad > $stockAnterior` en `movimientos/crear.php`. |
| **RN-05** | Un producto con movimientos se desactiva; no se elimina físicamente. | No existe `DELETE` de productos en la aplicación (`productos/cambiar_estado.php` usa `estado = 0`) y `fk_movimiento_producto` usa `ON DELETE RESTRICT`. |
| **RN-06** | El stock se actualiza automáticamente después de cada entrada o salida válida. | Transacción PDO en `movimientos/crear.php` que ejecuta `UPDATE producto` e `INSERT INTO movimiento` de forma atómica. |
| **RN-07** | Alerta visual cuando `stock_actual < stock_minimo`. | Insignia en `includes/header.php`, tarjeta y tabla de reposición en `dashboard.php` y fila resaltada en `productos/index.php`. |

## 7. Matriz de Trazabilidad

| Solicitado en Caso 1 | Requerimiento / Regla | Archivo(s) donde se implementa | Verificación en Plan de Pruebas |
| --- | --- | --- | --- |
| Iniciar sesión | RF-01 | `login.php`, `logout.php`, `includes/auth.php` | CP-01, CP-02, CP-03 |
| Registrar productos | RF-02, RN-01, RN-02 | `productos/crear.php`, `includes/helpers.php`, `assets/js/validaciones.js` | CP-04, CP-05, CP-06 |
| Consultar y buscar productos | RF-03, RF-04 | `productos/index.php` | CP-07 |
| Editar productos | RF-05, RN-01, RN-02 | `productos/editar.php` | CP-08 |
| Desactivar productos | RF-06, RN-05 | `productos/cambiar_estado.php`, `sql/tecnostock.sql` | CP-09, CP-DB07 |
| Administrar categorías | RF-07 | `categorias/index.php`, `crear.php`, `editar.php`, `cambiar_estado.php` | CP-10 |
| Entradas y salidas + stock automático | RF-08, RF-09, RN-02, RN-03, RN-04, RN-06 | `movimientos/crear.php`, `movimientos/index.php` | CP-11, CP-12, CP-13 |
| Alerta de stock bajo | RF-10, RN-07 | `dashboard.php`, `includes/header.php`, `productos/index.php` | CP-14 |
