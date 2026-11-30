# Plan y Evidencias de Pruebas — TecnoStock (Caso 1)

Este documento detalla los casos de prueba manuales (interfaz + servidor + BD) y la suite automatizada en PHP CLI ([tests/test_reglas_negocio.php](../tests/test_reglas_negocio.php)) para verificar flujos normales, validaciones de error y casos límite del MVP.

## 1. Casos de Prueba Funcionales (Flujos Normales, Errores y Límites)

| ID | Módulo | Escenario / Tipo | Datos de entrada | Resultado esperado | Regla cubierta |
| --- | --- | --- | --- | --- | --- |
| **CP-01** | Login | Flujo normal (acceso válido) | `admin@tecnostock.cl` / `admin123` | Inicia sesión, regenera ID de sesión y redirige a `dashboard.php` con mensaje de bienvenida. | RF-01 |
| **CP-02** | Login | Caso de error (clave incorrecta) | `admin@tecnostock.cl` / `clave_erronea` | Rechaza el acceso y muestra mensaje de error claro sin revelar datos internos. | RF-01 |
| **CP-03** | Seguridad | Acceso directo sin sesión | Abrir `/productos/index.php` sin login | Redirige automáticamente a `login.php` con alerta de autenticación requerida. | RF-01 |
| **CP-04** | Productos | Flujo normal (crear producto) | Código `AUD-010`, Nombre `Micrófono USB`, Cat `Audio`, Precio `29990`, Stock `10`, Mín `4` | Guarda el producto en MySQL y lo muestra en el listado con estado Activo. | RF-02 |
| **CP-05** | Productos | Caso de error (código duplicado) | Código `AUD-001` (ya existente) | Rechaza el registro mostrando error de código duplicado (tanto validación PHP como `UNIQUE` en BD). | RN-01 |
| **CP-06** | Productos | Caso límite (valores negativos) | Precio `-100`, Stock `-5`, Mín `-1` | Bloqueado en cliente (JS) y rechazado en servidor (PHP) con mensajes claros; no inserta en BD. | RN-02 |
| **CP-07** | Productos | Flujo normal (búsqueda y filtros) | Buscar `AUD-002`, luego filtrar por categoría `Audio` y checkbox `Solo stock bajo` | Filtra correctamente por código, nombre, categoría, estado y alerta de stock bajo. | RF-03, RF-04 |
| **CP-08** | Productos | Flujo normal (editar producto) | Editar `AUD-001`: cambiar precio a `32990`, descripción y stock mínimo a `6` | Actualiza los campos en MySQL y refleja el cambio en el listado. | RF-05 |
| **CP-09** | Productos | Flujo normal (desactivar producto con movimientos) | Desactivar `AUD-001` (posee movimientos) | Cambia `estado = 0` sin borrar el registro ni su historial; desaparece del filtro Activos y aparece en Inactivos con opción de reactivar. | RF-06, RN-05 |
| **CP-10** | Categorías | Flujo normal (CRUD categorías) | Crear categoría `Gaming`, editar descripción y desactivar | Persiste cambios correctamente y controla nombres duplicados. | RF-07 |
| **CP-11** | Movimientos | Flujo normal (ENTRADA) | Producto `AUD-002` (stock 3), Tipo `ENTRADA`, Cantidad `5`, Obs `Reposición` | Stock pasa automáticamente de `3` a `8`; guarda fecha, tipo, cantidad y usuario responsable; desaparece alerta de bajo stock (`8 >= 6`). | RF-08, RN-03, RN-06 |
| **CP-12** | Movimientos | Flujo normal (SALIDA válida y alerta) | Producto `PER-001` (stock 12, mín 5), Tipo `SALIDA`, Cantidad `9` | Stock pasa de `12` a `3`; muestra alerta de stock bajo (`3 < 5`) en flash, navbar, dashboard y listado. | RF-08, RF-10, RN-06, RN-07 |
| **CP-13** | Movimientos | Caso límite (SALIDA mayor al stock) | Producto `PER-002` (stock 2), Tipo `SALIDA`, Cantidad `5` | JS muestra error en vista proyectada y bloquea envío; si se fuerza el POST, PHP hace `rollBack()` y rechaza la salida manteniendo stock en `2`. | RN-04 |
| **CP-14** | Movimientos | Caso límite (cantidad 0 o negativa) | Cantidad `0` o `-3` | Rechazado en JS y en PHP (`validarDatosMovimiento`); no altera la BD. | RN-02 |

## 2. Ejecución de Pruebas Automatizadas (PHP CLI)

Para ejecutar la batería automatizada de reglas de negocio sobre PHP + MySQL (sin alterar los datos reales gracias al `rollBack()` final):

```bash
php tests/test_reglas_negocio.php
```

**Pruebas verificadas automáticamente por el script:**
- `CP-U01` a `CP-U05`: Validaciones unitarias en PHP (`validarDatosProducto` y `validarDatosMovimiento`).
- `CP-DB01` a `CP-DB08`: Conexión PDO, login bcrypt, inserción de producto, rechazo `UNIQUE` por código duplicado (RN-01), actualización de stock en entrada y salida (RN-06), disparo de condición de stock bajo (RN-07), bloqueo de `DELETE` físico por clave foránea `RESTRICT` (RN-05) y desactivación lógica.
