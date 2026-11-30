# Modelo e Implementación de la Base de Datos — TecnoStock

Script SQL reproducible: [sql/tecnostock.sql](../sql/tecnostock.sql)

## 1. Diagrama Entidad-Relación (ER)

```mermaid
erDiagram
    USUARIO {
        int id_usuario PK
        varchar nombre
        varchar correo UK
        varchar clave
        tinyint estado
        timestamp creado_en
    }

    CATEGORIA {
        int id_categoria PK
        varchar nombre UK
        varchar descripcion
        tinyint estado
        timestamp creado_en
    }

    PRODUCTO {
        int id_producto PK
        varchar codigo UK
        varchar nombre
        text descripcion
        decimal precio
        int stock_actual
        int stock_minimo
        tinyint estado
        int id_categoria FK
        timestamp creado_en
        timestamp actualizado_en
    }

    MOVIMIENTO {
        int id_movimiento PK
        datetime fecha_hora
        enum tipo
        int cantidad
        varchar observacion
        int id_producto FK
        int id_usuario FK
    }

    CATEGORIA ||--o{ PRODUCTO : "clasifica"
    PRODUCTO  ||--o{ MOVIMIENTO : "registra"
    USUARIO   ||--o{ MOVIMIENTO : "ejecuta"
```

## 2. Normalización (1FN, 2FN y 3FN)

- **Primera Forma Normal (1FN):** Todos los atributos almacenan valores atómicos (sin listas separadas por comas ni grupos repetitivos) y cada tabla posee clave primaria autoincremental (`id_usuario`, `id_categoria`, `id_producto`, `id_movimiento`).
- **Segunda Forma Normal (2FN):** Al tener claves primarias simples de un solo atributo, todos los atributos no clave dependen funcionalmente de forma completa de su clave primaria.
- **Tercera Forma Normal (3FN):** No existen dependencias transitivas. Por ejemplo, el nombre y descripción de la categoría se separan en la tabla `categoria` referenciada por `id_categoria` en `producto`, evitando redundancia y anomalías de actualización. Del mismo modo, los datos del responsable de un movimiento residen en `usuario` y se enlazan mediante `id_usuario`.

## 3. Decisiones de Diseño e Integridad

1. **Nombres sin tildes en columnas SQL:** Se utilizan `codigo`, `descripcion`, `stock_minimo` y `observacion` para mantener compatibilidad total entre motores MySQL/MariaDB y PHP sin errores de codificación.
2. **Motor InnoDB y `utf8mb4_unicode_ci`:** Garantiza soporte real para claves foráneas, transacciones ACID y compatibilidad directa tanto con MySQL 8 como con MariaDB incluido en XAMPP.
3. **Restricciones de integridad:**
   - `UNIQUE (codigo)` en `producto` (RN-01) y `UNIQUE (correo)` en `usuario`.
   - `CHECK (precio >= 0)`, `CHECK (stock_actual >= 0)`, `CHECK (stock_minimo >= 0)` y `CHECK (cantidad > 0)` (RN-02).
   - `ON DELETE RESTRICT` en `fk_movimiento_producto` (RN-05) para impedir a nivel de base de datos que un producto con movimientos pueda ser eliminado físicamente.
   - `ON DELETE RESTRICT` en `fk_producto_categoria` y `fk_movimiento_usuario` para evitar registros huérfanos.
4. **Índices estratégicos:** Se indexan `producto(nombre)`, `producto(id_categoria)`, `producto(estado)`, `movimiento(fecha_hora)`, `movimiento(id_producto)` y `movimiento(tipo)` para acelerar búsquedas y filtros.
5. **Integridad transaccional del stock (RN-04 y RN-06):** En `movimientos/crear.php`, la lectura del stock actual usa `SELECT ... FOR UPDATE` dentro de una transacción PDO (`beginTransaction` / `commit` / `rollBack`), asegurando que una salida nunca deje stock negativo y que el movimiento y el nuevo stock se guarden juntos o se reviertan juntos.
