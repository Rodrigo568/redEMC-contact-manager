Contact Manager
===============

Prueba técnica de desarrollo web. Aplicación para registrar y consultar contactos, utilizando PHP, MySQL, HTML, CSS, Bootstrap y jQuery.

**Estado:** proyecto en desarrollo. El esquema de contactos y su inicialización local están disponibles. Las funcionalidades y verificaciones previstas se encuentran en `docs/`.

Esquema local de contactos
--------------------------

Desde la raíz del repositorio, inicia el servicio MySQL de Docker Compose.

```sh
docker compose up -d --wait mysql
```

Con un volumen nuevo, MySQL ejecuta `database/schema.sql` durante el primer arranque. Para aplicar el esquema a un volumen ya inicializado, abre el cliente e introduce la contraseña del usuario local (`DB_PASSWORD` en Compose).

```sh
docker compose exec mysql sh -c \
    'exec mysql --user="$MYSQL_USER" --password --database="$MYSQL_DATABASE"'
```

En el cliente MySQL, aplica el archivo montado y consulta las restricciones, los tipos de datos y los índices.

```sql
SOURCE /docker-entrypoint-initdb.d/01-contacts.sql;
SHOW CREATE TABLE contacts\G
SHOW FULL COLUMNS FROM contacts;
SHOW INDEX FROM contacts;
```

`CREATE TABLE IF NOT EXISTS` permite reaplicar el archivo y conserva la definición y las filas de `contacts` si la tabla ya existe. Compara `SHOW CREATE TABLE` con `database/schema.sql` para verificar la definición instalada.

La verificación local con MySQL 8.4.13 cubrió el arranque con un directorio de datos vacío, la reaplicación del esquema con filas existentes, los índices, los conflictos de unicidad y el rechazo de teléfonos inválidos.
