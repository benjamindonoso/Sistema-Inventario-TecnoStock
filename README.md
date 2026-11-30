# TecnoStock — Sistema Web de Control de Inventario

Aplicación web desarrollada en **PHP 8 + PDO**, **MySQL**, **HTML5 + Bootstrap 5** y **JavaScript** para gestionar el catálogo de accesorios tecnológicos de **TecnoStock**, controlar entradas y salidas de existencias y alertar sobre productos con stock bajo el mínimo.

---

## 1. Documentación del Proyecto

- **Análisis y requerimientos:** [docs/analisis_requerimientos.md](docs/analisis_requerimientos.md)
- **Modelo relacional y base de datos:** [docs/modelo_datos.md](docs/modelo_datos.md) y [sql/tecnostock.sql](sql/tecnostock.sql)
- **Plan de pruebas:** [docs/plan_pruebas.md](docs/plan_pruebas.md) y [tests/test_reglas_negocio.php](tests/test_reglas_negocio.php)

---

## 2. Requisitos Previos

- **Visual Studio Code** (con terminal integrada).
- **PHP 8+** y **MySQL / MariaDB** instalados localmente (por ejemplo con Homebrew en macOS, o mediante **XAMPP**).
- Navegador web moderno (Chrome, Safari, Firefox o Edge).

---

## 3. Instalación y Ejecución

### Opción A: Desde la terminal de Visual Studio Code (PHP + MySQL)

1. Abrir la carpeta del proyecto en **Visual Studio Code**.
2. Abrir la terminal integrada (`Ctrl + ñ` o `Ctrl + ` `) y verificar que el servicio de MySQL esté activo:
   ```bash
   # En macOS con Homebrew:
   brew services start mysql
   ```
3. Importar la base de datos y los datos iniciales desde la raíz del proyecto:
   ```bash
   mysql -u root < sql/tecnostock.sql
   ```
4. Iniciar el servidor integrado de PHP desde la raíz del proyecto:
   ```bash
   php -S localhost:8000
   ```
5. Abrir en el navegador (o en el Simple Browser de VS Code):
   - `http://localhost:8000`

### Opción B: Con XAMPP (Apache + MySQL + phpMyAdmin)

1. Copiar o enlazar la carpeta del proyecto dentro de `htdocs` de XAMPP (ej. `htdocs/tecnostock`).
2. Iniciar **Apache** y **MySQL** desde el Panel de Control de XAMPP.
3. Abrir `http://localhost/phpmyadmin`, ir a **Importar** y ejecutar el archivo `sql/tecnostock.sql`.
4. Abrir en el navegador:
   - `http://localhost/tecnostock/`

> **Nota:** Si tu instalación de MySQL usa contraseña para el usuario `root` o un puerto distinto a `3306`, actualiza las constantes en `config/config.php`.

---

## 4. Credenciales de Prueba Iniciales

| Rol | Correo | Contraseña |
| --- | --- | --- |
| Administrador | `admin@tecnostock.cl` | `admin123` |
| Vendedor | `encargado@tecnostock.cl` | `encargado123` |

*(Las contraseñas están almacenadas en MySQL con hash `bcrypt` y se verifican mediante `password_verify()`).*

---

## 5. Pruebas Automatizadas (CLI)

Con MySQL activo, ejecuta desde la terminal de Visual Studio Code:

```bash
php tests/test_reglas_negocio.php
```

El script verifica las validaciones en PHP y las restricciones de integridad en MySQL (código único, valores no negativos, actualización de stock, alerta de stock bajo y bloqueo de eliminación física con movimientos), revirtiendo los datos temporales al finalizar mediante `rollBack()`.

---

## 6. Estructura del Proyecto

```text
├── config/
│   ├── config.php              # Constantes de BD, zona horaria y detección de BASE_URL
│   └── database.php            # Conexión PDO segura (consultas preparadas nativas)
├── includes/
│   ├── auth.php                # Sesiones seguras, guardia de rutas y cierre de sesión
│   ├── helpers.php             # Escape XSS (e()), CSRF, mensajes flash y validaciones PHP
│   ├── header.php              # Navbar responsiva + insignia de stock bajo
│   └── footer.php              # Pie de página y carga de Bootstrap/JS
├── productos/
│   ├── index.php               # Listado, búsqueda (código/nombre/categoría) y alertas
│   ├── crear.php               # Registro de productos (código único, valores >= 0)
│   ├── editar.php              # Edición de precio, descripción, categoría y stock
│   └── cambiar_estado.php      # Desactivación / reactivación lógica (sin DELETE físico)
├── categorias/
│   ├── index.php               # Listado de categorías y conteo de productos
│   ├── crear.php               # Registro de categoría
│   ├── editar.php              # Edición de categoría
│   └── cambiar_estado.php      # Desactivación / reactivación lógica
├── movimientos/
│   ├── index.php               # Historial filtrable de entradas y salidas
│   └── crear.php               # Registro atómico (transacción PDO + FOR UPDATE)
├── auditoria/
│   ├── index.php               # Panel de auditoría en tiempo real (polling cada 3 s)
│   └── api.php                 # Endpoint JSON autenticado con filtros por rol/módulo/acción
├── assets/
│   ├── css/styles.css          # Estilos complementarios sobre Bootstrap 5
│   └── js/validaciones.js      # Validaciones inmediatas y cálculo de stock proyectado
├── sql/
│   └── tecnostock.sql          # Script SQL reproducible con datos iniciales
├── tests/
│   └── test_reglas_negocio.php # Pruebas automatizadas en PHP CLI
├── docs/
│   ├── analisis_requerimientos.md
│   ├── modelo_datos.md
│   └── plan_pruebas.md
├── index.php                   # Redirección inicial según sesión
├── login.php                   # Inicio de sesión
├── logout.php                  # Cierre de sesión
└── dashboard.php               # Panel principal con KPIs y alertas de bajo stock
```
